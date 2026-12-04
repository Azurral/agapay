<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Group, Dec 4: DA records its stock in the inventory; the barangays and all of OMAG update it too. */
return new class extends Migration
{
    private const SLUGS = ['inventory.view', 'inventory.manage'];

    private const ROLES = ['da_officer', 'barangay_secretary', 'agricultural_technologist', 'data_encoder', 'agritech_encoder', 'administrator'];

    /** Roles that had no inventory before this change: the ones to take it back from. */
    private const NEW_ROLES = ['da_officer', 'barangay_secretary', 'agricultural_technologist'];

    public function up(): void
    {
        $roles = DB::table('roles')->whereIn('slug', self::ROLES)->pluck('id');
        $permissions = DB::table('permissions')->whereIn('slug', self::SLUGS)->pluck('id');
        foreach ($roles as $role) {
            foreach ($permissions as $permission) {
                DB::table('permission_role')->insertOrIgnore(['permission_id' => $permission, 'role_id' => $role]);
            }
        }
    }

    public function down(): void
    {
        DB::table('permission_role')
            ->whereIn('permission_id', DB::table('permissions')->whereIn('slug', self::SLUGS)->pluck('id'))
            ->whereIn('role_id', DB::table('roles')->whereIn('slug', self::NEW_ROLES)->pluck('id'))
            ->delete();
    }
};
