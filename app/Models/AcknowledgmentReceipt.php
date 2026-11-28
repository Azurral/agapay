<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\DB;

/**
 * The acknowledgment receipt (AR) of one program in one claiming cycle, and its way between offices (panel, Dec 4):
 *
 *   DA program:  farmers sign (scan uploaded) → OMAG signs → APCO signs → DA receives
 *   LGU program: farmers sign (scan uploaded) → OMAG signs → LGU receives
 */
#[Fillable(['distribution_cycle_id', 'intervention_id', 'omag_signed_by', 'omag_signed_at', 'omag_signature', 'apco_signed_by', 'apco_signed_at', 'apco_signature', 'received_by', 'received_at', 'receiver_signature'])]
class AcknowledgmentReceipt extends Model
{
    public const FARMERS = 'farmers';

    public const OMAG = 'omag';

    public const APCO = 'apco';

    public const RECEIVE = 'receive';

    public const DONE = 'done';

    public const STAGES = [
        self::FARMERS => 'Waiting for the farmers\' signed sheet',
        self::OMAG => 'Waiting for OMAG to sign',
        self::APCO => 'Waiting for APCO to sign',
        self::RECEIVE => 'Waiting to be received',
        self::DONE => 'Received',
    ];

    protected function casts(): array
    {
        return ['omag_signed_at' => 'datetime', 'apco_signed_at' => 'datetime', 'received_at' => 'datetime'];
    }

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(DistributionCycle::class, 'distribution_cycle_id');
    }

    public function intervention(): BelongsTo
    {
        return $this->belongsTo(Intervention::class);
    }

    public function omagSigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'omag_signed_by');
    }

    public function apcoSigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'apco_signed_by');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    /** The farmers' signed sheets (scans) of this program and cycle. */
    public function signedSheets(): HasMany
    {
        return $this->hasMany(SignedSheet::class, 'distribution_cycle_id', 'distribution_cycle_id')
            ->where('intervention_id', $this->intervention_id)->latest('id');
    }

    public function steps(): MorphMany
    {
        return $this->morphMany(WorkflowStep::class, 'subject')->orderBy('id');
    }

    public function messages(): MorphMany
    {
        return $this->morphMany(WorkflowMessage::class, 'subject')->orderBy('id');
    }

    public function isDa(): bool
    {
        return $this->intervention?->source === Intervention::SOURCE_DA;
    }

    /** DA programs go to DA; LGU programs to LGU. */
    public function receivingOffice(): string
    {
        return $this->isDa() ? Role::OFFICE_DA : Role::OFFICE_LGU;
    }

    public function stage(): string
    {
        return match (true) {
            $this->received_at !== null => self::DONE,
            ! $this->signedSheets()->exists() => self::FARMERS,
            $this->omag_signed_at === null => self::OMAG,
            $this->isDa() && $this->apco_signed_at === null => self::APCO,
            default => self::RECEIVE,
        };
    }

    /** [office whose turn it is, permission it needs], or null once received. */
    public function turn(): ?array
    {
        return match ($this->stage()) {
            self::FARMERS => [Role::OFFICE_OMAG, 'interventions.claim'],
            self::OMAG => [Role::OFFICE_OMAG, 'ar.sign'],
            self::APCO => [Role::OFFICE_APCO, 'ar.sign'],
            self::RECEIVE => [$this->receivingOffice(), 'ar.receive'],
            default => null,
        };
    }

    public function isTurnOf(User $user): bool
    {
        $turn = $this->turn();

        return $turn !== null && $user->office() === $turn[0] && $user->hasPermission($turn[1]);
    }

    public function label(): string
    {
        return "{$this->cycle?->code} · ".$this->intervention?->sourcedName();
    }

    /** @return list<array{office: string, label: string, state: string}> */
    public function stepper(): array
    {
        $keys = [self::FARMERS, self::OMAG, ...($this->isDa() ? [self::APCO] : []), self::RECEIVE];
        $labels = [self::FARMERS => 'Farmers signed', self::OMAG => 'OMAG signs', self::APCO => 'APCO signs',
            self::RECEIVE => $this->isDa() ? 'DA receives' : 'LGU receives'];
        $offices = [self::FARMERS => Role::OFFICE_OMAG, self::OMAG => Role::OFFICE_OMAG, self::APCO => Role::OFFICE_APCO, self::RECEIVE => $this->receivingOffice()];
        $stage = $this->stage();
        $reached = $stage === self::DONE ? count($keys) : array_search($stage, $keys, true);

        return array_map(fn (string $key, int $i) => [
            'office' => $offices[$key], 'label' => $labels[$key],
            'state' => $i < $reached ? 'done' : ($i === $reached ? 'current' : 'todo'),
        ], $keys, array_keys($keys));
    }

    /** One receipt for every program and cycle that has records (made when first listed). */
    public static function syncFromRecords(): void
    {
        $pairs = InterventionRecord::query()->toBase()->whereNull('deleted_at')
            ->select('distribution_cycle_id', 'intervention_id')->distinct()->get();
        $have = static::query()->get(['distribution_cycle_id', 'intervention_id'])
            ->map(fn ($ar) => "{$ar->distribution_cycle_id}-{$ar->intervention_id}")->flip();
        $missing = $pairs->reject(fn ($p) => isset($have["{$p->distribution_cycle_id}-{$p->intervention_id}"]))
            ->map(fn ($p) => ['distribution_cycle_id' => $p->distribution_cycle_id, 'intervention_id' => $p->intervention_id, 'created_at' => now(), 'updated_at' => now()]);
        if ($missing->isNotEmpty()) {
            DB::table('acknowledgment_receipts')->insertOrIgnore($missing->values()->all());
        }
    }

    public static function for(int $cycleId, int $interventionId): self
    {
        return static::firstOrCreate(['distribution_cycle_id' => $cycleId, 'intervention_id' => $interventionId]);
    }
}
