<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The farmer needs survey (Canva "OMAG > DA workflow": OMAG conducts a survey of farmers' needs before the yearly
 * planning workshop; Canva "Users": OMAG has a tab for survey results and farmer needs).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('farmer_needs', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year')->index();
            $table->foreignId('barangay_id')->constrained();
            $table->foreignId('beneficiary_id')->nullable()->constrained()->nullOnDelete();
            $table->string('need');
            $table->foreignId('intervention_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('quantity', 10, 2)->nullable();
            $table->string('crop', 100)->nullable();
            $table->string('source', 20)->default('survey');
            $table->date('surveyed_on');
            $table->string('notes', 500)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        if (DB::table('roles')->exists()) {
            foreach (['needs.view' => ['View the farmer needs survey', ['administrator', 'agricultural_technologist', 'data_encoder', 'agritech_encoder', 'da_officer', 'lgu_officer']],
                'needs.manage' => ['Record the farmer needs survey', ['administrator', 'agricultural_technologist', 'data_encoder', 'agritech_encoder']]] as $slug => [$label, $roles]) {
                DB::table('permissions')->insertOrIgnore(['slug' => $slug, 'label' => $label, 'group' => 'Process', 'created_at' => now(), 'updated_at' => now()]);
                $permission = DB::table('permissions')->where('slug', $slug)->value('id');
                foreach (DB::table('roles')->whereIn('slug', $roles)->pluck('id') as $role) {
                    DB::table('permission_role')->insertOrIgnore(['permission_id' => $permission, 'role_id' => $role]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('farmer_needs');
        DB::table('permissions')->whereIn('slug', ['needs.view', 'needs.manage'])->delete();
    }
};
