<?php

namespace App\Models;

use App\Models\Concerns\BarangayScoped;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * A request for a farmer's RSBSA number (Canva "Users": OMAG requests RSBSA No. from DA):
 *   OMAG asks → DA assigns the number (or denies it). APCO no longer screens it (group, Nov 30).
 */
#[Fillable(['beneficiary_id', 'status', 'assigned_number', 'note', 'created_by'])]
class RsbsaRequest extends Model
{
    use BarangayScoped;

    public const WITH_DA = 'with_da';

    public const ASSIGNED = 'assigned';

    public const DENIED = 'denied';

    public const STATUSES = [
        self::WITH_DA => 'With DA', self::ASSIGNED => 'RSBSA No. assigned', self::DENIED => 'Denied',
    ];

    public const OPEN = [self::WITH_DA];

    /** status => [office whose turn it is, permission it needs] */
    public const TURNS = [
        self::WITH_DA => [Role::OFFICE_DA, 'requests.decide'],
    ];

    protected static function barangayScope(Builder $query, int $barangayId): void
    {
        $query->whereIn($query->qualifyColumn('beneficiary_id'), fn ($farmers) => $farmers->select('id')->from('beneficiaries')->where('barangay_id', $barangayId));
    }

    public function beneficiary(): BelongsTo
    {
        return $this->belongsTo(Beneficiary::class)->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function steps(): MorphMany
    {
        return $this->morphMany(WorkflowStep::class, 'subject')->orderBy('id');
    }

    public function messages(): MorphMany
    {
        return $this->morphMany(WorkflowMessage::class, 'subject')->orderBy('id');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    public function currentOffice(): ?string
    {
        return self::TURNS[$this->status][0] ?? null;
    }

    public function isTurnOf(User $user): bool
    {
        $turn = self::TURNS[$this->status] ?? null;

        return $turn !== null && $user->office() === $turn[0] && $user->hasPermission($turn[1]);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function statusTone(): string
    {
        return match ($this->status) {
            self::ASSIGNED => 'ok',
            self::DENIED => 'bad',
            default => 'neutral',
        };
    }

    public function label(): string
    {
        return 'RSBSA No. for '.$this->beneficiary?->fullName();
    }

    /** @return list<array{office: string, label: string, state: string}> */
    public function stepper(): array
    {
        $steps = [['omag', Role::OFFICE_OMAG, 'OMAG asks'], ['da', Role::OFFICE_DA, 'DA assigns'],
            ['done', '', $this->status === self::DENIED ? 'Denied' : 'RSBSA No. recorded']];
        $current = $this->status === self::WITH_DA ? 1 : 3;

        return array_map(fn (array $step, int $i) => [
            'office' => $step[1], 'label' => $step[2],
            'state' => $this->status === self::DENIED && $i === 2 ? 'stopped' : ($i < $current ? 'done' : ($i === $current ? 'current' : 'todo')),
        ], $steps, array_keys($steps));
    }
}
