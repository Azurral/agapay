<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BarangayScoped;
use Database\Factories\AssistanceRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** A farmer asking OMAG for a program; the Administrator approves it into a program record, or denies it with a reason. */
#[Fillable([
    'beneficiary_id', 'intervention_id', 'disaster_id', 'crop_id', 'quantity', 'reason',
    'status', 'decision_note', 'decided_by', 'decided_at', 'intervention_record_id', 'created_by',
])]
class AssistanceRequest extends Model
{
    /** @use HasFactory<AssistanceRequestFactory> */
    use Auditable, BarangayScoped, HasFactory;

    /** A barangay secretary sees the requests of their own barangay's farmers only. */
    protected static function barangayScope(Builder $query, int $barangayId): void
    {
        $query->whereIn($query->qualifyColumn('beneficiary_id'), fn ($farmers) => $farmers->select('id')->from('beneficiaries')->where('barangay_id', $barangayId));
    }

    /** Filed: OMAG checks it first. */
    public const PENDING = 'pending';

    /** An LGU program: LGU says whether it has it. */
    public const WITH_LGU = 'with_lgu';

    /** LGU does not have it: back at OMAG, which asks DA (through APCO) instead. */
    public const NOT_AVAILABLE = 'not_available';

    /** A DA program (or one LGU lacks): APCO screens it before DA. */
    public const WITH_APCO = 'with_apco';

    /** APCO sent it back to OMAG with a note (e.g. RSBSA No. missing). */
    public const RETURNED = 'returned';

    public const WITH_DA = 'with_da';

    public const APPROVED = 'approved';

    public const DENIED = 'denied';

    public const STATUSES = [
        self::PENDING => 'At OMAG', self::WITH_LGU => 'With LGU', self::NOT_AVAILABLE => 'Not at LGU: back at OMAG',
        self::WITH_APCO => 'With APCO', self::RETURNED => 'Returned to OMAG', self::WITH_DA => 'With DA',
        self::APPROVED => 'Approved', self::DENIED => 'Denied',
    ];

    /** Still moving between offices. */
    public const OPEN = [self::PENDING, self::WITH_LGU, self::NOT_AVAILABLE, self::WITH_APCO, self::RETURNED, self::WITH_DA];

    /** status => [office whose turn it is, permission that office needs] */
    public const TURNS = [
        self::PENDING => [Role::OFFICE_OMAG, 'requests.forward'],
        self::NOT_AVAILABLE => [Role::OFFICE_OMAG, 'requests.forward'],
        self::RETURNED => [Role::OFFICE_OMAG, 'requests.forward'],
        self::WITH_LGU => [Role::OFFICE_LGU, 'requests.confirm_lgu'],
        self::WITH_APCO => [Role::OFFICE_APCO, 'requests.screen'],
        self::WITH_DA => [Role::OFFICE_DA, 'requests.decide'],
    ];

    protected string $auditSubject = 'Assistance Request';

    protected function casts(): array
    {
        return ['quantity' => 'decimal:2', 'decided_at' => 'datetime'];
    }

    public function beneficiary(): BelongsTo
    {
        return $this->belongsTo(Beneficiary::class)->withTrashed();
    }

    public function intervention(): BelongsTo
    {
        return $this->belongsTo(Intervention::class);
    }

    public function disaster(): BelongsTo
    {
        return $this->belongsTo(Disaster::class);
    }

    public function crop(): BelongsTo
    {
        return $this->belongsTo(Crop::class);
    }

    /** Photos of the damage (crisis-related requests), with where and when each was taken. */
    public function photos(): HasMany
    {
        return $this->hasMany(AssistanceRequestPhoto::class)->orderBy('id');
    }

    /** The program record an approval created. */
    public function record(): BelongsTo
    {
        return $this->belongsTo(InterventionRecord::class, 'intervention_record_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** Still moving between offices (not yet approved or denied). */
    public function isPending(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    /** The office whose turn it is, or null once decided. */
    public function currentOffice(): ?string
    {
        return self::TURNS[$this->status][0] ?? null;
    }

    /** Whether this account's office has the next step (and may take it). */
    public function isTurnOf(User $user): bool
    {
        $turn = self::TURNS[$this->status] ?? null;

        return $turn !== null && $user->office() === $turn[0] && $user->hasPermission($turn[1]);
    }

    /** Goes the DA way: a DA program, or an LGU program LGU did not have. */
    public function isDaPath(): bool
    {
        return $this->intervention?->source === Intervention::SOURCE_DA
            || in_array($this->status, [self::NOT_AVAILABLE, self::WITH_APCO, self::RETURNED, self::WITH_DA], true)
            || $this->steps->contains('action', 'not_available');
    }

    /**
     * The stepper (panel: show where the request is): each step's office, label and state (done, current, todo,
     * stopped).
     *
     * @return list<array{office: string, label: string, state: string}>
     */
    public function stepper(): array
    {
        $acted = $this->steps->pluck('action')->all();
        $lgu = $this->intervention?->source === Intervention::SOURCE_LGU || in_array('not_available', $acted, true);
        $steps = [['filed', Role::OFFICE_OMAG, 'Filed'], ['omag', Role::OFFICE_OMAG, 'OMAG checks']];
        if ($lgu) {
            $steps[] = ['lgu', Role::OFFICE_LGU, in_array('not_available', $acted, true) ? 'LGU: not available' : 'LGU confirms'];
        }
        if ($this->isDaPath()) {
            $steps[] = ['apco', Role::OFFICE_APCO, 'APCO screens'];
            $steps[] = ['da', Role::OFFICE_DA, 'DA decides'];
        }
        $steps[] = ['decided', null, $this->status === self::DENIED ? 'Denied' : 'Approved'];
        $steps[] = ['released', Role::OFFICE_OMAG, 'Released'];

        // The step being waited for; everything before it is done.
        $current = match ($this->status) {
            self::PENDING, self::RETURNED, self::NOT_AVAILABLE => 'omag',
            self::WITH_LGU => 'lgu',
            self::WITH_APCO => 'apco',
            self::WITH_DA => 'da',
            self::APPROVED => $this->isReleased() ? null : 'released',
            default => null,
        };
        // Which steps an office actually took (a denial stops the line where it happened).
        $took = [
            'filed' => true,
            'omag' => array_intersect($acted, ['forwarded', 'declined']) !== [],
            'lgu' => array_intersect($acted, ['available', 'not_available']) !== [],
            'apco' => array_intersect($acted, ['passed', 'returned']) !== [],
            'da' => array_intersect($acted, ['approved', 'denied']) !== [],
        ];
        $keys = array_column($steps, 0);
        $reached = $current === null ? count($steps) : array_search($current, $keys, true);

        return array_map(fn (array $step, int $i) => [
            'office' => $step[1] ?? '',
            'label' => $step[2],
            'state' => $this->status === self::DENIED
                ? match (true) {
                    $step[0] === 'decided' => 'stopped',
                    $took[$step[0]] ?? false => 'done',
                    default => 'todo',
                }
                : match (true) {
                    $i < $reached => 'done',
                    $i === $reached => 'current',
                    default => 'todo',
                },
        ], $steps, array_keys($steps));
    }

    public function steps(): MorphMany
    {
        return $this->morphMany(WorkflowStep::class, 'subject')->orderBy('id');
    }

    public function messages(): MorphMany
    {
        return $this->morphMany(WorkflowMessage::class, 'subject')->orderBy('id');
    }

    /** "Released" once the approved program was actually given out. */
    public function isReleased(): bool
    {
        return $this->status === self::APPROVED && $this->record?->isClaimed();
    }

    public function statusLabel(): string
    {
        return $this->isReleased() ? 'Released' : (self::STATUSES[$this->status] ?? $this->status);
    }

    /** Chip tone: decided in the farmer's favour is green, denied red, pending grey. */
    public function statusTone(): string
    {
        return match ($this->status) {
            self::APPROVED => 'ok',
            self::DENIED => 'bad',
            default => 'neutral',   // still moving between offices
        };
    }

    public function auditRecordLabel(): string
    {
        return $this->beneficiary?->fullName().' - '.$this->intervention?->name;
    }
}
