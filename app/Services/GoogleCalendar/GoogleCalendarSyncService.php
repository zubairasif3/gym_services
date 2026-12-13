<?php

namespace App\Services\GoogleCalendar;

use App\Models\Appointment;
use App\Models\ExternalCalendarEvent;
use App\Models\GoogleCalendarConnection;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class GoogleCalendarSyncService
{
    public function __construct(protected GoogleCalendarClient $client) {}

    public function connectFromCode(User $user, string $code): GoogleCalendarConnection
    {
        $tokens = $this->client->exchangeCode($code);
        $accessToken = (string) ($tokens['access_token'] ?? '');

        if ($accessToken === '') {
            throw new GoogleCalendarException('Google did not return an access token');
        }

        $primary = $this->client->getCalendar($accessToken, 'primary');
        $available = $this->mapCalendars($this->client->listCalendars($accessToken));

        $existing = GoogleCalendarConnection::query()
            ->where('professional_id', $user->id)
            ->first();

        $connection = GoogleCalendarConnection::updateOrCreate(
            ['professional_id' => $user->id],
            [
                'google_email' => $primary['id'] ?? ($primary['summary'] ?? null),
                'access_token' => $accessToken,
                'refresh_token' => $tokens['refresh_token'] ?? $existing?->refresh_token,
                'token_expires_at' => now()->addSeconds((int) ($tokens['expires_in'] ?? 3600)),
                'available_calendars' => $available,
                'calendar_id' => $existing?->calendar_id ?? 'primary',
                'calendar_name' => $existing?->calendar_name ?? ($primary['summary'] ?? 'Primary'),
                'last_error' => null,
            ],
        );

        try {
            $this->registerWebhook($connection);
        } catch (\Throwable $e) {
            $this->recordError($connection, $e);
        }

        $this->pullEvents($connection->fresh());

        return $connection->fresh();
    }

    /**
     * Push or remove the Google event for this appointment.
     * Failures are recorded and never thrown, so a FitScout booking still succeeds.
     */
    public function syncAppointment(Appointment $appointment): void
    {
        try {
            $connection = $this->connectionFor($appointment);
            if (! $connection) {
                return;
            }

            if (! in_array($appointment->status, $connection->eligibleStatuses(), true)) {
                $this->deleteRemoteEvent($appointment, $connection);

                return;
            }

            $this->pushEvent($appointment, $connection);
        } catch (\Throwable $e) {
            $this->failQuietly($appointment, $e);
        }
    }

    public function deleteRemoteEvent(Appointment $appointment, ?GoogleCalendarConnection $connection = null): void
    {
        try {
            if (! filled($appointment->google_event_id)) {
                return;
            }

            $connection ??= $this->connectionFor($appointment);
            if ($connection && $connection->refresh_token) {
                $connection = $this->ensureFreshToken($connection);
                $calendarId = $appointment->google_calendar_id ?: $connection->calendar_id;
                $this->client->deleteEvent($connection->access_token, $calendarId, $appointment->google_event_id);
            }

            $this->clearLocalEventIds($appointment);
        } catch (\Throwable $e) {
            $this->failQuietly($appointment, $e);
        }
    }

    public function pullEvents(GoogleCalendarConnection $connection, bool $allowGoneRetry = true): void
    {
        $lock = Cache::lock('google-calendar-sync:'.$connection->id, 60);
        if (! $lock->get()) {
            return;
        }

        try {
            $this->pullEventsLocked($connection, $allowGoneRetry);
        } finally {
            $lock->release();
        }
    }

    protected function pullEventsLocked(GoogleCalendarConnection $connection, bool $allowGoneRetry = true): void
    {
        try {
            $connection = $this->ensureFreshToken($connection->fresh());
            $params = [
                'singleEvents' => 'true',
                'showDeleted' => 'true',
                'maxResults' => 250,
            ];

            if (filled($connection->sync_token)) {
                $params['syncToken'] = $connection->sync_token;
            } else {
                $params['timeMin'] = now()->subDay()->toRfc3339String();
                $params['timeMax'] = now()->addMonths(6)->toRfc3339String();
            }

            $nextSyncToken = $this->paginateEvents($connection, $params);

            $connection->forceFill([
                'sync_token' => $nextSyncToken ?: $connection->sync_token,
                'last_synced_at' => now(),
                'last_error' => null,
            ])->save();
        } catch (GoogleCalendarException $e) {
            if ($e->isGone() && $allowGoneRetry) {
                $connection->forceFill(['sync_token' => null])->save();
                ExternalCalendarEvent::query()->where('connection_id', $connection->id)->delete();
                $this->pullEventsLocked($connection->fresh(), false);

                return;
            }

            $this->recordError($connection, $e);
        } catch (\Throwable $e) {
            $this->recordError($connection, $e);
        }
    }

    /**
     * Re-fetch the professional's Google calendar list so newly created calendars appear.
     *
     * @return array<int, array{id: string, summary: string, primary: bool}>
     */
    public function refreshAvailableCalendars(GoogleCalendarConnection $connection): array
    {
        try {
            $connection = $this->ensureFreshToken($connection->fresh());
            $available = $this->mapCalendars($this->client->listCalendars($connection->access_token));

            $connection->forceFill([
                'available_calendars' => $available,
            ])->save();

            return $available;
        } catch (\Throwable $e) {
            $this->recordError($connection, $e);
            throw $e;
        }
    }

    public function registerWebhook(GoogleCalendarConnection $connection): void
    {
        if (! $this->client->webhookUrlIsHttps()) {
            return;
        }

        $connection = $this->ensureFreshToken($connection->fresh());
        $this->stopWebhook($connection);

        $channelId = (string) Str::uuid();
        $token = Str::random(40);
        $address = (string) $this->client->webhookUrl();

        $response = $this->client->watchEvents(
            $connection->access_token,
            $connection->calendar_id,
            $channelId,
            $address,
            $token,
        );

        $expiresMs = (int) ($response['expiration'] ?? 0);

        $connection->forceFill([
            'webhook_channel_id' => $response['id'] ?? $channelId,
            'webhook_resource_id' => $response['resourceId'] ?? null,
            'webhook_token' => $token,
            'webhook_expires_at' => $expiresMs > 0
                ? Carbon::createFromTimestampMs($expiresMs)
                : now()->addDays(6),
        ])->save();
    }

    public function stopWebhook(GoogleCalendarConnection $connection): void
    {
        if (! $connection->webhook_channel_id || ! $connection->webhook_resource_id || ! $connection->access_token) {
            return;
        }

        try {
            $this->client->stopChannel(
                $connection->access_token,
                $connection->webhook_channel_id,
                $connection->webhook_resource_id,
            );
        } catch (\Throwable $e) {
            Log::warning('Google Calendar webhook stop failed', [
                'connection_id' => $connection->id,
                'message' => $e->getMessage(),
            ]);
        }
    }

    public function changeCalendar(GoogleCalendarConnection $connection, string $calendarId): void
    {
        $match = collect($connection->available_calendars ?? [])->firstWhere('id', $calendarId);

        $connection->forceFill([
            'calendar_id' => $calendarId,
            'calendar_name' => $match['summary'] ?? $calendarId,
            'sync_token' => null,
        ])->save();

        ExternalCalendarEvent::query()->where('connection_id', $connection->id)->delete();

        try {
            $this->registerWebhook($connection->fresh());
        } catch (\Throwable $e) {
            $this->recordError($connection, $e);
        }

        $this->pullEvents($connection->fresh());
    }

    public function disconnect(GoogleCalendarConnection $connection): void
    {
        try {
            if ($connection->webhook_channel_id && $connection->webhook_resource_id) {
                try {
                    $connection = $this->ensureFreshToken($connection);
                } catch (\Throwable $e) {
                    Log::warning('Google Calendar disconnect: token refresh failed', [
                        'connection_id' => $connection->id,
                        'message' => $e->getMessage(),
                    ]);
                }

                $this->stopWebhook($connection);
            }
        } catch (\Throwable $e) {
            Log::warning('Google Calendar disconnect: webhook stop failed', [
                'connection_id' => $connection->id,
                'message' => $e->getMessage(),
            ]);
        }

        Appointment::query()
            ->where('professional_id', $connection->professional_id)
            ->update([
                'google_event_id' => null,
                'google_calendar_id' => null,
            ]);

        $connection->delete();
    }

    public function ensureFreshToken(GoogleCalendarConnection $connection): GoogleCalendarConnection
    {
        $fresh = $connection->fresh() ?? $connection;

        if (
            filled($fresh->access_token)
            && $fresh->token_expires_at
            && $fresh->token_expires_at->gt(now()->addMinute())
        ) {
            return $fresh;
        }

        if (! filled($fresh->refresh_token)) {
            throw new GoogleCalendarException('Google Calendar refresh token is missing');
        }

        $tokens = $this->client->refreshAccessToken($fresh->refresh_token);

        $fresh->forceFill([
            'access_token' => $tokens['access_token'] ?? $fresh->access_token,
            'refresh_token' => $tokens['refresh_token'] ?? $fresh->refresh_token,
            'token_expires_at' => now()->addSeconds((int) ($tokens['expires_in'] ?? 3600)),
        ])->save();

        return $fresh->fresh();
    }

    protected function connectionFor(Appointment $appointment): ?GoogleCalendarConnection
    {
        if (! $appointment->professional_id) {
            return null;
        }

        $connection = GoogleCalendarConnection::query()
            ->where('professional_id', $appointment->professional_id)
            ->first();

        if (! $connection || ! $connection->sync_enabled || ! filled($connection->refresh_token)) {
            return null;
        }

        return $connection;
    }

    protected function pushEvent(Appointment $appointment, GoogleCalendarConnection $connection): void
    {
        $connection = $this->ensureFreshToken($connection);
        $payload = $this->eventPayload($appointment, $connection);
        $targetCalendar = $connection->calendar_id;

        if (
            filled($appointment->google_event_id)
            && filled($appointment->google_calendar_id)
            && $appointment->google_calendar_id !== $targetCalendar
        ) {
            $this->client->deleteEvent(
                $connection->access_token,
                $appointment->google_calendar_id,
                $appointment->google_event_id,
            );
            $appointment->google_event_id = null;
            $appointment->google_calendar_id = null;
        }

        if (filled($appointment->google_event_id)) {
            try {
                $updated = $this->client->updateEvent(
                    $connection->access_token,
                    $targetCalendar,
                    $appointment->google_event_id,
                    $payload,
                );
                $this->rememberEventId($appointment, $updated['id'] ?? $appointment->google_event_id, $targetCalendar);
                $this->clearError($connection);

                return;
            } catch (GoogleCalendarException $e) {
                if (! in_array($e->status, [404, 410], true)) {
                    throw $e;
                }
            }
        }

        $payload['id'] = $this->outboundEventId($appointment);

        try {
            $created = $this->client->createEvent($connection->access_token, $targetCalendar, $payload);
            $this->rememberEventId($appointment, (string) ($created['id'] ?? $payload['id']), $targetCalendar);
            $this->clearError($connection);
        } catch (GoogleCalendarException $e) {
            if ($e->status !== 409) {
                throw $e;
            }

            $existing = $this->client->getEvent($connection->access_token, $targetCalendar, $payload['id']);
            $this->rememberEventId($appointment, (string) ($existing['id'] ?? $payload['id']), $targetCalendar);
            $this->clearError($connection);
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function eventPayload(Appointment $appointment, GoogleCalendarConnection $connection): array
    {
        $tz = config('app.timezone');
        $date = $appointment->appointment_date?->format('Y-m-d');
        $time = $appointment->appointment_time?->format('H:i:s') ?? '00:00:00';
        $start = Carbon::parse($date.' '.$time, $tz);
        $end = $start->copy()->addMinutes((int) ($appointment->duration_minutes ?? 30));

        $serviceTitle = $appointment->service?->title ?? 'Booking';
        $summary = 'FitScout — '.$serviceTitle;

        if ($connection->include_client_name) {
            $name = trim(($appointment->client_name ?? '').' '.($appointment->client_surname ?? ''));
            if ($name !== '') {
                $summary .= ' — '.$name;
            }
        }

        return [
            'summary' => $summary,
            'start' => [
                'dateTime' => $start->toRfc3339String(),
                'timeZone' => $tz,
            ],
            'end' => [
                'dateTime' => $end->toRfc3339String(),
                'timeZone' => $tz,
            ],
            'extendedProperties' => [
                'private' => [
                    'fitscout_appointment_id' => (string) $appointment->id,
                    'fitscout_source' => 'fitscout',
                ],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $params
     */
    protected function paginateEvents(GoogleCalendarConnection $connection, array $params): ?string
    {
        $pageToken = null;
        $nextSyncToken = null;

        do {
            $query = $params;
            if ($pageToken) {
                unset($query['syncToken'], $query['timeMin'], $query['timeMax']);
                $query['pageToken'] = $pageToken;
            }

            $payload = $this->client->listEvents($connection->access_token, $connection->calendar_id, $query);
            $this->importEvents($connection, $payload['items'] ?? []);
            $pageToken = $payload['nextPageToken'] ?? null;

            if (! empty($payload['nextSyncToken'])) {
                $nextSyncToken = $payload['nextSyncToken'];
            }
        } while ($pageToken);

        return $nextSyncToken;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    protected function importEvents(GoogleCalendarConnection $connection, array $items): void
    {
        $mirrored = Appointment::query()
            ->where('professional_id', $connection->professional_id)
            ->whereNotNull('google_event_id')
            ->pluck('google_event_id')
            ->flip();

        foreach ($items as $item) {
            $googleId = $item['id'] ?? null;
            if (! is_string($googleId) || $googleId === '') {
                continue;
            }

            $private = $item['extendedProperties']['private'] ?? [];
            if (! empty($private['fitscout_appointment_id']) || $mirrored->has($googleId)) {
                continue;
            }

            if (($item['status'] ?? 'confirmed') === 'cancelled') {
                ExternalCalendarEvent::query()
                    ->where('connection_id', $connection->id)
                    ->where('google_event_id', $googleId)
                    ->delete();

                continue;
            }

            [$start, $end, $allDay] = $this->parseEventTimes($item);
            if (! $start || ! $end || $end->lte($start)) {
                continue;
            }

            ExternalCalendarEvent::updateOrCreate(
                [
                    'connection_id' => $connection->id,
                    'google_event_id' => $googleId,
                ],
                [
                    'professional_id' => $connection->professional_id,
                    'calendar_id' => $connection->calendar_id,
                    'title' => $item['summary'] ?? null,
                    'start_at' => $start,
                    'end_at' => $end,
                    'is_all_day' => $allDay,
                    'transparency' => $item['transparency'] ?? 'opaque',
                    'status' => $item['status'] ?? 'confirmed',
                ],
            );
        }
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array{0: ?Carbon, 1: ?Carbon, 2: bool}
     */
    protected function parseEventTimes(array $item): array
    {
        $tz = config('app.timezone');
        $start = $item['start'] ?? [];
        $end = $item['end'] ?? [];

        if (! empty($start['date']) && empty($start['dateTime'])) {
            return [
                Carbon::parse($start['date'], $tz)->startOfDay(),
                Carbon::parse($end['date'] ?? $start['date'], $tz)->startOfDay(),
                true,
            ];
        }

        if (empty($start['dateTime']) || empty($end['dateTime'])) {
            return [null, null, false];
        }

        return [
            Carbon::parse($start['dateTime'])->timezone($tz),
            Carbon::parse($end['dateTime'])->timezone($tz),
            false,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $calendars
     * @return array<int, array{id: string, summary: string, primary: bool}>
     */
    protected function mapCalendars(array $calendars): array
    {
        return collect($calendars)
            ->map(fn (array $calendar) => [
                'id' => $calendar['id'] ?? '',
                'summary' => $calendar['summary'] ?? ($calendar['id'] ?? ''),
                'primary' => (bool) ($calendar['primary'] ?? false),
            ])
            ->filter(fn (array $calendar) => $calendar['id'] !== '')
            ->values()
            ->all();
    }

    protected function outboundEventId(Appointment $appointment): string
    {
        return 'fsapt'.str_pad((string) $appointment->id, 8, '0', STR_PAD_LEFT);
    }

    protected function rememberEventId(Appointment $appointment, string $eventId, string $calendarId): void
    {
        if ($eventId === '' || ! $appointment->exists) {
            return;
        }

        $appointment->forceFill([
            'google_event_id' => $eventId,
            'google_calendar_id' => $calendarId,
        ])->saveQuietly();
    }

    protected function clearLocalEventIds(Appointment $appointment): void
    {
        if (! $appointment->exists) {
            return;
        }

        $appointment->forceFill([
            'google_event_id' => null,
            'google_calendar_id' => null,
        ])->saveQuietly();
    }

    protected function clearError(GoogleCalendarConnection $connection): void
    {
        if ($connection->last_error) {
            $connection->forceFill(['last_error' => null])->save();
        }
    }

    protected function failQuietly(Appointment $appointment, \Throwable $e): void
    {
        Log::error('Google Calendar outbound sync failed', [
            'appointment_id' => $appointment->id,
            'professional_id' => $appointment->professional_id,
            'message' => $e->getMessage(),
        ]);

        if ($appointment->professional_id) {
            $connection = GoogleCalendarConnection::query()
                ->where('professional_id', $appointment->professional_id)
                ->first();

            if ($connection) {
                $this->recordError($connection, $e);
            }
        }
    }

    protected function recordError(GoogleCalendarConnection $connection, \Throwable $e): void
    {
        Log::error('Google Calendar sync failed', [
            'connection_id' => $connection->id,
            'message' => $e->getMessage(),
        ]);

        $message = $e->getMessage();
        if ($e instanceof GoogleCalendarException && $e->isAuthError()) {
            $message = __('admin.google_calendar.reconnect_required');
        }

        try {
            $connection->forceFill([
                'last_error' => mb_substr($message, 0, 2000),
            ])->save();
        } catch (\Throwable $saveError) {
            Log::error('Google Calendar last_error could not be saved', [
                'connection_id' => $connection->id,
                'message' => $saveError->getMessage(),
            ]);
        }
    }
}
