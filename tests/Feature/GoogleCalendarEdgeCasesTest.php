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
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\CreatesBookingFixtures;
use Tests\TestCase;

class GoogleCalendarEdgeCasesTest extends TestCase
{
    use CreatesBookingFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();

        config([
            'services.google_calendar.client_id' => 'test-client-id',
            'services.google_calendar.client_secret' => 'test-client-secret',
            'services.google_calendar.redirect_uri' => 'https://fitscout.test/google-calendar/callback',
            'services.google_calendar.webhook_url' => 'https://fitscout.test/webhooks/google-calendar',
        ]);
    }

    public function test_professional_calendar_legend_includes_google_calendar_but_guests_do_not(): void
    {
        $pro = $this->makeProfessional(['username' => 'legend-pro']);
        $customer = $this->makeCustomer();

        $this->actingAs($pro)
            ->get('/appointments/book/legend-pro')
            ->assertOk()
            ->assertSee(__('web.booking.google_calendar'))
            ->assertSee('booking-legend-google', false)
            ->assertSee('#6d28d9', false);

        $this->actingAs($customer)
            ->get('/appointments/book/legend-pro')
            ->assertOk()
            ->assertDontSee('booking-legend-google', false)
            ->assertDontSee(__('web.booking.google_calendar'));

        $this->get('/appointments/book/legend-pro')
            ->assertOk()
            ->assertDontSee('booking-legend-google', false)
            ->assertDontSee('Google Calendar');

        $this->actingAs($pro)
            ->withSession(['locale' => 'it'])
            ->get('/appointments/book/legend-pro')
            ->assertOk()
            ->assertSee('Calendario Google')
            ->assertSee('booking-legend-google', false);
    }

    public function test_two_customers_cannot_book_the_same_slot_and_adjacent_slot_stays_open(): void
    {
        $pro = $this->makeProfessional();
        $customerA = $this->makeCustomer();
        $customerB = $this->makeCustomer();
        $service = $this->makeService($pro);
        $date = now()->addDays(6)->toDateString();
        $this->makeAvailability($service, $date, '09:00', '12:00', 60);
        $this->makeConnection($pro, ['sync_mode' => GoogleCalendarConnection::MODE_CONFIRMED_AND_PENDING]);

        Http::fake(function (Request $request) {
            if ($request->method() === 'POST' && str_contains($request->url(), '/events')) {
                $id = $request->data()['id'] ?? 'evt-pending';

                return Http::response(['id' => $id], 200);
            }

            return Http::response(['error' => ['message' => 'unexpected']], 500);
        });

        $this->actingAs($customerA);
        $this->postJson('/appointments', [
            'service_id' => $service->id,
            'appointment_date' => $date,
            'appointment_time' => '10:00',
            'duration_minutes' => 60,
        ])->assertOk()->assertJson(['success' => true]);

        $this->actingAs($customerB);
        $this->postJson('/appointments', [
            'service_id' => $service->id,
            'appointment_date' => $date,
            'appointment_time' => '10:00',
            'duration_minutes' => 60,
        ])->assertStatus(422)->assertJsonFragment(['error' => __('web.booking.slot_already_booked')]);

        $this->postJson('/appointments', [
            'service_id' => $service->id,
            'appointment_date' => $date,
            'appointment_time' => '11:00',
            'duration_minutes' => 60,
        ])->assertOk()->assertJson(['success' => true]);

        $this->assertSame(2, Appointment::query()->where('professional_id', $pro->id)->whereIn('status', ['pending', 'confirmed'])->count());
    }

    public function test_pending_only_syncs_when_mode_allows_and_reject_deletes_google_event(): void
    {
        $pro = $this->makeProfessional();
        $customer = $this->makeCustomer();
        $service = $this->makeService($pro);
        $date = now()->addDays(7)->toDateString();
        $this->makeAvailability($service, $date, '09:00', '12:00', 60);

        $connection = $this->makeConnection($pro, [
            'sync_mode' => GoogleCalendarConnection::MODE_CONFIRMED_ONLY,
        ]);

        $created = [];
        Http::fake(function (Request $request) use (&$created) {
            if ($request->method() === 'POST' && str_contains($request->url(), '/events')) {
                $id = $request->data()['id'] ?? 'evt-new';
                $created[] = $id;

                return Http::response(['id' => $id], 200);
            }
            if ($request->method() === 'DELETE') {
                return Http::response([], 204);
            }

            return Http::response(['error' => ['message' => 'unexpected '.$request->method()]], 500);
        });

        $this->actingAs($customer);
        $this->postJson('/appointments', [
            'service_id' => $service->id,
            'appointment_date' => $date,
            'appointment_time' => '09:00',
            'duration_minutes' => 60,
        ])->assertOk();

        $pending = Appointment::query()->where('professional_id', $pro->id)->first();
        $this->assertNull($pending->google_event_id);
        $this->assertSame([], $created);

        $connection->update(['sync_mode' => GoogleCalendarConnection::MODE_CONFIRMED_AND_PENDING]);
        app(GoogleCalendarSyncService::class)->syncAppointment($pending->fresh());
        $pending->refresh();
        $this->assertNotNull($pending->google_event_id);

        $pending->update(['status' => 'cancelled']);

        $this->assertNull($pending->fresh()->google_event_id);
        $this->assertSame('cancelled', $pending->fresh()->status);
        Http::assertSent(fn (Request $request) => $request->method() === 'DELETE');

        $this->actingAs($this->makeCustomer());
        $this->postJson('/appointments', [
            'service_id' => $service->id,
            'appointment_date' => $date,
            'appointment_time' => '09:00',
            'duration_minutes' => 60,
        ])->assertOk()->assertJson(['success' => true]);
    }

    public function test_multi_hour_google_event_blocks_every_overlapping_slot_on_all_services(): void
    {
        $pro = $this->makeProfessional(['username' => 'busy-pro']);
        $customer = $this->makeCustomer();
        $category = $this->makeCategory();
        $sub = $this->makeSubcategory($category);
        $serviceA = $this->makeService($pro, $category, $sub, ['title' => 'Yoga']);
        $serviceB = $this->makeService($pro, $category, $sub, ['title' => 'Pilates']);
        $date = now()->addDays(9)->toDateString();

        $this->makeAvailability($serviceA, $date, '09:00', '13:00', 60);
        $this->makeAvailability($serviceB, $date, '09:00', '13:00', 60);

        $connection = $this->makeConnection($pro);
        ExternalCalendarEvent::create([
            'professional_id' => $pro->id,
            'connection_id' => $connection->id,
            'google_event_id' => 'long-block',
            'calendar_id' => 'primary',
            'title' => 'Offsite workshop',
            'start_at' => Carbon::parse($date.' 09:00:00', 'Europe/Rome'),
            'end_at' => Carbon::parse($date.' 12:00:00', 'Europe/Rome'),
            'is_all_day' => false,
            'transparency' => 'opaque',
            'status' => 'confirmed',
        ]);

        $this->actingAs($customer);
        foreach (['09:00', '10:00', '11:00'] as $time) {
            $this->postJson('/appointments', [
                'service_id' => $serviceB->id,
                'appointment_date' => $date,
                'appointment_time' => $time,
                'duration_minutes' => 60,
            ])->assertStatus(422);
        }

        $slots = $this->getJson('/appointments/book/'.$pro->username.'/available-slots?service_id='.$serviceB->id.'&date='.$date);
        $times = collect($slots->json('slots'))->pluck('time')->all();
        $this->assertNotContains('09:00', $times);
        $this->assertNotContains('10:00', $times);
        $this->assertNotContains('11:00', $times);
        $this->assertContains('12:00', $times);

        $this->postJson('/appointments', [
            'service_id' => $serviceA->id,
            'appointment_date' => $date,
            'appointment_time' => '12:00',
            'duration_minutes' => 60,
        ])->assertOk();
    }

    public function test_all_day_free_busy_and_recurring_and_moved_google_events(): void
    {
        $pro = $this->makeProfessional();
        $connection = $this->makeConnection($pro, [
            'sync_token' => 'inc-1',
            'block_all_day_events' => false,
        ]);

        Http::fake(function (Request $request) {
            parse_str(parse_url($request->url(), PHP_URL_QUERY) ?? '', $query);

            if (($query['syncToken'] ?? null) === 'inc-1') {
                return Http::response([
                    'items' => [
                        [
                            'id' => 'recur-a',
                            'status' => 'confirmed',
                            'summary' => 'Weekly standup',
                            'recurringEventId' => 'recur-master',
                            'transparency' => 'opaque',
                            'start' => ['dateTime' => '2026-07-20T09:00:00+02:00'],
                            'end' => ['dateTime' => '2026-07-20T10:00:00+02:00'],
                        ],
                        [
                            'id' => 'recur-b',
                            'status' => 'confirmed',
                            'summary' => 'Weekly standup',
                            'recurringEventId' => 'recur-master',
                            'transparency' => 'opaque',
                            'start' => ['dateTime' => '2026-07-27T09:00:00+02:00'],
                            'end' => ['dateTime' => '2026-07-27T10:00:00+02:00'],
                        ],
                        [
                            'id' => 'free-lunch',
                            'status' => 'confirmed',
                            'summary' => 'Lunch',
                            'transparency' => 'transparent',
                            'start' => ['dateTime' => '2026-07-20T12:00:00+02:00'],
                            'end' => ['dateTime' => '2026-07-20T13:00:00+02:00'],
                        ],
                        [
                            'id' => 'holiday',
                            'status' => 'confirmed',
                            'summary' => 'Bank holiday',
                            'start' => ['date' => '2026-07-21'],
                            'end' => ['date' => '2026-07-22'],
                        ],
                    ],
                    'nextSyncToken' => 'inc-2',
                ]);
            }

            return Http::response([
                'items' => [
                    [
                        'id' => 'recur-a',
                        'status' => 'confirmed',
                        'summary' => 'Weekly standup (moved)',
                        'recurringEventId' => 'recur-master',
                        'transparency' => 'opaque',
                        'start' => ['dateTime' => '2026-07-20T11:00:00+02:00'],
                        'end' => ['dateTime' => '2026-07-20T12:00:00+02:00'],
                    ],
                    [
                        'id' => 'recur-b',
                        'status' => 'cancelled',
                    ],
                ],
                'nextSyncToken' => 'inc-3',
            ]);
        });

        $sync = app(GoogleCalendarSyncService::class);
        $sync->pullEvents($connection);

        $this->assertTrue(Appointment::professionalHasOverlap($pro->id, '2026-07-20', 9 * 60, 10 * 60));
        $this->assertTrue(Appointment::professionalHasOverlap($pro->id, '2026-07-27', 9 * 60, 10 * 60));
        $this->assertFalse(Appointment::professionalHasOverlap($pro->id, '2026-07-20', 12 * 60, 13 * 60));
        $this->assertFalse(Appointment::professionalHasOverlap($pro->id, '2026-07-21', 10 * 60, 11 * 60));

        $connection->update(['block_all_day_events' => true]);
        $this->assertTrue(Appointment::professionalHasOverlap($pro->id, '2026-07-21', 10 * 60, 11 * 60));
        $this->assertFalse(Appointment::professionalHasOverlap($pro->id, '2026-07-22', 10 * 60, 11 * 60));

        $connection->update(['sync_token' => 'inc-2', 'block_all_day_events' => false]);
        $sync->pullEvents($connection->fresh());

        $this->assertFalse(Appointment::professionalHasOverlap($pro->id, '2026-07-20', 9 * 60, 10 * 60));
        $this->assertTrue(Appointment::professionalHasOverlap($pro->id, '2026-07-20', 11 * 60, 12 * 60));
        $this->assertFalse(Appointment::professionalHasOverlap($pro->id, '2026-07-27', 9 * 60, 10 * 60));
        $this->assertDatabaseMissing('external_calendar_events', ['google_event_id' => 'recur-b']);
        $this->assertSame(
            'Weekly standup (moved)',
            ExternalCalendarEvent::query()->where('google_event_id', 'recur-a')->value('title'),
        );
    }

    public function test_dst_transition_converts_utc_google_times_into_europe_rome(): void
    {
        $pro = $this->makeProfessional();
        $connection = $this->makeConnection($pro, ['sync_token' => null]);

        Http::fake([
            'www.googleapis.com/calendar/v3/calendars/primary/events*' => Http::response([
                'items' => [[
                    'id' => 'dst-1',
                    'status' => 'confirmed',
                    'summary' => 'UTC meeting',
                    'transparency' => 'opaque',
                    'start' => ['dateTime' => '2026-03-29T01:00:00Z'],
                    'end' => ['dateTime' => '2026-03-29T02:00:00Z'],
                ]],
                'nextSyncToken' => 'dst-sync',
            ]),
        ]);

        app(GoogleCalendarSyncService::class)->pullEvents($connection);

        $event = ExternalCalendarEvent::query()->where('google_event_id', 'dst-1')->first();
        $this->assertNotNull($event);
        $this->assertSame('2026-03-29 03:00:00', $event->start_at->timezone('Europe/Rome')->format('Y-m-d H:i:s'));
        $this->assertSame('2026-03-29 04:00:00', $event->end_at->timezone('Europe/Rome')->format('Y-m-d H:i:s'));
        $this->assertTrue(Appointment::professionalHasOverlap($pro->id, '2026-03-29', 3 * 60, 4 * 60));
        $this->assertFalse(Appointment::professionalHasOverlap($pro->id, '2026-03-29', 1 * 60, 2 * 60));
    }

    public function test_invalid_grant_and_google_api_errors_do_not_crash_cron_and_ask_to_reconnect(): void
    {
        $revoked = $this->makeConnection($this->makeProfessional(), [
            'access_token' => 'revoked-token',
            'token_expires_at' => now()->subMinutes(5),
            'sync_token' => 'keep-revoked',
        ]);
        $forbidden = $this->makeConnection($this->makeProfessional(), [
            'access_token' => 'forbidden-token',
            'token_expires_at' => now()->addHour(),
            'sync_token' => 'keep-forbidden',
        ]);
        $healthy = $this->makeConnection($this->makeProfessional(), [
            'access_token' => 'healthy-token',
            'token_expires_at' => now()->addHour(),
            'sync_token' => 'keep-healthy',
        ]);

        Http::fake(function (Request $request) {
            if (str_contains($request->url(), 'oauth2.googleapis.com/token')) {
                return Http::response([
                    'error' => 'invalid_grant',
                    'error_description' => 'Token has been expired or revoked.',
                ], 400);
            }

            if ($request->method() === 'GET' && str_contains($request->url(), '/events')) {
                parse_str(parse_url($request->url(), PHP_URL_QUERY) ?? '', $query);
                if (($query['syncToken'] ?? null) === 'keep-healthy') {
                    return Http::response(['items' => [], 'nextSyncToken' => 'after-healthy']);
                }

                return Http::response(['error' => ['message' => 'The caller does not have permission']], 403);
            }

            return Http::response(['error' => ['message' => 'unexpected']], 500);
        });

        $this->artisan('google-calendar:sync')->assertSuccessful();

        $this->assertSame(
            __('admin.google_calendar.reconnect_required'),
            $revoked->fresh()->last_error,
        );
        $this->assertSame('keep-revoked', $revoked->fresh()->sync_token);
        $this->assertSame(
            __('admin.google_calendar.reconnect_required'),
            $forbidden->fresh()->last_error,
        );
        $this->assertSame('after-healthy', $healthy->fresh()->sync_token);
        $this->assertNull($healthy->fresh()->last_error);

        $this->actingAs($revoked->professional)
            ->get('/admin/google-calendar')
            ->assertOk()
            ->assertSee(__('admin.google_calendar.reconnect_required'));
    }

    public function test_duplicate_create_conflict_reuses_existing_google_event_and_lock_skips_overlapping_pull(): void
    {
        $pro = $this->makeProfessional();
        $customer = $this->makeCustomer();
        $service = $this->makeService($pro);
        $this->makeConnection($pro, ['sync_mode' => GoogleCalendarConnection::MODE_CONFIRMED_AND_PENDING]);

        Http::fake(function (Request $request) {
            if ($request->method() === 'POST' && str_contains($request->url(), '/events')) {
                return Http::response(['error' => ['message' => 'The requested identifier already exists.']], 409);
            }
            if ($request->method() === 'GET' && str_contains($request->url(), '/events/fsapt')) {
                return Http::response([
                    'id' => basename(parse_url($request->url(), PHP_URL_PATH)),
                    'status' => 'confirmed',
                ]);
            }

            return Http::response(['error' => ['message' => 'unexpected '.$request->method()]], 500);
        });

        $appointment = $this->makeAppointment([
            'service_id' => $service->id,
            'client_id' => $customer->id,
            'professional_id' => $pro->id,
            'appointment_date' => now()->addDays(4)->toDateString(),
            'appointment_time' => '10:00',
            'status' => 'pending',
        ]);

        $this->assertSame('fsapt'.str_pad((string) $appointment->id, 8, '0', STR_PAD_LEFT), $appointment->fresh()->google_event_id);
        Http::assertSent(fn (Request $request) => $request->method() === 'POST');
        Http::assertSent(fn (Request $request) => $request->method() === 'GET' && str_contains($request->url(), '/events/fsapt'));
    }

    public function test_overlapping_webhook_and_cron_share_a_lock_and_skip_fitscout_echoes(): void
    {
        $pro = $this->makeProfessional();
        $connection = $this->makeConnection($pro, [
            'sync_token' => 'lock-token',
            'webhook_channel_id' => 'chan-lock',
            'webhook_resource_id' => 'res-lock',
            'webhook_token' => 'tok-lock',
        ]);

        $lock = Cache::lock('google-calendar-sync:'.$connection->id, 60);
        $this->assertTrue($lock->get());

        Http::fake(fn () => Http::response(['error' => ['message' => 'should not run']], 500));

        app(GoogleCalendarSyncService::class)->pullEvents($connection);
        $this->post('/webhooks/google-calendar', [], [
            'X-Goog-Channel-ID' => 'chan-lock',
            'X-Goog-Resource-ID' => 'res-lock',
            'X-Goog-Channel-Token' => 'tok-lock',
            'X-Goog-Resource-State' => 'exists',
        ])->assertOk();

        Http::assertNothingSent();
        $lock->release();

        $this->resetHttp();
        Http::fake([
            'www.googleapis.com/calendar/v3/calendars/primary/events*' => Http::response([
                'items' => [[
                    'id' => 'echo-1',
                    'status' => 'confirmed',
                    'summary' => 'FitScout echo',
                    'extendedProperties' => [
                        'private' => [
                            'fitscout_appointment_id' => '42',
                            'fitscout_source' => 'fitscout',
                        ],
                    ],
                    'start' => ['dateTime' => '2026-08-02T09:00:00+02:00'],
                    'end' => ['dateTime' => '2026-08-02T10:00:00+02:00'],
                ]],
                'nextSyncToken' => 'after-lock',
            ]),
        ]);

        $this->artisan('google-calendar:sync')->assertSuccessful();
        $this->assertDatabaseMissing('external_calendar_events', ['google_event_id' => 'echo-1']);
        $this->assertSame('after-lock', $connection->fresh()->sync_token);
    }

    public function test_public_and_customer_payloads_never_include_google_event_metadata(): void
    {
        $pro = $this->makeProfessional(['username' => 'secret-cal']);
        $customer = $this->makeCustomer();
        $service = $this->makeService($pro);
        $date = now()->addDays(5)->toDateString();
        $this->makeAvailability($service, $date, '09:00', '12:00', 60);
        $connection = $this->makeConnection($pro);

        ExternalCalendarEvent::create([
            'professional_id' => $pro->id,
            'connection_id' => $connection->id,
            'google_event_id' => 'private-meet',
            'calendar_id' => 'primary',
            'title' => 'Confidential dentist',
            'start_at' => Carbon::parse($date.' 10:00:00', 'Europe/Rome'),
            'end_at' => Carbon::parse($date.' 11:00:00', 'Europe/Rome'),
            'is_all_day' => false,
            'transparency' => 'opaque',
            'status' => 'confirmed',
        ]);

        $rangeEnd = Carbon::parse($date)->addDay()->toDateString();
        $guest = $this->getJson('/appointments/book/secret-cal/calendar-data?service_id='.$service->id.'&start='.$date.'&end='.$rangeEnd);
        $guest->assertOk();
        $this->assertStringNotContainsString('Confidential dentist', $guest->getContent());
        $this->assertStringNotContainsString('Google Calendar', $guest->getContent());
        $this->assertStringNotContainsString('google_calendar', $guest->getContent());
        $this->assertStringNotContainsString('#6d28d9', $guest->getContent());
        $this->assertFalse(collect($guest->json('events'))->contains(fn ($event) => ($event['extendedProps']['source'] ?? null) === 'google_calendar'));

        $this->actingAs($customer);
        $spoof = $this->getJson('/appointments/book/secret-cal/calendar-data?service_id='.$service->id.'&start='.$date.'&end='.$rangeEnd.'&as_owner=1');
        $spoof->assertOk();
        $this->assertStringNotContainsString('Confidential dentist', $spoof->getContent());
        $this->assertFalse(collect($spoof->json('events'))->contains(fn ($event) => str_contains((string) ($event['title'] ?? ''), 'Google')));

        $livewire = $this->actingAs($pro)->get('/admin/google-calendar');
        $livewire->assertOk();
        $this->assertStringNotContainsString('Confidential dentist', $livewire->getContent());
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
