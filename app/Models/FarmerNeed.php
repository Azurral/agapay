<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One farmer need from OMAG's survey (or a walk-in or barangay meeting), counted for the yearly planning workshop. */
#[Fillable(['year', 'barangay_id', 'beneficiary_id', 'need', 'intervention_id', 'quantity', 'crop', 'source', 'surveyed_on', 'notes', 'recorded_by'])]
class FarmerNeed extends Model
{
    use Auditable;

    public const SOURCES = ['survey' => 'Survey', 'walk_in' => 'Walk-in request', 'barangay_meeting' => 'Barangay meeting'];

    protected string $auditSubject = 'Farmer Need';

    protected function casts(): array
    {
        return ['surveyed_on' => 'date', 'quantity' => 'decimal:2'];
    }

    public function barangay(): BelongsTo
    {
        return $this->belongsTo(Barangay::class);
    }

    public function beneficiary(): BelongsTo
    {
        return $this->belongsTo(Beneficiary::class)->withTrashed();
    }

    public function intervention(): BelongsTo
    {
        return $this->belongsTo(Intervention::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /** What the farmers need: the typed need, or the program an entry from before Dec 3 named ("DA - …" with $source). */
    public function label(bool $source = true): string
    {
        return ($source ? $this->intervention?->sourcedName() : $this->intervention?->name) ?? (string) $this->need;
    }

    public function auditRecordLabel(): string
    {
        return "{$this->need} · {$this->barangay?->name} ({$this->year})";
    }
}
