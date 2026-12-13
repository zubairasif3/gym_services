<?php

namespace Tests\Unit;

use App\Models\ExternalCalendarEvent;
use App\Services\GoogleCalendar\GoogleCalendarClient;
use Carbon\Carbon;
use Tests\TestCase;

class GoogleCalendarClientTest extends TestCase
{
    public function test_authorization_url_requests_offline_calendar_scopes(): void
    {
        config([
            'services.google_calendar.client_id' => 'client-id',
            'services.google_calendar.client_secret' => 'client-secret',
            'services.google_calendar.redirect_uri' => 'https://fitscout.test/google-calendar/callback',
        ]);

        $url = app(GoogleCalendarClient::class)->authorizationUrl('state-token');
        $parts = parse_url($url);
        parse_str($parts['query'] ?? '', $query);

        $this->assertSame('https', $parts['scheme']);
        $this->assertSame('accounts.google.com', $parts['host']);
        $this->assertSame('/o/oauth2/v2/auth', $parts['path']);
        $this->assertSame('client-id', $query['client_id']);
        $this->assertSame('code', $query['response_type']);
        $this->assertSame('offline', $query['access_type']);
        $this->assertSame('consent', $query['prompt']);
        $this->assertSame('state-token', $query['state']);
        $this->assertSame('https://fitscout.test/google-calendar/callback', $query['redirect_uri']);
        $this->assertSame(
            'https://www.googleapis.com/auth/calendar.events https://www.googleapis.com/auth/calendar.readonly',
            $query['scope'],
        );
    }

    public function test_webhook_url_must_be_https(): void
    {
        $client = app(GoogleCalendarClient::class);

        config(['services.google_calendar.webhook_url' => 'http://localhost/webhooks/google-calendar']);
        $this->assertFalse($client->webhookUrlIsHttps());

        config(['services.google_calendar.webhook_url' => 'https://fitscout.test/webhooks/google-calendar']);
        $this->assertTrue($client->webhookUrlIsHttps());

        config(['services.google_calendar.webhook_url' => null]);
        $this->assertFalse($client->webhookUrlIsHttps());
    }

    public function test_minute_range_clips_to_the_local_day_and_treats_all_day_as_exclusive(): void
    {
        $timed = new ExternalCalendarEvent([
            'start_at' => Carbon::parse('2026-07-15 10:00:00', 'Europe/Rome'),
            'end_at' => Carbon::parse('2026-07-15 11:00:00', 'Europe/Rome'),
            'is_all_day' => false,
        ]);

        $this->assertSame([10 * 60, 11 * 60], $timed->minuteRangeOnDate('2026-07-15'));
        $this->assertNull($timed->minuteRangeOnDate('2026-07-16'));

        $allDay = new ExternalCalendarEvent([
            'start_at' => Carbon::parse('2026-07-15', 'Europe/Rome')->startOfDay(),
            'end_at' => Carbon::parse('2026-07-16', 'Europe/Rome')->startOfDay(),
            'is_all_day' => true,
        ]);

        $this->assertSame([0, 24 * 60], $allDay->minuteRangeOnDate('2026-07-15'));
        $this->assertNull($allDay->minuteRangeOnDate('2026-07-16'));
    }
}
