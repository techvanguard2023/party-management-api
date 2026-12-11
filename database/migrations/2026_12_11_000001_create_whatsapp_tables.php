<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The parents' WhatsApp numbers (sessions on the WAHA server) and every message sent from them,
 * with its delivery status for the panel's "Envios" screen.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('whatsapp_connections', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('session', 60)->unique();
            $table->string('status', 30)->default('STOPPED');
            $table->string('phone', 40)->nullable();
            $table->string('push_name', 120)->nullable();
            $table->timestamps();
        });

        Schema::create('whatsapp_messages', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('whatsapp_connection_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUlid('rsvp_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 20)->index();
            $table->string('recipient_name', 150);
            $table->string('phone', 30);
            $table->string('chat_id', 60)->nullable();
            $table->text('body');
            $table->string('attachment_path')->nullable();
            $table->string('status', 20)->default('queued')->index();
            $table->string('error', 500)->nullable();
            $table->string('waha_message_id', 120)->nullable()->index();
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('whatsapp_messages');
        Schema::dropIfExists('whatsapp_connections');
    }
};
