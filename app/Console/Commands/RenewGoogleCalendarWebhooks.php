<?php

namespace App\Console\Commands;

use App\Models\GoogleCalendarConnection;
use App\Services\GoogleCalendar\GoogleCalendarClient;
use App\Services\GoogleCalendar\GoogleCalendarSyncService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class RenewGoogleCalendarWebhooks extends Command
{
    protected $signature = 'google-calendar:renew-webhooks';

    protected $description = 'Renew Google Calendar push channels that expire within 24 hours';

    public function handle(GoogleCalendarClient $client, GoogleCalendarSyncService $sync): int
    {
        if (! $client->webhookUrlIsHttps()) {
            $this->info('Google Calendar webhook URL is not HTTPS; skipping renewal.');

            return self::SUCCESS;
        }

        $connections = GoogleCalendarConnection::query()
            ->where('sync_enabled', true)
            ->whereNotNull('refresh_token')
            ->where(function ($query) {
                $query->whereNull('webhook_expires_at')
                    ->orWhere('webhook_expires_at', '<=', now()->addDay());
            })
            ->get();

        foreach ($connections as $connection) {
            try {
                $sync->registerWebhook($connection);
            } catch (\Throwable $e) {
                Log::error('Google Calendar webhook renewal failed', [
                    'connection_id' => $connection->id,
                    'message' => $e->getMessage(),
                ]);
                $this->error('Failed to renew webhook for connection '.$connection->id);
            }
        }

        $this->info('Renewed '.$connections->count().' Google Calendar webhook(s).');

        return self::SUCCESS;
    }
}
