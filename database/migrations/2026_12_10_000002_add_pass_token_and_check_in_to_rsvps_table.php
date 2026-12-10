<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Each RSVP gets a secret pass token (what the QR code carries) and the moment it was
 * used at the door. Answers that already exist get a token here.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('rsvps', function (Blueprint $table) {
            $table->string('pass_token', 32)->nullable()->unique()->after('message');
            $table->timestamp('checked_in_at')->nullable()->after('pass_token');
        });

        DB::table('rsvps')->whereNull('pass_token')->pluck('id')->each(
            fn (string $id) => DB::table('rsvps')->where('id', $id)->update(['pass_token' => Str::random(20)])
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('rsvps', function (Blueprint $table) {
            $table->dropUnique(['pass_token']);
            $table->dropColumn(['pass_token', 'checked_in_at']);
        });
    }
};
