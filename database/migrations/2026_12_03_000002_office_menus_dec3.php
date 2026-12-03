<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Each office's menu (group, Dec 3): Available Stocks for DA, LGU and OMAG; the needs survey for DA; no DA Intervention
 * for LGU and APCO; only DA keeps the intervention records; RSBSA No. Requests set aside for every role.
 */
return new class extends Migration
{
    private const GRANT = [
        'stocks.view' => ['administrator', 'agricultural_technologist', 'data_encoder', 'agritech_encoder', 'da_officer', 'lgu_officer'],
        'needs.view' => ['da_officer'],
    ];

    private const REVOKE = [
        'interventions.view' => ['lgu_officer', 'apco'],
        'intervention_records.manage' => ['administrator', 'data_encoder', 'agritech_encoder'],
        'intervention_records.create' => ['administrator', 'data_encoder', 'agritech_encoder'],
        'rsbsa_requests.view' => ['administrator', 'agricultural_technologist', 'data_encoder', 'agritech_encoder', 'da_officer'],
    ];

    public function up(): void
    {
        if (! DB::table('roles')->exists()) {
            return;   // a fresh database: the seeder gives each role its permissions
        }
        DB::table('permissions')->insertOrIgnore([
            'slug' => 'stocks.view', 'label' => 'View the available stocks of the programs', 'group' => 'Inventory',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->apply(self::GRANT, self::REVOKE);
    }

    public function down(): void
    {
        $this->apply(self::REVOKE, self::GRANT);
        DB::table('permissions')->where('slug', 'stocks.view')->delete();
    }

    /** @param array<string, list<string>> $grant @param array<string, list<string>> $revoke */
    private function apply(array $grant, array $revoke): void
    {
        $roles = DB::table('roles')->pluck('id', 'slug');
        $permissions = DB::table('permissions')->pluck('id', 'slug');
        foreach ($grant as $slug => $roleSlugs) {
            foreach ($roleSlugs as $role) {
                if (isset($permissions[$slug], $roles[$role])) {
                    DB::table('permission_role')->insertOrIgnore(['permission_id' => $permissions[$slug], 'role_id' => $roles[$role]]);
                }
            }
        }
        foreach ($revoke as $slug => $roleSlugs) {
            if (isset($permissions[$slug])) {
                DB::table('permission_role')->where('permission_id', $permissions[$slug])
                    ->whereIn('role_id', $roles->only($roleSlugs)->values())->delete();
            }
        }
    }
};
