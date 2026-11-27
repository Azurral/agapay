<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * RSBSA number requests (Canva "Users": OMAG requests RSBSA No. from DA): OMAG asks for a farmer without an RSBSA
 * number, APCO screens the request, DA assigns the number (written on the farmer's profile) or denies it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rsbsa_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('beneficiary_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('with_apco')->index();
            $table->string('assigned_number', 50)->nullable();
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Existing databases: who may see the requests (OMAG, APCO, DA); fresh ones get it from the seeder.
        if (DB::table('roles')->exists()) {
            DB::table('permissions')->insertOrIgnore(['slug' => 'rsbsa_requests.view', 'label' => 'View RSBSA number requests', 'group' => 'Process', 'created_at' => now(), 'updated_at' => now()]);
            $permission = DB::table('permissions')->where('slug', 'rsbsa_requests.view')->value('id');
            foreach (DB::table('roles')->whereIn('slug', ['administrator', 'agricultural_technologist', 'data_encoder', 'agritech_encoder', 'da_officer', 'apco'])->pluck('id') as $role) {
                DB::table('permission_role')->insertOrIgnore(['permission_id' => $permission, 'role_id' => $role]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('rsbsa_requests');
        DB::table('permissions')->where('slug', 'rsbsa_requests.view')->delete();
    }
};
