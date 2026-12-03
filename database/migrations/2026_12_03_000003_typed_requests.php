<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Requests as the farmers say them (group, Dec 3): the intervention is typed, not chosen, and OMAG names the program
 * when it sends the request to LGU or DA; an organization files for many farmers at once (one request per farmer,
 * filed together).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assistance_requests', function (Blueprint $table) {
            $table->string('requested_item', 150)->nullable()->after('intervention_id');
            $table->string('organization', 150)->nullable()->after('requested_item');
            $table->string('batch', 36)->nullable()->index()->after('organization');
            $table->foreignId('intervention_id')->nullable()->change();
        });

        // What earlier requests asked for is the name of their program.
        foreach (DB::table('interventions')->pluck('name', 'id') as $id => $name) {
            DB::table('assistance_requests')->where('intervention_id', $id)->whereNull('requested_item')->update(['requested_item' => $name]);
        }
    }

    public function down(): void
    {
        Schema::table('assistance_requests', function (Blueprint $table) {
            $table->dropIndex(['batch']);
            $table->dropColumn(['requested_item', 'organization', 'batch']);
        });
    }
};
