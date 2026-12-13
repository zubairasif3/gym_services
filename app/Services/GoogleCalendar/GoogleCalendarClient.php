<?php

namespace App\Services\GoogleCalendar;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Thin Google OAuth 2.0 + Calendar API v3 client built on Laravel's HTTP client.
 * Avoids google/apiclient so cPanel stays light and Http::fake() tests stay deterministic.
 */
class GoogleCalendarClient
{
    public const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

    public const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    public const CALENDAR_API = 'https://www.googleapis.com/calendar/v3';

    public const SCOPES = 'https://www.googleapis.com/auth/calendar.events https://www.googleapis.com/auth/calendar.readonly';

    public function isConfigured(): bool
    {
        return filled(config('services.google_calendar.client_id'))
            && filled(config('services.google_calendar.client_secret'));
    }

    public function redirectUri(): string
    {
        $configured = config('services.google_calendar.redirect_uri');

        return filled($configured) ? (string) $configured : route('google-calendar.callback');
    }

    public function webhookUrl(): ?string
    {
        $url = config('services.google_calendar.webhook_url');

        return is_string($url) && $url !== '' ? $url : null;
    }

    public function webhookUrlIsHttps(): bool
    {
        $url = $this->webhookUrl();

        return is_string($url) && str_starts_with($url, 'https://');
    }

    public function authorizationUrl(string $state): string
    {
        $query = http_build_query([
            'client_id' => config('services.google_calendar.client_id'),
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'scope' => self::SCOPES,
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $state,
        ]);

        return self::AUTH_URL.'?'.$query;
    }

    /**
     * @return array<string, mixed>
     */
    public function exchangeCode(string $code): array
    {
        return $this->tokenRequest([
            'code' => $code,
            'grant_type' => 'authorization_code',
            'redirect_uri' => $this->redirectUri(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function refreshAccessToken(string $refreshToken): array
    {
        return $this->tokenRequest([
            'refresh_token' => $refreshToken,
            'grant_type' => 'refresh_token',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function getCalendar(string $accessToken, string $calendarId): array
    {
        return $this->request('GET', $this->calendarUrl($calendarId), $accessToken);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listCalendars(string $accessToken): array
    {
        $items = [];
        $pageToken = null;

        do {
            $query = ['maxResults' => 250];
            if ($pageToken) {
                $query['pageToken'] = $pageToken;
            }

            $payload = $this->request(
                'GET',
                self::CALENDAR_API.'/users/me/calendarList',
                $accessToken,
                $query,
            );

            foreach ($payload['items'] ?? [] as $item) {
                $items[] = $item;
            }

            $pageToken = $payload['nextPageToken'] ?? null;
        } while ($pageToken);

        return $items;
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function listEvents(string $accessToken, string $calendarId, array $query): array
    {
        return $this->request('GET', $this->calendarUrl($calendarId).'/events', $accessToken, $query);
    }

    /**
     * @return array<string, mixed>
     */
    public function getEvent(string $accessToken, string $calendarId, string $eventId): array
    {
        return $this->request('GET', $this->eventUrl($calendarId, $eventId), $accessToken);
    }

    /**
     * @param  array<string, mixed>  $event
     * @return array<string, mixed>
     */
    public function createEvent(string $accessToken, string $calendarId, array $event): array
    {
        return $this->request('POST', $this->calendarUrl($calendarId).'/events', $accessToken, [], $event);
    }

    /**
     * @param  array<string, mixed>  $event
     * @return array<string, mixed>
     */
    public function updateEvent(string $accessToken, string $calendarId, string $eventId, array $event): array
    {
        return $this->request('PUT', $this->eventUrl($calendarId, $eventId), $accessToken, [], $event);
    }

    /**
     * Deletes a Google event. 404 and 410 are treated as already gone.
     */
    public function deleteEvent(string $accessToken, string $calendarId, string $eventId): void
    {
        $response = $this->send('DELETE', $this->eventUrl($calendarId, $eventId), $accessToken);

        if (in_array($response->status(), [200, 204, 404, 410], true)) {
            return;
        }

        $this->throwIfFailed($response);
    }

    /**
     * @return array<string, mixed>
     */
    public function watchEvents(string $accessToken, string $calendarId, string $channelId, string $address, string $token): array
    {
        return $this->request('POST', $this->calendarUrl($calendarId).'/events/watch', $accessToken, [], [
            'id' => $channelId,
            'type' => 'web_hook',
            'address' => $address,
            'token' => $token,
        ]);
    }

    public function stopChannel(string $accessToken, string $channelId, string $resourceId): void
    {
        $response = $this->send('POST', self::CALENDAR_API.'/channels/stop', $accessToken, [], [
            'id' => $channelId,
            'resourceId' => $resourceId,
        ]);

        if (in_array($response->status(), [200, 204, 404, 410], true)) {
            return;
        }

        $this->throwIfFailed($response);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    protected function tokenRequest(array $params): array
    {
        $response = Http::asForm()
            ->acceptJson()
            ->timeout(15)
            ->post(self::TOKEN_URL, array_merge($params, [
                'client_id' => config('services.google_calendar.client_id'),
                'client_secret' => config('services.google_calendar.client_secret'),
            ]));

        $this->throwIfFailed($response);

        return $response->json() ?? [];
    }

    /**
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>|null  $body
     * @return array<string, mixed>
     */
    protected function request(string $method, string $url, string $accessToken, array $query = [], ?array $body = null): array
    {
        $response = $this->send($method, $url, $accessToken, $query, $body);
        $this->throwIfFailed($response);

        return $response->json() ?? [];
    }

    /**
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>|null  $body
     */
    protected function send(string $method, string $url, string $accessToken, array $query = [], ?array $body = null): Response
    {
        $pending = Http::withToken($accessToken)
            ->acceptJson()
            ->timeout(15);

        return match ($method) {
            'GET' => $pending->get($url, $query),
            'POST' => $pending->post($url, $body ?? []),
            'PUT' => $pending->put($url, $body ?? []),
            'DELETE' => $pending->delete($url, $body ?? []),
            default => $pending->send($method, $url),
        };
    }

    protected function throwIfFailed(Response $response): void
    {
        if ($response->successful()) {
            return;
        }

        $error = $response->json('error');
        $errorCode = is_string($error) ? $error : null;
        $message = $response->json('error.message')
            ?? $response->json('error_description')
            ?? $errorCode
            ?? 'Google Calendar request failed';

        if (! is_string($message)) {
            $message = 'Google Calendar request failed';
        }

        throw new GoogleCalendarException(mb_substr($message, 0, 2000), $response->status(), $errorCode);
    }

    protected function calendarUrl(string $calendarId): string
    {
        return self::CALENDAR_API.'/calendars/'.rawurlencode($calendarId);
    }

    protected function eventUrl(string $calendarId, string $eventId): string
    {
        return $this->calendarUrl($calendarId).'/events/'.rawurlencode($eventId);
    }
}
