<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The signature each office draws or attaches when it signs or receives an acknowledgment receipt (printed on the AR),
 * and the scanned RSBSA Enrollment Form a walk-in farmer filled and signed (proof beside the typed profile).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('acknowledgment_receipts', function (Blueprint $table) {
            $table->string('omag_signature')->nullable()->after('omag_signed_at');
            $table->string('apco_signature')->nullable()->after('apco_signed_at');
            $table->string('receiver_signature')->nullable()->after('received_at');
        });
        Schema::table('beneficiaries', function (Blueprint $table) {
            $table->string('rsbsa_form_scan')->nullable()->after('rsbsa_id_photo');
        });
    }

    public function down(): void
    {
        Schema::table('acknowledgment_receipts', function (Blueprint $table) {
            $table->dropColumn(['omag_signature', 'apco_signature', 'receiver_signature']);
        });
        Schema::table('beneficiaries', function (Blueprint $table) {
            $table->dropColumn('rsbsa_form_scan');
        });
    }
};
