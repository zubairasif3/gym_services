<?php

namespace App\Console\Commands;

use App\Models\GoogleCalendarConnection;
use App\Services\GoogleCalendar\GoogleCalendarSyncService;
use Illuminate\Console\Command;

class SyncGoogleCalendars extends Command
{
    protected $signature = 'google-calendar:sync';

    protected $description = 'Pull Google Calendar changes for every professional with two-way sync enabled';

    public function handle(GoogleCalendarSyncService $sync): int
    {
        $connections = GoogleCalendarConnection::query()
            ->where('sync_enabled', true)
            ->whereNotNull('refresh_token')
            ->get();

        foreach ($connections as $connection) {
            $sync->pullEvents($connection);
        }

        $this->info('Synced '.$connections->count().' Google Calendar connection(s).');

        return self::SUCCESS;
    }
}
