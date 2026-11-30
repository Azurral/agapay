<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

#[Fillable(['source', 'name', 'kind', 'unit', 'inventory_item_id', 'one_per_household', 'allow_repeat', 'is_active'])]
class Intervention extends Model
{
    use Auditable;

    protected string $auditSubject = 'Program';

    public const SOURCE_DA = 'da';

    public const SOURCE_LGU = 'lgu';

    public const SOURCES = [self::SOURCE_DA, self::SOURCE_LGU];

    /** Goods (seeds, fertilizer, pipes, ...) or cash aid; a cash record's quantity is the amount in pesos. */
    public const KIND_GOODS = 'goods';

    public const KIND_CASH = 'cash';

    public const KINDS = [self::KIND_GOODS => 'Goods', self::KIND_CASH => 'Cash'];

    public function isCash(): bool
    {
        return $this->kind === self::KIND_CASH;
    }

    /** Excel import note when a DA program is skipped for a farmer without an RSBSA number. */
    public const RSBSA_REQUIRED_MESSAGE = "no RSBSA No. (DA programs need one; LGU programs don't)";

    /** DA programs go to RSBSA-registered farmers only; LGU programs also serve farmers without a number. */
    public function requiresRsbsa(): bool
    {
        return $this->source === self::SOURCE_DA;
    }

    public static function rsbsaRequiredFor(Beneficiary $beneficiary): string
    {
        return "{$beneficiary->fullName()} has no RSBSA No. DA programs need one; LGU programs don't.";
    }

    protected function casts(): array
    {
        return ['one_per_household' => 'boolean', 'allow_repeat' => 'boolean', 'is_active' => 'boolean'];
    }

    public function records(): HasMany
    {
        return $this->hasMany(InterventionRecord::class);
    }

    /** The stocked good this program hands out (null for cash aid). */
    public function inventoryItem(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * What a farmer can ask for (group, Nov 30: no DA / LGU choice on the request): each active program once, by name.
     * When both offices have it, the request names LGU's, since LGU is asked first and DA only when LGU has none.
     *
     * @return Collection<int, self>
     */
    public static function requestable(): Collection
    {
        return static::active()->get(['id', 'source', 'name'])
            ->sortBy(fn (self $program) => $program->source === self::SOURCE_LGU ? 0 : 1)
            ->unique(fn (self $program) => mb_strtolower($program->name))
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    /** "DA - Complete Fertilizer". */
    public function auditRecordLabel(): string
    {
        return $this->sourcedName();
    }

    public function sourcedName(): string
    {
        return "{$this->sourceLabel()} - {$this->name}";
    }

    /** "DA" or "LGU". */
    public function sourceLabel(): string
    {
        return strtoupper($this->source);
    }
}
