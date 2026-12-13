<?php

namespace Tests\Feature;

use App\Filament\Pages\GoogleCalendarSettings;
use App\Models\Appointment;
use App\Models\ExternalCalendarEvent;
use App\Models\GoogleCalendarConnection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Concerns\CreatesBookingFixtures;
use Tests\TestCase;

class GoogleCalendarSettingsTest extends TestCase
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

    public function test_only_professionals_can_open_their_google_calendar_settings(): void
    {
        $pro = $this->makeProfessional();
        $admin = User::factory()->admin()->create();
        $customer = $this->makeCustomer();

        $this->actingAs($pro)
            ->get('/admin/google-calendar')
            ->assertOk();

        $this->actingAs($admin)
            ->get('/admin/google-calendar')
            ->assertForbidden();

        $this->actingAs($customer)
            ->get('/admin/google-calendar')
            ->assertForbidden();
    }

    public function test_page_shows_configuration_connection_and_error_state(): void
    {
        $pro = $this->makeProfessional();
        $this->actingAs($pro);

        config([
            'services.google_calendar.client_id' => null,
            'services.google_calendar.client_secret' => null,
        ]);

        Livewire::test(GoogleCalendarSettings::class)
            ->assertSee('Configuration missing')
            ->assertActionHidden('connect')
            ->assertActionHidden('syncNow');

        config([
            'services.google_calendar.client_id' => 'test-client-id',
            'services.google_calendar.client_secret' => 'test-client-secret',
        ]);

        Livewire::test(GoogleCalendarSettings::class)
            ->assertSee('Not connected')
            ->assertActionVisible('connect')
            ->assertActionHidden('disconnect');

        $connection = $this->makeConnection($pro, [
            'google_email' => 'studio@gmail.com',
            'last_error' => 'token rejected',
            'last_synced_at' => Carbon::parse('2026-07-01 09:30:00', 'Europe/Rome'),
        ]);

        $pro->unsetRelation('googleCalendarConnection');
        $this->actingAs($pro->fresh());

        Livewire::test(GoogleCalendarSettings::class)
            ->assertSee('Connected')
            ->assertSee('studio@gmail.com')
            ->assertSee('token rejected')
            ->assertSee('Enable two-way sync')
            ->assertSee('Push FitScout bookings to Google')
            ->assertSee('Block all-day Google events')
            ->assertSee('Google events marked Free are always ignored.')
            ->assertSee('Include client name in Google event')
            ->assertActionVisible('syncNow')
            ->assertActionVisible('disconnect')
            ->assertActionHidden('connect')
            ->assertSet('data.sync_enabled', true)
            ->assertSet('data.sync_mode', 'confirmed_only')
            ->assertSet('data.calendar_id', $connection->calendar_id);
    }

    public function test_saving_settings_and_changing_calendar_resets_sync_state(): void
    {
        $pro = $this->makeProfessional();
        $connection = $this->makeConnection($pro, ['sync_token' => 'old-token']);
        ExternalCalendarEvent::create([
            'professional_id' => $pro->id,
            'connection_id' => $connection->id,
            'google_event_id' => 'old-event',
            'calendar_id' => 'primary',
            'title' => 'Old',
            'start_at' => now()->addDay(),
            'end_at' => now()->addDay()->addHour(),
            'transparency' => 'opaque',
            'status' => 'confirmed',
        ]);

        Http::fake(function (Request $request) {
            $path = parse_url($request->url(), PHP_URL_PATH) ?? '';

            if (str_contains($path, '/channels/stop')) {
                return Http::response([], 204);
            }

            if (str_contains($path, '/events/watch')) {
                $this->assertStringContainsString('work%40group.calendar.google.com', $path);

                return Http::response([
                    'id' => 'work-channel',
                    'resourceId' => 'work-resource',
                    'expiration' => (string) (now()->addDays(6)->getTimestamp() * 1000),
                ]);
            }

            if ($request->method() === 'GET' && str_contains($path, '/events')) {
                parse_str(parse_url($request->url(), PHP_URL_QUERY) ?? '', $query);
                $this->assertArrayNotHasKey('syncToken', $query);

                return Http::response([
                    'items' => [[
                        'id' => 'work-event',
                        'status' => 'confirmed',
                        'summary' => 'Work block',
                        'transparency' => 'opaque',
                        'start' => ['dateTime' => now()->addDays(2)->toRfc3339String()],
                        'end' => ['dateTime' => now()->addDays(2)->addHour()->toRfc3339String()],
                    ]],
                    'nextSyncToken' => 'work-sync',
                ]);
            }

            return Http::response(['error' => ['message' => 'unexpected '.$request->method().' '.$path]], 500);
        });

        $this->actingAs($pro);

        Livewire::test(GoogleCalendarSettings::class)
            ->fillForm([
                'sync_enabled' => true,
                'calendar_id' => 'work@group.calendar.google.com',
                'sync_mode' => GoogleCalendarConnection::MODE_CONFIRMED_AND_PENDING,
                'block_all_day_events' => true,
                'include_client_name' => false,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $connection->refresh();
        $this->assertSame('work@group.calendar.google.com', $connection->calendar_id);
        $this->assertSame('Work', $connection->calendar_name);
        $this->assertSame(GoogleCalendarConnection::MODE_CONFIRMED_AND_PENDING, $connection->sync_mode);
        $this->assertTrue($connection->block_all_day_events);
        $this->assertFalse($connection->include_client_name);
        $this->assertSame('work-sync', $connection->sync_token);
        $this->assertSame('work-channel', $connection->webhook_channel_id);
        $this->assertDatabaseMissing('external_calendar_events', ['google_event_id' => 'old-event']);
        $this->assertDatabaseHas('external_calendar_events', ['google_event_id' => 'work-event']);
    }

    public function test_sync_now_and_disconnect_clear_remote_state(): void
    {
        $pro = $this->makeProfessional();
        $customer = $this->makeCustomer();
        $service = $this->makeService($pro);
        $connection = $this->makeConnection($pro, [
            'webhook_channel_id' => 'chan',
            'webhook_resource_id' => 'res',
            'webhook_token' => 'tok',
        ]);

        $appointment = Appointment::withoutEvents(fn () => $this->makeAppointment([
            'service_id' => $service->id,
            'client_id' => $customer->id,
            'professional_id' => $pro->id,
            'appointment_date' => now()->addDays(3)->toDateString(),
            'appointment_time' => '10:00',
            'status' => 'confirmed',
            'google_event_id' => 'kept-on-google',
            'google_calendar_id' => 'primary',
        ]));

        ExternalCalendarEvent::create([
            'professional_id' => $pro->id,
            'connection_id' => $connection->id,
            'google_event_id' => 'mirrored',
            'calendar_id' => 'primary',
            'title' => 'Mirrored',
            'start_at' => now()->addDay(),
            'end_at' => now()->addDay()->addHour(),
        ]);

        Http::fake([
            'www.googleapis.com/calendar/v3/calendars/primary/events*' => Http::response([
                'items' => [],
                'nextSyncToken' => 'manual-sync',
            ]),
            'www.googleapis.com/calendar/v3/users/me/calendarList*' => Http::response([
                'items' => [
                    ['id' => 'primary', 'summary' => 'Primary', 'primary' => true],
                    ['id' => 'fitscout-test@group.calendar.google.com', 'summary' => 'FitScout Test'],
                ],
            ]),
            'www.googleapis.com/calendar/v3/channels/stop' => Http::response([], 204),
        ]);

        $this->actingAs($pro);

        Livewire::test(GoogleCalendarSettings::class)
            ->call('syncNow');

        $this->assertSame('manual-sync', $connection->fresh()->sync_token);
        $this->assertNotNull($connection->fresh()->last_synced_at);
        $this->assertTrue(collect($connection->fresh()->available_calendars)->pluck('summary')->contains('FitScout Test'));

        Livewire::test(GoogleCalendarSettings::class)
            ->callAction('disconnect');

        $this->assertDatabaseMissing('google_calendar_connections', ['id' => $connection->id]);
        $this->assertDatabaseMissing('external_calendar_events', ['google_event_id' => 'mirrored']);
        $this->assertNull($appointment->fresh()->google_event_id);
        $this->assertNull($appointment->fresh()->google_calendar_id);
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/channels/stop'));
    }

    public function test_refresh_calendars_loads_newly_created_google_calendars(): void
    {
        $pro = $this->makeProfessional();
        $connection = $this->makeConnection($pro);

        Http::fake([
            'www.googleapis.com/calendar/v3/users/me/calendarList*' => Http::response([
                'items' => [
                    ['id' => 'primary', 'summary' => 'Primary', 'primary' => true],
                    ['id' => 'work@group.calendar.google.com', 'summary' => 'Work'],
                    ['id' => 'fitscout-test@group.calendar.google.com', 'summary' => 'FitScout Test'],
                ],
            ]),
        ]);

        $this->actingAs($pro);

        Livewire::test(GoogleCalendarSettings::class)
            ->assertSee('Work')
            ->assertDontSee('FitScout Test')
            ->callAction('refreshCalendars')
            ->assertSee('FitScout Test');

        $summaries = collect($connection->fresh()->available_calendars)->pluck('summary');
        $this->assertTrue($summaries->contains('FitScout Test'));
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
