<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The acknowledgment receipt (AR) of one program in one cycle and its way between offices (panel, Dec 4; Canva demo
 * process): the farmers sign the printed AR (scanned, as before), then OMAG signs, then APCO signs (DA programs), and DA
 * or LGU receives it. Each office's signature is its account, name and time.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('acknowledgment_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('distribution_cycle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('intervention_id')->constrained()->cascadeOnDelete();
            $table->foreignId('omag_signed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('omag_signed_at')->nullable();
            $table->foreignId('apco_signed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('apco_signed_at')->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('received_at')->nullable();
            $table->timestamps();
            $table->unique(['distribution_cycle_id', 'intervention_id'], 'ar_cycle_program_unique');   // MySQL: names up to 64 characters
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('acknowledgment_receipts');
    }
};
