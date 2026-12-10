<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Answers now wait for the parents' approval, and the party gets a real closing date for answers.
 * Answers that already exist were seen by the parents and stay approved.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('rsvps', function (Blueprint $table) {
            $table->string('review', 20)->default('pending')->index()->after('status');
        });
        DB::table('rsvps')->update(['review' => 'approved']);

        Schema::table('party_configs', function (Blueprint $table) {
            $table->date('rsvp_closes_on')->nullable()->after('deadline_rsvp');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('rsvps', function (Blueprint $table) {
            $table->dropIndex(['review']);
            $table->dropColumn('review');
        });

        Schema::table('party_configs', function (Blueprint $table) {
            $table->dropColumn('rsvp_closes_on');
        });
    }
};
