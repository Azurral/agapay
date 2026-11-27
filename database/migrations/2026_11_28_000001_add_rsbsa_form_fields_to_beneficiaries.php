<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Add Beneficiary follows the RSBSA Enrollment Form (revised 01-2024; manuscript Appendix B): the personal information,
 * livelihood and farm parcel fields of the form that AGAPAY did not keep yet. All optional, so the DA masterlist import
 * and the farmers already recorded stay valid.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('beneficiaries', function (Blueprint $table) {
            // Part 1: Personal information
            $table->string('name_extension', 10)->nullable()->after('last_name');
            $table->char('sex', 1)->nullable()->after('name_extension');
            $table->string('place_of_birth')->nullable()->after('birthdate');
            $table->string('mother_maiden_name')->nullable()->after('place_of_birth');
            $table->string('civil_status', 20)->nullable()->after('mother_maiden_name');
            $table->string('spouse_name')->nullable()->after('civil_status');
            $table->string('religion', 20)->nullable()->after('spouse_name');
            $table->string('education', 20)->nullable()->after('religion');
            $table->boolean('is_pwd')->nullable()->after('education');
            $table->boolean('is_4ps')->nullable()->after('is_pwd');
            $table->boolean('is_ip')->nullable()->after('is_4ps');
            $table->string('ip_group')->nullable()->after('is_ip');
            $table->string('organization')->nullable()->after('ip_group');
            // Part 2: Livelihood
            $table->string('livelihood', 20)->nullable()->after('organization');
            // Part 3: Farm parcel
            $table->string('farm_type', 20)->nullable()->after('crop_type');
            $table->boolean('is_organic')->nullable()->after('farm_type');
            $table->boolean('is_arb')->nullable()->after('is_organic');
            $table->boolean('within_ancestral_domain')->nullable()->after('is_arb');
            $table->string('tenure', 20)->nullable()->after('within_ancestral_domain');
            $table->string('ownership_document', 60)->nullable()->after('tenure');
        });
    }

    public function down(): void
    {
        Schema::table('beneficiaries', function (Blueprint $table) {
            $table->dropColumn(['name_extension', 'sex', 'place_of_birth', 'mother_maiden_name', 'civil_status', 'spouse_name', 'religion',
                'education', 'is_pwd', 'is_4ps', 'is_ip', 'ip_group', 'organization', 'livelihood', 'farm_type', 'is_organic', 'is_arb',
                'within_ancestral_domain', 'tenure', 'ownership_document']);
        });
    }
};
