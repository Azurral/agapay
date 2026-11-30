<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One process with no files between offices (panel: "too many imports and exports"; group, Nov 30):
 *
 * - Only OMAG uploads and exports. DA no longer imports, exports or sees the LGU list and the needs survey; LGU no
 *   longer downloads reports; APCO only signs the AR and sees the DA list.
 * - A request goes to LGU first and, when LGU does not have it, straight to DA (APCO no longer screens requests).
 * - The proof of land ownership is attached, not only named.
 */
return new class extends Migration
{
    /** slug => [label, group, roles that get it] */
    private const NEW_PERMISSIONS = [
        'interventions.view_lgu' => ['View the LGU intervention list', 'Interventions',
            ['administrator', 'agricultural_technologist', 'agritech_encoder', 'lgu_officer', 'barangay_secretary']],
        'requests.view' => ['View assistance requests', 'Interventions',
            ['administrator', 'agricultural_technologist', 'agritech_encoder', 'da_officer', 'lgu_officer', 'barangay_secretary']],
        'claiming.view' => ['View the claiming calendar', 'Interventions',
            ['administrator', 'agricultural_technologist', 'data_encoder', 'agritech_encoder', 'da_officer', 'lgu_officer', 'barangay_secretary']],
    ];

    /** role => permissions it loses */
    private const REVOKE = [
        'da_officer' => ['import.run', 'export.run', 'reports.generate', 'needs.view'],
        'apco' => ['damage.view', 'rsbsa_requests.view'],
        'lgu_officer' => ['reports.generate'],
    ];

    public function up(): void
    {
        Schema::table('beneficiaries', function (Blueprint $table) {
            $table->string('ownership_proof')->nullable()->after('ownership_document');
        });

        // Requests waiting for APCO go to DA; ones APCO returned are back at OMAG.
        DB::table('assistance_requests')->where('status', 'with_apco')->update(['status' => 'with_da']);
        DB::table('assistance_requests')->where('status', 'returned')->update(['status' => 'pending']);
        DB::table('rsbsa_requests')->whereIn('status', ['with_apco', 'returned'])->update(['status' => 'with_da']);

        if (! DB::table('roles')->exists()) {
            return;   // a fresh database: the seeder gives every role its defaults
        }
        $screen = DB::table('permissions')->where('slug', 'requests.screen')->value('id');
        DB::table('permission_role')->where('permission_id', $screen)->delete();
        DB::table('permissions')->where('id', $screen)->delete();
        DB::table('permissions')->where('slug', 'interventions.view')->update(['label' => 'View the DA intervention list']);
        DB::table('permissions')->where('slug', 'requests.forward')->update(['label' => 'Check requests and send them on to LGU or DA (OMAG)']);

        $roles = DB::table('roles')->pluck('id', 'slug');
        foreach (self::NEW_PERMISSIONS as $slug => [$label, $group, $holders]) {
            DB::table('permissions')->insertOrIgnore(['slug' => $slug, 'label' => $label, 'group' => $group, 'created_at' => now(), 'updated_at' => now()]);
            $permission = DB::table('permissions')->where('slug', $slug)->value('id');
            foreach ($holders as $role) {
                if (isset($roles[$role])) {
                    DB::table('permission_role')->insertOrIgnore(['permission_id' => $permission, 'role_id' => $roles[$role]]);
                }
            }
        }
        foreach (self::REVOKE as $role => $slugs) {
            if (isset($roles[$role])) {
                DB::table('permission_role')->where('role_id', $roles[$role])
                    ->whereIn('permission_id', DB::table('permissions')->whereIn('slug', $slugs)->select('id'))->delete();
            }
        }
    }

    public function down(): void
    {
        Schema::table('beneficiaries', fn (Blueprint $table) => $table->dropColumn('ownership_proof'));
        DB::table('permissions')->whereIn('slug', array_keys(self::NEW_PERMISSIONS))->delete();
    }
};
