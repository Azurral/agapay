<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['slug', 'name', 'short_name', 'greeting'])]
class Role extends Model
{
    public const ADMIN = 'administrator';

    public const AGRITECH = 'agricultural_technologist';

    public const ENCODER = 'data_encoder';

    /** One person doing both jobs (e.g. a small office): both permission sets and both menus. */
    public const AGRITECH_ENCODER = 'agritech_encoder';

    /** The offices outside OMAG that take part in the process (panel, Dec 4: each office has its own account). */
    public const DA = 'da_officer';

    /** The DA's Agricultural Program Coordinating Officer for the province: screens requests and signs the AR. */
    public const APCO = 'apco';

    public const LGU = 'lgu_officer';

    /** A barangay secretary: sees and acts for their own barangay only (users.barangay_id). */
    public const BARANGAY = 'barangay_secretary';

    public const OFFICE_OMAG = 'omag';

    public const OFFICE_DA = 'da';

    public const OFFICE_APCO = 'apco';

    public const OFFICE_LGU = 'lgu';

    public const OFFICE_BARANGAY = 'barangay';

    /** office => name shown on accounts, steps and signatures */
    public const OFFICES = [
        self::OFFICE_OMAG => 'Office of the Municipal Agriculturist (OMAG)',
        self::OFFICE_DA => 'Department of Agriculture (DA)',
        self::OFFICE_APCO => 'Provincial Agricultural Program Coordinating Office (APCO)',
        self::OFFICE_LGU => 'Municipal Government of Bontoc (LGU)',
        self::OFFICE_BARANGAY => 'Barangay',
    ];

    /** role slug => office; OMAG's own roles are the ones not listed. */
    private const ROLE_OFFICES = [
        self::DA => self::OFFICE_DA,
        self::APCO => self::OFFICE_APCO,
        self::LGU => self::OFFICE_LGU,
        self::BARANGAY => self::OFFICE_BARANGAY,
    ];

    public function office(): string
    {
        return self::ROLE_OFFICES[$this->slug] ?? self::OFFICE_OMAG;
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
