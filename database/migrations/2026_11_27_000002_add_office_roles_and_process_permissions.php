<?php

use App\Support\PermissionCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Each office has its own account (panel, Dec 4): the DA, APCO, LGU and barangay roles, and the permissions of the
 * process between offices. Existing databases get them without re-seeding (which would reset role edits): new
 * permissions go to the roles that have them by default, new roles get their defaults.
 */
return new class extends Migration
{
    private const NEW_PERMISSIONS = ['requests.forward', 'requests.confirm_lgu', 'requests.screen', 'ar.view', 'ar.sign', 'ar.receive', 'messages.post'];

    /** slug => [name, short name, greeting] */
    private const NEW_ROLES = [
        'da_officer' => ['DA Officer', 'DA Officer', 'DA'],
        'apco' => ['APCO (Agricultural Program Coordinating Officer)', 'APCO', 'APCO'],
        'lgu_officer' => ['LGU Officer', 'LGU Officer', 'LGU'],
        'barangay_secretary' => ['Barangay Secretary', 'Barangay Secretary', 'Barangay'],
    ];

    public function up(): void
    {
        if (! DB::table('roles')->exists()) {
            return;   // a fresh database: the seeder creates everything
        }

        foreach (self::NEW_PERMISSIONS as $slug) {
            [$label, $group] = PermissionCatalog::PERMISSIONS[$slug] ?? [$slug, 'Process'];   // requests.screen was removed later
            DB::table('permissions')->insertOrIgnore(['slug' => $slug, 'label' => $label, 'group' => $group, 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach (self::NEW_ROLES as $slug => [$name, $short, $greeting]) {
            DB::table('roles')->insertOrIgnore(['slug' => $slug, 'name' => $name, 'short_name' => $short, 'greeting' => $greeting, 'created_at' => now(), 'updated_at' => now()]);
        }

        $permissionIds = DB::table('permissions')->pluck('id', 'slug');
        foreach (PermissionCatalog::defaults() as $roleSlug => $slugs) {
            $roleId = DB::table('roles')->where('slug', $roleSlug)->value('id');
            $isNew = isset(self::NEW_ROLES[$roleSlug]);
            foreach ($slugs as $slug) {
                if ($roleId && ($isNew || in_array($slug, self::NEW_PERMISSIONS, true)) && isset($permissionIds[$slug])) {
                    DB::table('permission_role')->insertOrIgnore(['permission_id' => $permissionIds[$slug], 'role_id' => $roleId]);
                }
            }
        }
    }

    public function down(): void
    {
        DB::table('roles')->whereIn('slug', array_keys(self::NEW_ROLES))->delete();
        DB::table('permissions')->whereIn('slug', self::NEW_PERMISSIONS)->delete();
    }
};
