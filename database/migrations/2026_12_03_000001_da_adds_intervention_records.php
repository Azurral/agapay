<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * DA keeps the intervention records (group, Dec 3): DA gets the Intervention Records tab and is the only office that adds
 * records; OMAG keeps the list (edit, claim) but no longer adds them.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! DB::table('roles')->exists()) {
            return;   // a fresh database: the seeder gives each role its permissions
        }
        DB::table('permissions')->insertOrIgnore([
            'slug' => 'intervention_records.create', 'label' => 'Add intervention records (DA)', 'group' => 'Interventions',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $da = DB::table('roles')->where('slug', 'da_officer')->value('id');
        if ($da === null) {
            return;
        }
        foreach (DB::table('permissions')->whereIn('slug', ['intervention_records.manage', 'intervention_records.create'])->pluck('id') as $permission) {
            DB::table('permission_role')->insertOrIgnore(['permission_id' => $permission, 'role_id' => $da]);
        }
    }

    public function down(): void
    {
        DB::table('permissions')->where('slug', 'intervention_records.create')->delete();
        $da = DB::table('roles')->where('slug', 'da_officer')->value('id');
        $manage = DB::table('permissions')->where('slug', 'intervention_records.manage')->value('id');
        if ($da && $manage) {
            DB::table('permission_role')->where(['permission_id' => $manage, 'role_id' => $da])->delete();
        }
    }
};
