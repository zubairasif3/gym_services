<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\ExternalCalendarEvent;
use App\Models\GoogleCalendarConnection;
use App\Models\User;
use App\Services\GoogleCalendar\GoogleCalendarSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesBookingFixtures;
use Tests\TestCase;

class GoogleCalendarSyncTest extends TestCase
{
    use CreatesBookingFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.google_calendar.client_id' => 'test-client-id',
            'services.google_calendar.client_secret' => 'test-client-secret',
            'services.google_calendar.redirect_uri' => 'https://fitscout.test/google-calendar/callback',
            'services.google_calendar.webhook_url' => 'https://fitscout.test/webhooks/google-calendar',
        ]);
    }

    public function test_oauth_redirect_stores_state_and_callback_connects_the_professional(): void
    {
        $pro = $this->makeProfessional(['username' => 'gcal-pro']);
        $this->actingAs($pro);

        $redirect = $this->get(route('google-calendar.connect'));
        $redirect->assertRedirect();
        $location = $redirect->headers->get('Location');
        $state = session('google_calendar_oauth_state');

        $this->assertNotEmpty($state);
        $this->assertStringContainsString('accounts.google.com/o/oauth2/v2/auth', $location);
        $this->assertStringContainsString('access_type=offline', $location);
        $this->assertStringContainsString('prompt=consent', $location);
        $this->assertStringContainsString(urlencode('https://www.googleapis.com/auth/calendar.events'), $location);
        $this->assertStringContainsString('state='.$state, $location);

        $this->get(route('google-calendar.callback', ['state' => 'wrong', 'code' => 'nope']))
            ->assertForbidden();

        session(['google_calendar_oauth_state' => 'good-state']);
        Http::fake(function (Request $request) {
            if (str_contains($request->url(), 'oauth2.googleapis.com/token')) {
                return Http::response([
                    'access_token' => 'ya29.access',
                    'refresh_token' => 'refresh-1',
                    'expires_in' => 3600,
                ]);
            }

            if (str_ends_with(rtrim(parse_url($request->url(), PHP_URL_PATH), '/'), '/calendars/primary') && $request->method() === 'GET') {
                return Http::response(['id' => 'pro@gmail.com', 'summary' => 'Pro']);
            }

            if (str_contains($request->url(), '/users/me/calendarList')) {
                return Http::response([
                    'items' => [
                        ['id' => 'primary', 'summary' => 'Primary', 'primary' => true],
                        ['id' => 'work@group.calendar.google.com', 'summary' => 'Work'],
                    ],
                ]);
            }

            if (str_contains($request->url(), '/events/watch')) {
                return Http::response([
                    'id' => 'channel-1',
                    'resourceId' => 'resource-1',
                    'expiration' => (string) (now()->addDays(7)->getTimestamp() * 1000),
                ]);
            }

            if ($request->method() === 'GET' && str_contains($request->url(), '/events')) {
                return Http::response([
                    'items' => [[
                        'id' => 'dentist-1',
                        'status' => 'confirmed',
                        'summary' => 'Dentist',
                        'transparency' => 'opaque',
                        'start' => ['dateTime' => '2026-07-15T10:00:00+02:00'],
                        'end' => ['dateTime' => '2026-07-15T11:00:00+02:00'],
                    ]],
                    'nextSyncToken' => 'sync-initial',
                ]);
            }

            return Http::response(['error' => ['message' => 'unexpected']], 500);
        });

        $this->get(route('google-calendar.callback', [
            'state' => 'good-state',
            'code' => 'auth-code',
        ]))->assertRedirect(route('filament.admin.pages.google-calendar'));

        $connection = GoogleCalendarConnection::query()->where('professional_id', $pro->id)->first();
        $this->assertNotNull($connection);
        $this->assertSame('pro@gmail.com', $connection->google_email);
        $this->assertSame('ya29.access', $connection->access_token);
        $this->assertSame('refresh-1', $connection->refresh_token);
        $this->assertTrue($connection->sync_enabled);
        $this->assertSame('confirmed_only', $connection->sync_mode);
        $this->assertTrue($connection->include_client_name);
        $this->assertFalse($connection->block_all_day_events);
        $this->assertSame('channel-1', $connection->webhook_channel_id);
        $this->assertSame('sync-initial', $connection->sync_token);
        $this->assertNotNull($connection->last_synced_at);

        $raw = \Illuminate\Support\Facades\DB::table('google_calendar_connections')->value('access_token');
        $this->assertNotSame('ya29.access', $raw);
        $this->assertStringNotContainsString('ya29.access', $raw);

        $this->assertDatabaseHas('external_calendar_events', [
            'connection_id' => $connection->id,
            'google_event_id' => 'dentist-1',
            'title' => 'Dentist',
        ]);

        $this->actingAs($this->makeCustomer())->get(route('google-calendar.connect'))->assertForbidden();
    }

    public function test_outbound_sync_respects_mode_client_name_reschedule_cancel_and_errors(): void
    {
        $pro = $this->makeProfessional();
        $customer = $this->makeCustomer();
        $service = $this->makeService($pro, null, null, ['title' => 'Personal Training']);
        $connection = $this->makeConnection($pro, [
            'sync_mode' => GoogleCalendarConnection::MODE_CONFIRMED_ONLY,
            'include_client_name' => true,
        ]);

        $mode = 'idle';
        Http::fake(function (Request $request) use (&$mode) {
            $isEventWrite = str_contains($request->url(), '/calendars/') && str_contains($request->url(), '/events');

            if ($mode === 'create' && $request->method() === 'POST' && $isEventWrite) {
                return Http::response(['id' => 'evt-confirmed'], 200);
            }

            if ($mode === 'update' && $request->method() === 'PUT' && $isEventWrite) {
                return Http::response(['id' => 'evt-confirmed'], 200);
            }

            if ($mode === 'delete' && $request->method() === 'DELETE') {
                return Http::response([], 204);
            }

            if ($mode === 'error' && $request->method() === 'POST' && $isEventWrite) {
                return Http::response(['error' => ['message' => 'calendar unavailable']], 500);
            }

            return Http::response(['error' => ['message' => 'unexpected '.$request->method()]], 500);
        });

        $pending = $this->makeAppointment([
            'service_id' => $service->id,
            'client_id' => $customer->id,
            'professional_id' => $pro->id,
            'appointment_date' => '2026-07-15',
            'appointment_time' => '10:00',
            'duration_minutes' => 60,
            'status' => 'pending',
            'client_name' => 'Ada',
            'client_surname' => 'Lovelace',
        ]);

        Http::assertNothingSent();
        $this->assertNull($pending->fresh()->google_event_id);

        $mode = 'create';
        $pending->update(['status' => 'confirmed']);
        $pending->refresh();

        $this->assertSame('evt-confirmed', $pending->google_event_id);
        $this->assertSame('primary', $pending->google_calendar_id);
        Http::assertSent(function (Request $request) use ($pending) {
            if ($request->method() !== 'POST' || ! str_contains($request->url(), '/calendars/primary/events')) {
                return false;
            }

            $body = $request->data();

            return ($body['summary'] ?? null) === 'FitScout — Personal Training — Ada Lovelace'
                && ($body['extendedProperties']['private']['fitscout_source'] ?? null) === 'fitscout'
                && ($body['extendedProperties']['private']['fitscout_appointment_id'] ?? null) === (string) $pending->id
                && str_contains($body['start']['dateTime'] ?? '', '2026-07-15T10:00:00+02:00')
                && ($body['start']['timeZone'] ?? null) === 'Europe/Rome';
        });

        $connection->update(['include_client_name' => false]);
        $mode = 'update';
        $pending->update(['appointment_time' => '11:30']);

        Http::assertSent(function (Request $request) {
            if ($request->method() !== 'PUT') {
                return false;
            }

            $body = $request->data();

            return ($body['summary'] ?? null) === 'FitScout — Personal Training'
                && str_contains($body['start']['dateTime'] ?? '', '2026-07-15T11:30:00+02:00')
                && ! str_contains($body['summary'] ?? '', 'Ada');
        });

        $mode = 'delete';
        $pending->update(['status' => 'cancelled']);
        $this->assertNull($pending->fresh()->google_event_id);
        Http::assertSent(fn (Request $request) => $request->method() === 'DELETE'
            && str_contains($request->url(), '/events/evt-confirmed'));

        $connection->update([
            'sync_mode' => GoogleCalendarConnection::MODE_CONFIRMED_AND_PENDING,
            'include_client_name' => true,
            'last_error' => null,
        ]);

        $mode = 'error';

        $created = $this->makeAppointment([
            'service_id' => $service->id,
            'client_id' => $customer->id,
            'professional_id' => $pro->id,
            'appointment_date' => '2026-07-16',
            'appointment_time' => '09:00',
            'duration_minutes' => 30,
            'status' => 'pending',
            'client_name' => 'Grace',
            'client_surname' => 'Hopper',
        ]);

        $this->assertNotNull($created->fresh());
        $this->assertNull($created->google_event_id);
        $this->assertSame('calendar unavailable', $connection->fresh()->last_error);
    }

    public function test_deleting_an_appointment_deletes_the_google_event_and_ignores_missing_events(): void
    {
        $pro = $this->makeProfessional();
        $customer = $this->makeCustomer();
        $service = $this->makeService($pro);
        $this->makeConnection($pro, ['sync_mode' => GoogleCalendarConnection::MODE_CONFIRMED_AND_PENDING]);

        Http::fake([
            'www.googleapis.com/calendar/v3/calendars/primary/events' => Http::response(['id' => 'evt-del'], 200),
            'www.googleapis.com/calendar/v3/calendars/primary/events/evt-del' => Http::response([], 404),
        ]);

        $appointment = $this->makeAppointment([
            'service_id' => $service->id,
            'client_id' => $customer->id,
            'professional_id' => $pro->id,
            'appointment_date' => '2026-07-20',
            'appointment_time' => '15:00',
            'status' => 'confirmed',
        ]);

        $this->assertSame('evt-del', $appointment->fresh()->google_event_id);
        $appointment->delete();

        Http::assertSent(fn (Request $request) => $request->method() === 'DELETE'
            && str_contains($request->url(), 'evt-del'));
        $this->assertDatabaseMissing('appointments', ['id' => $appointment->id]);
    }

    public function test_inbound_sync_uses_sync_token_falls_back_on_410_and_skips_fitscout_events(): void
    {
        $pro = $this->makeProfessional();
        $customer = $this->makeCustomer();
        $service = $this->makeService($pro);
        $connection = $this->makeConnection($pro, ['sync_token' => 'stale-token']);

        $mirrored = Appointment::withoutEvents(fn () => $this->makeAppointment([
            'service_id' => $service->id,
            'client_id' => $customer->id,
            'professional_id' => $pro->id,
            'appointment_date' => '2026-07-18',
            'appointment_time' => '12:00',
            'status' => 'confirmed',
            'google_event_id' => 'already-pushed',
            'google_calendar_id' => 'primary',
        ]));

        ExternalCalendarEvent::create([
            'professional_id' => $pro->id,
            'connection_id' => $connection->id,
            'google_event_id' => 'gone-1',
            'calendar_id' => 'primary',
            'title' => 'Old',
            'start_at' => Carbon::parse('2026-07-18 08:00:00', 'Europe/Rome'),
            'end_at' => Carbon::parse('2026-07-18 09:00:00', 'Europe/Rome'),
            'transparency' => 'opaque',
            'status' => 'confirmed',
        ]);

        $calls = 0;
        Http::fake(function (Request $request) use (&$calls) {
            if ($request->method() !== 'GET' || ! str_contains($request->url(), '/events')) {
                return Http::response(['error' => ['message' => 'unexpected']], 500);
            }

            $calls++;
            if ($calls === 1) {
                parse_str(parse_url($request->url(), PHP_URL_QUERY) ?? '', $query);
                $this->assertSame('stale-token', $query['syncToken'] ?? null);
                $this->assertArrayNotHasKey('timeMin', $query);
                $this->assertArrayNotHasKey('timeMax', $query);

                return Http::response(['error' => ['message' => 'Sync token is no longer valid']], 410);
            }

            parse_str(parse_url($request->url(), PHP_URL_QUERY) ?? '', $query);
            $this->assertArrayNotHasKey('syncToken', $query);
            $this->assertArrayHasKey('timeMin', $query);
            $this->assertArrayHasKey('timeMax', $query);
            $this->assertSame('true', $query['singleEvents'] ?? null);

            return Http::response([
                'items' => [
                    [
                        'id' => 'busy-1',
                        'status' => 'confirmed',
                        'summary' => 'Busy meeting',
                        'transparency' => 'opaque',
                        'start' => ['dateTime' => '2026-07-18T10:00:00+02:00'],
                        'end' => ['dateTime' => '2026-07-18T11:00:00+02:00'],
                    ],
                    [
                        'id' => 'free-1',
                        'status' => 'confirmed',
                        'summary' => 'Free focus',
                        'transparency' => 'transparent',
                        'start' => ['dateTime' => '2026-07-18T13:00:00+02:00'],
                        'end' => ['dateTime' => '2026-07-18T14:00:00+02:00'],
                    ],
                    [
                        'id' => 'all-day-1',
                        'status' => 'confirmed',
                        'summary' => 'Holiday',
                        'start' => ['date' => '2026-07-19'],
                        'end' => ['date' => '2026-07-20'],
                    ],
                    [
                        'id' => 'fitscout-copy',
                        'status' => 'confirmed',
                        'summary' => 'FitScout echo',
                        'extendedProperties' => ['private' => ['fitscout_appointment_id' => '99', 'fitscout_source' => 'fitscout']],
                        'start' => ['dateTime' => '2026-07-18T15:00:00+02:00'],
                        'end' => ['dateTime' => '2026-07-18T16:00:00+02:00'],
                    ],
                    [
                        'id' => 'already-pushed',
                        'status' => 'confirmed',
                        'summary' => 'Should skip',
                        'start' => ['dateTime' => '2026-07-18T12:00:00+02:00'],
                        'end' => ['dateTime' => '2026-07-18T13:00:00+02:00'],
                    ],
                    [
                        'id' => 'gone-1',
                        'status' => 'cancelled',
                    ],
                ],
                'nextSyncToken' => 'fresh-token',
            ], 200);
        });

        app(GoogleCalendarSyncService::class)->pullEvents($connection);

        $connection->refresh();
        $this->assertSame('fresh-token', $connection->sync_token);
        $this->assertNull($connection->last_error);
        $this->assertDatabaseMissing('external_calendar_events', ['google_event_id' => 'gone-1']);
        $this->assertDatabaseMissing('external_calendar_events', ['google_event_id' => 'fitscout-copy']);
        $this->assertDatabaseMissing('external_calendar_events', ['google_event_id' => 'already-pushed']);
        $this->assertDatabaseHas('external_calendar_events', [
            'google_event_id' => 'busy-1',
            'transparency' => 'opaque',
            'is_all_day' => false,
        ]);
        $this->assertDatabaseHas('external_calendar_events', [
            'google_event_id' => 'free-1',
            'transparency' => 'transparent',
        ]);
        $this->assertDatabaseHas('external_calendar_events', [
            'google_event_id' => 'all-day-1',
            'is_all_day' => true,
        ]);
        $this->assertSame('already-pushed', $mirrored->fresh()->google_event_id);

        $this->assertTrue(Appointment::professionalHasOverlap($pro->id, '2026-07-18', 10 * 60, 11 * 60));
        $this->assertFalse(Appointment::professionalHasOverlap($pro->id, '2026-07-18', 13 * 60, 14 * 60));
        $this->assertFalse(Appointment::professionalHasOverlap($pro->id, '2026-07-19', 9 * 60, 10 * 60));

        $connection->update(['block_all_day_events' => true]);
        $this->assertTrue(Appointment::professionalHasOverlap($pro->id, '2026-07-19', 9 * 60, 10 * 60));

        $connection->update(['sync_enabled' => false]);
        $this->assertFalse(Appointment::professionalHasOverlap($pro->id, '2026-07-18', 10 * 60, 11 * 60));
    }

    public function test_google_events_block_every_service_and_stay_private_on_the_public_calendar(): void
    {
        $pro = $this->makeProfessional(['username' => 'private-pro']);
        $customer = $this->makeCustomer();
        $category = $this->makeCategory();
        $sub = $this->makeSubcategory($category);
        $serviceA = $this->makeService($pro, $category, $sub, ['title' => 'Yoga']);
        $serviceB = $this->makeService($pro, $category, $sub, ['title' => 'Pilates']);
        $date = now()->addDays(8)->toDateString();

        $this->makeAvailability($serviceA, $date, '09:00', '12:00', 30);
        $this->makeAvailability($serviceB, $date, '09:00', '12:00', 30);

        $connection = $this->makeConnection($pro);
        ExternalCalendarEvent::create([
            'professional_id' => $pro->id,
            'connection_id' => $connection->id,
            'google_event_id' => 'secret-1',
            'calendar_id' => 'primary',
            'title' => 'Dentist',
            'start_at' => Carbon::parse($date.' 10:00:00', 'Europe/Rome'),
            'end_at' => Carbon::parse($date.' 11:00:00', 'Europe/Rome'),
            'is_all_day' => false,
            'transparency' => 'opaque',
            'status' => 'confirmed',
        ]);

        Http::preventStrayRequests();

        $this->actingAs($customer);
        $blocked = $this->postJson('/appointments', [
            'service_id' => $serviceB->id,
            'appointment_date' => $date,
            'appointment_time' => '10:00',
            'duration_minutes' => 60,
        ]);
        $blocked->assertStatus(422);

        $slots = $this->getJson('/appointments/book/'.$pro->username.'/available-slots?service_id='.$serviceB->id.'&date='.$date);
        $slots->assertOk();
        $times = collect($slots->json('slots'))->pluck('time')->all();
        $this->assertContains('09:00', $times);
        $this->assertContains('11:00', $times);
        $this->assertNotContains('10:00', $times);
        $this->assertNotContains('10:30', $times);

        $rangeEnd = Carbon::parse($date)->addDay()->toDateString();
        $guest = $this->getJson('/appointments/book/'.$pro->username.'/calendar-data?service_id='.$serviceB->id.'&start='.$date.'&end='.$rangeEnd);
        $guest->assertOk();
        $guestBody = $guest->getContent();
        $this->assertStringNotContainsString('Dentist', $guestBody);
        $this->assertStringNotContainsString('Google Calendar', $guestBody);
        $guestStarts = collect($guest->json('events'))->pluck('start');
        $this->assertFalse($guestStarts->contains(fn ($start) => str_contains((string) $start, 'T10:00:00')));

        $owner = $this->actingAs($pro)->getJson('/appointments/book/'.$pro->username.'/calendar-data?service_id='.$serviceB->id.'&start='.$date.'&end='.$rangeEnd.'&as_owner=1');
        $owner->assertOk();
        $this->assertTrue(collect($owner->json('events'))->pluck('title')->contains('Google Calendar — Dentist'));

        $proCalendar = $this->actingAs($pro)->getJson('/appointments/calendar-data?start='.$date.'&end='.$rangeEnd.'&service_id='.$serviceA->id);
        $proCalendar->assertOk();
        $google = collect($proCalendar->json('appointments'))->firstWhere('title', 'Google Calendar — Dentist');
        $this->assertNotNull($google);
        $this->assertTrue($google['extendedProps']['read_only']);
        $this->assertSame('google_calendar', $google['extendedProps']['source']);

        $open = $this->actingAs($customer)->postJson('/appointments', [
            'service_id' => $serviceA->id,
            'appointment_date' => $date,
            'appointment_time' => '11:00',
            'duration_minutes' => 30,
        ]);
        $open->assertOk()->assertJson(['success' => true]);
    }

    public function test_webhook_verifies_channel_headers_and_syncs_on_exists(): void
    {
        $pro = $this->makeProfessional();
        $connection = $this->makeConnection($pro, [
            'webhook_channel_id' => 'chan-1',
            'webhook_resource_id' => 'res-1',
            'webhook_token' => 'tok-1',
        ]);

        $headers = [
            'X-Goog-Channel-ID' => 'chan-1',
            'X-Goog-Resource-ID' => 'res-1',
            'X-Goog-Channel-Token' => 'tok-1',
        ];

        Http::preventStrayRequests();
        $this->post('/webhooks/google-calendar', [], $headers + ['X-Goog-Resource-State' => 'sync'])
            ->assertOk();

        $this->post('/webhooks/google-calendar', [], [
            'X-Goog-Channel-ID' => 'chan-1',
            'X-Goog-Resource-ID' => 'res-1',
            'X-Goog-Channel-Token' => 'nope',
            'X-Goog-Resource-State' => 'exists',
        ])->assertForbidden();

        $this->post('/webhooks/google-calendar', [], ['X-Goog-Resource-State' => 'exists'])
            ->assertForbidden();

        Http::fake([
            'www.googleapis.com/calendar/v3/*' => Http::response([
                'items' => [[
                    'id' => 'from-hook',
                    'status' => 'confirmed',
                    'summary' => 'From hook',
                    'transparency' => 'opaque',
                    'start' => ['dateTime' => '2026-08-01T09:00:00+02:00'],
                    'end' => ['dateTime' => '2026-08-01T10:00:00+02:00'],
                ]],
                'nextSyncToken' => 'hook-token',
            ]),
        ]);

        $this->post('/webhooks/google-calendar', [], $headers + ['X-Goog-Resource-State' => 'exists'])
            ->assertOk();

        $this->assertDatabaseHas('external_calendar_events', [
            'connection_id' => $connection->id,
            'google_event_id' => 'from-hook',
        ]);
        $this->assertSame('hook-token', $connection->fresh()->sync_token);
    }

    public function test_scheduled_commands_sync_enabled_connections_and_skip_plain_http_webhooks(): void
    {
        $enabled = $this->makeConnection($this->makeProfessional(), ['sync_token' => 'keep-me']);
        $disabled = $this->makeConnection($this->makeProfessional(), [
            'sync_enabled' => false,
            'sync_token' => 'disabled-token',
        ]);

        Http::fake(function (Request $request) {
            if ($request->method() === 'GET' && str_contains($request->url(), '/events')) {
                parse_str(parse_url($request->url(), PHP_URL_QUERY) ?? '', $query);
                $this->assertNotSame('disabled-token', $query['syncToken'] ?? null);

                return Http::response(['items' => [], 'nextSyncToken' => 'after-cron']);
            }

            return Http::response(['error' => ['message' => 'unexpected']], 500);
        });

        $this->artisan('google-calendar:sync')->assertSuccessful();
        $this->assertSame('after-cron', $enabled->fresh()->sync_token);
        $this->assertSame('disabled-token', $disabled->fresh()->sync_token);

        config(['services.google_calendar.webhook_url' => 'http://fitscout.test/webhooks/google-calendar']);
        $this->resetHttp();
        Http::fake();
        $this->artisan('google-calendar:renew-webhooks')->assertSuccessful();
        Http::assertNothingSent();

        config(['services.google_calendar.webhook_url' => 'https://fitscout.test/webhooks/google-calendar']);
        $expiring = $enabled->fresh();
        $expiring->update([
            'webhook_channel_id' => 'old-channel',
            'webhook_resource_id' => 'old-resource',
            'webhook_token' => 'old-token',
            'webhook_expires_at' => now()->addHours(2),
        ]);
        $disabled->update(['webhook_expires_at' => now()->addHour()]);

        $this->resetHttp();
        Http::fake(function (Request $request) {
            if (str_contains($request->url(), '/channels/stop')) {
                return Http::response([], 204);
            }
            if (str_contains($request->url(), '/events/watch')) {
                return Http::response([
                    'id' => 'new-channel',
                    'resourceId' => 'new-resource',
                    'expiration' => (string) (now()->addDays(6)->getTimestamp() * 1000),
                ]);
            }

            return Http::response(['error' => ['message' => 'unexpected '.$request->url()]], 500);
        });

        $this->artisan('google-calendar:renew-webhooks')->assertSuccessful();
        $this->assertSame('new-channel', $expiring->fresh()->webhook_channel_id);
        $this->assertNull($disabled->fresh()->webhook_channel_id);

        $this->artisan('schedule:list')->assertSuccessful();
        $events = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events());
        $sync = $events->first(fn ($event) => str_contains((string) $event->command, 'google-calendar:sync'));
        $renew = $events->first(fn ($event) => str_contains((string) $event->command, 'google-calendar:renew-webhooks'));

        $this->assertNotNull($sync);
        $this->assertNotNull($renew);
        $this->assertSame('*/10 * * * *', $sync->expression);
        $this->assertSame('0 * * * *', $renew->expression);
        $this->assertTrue($sync->withoutOverlapping);
        $this->assertTrue($renew->withoutOverlapping);
    }

    protected function resetHttp(): void
    {
        $this->app->forgetInstance(\Illuminate\Http\Client\Factory::class);
        Http::clearResolvedInstance(\Illuminate\Http\Client\Factory::class);
    }

    protected function makeConnection(User $professional, array $overrides = []): GoogleCalendarConnection
    {
        return GoogleCalendarConnection::create(array_merge([
            'professional_id' => $professional->id,
            'google_email' => 'pro@gmail.com',
            'access_token' => 'access-token',
            'refresh_token' => 'refresh-token',
            'token_expires_at' => now()->addHour(),
            'calendar_id' => 'primary',
            'calendar_name' => 'Primary',
            'available_calendars' => [
                ['id' => 'primary', 'summary' => 'Primary', 'primary' => true],
                ['id' => 'work@group.calendar.google.com', 'summary' => 'Work', 'primary' => false],
            ],
            'sync_enabled' => true,
            'sync_mode' => GoogleCalendarConnection::MODE_CONFIRMED_ONLY,
            'block_all_day_events' => false,
            'include_client_name' => true,
        ], $overrides));
    }
}
