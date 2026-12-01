<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * DA uploads its own masterlist (group, Dec 2), which decides the requests waiting at DA; OMAG's encoders no longer
 * upload it. The Administrator keeps every permission.
 */
return new class extends Migration
{
    private const GRANT = ['da_officer'];

    private const REVOKE = ['data_encoder', 'agritech_encoder'];

    public function up(): void
    {
        $permission = DB::table('permissions')->where('slug', 'import.run')->value('id');
        if ($permission === null) {
            return;   // a fresh database: the seeder gives each role its permissions
        }
        $roles = DB::table('roles')->pluck('id', 'slug');
        foreach (self::GRANT as $role) {
            if (isset($roles[$role])) {
                DB::table('permission_role')->insertOrIgnore(['permission_id' => $permission, 'role_id' => $roles[$role]]);
            }
        }
        DB::table('permission_role')->where('permission_id', $permission)
            ->whereIn('role_id', $roles->only(self::REVOKE)->values())->delete();
    }

    public function down(): void
    {
        $permission = DB::table('permissions')->where('slug', 'import.run')->value('id');
        if ($permission === null) {
            return;
        }
        $roles = DB::table('roles')->pluck('id', 'slug');
        DB::table('permission_role')->where('permission_id', $permission)->whereIn('role_id', $roles->only(self::GRANT)->values())->delete();
        foreach (self::REVOKE as $role) {
            if (isset($roles[$role])) {
                DB::table('permission_role')->insertOrIgnore(['permission_id' => $permission, 'role_id' => $roles[$role]]);
            }
        }
    }
};
