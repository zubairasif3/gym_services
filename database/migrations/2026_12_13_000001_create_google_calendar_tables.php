<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('google_calendar_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('professional_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('google_email')->nullable();
            $table->text('access_token');
            $table->text('refresh_token')->nullable();
            $table->timestamp('token_expires_at')->nullable();
            $table->string('calendar_id')->default('primary');
            $table->string('calendar_name')->nullable();
            $table->json('available_calendars')->nullable();
            $table->boolean('sync_enabled')->default(true);
            $table->string('sync_mode')->default('confirmed_only');
            $table->boolean('block_all_day_events')->default(false);
            $table->boolean('include_client_name')->default(true);
            $table->text('sync_token')->nullable();
            $table->string('webhook_channel_id')->nullable()->index();
            $table->string('webhook_resource_id')->nullable();
            $table->string('webhook_token')->nullable();
            $table->timestamp('webhook_expires_at')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
        });

        Schema::create('external_calendar_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('professional_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('connection_id')->constrained('google_calendar_connections')->cascadeOnDelete();
            $table->string('google_event_id');
            $table->string('calendar_id');
            $table->string('title')->nullable();
            $table->dateTime('start_at');
            $table->dateTime('end_at');
            $table->boolean('is_all_day')->default(false);
            $table->string('transparency')->default('opaque');
            $table->string('status')->default('confirmed');
            $table->timestamps();

            $table->unique(['connection_id', 'google_event_id']);
            $table->index(['professional_id', 'start_at', 'end_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('external_calendar_events');
        Schema::dropIfExists('google_calendar_connections');
    }
};
