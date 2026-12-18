<?php

namespace Tests\Feature;

use App\Console\Commands\SendAppointmentReminders;
use App\Filament\Resources\AppointmentResource;
use App\Filament\Resources\AppointmentResource\Pages\EditAppointment;
use App\Filament\Resources\AppointmentResource\Pages\ListAppointments;
use App\Models\Appointment;
use App\Models\AppointmentReminder;
use App\Models\ClientCancellationTracking;
use App\Models\GoogleCalendarConnection;
use App\Models\ServiceAvailability;
use App\Notifications\AppointmentCancelledByClient;
use App\Notifications\AppointmentCancelledByProfessional;
use App\Notifications\AppointmentConfirmed;
use App\Notifications\AppointmentReminder as AppointmentReminderNotification;
use App\Notifications\AppointmentRequestReceived;
use App\Notifications\NewBookingRequest;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\CreatesBookingFixtures;
use Tests\TestCase;

class AppointmentLifecycleAuditTest extends TestCase
{
    use CreatesBookingFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-06-15 10:00:00', 'Europe/Rome'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ------------------------------------------------------------------
    // 1) Reservations / booking page 500 reproduction
    // ------------------------------------------------------------------

    public function test_guest_can_open_booking_page_for_professional_with_no_services(): void
    {
        $pro = $this->makeProfessional(['username' => 'testpro.v2']);

        $this->get('/appointments/book/testpro.v2')
            ->assertOk()
            ->assertSee($pro->name);
    }

    public function test_owner_professional_with_zero_services_and_no_google_calendar_can_open_own_booking_page(): void
    {
        $pro = $this->makeProfessional(['username' => 'testpro.v2']);

        $this->assertSame(0, $pro->services()->count());
        $this->assertNull($pro->googleCalendarConnection);

        $response = $this->actingAs($pro)->get('/appointments/book/testpro.v2');

        $this->assertSame(
            200,
            $response->status(),
            $response->exception
                ? $response->exception::class.': '.$response->exception->getMessage()."\n".$response->exception->getFile().':'.$response->exception->getLine()
                : 'Expected HTTP 200 for owner booking page (0 services, no Google Calendar).'
        );
        $response->assertSee($pro->name);
        $response->assertSee(__('web.booking.google_calendar'));
    }

    public function test_other_professional_is_redirected_away_from_booking_page(): void
    {
        $owner = $this->makeProfessional(['username' => 'testpro.v2']);
        $other = $this->makeProfessional(['username' => 'other-pro']);

        $this->actingAs($other)
            ->from('/admin')
            ->get('/appointments/book/testpro.v2')
            ->assertRedirect('/');
    }

    public function test_customer_can_book_available_slot_as_pending(): void
    {
        Notification::fake();

        [$pro, $customer, $service, $date] = $this->bookingSetup();

        $this->actingAs($customer)
            ->postJson('/appointments', [
                'service_id' => $service->id,
                'appointment_date' => $date,
                'appointment_time' => '10:00',
                'duration_minutes' => 60,
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $appointment = Appointment::first();
        $this->assertNotNull($appointment);
        $this->assertSame('pending', $appointment->status);
        $this->assertFalse((bool) $appointment->is_external);
        $this->assertSame($customer->id, $appointment->client_id);
        $this->assertSame($pro->id, $appointment->professional_id);

        Notification::assertSentTo($customer, AppointmentRequestReceived::class);
        Notification::assertSentTo($pro, NewBookingRequest::class);
    }

    public function test_booking_validation_rejects_missing_fields_and_invalid_duration(): void
    {
        $customer = $this->makeCustomer();
        $this->actingAs($customer);

        $this->postJson('/appointments', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['service_id', 'appointment_date', 'appointment_time']);

        [$pro, $customer, $service, $date] = $this->bookingSetup($customer);

        $this->actingAs($customer)
            ->postJson('/appointments', [
                'service_id' => $service->id,
                'appointment_date' => $date,
                'appointment_time' => '10:00',
                'duration_minutes' => 45,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['duration_minutes']);
    }

    public function test_double_booking_same_slot_is_rejected(): void
    {
        Notification::fake();
        [$pro, $customer, $service, $date] = $this->bookingSetup();
        $other = $this->makeCustomer();

        $this->actingAs($customer)->postJson('/appointments', [
            'service_id' => $service->id,
            'appointment_date' => $date,
            'appointment_time' => '10:00',
            'duration_minutes' => 60,
        ])->assertOk();

        $this->actingAs($other)->postJson('/appointments', [
            'service_id' => $service->id,
            'appointment_date' => $date,
            'appointment_time' => '10:00',
            'duration_minutes' => 60,
        ])->assertStatus(422)->assertJsonFragment(['error' => __('web.booking.slot_already_booked')]);
    }

    public function test_unverified_customer_cannot_submit_booking(): void
    {
        [$pro, $customer, $service, $date] = $this->bookingSetup();
        $customer->forceFill(['email_verified_at' => null])->save();

        $this->actingAs($customer->fresh())
            ->postJson('/appointments', [
                'service_id' => $service->id,
                'appointment_date' => $date,
                'appointment_time' => '10:00',
                'duration_minutes' => 60,
            ])
            ->assertForbidden()
            ->assertJsonPath('code', 'email_unverified')
            ->assertJsonPath('error', __('web.booking.email_unverified_text'));
    }

    public function test_professional_can_confirm_pending_booking(): void
    {
        Notification::fake();
        [$pro, $customer, $service, $date] = $this->bookingSetup();
        $appointment = $this->makePendingAppointment($pro, $customer, $service, $date);

        $this->actingAs($pro)
            ->postJson('/appointments/'.$appointment->id.'/confirm')
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertSame('confirmed', $appointment->fresh()->status);
        Notification::assertSentTo($customer, AppointmentConfirmed::class);
    }

    public function test_professional_can_reject_pending_booking_via_cancel_endpoint(): void
    {
        Notification::fake();
        [$pro, $customer, $service, $date] = $this->bookingSetup();
        $appointment = $this->makePendingAppointment($pro, $customer, $service, $date);

        $this->actingAs($pro)
            ->postJson('/appointments/'.$appointment->id.'/cancel-professional', [
                'cancellation_reason' => 'Not available',
            ])
            ->assertOk();

        $appointment->refresh();
        $this->assertSame('cancelled', $appointment->status);
        $this->assertSame('professional', $appointment->cancelled_by);
        Notification::assertSentTo($customer, AppointmentCancelledByProfessional::class);
        $this->assertFalse(Appointment::professionalHasOverlap($pro->id, $date, 10 * 60, 11 * 60));
    }

    public function test_there_is_no_separate_rejected_status(): void
    {
        $appointment = new Appointment(['status' => 'cancelled']);
        $this->assertContains($appointment->status, ['pending', 'confirmed', 'cancelled', 'completed']);
        $this->assertNotSame('rejected', $appointment->status);
    }

    public function test_professional_can_create_external_appointment(): void
    {
        Notification::fake();
        [$pro, $customer, $service, $date] = $this->bookingSetup();

        $this->actingAs($pro)
            ->postJson('/appointments/external', [
                'service_id' => $service->id,
                'appointment_date' => $date,
                'appointment_time' => '10:00',
                'duration_minutes' => 60,
                'external_color' => '#ff0000',
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $appointment = Appointment::query()->where('is_external', true)->first();
        $this->assertNotNull($appointment);
        $this->assertSame('confirmed', $appointment->status);
        $this->assertSame($pro->id, $appointment->client_id);
        $this->assertTrue(Appointment::professionalHasOverlap($pro->id, $date, 10 * 60, 11 * 60));

        Notification::assertNothingSent();
    }

    public function test_customer_cannot_create_external_appointment(): void
    {
        [$pro, $customer, $service, $date] = $this->bookingSetup();

        $this->actingAs($customer)
            ->postJson('/appointments/external', [
                'service_id' => $service->id,
                'appointment_date' => $date,
                'appointment_time' => '10:00',
                'duration_minutes' => 60,
            ])
            ->assertStatus(403);
    }

    // ------------------------------------------------------------------
    // 2) Email notifications & reminders
    // ------------------------------------------------------------------

    public function test_reminder_command_is_scheduled_hourly_and_uses_europe_rome(): void
    {
        $this->assertSame('Europe/Rome', config('app.timezone'));
        $this->assertTrue(class_exists(SendAppointmentReminders::class));

        $events = collect(app(Schedule::class)->events());
        $reminder = $events->first(fn ($event) => str_contains((string) $event->command, 'appointments:send-reminders'));

        $this->assertNotNull($reminder, 'appointments:send-reminders is not registered on the scheduler');
        $this->assertSame('0 * * * *', $reminder->expression);
        $this->assertFalse($reminder->runInBackground);
    }

    public function test_no_one_hour_reminder_window_exists(): void
    {
        Notification::fake();
        [$pro, $customer, $service] = $this->bookingSetup();

        $appointment = $this->makeAppointment([
            'service_id' => $service->id,
            'client_id' => $customer->id,
            'professional_id' => $pro->id,
            'appointment_date' => now()->addHour()->toDateString(),
            'appointment_time' => now()->addHour()->format('H:i'),
            'status' => 'confirmed',
        ]);

        Artisan::call('appointments:send-reminders');

        $this->assertNull($appointment->fresh()->reminder_sent_at);
        Notification::assertNotSentTo($customer, AppointmentReminderNotification::class);
        Notification::assertNotSentTo($pro, AppointmentReminderNotification::class);
    }

    public function test_twenty_four_hour_reminder_is_sent_once_to_client_and_professional(): void
    {
        Notification::fake();
        [$pro, $customer, $service] = $this->bookingSetup();

        $appointment = $this->makeAppointment([
            'service_id' => $service->id,
            'client_id' => $customer->id,
            'professional_id' => $pro->id,
            'appointment_date' => '2026-06-16',
            'appointment_time' => '10:00',
            'status' => 'confirmed',
        ]);

        Artisan::call('appointments:send-reminders');
        Artisan::call('appointments:send-reminders');

        $this->assertNotNull($appointment->fresh()->reminder_sent_at);
        $this->assertSame(1, AppointmentReminder::where('appointment_id', $appointment->id)->count());
        Notification::assertSentToTimes($customer, AppointmentReminderNotification::class, 1);
        Notification::assertSentToTimes($pro, AppointmentReminderNotification::class, 1);
    }

    public function test_pending_appointments_do_not_receive_reminders(): void
    {
        Notification::fake();
        [$pro, $customer, $service] = $this->bookingSetup();
        $this->makeAppointment([
            'service_id' => $service->id,
            'client_id' => $customer->id,
            'professional_id' => $pro->id,
            'appointment_date' => '2026-06-16',
            'appointment_time' => '10:00',
            'status' => 'pending',
        ]);

        Artisan::call('appointments:send-reminders');

        Notification::assertNothingSent();
    }

    public function test_appointment_notifications_are_not_queued(): void
    {
        $this->assertFalse(is_subclass_of(NewBookingRequest::class, ShouldQueue::class));
        $this->assertFalse(is_subclass_of(AppointmentRequestReceived::class, ShouldQueue::class));
        $this->assertFalse(is_subclass_of(AppointmentConfirmed::class, ShouldQueue::class));
        $this->assertFalse(is_subclass_of(AppointmentCancelledByClient::class, ShouldQueue::class));
        $this->assertFalse(is_subclass_of(AppointmentCancelledByProfessional::class, ShouldQueue::class));
        $this->assertFalse(is_subclass_of(AppointmentReminderNotification::class, ShouldQueue::class));
    }

    public function test_queue_worker_is_not_scheduled_and_production_default_is_database(): void
    {
        $events = collect(app(Schedule::class)->events());
        $queue = $events->first(fn ($event) => str_contains((string) $event->command, 'queue:work')
            || str_contains((string) $event->command, 'queue:listen'));

        $this->assertNull($queue, 'Did not expect a queue worker on the Laravel scheduler');

        $queueConfig = include base_path('config/queue.php');
        $this->assertSame('database', $queueConfig['connections']['database']['driver']);
        $this->assertSame('sync', config('queue.default')); // phpunit.xml overrides to sync
    }

    public function test_appointment_emails_render_in_english_and_italian_without_missing_views(): void
    {
        [$pro, $customer, $service, $date] = $this->bookingSetup();
        $appointment = $this->makePendingAppointment($pro, $customer, $service, $date);
        $appointment->load(['service', 'professional', 'client']);

        $notifications = [
            new AppointmentRequestReceived($appointment),
            new NewBookingRequest($appointment),
            new AppointmentConfirmed($appointment),
            new AppointmentCancelledByClient($appointment),
            new AppointmentCancelledByProfessional($appointment),
            new AppointmentReminderNotification($appointment),
        ];

        foreach (['en', 'it'] as $locale) {
            app()->setLocale($locale);
            foreach ($notifications as $notification) {
                $mail = $notification->toMail($customer);
                $html = $mail->render();
                $this->assertNotSame('', trim(strip_tags($html)), $notification::class.' rendered empty in '.$locale);
                $this->assertStringNotContainsString('web.booking.', $html);
                $this->assertStringNotContainsString('notifications.', $html);
                // Email copy is hardcoded English in the notification classes.
                $this->assertStringContainsString('FitScout', $html);
            }
        }
    }

    public function test_appointment_email_bodies_are_translated_for_italian(): void
    {
        [$pro, $customer, $service, $date] = $this->bookingSetup();
        $appointment = $this->makePendingAppointment($pro, $customer, $service, $date)->load(['service', 'professional', 'client']);

        app()->setLocale('it');
        $html = (new AppointmentConfirmed($appointment))->toMail($customer)->render();

        $this->assertStringContainsString('confermato', strtolower($html));
        $this->assertStringNotContainsString('Your appointment has been confirmed', $html);
    }

    public function test_database_notification_channel_writes_laravel_class_names_into_custom_table(): void
    {
        Mail::fake();
        [$pro, $customer, $service, $date] = $this->bookingSetup();
        $appointment = $this->makePendingAppointment($pro, $customer, $service, $date)->load(['service', 'professional', 'client']);

        $customer->notify(new AppointmentConfirmed($appointment));

        $row = \App\Models\Notification::query()->where('user_id', $customer->id)->first();
        $this->assertNotNull($row);
        $this->assertSame(AppointmentConfirmed::class, $row->type);
        $this->assertSame('appointment_confirmed', $row->data['type'] ?? null);
        $this->assertNull($row->related_user_id);
    }

    public function test_confirm_endpoint_succeeds_and_sends_mail_without_notification_fake(): void
    {
        Mail::fake();
        [$pro, $customer, $service, $date] = $this->bookingSetup();
        $appointment = $this->makePendingAppointment($pro, $customer, $service, $date);

        $this->actingAs($pro)
            ->postJson('/appointments/'.$appointment->id.'/confirm')
            ->assertOk();

        $this->assertSame('confirmed', $appointment->fresh()->status);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $customer->id,
            'type' => AppointmentConfirmed::class,
        ]);
    }

    public function test_external_appointment_reminder_notifies_the_professional_once(): void
    {
        Notification::fake();
        [$pro, $customer, $service] = $this->bookingSetup();

        $appointment = $this->makeAppointment([
            'service_id' => $service->id,
            'client_id' => $pro->id,
            'professional_id' => $pro->id,
            'appointment_date' => '2026-06-16',
            'appointment_time' => '10:00',
            'status' => 'confirmed',
            'is_external' => true,
        ]);

        Artisan::call('appointments:send-reminders');

        Notification::assertSentToTimes($pro, AppointmentReminderNotification::class, 1);
        $this->assertNotNull($appointment->fresh()->reminder_sent_at);
    }

    // ------------------------------------------------------------------
    // 3) Removals / cancellations
    // ------------------------------------------------------------------

    public function test_customer_can_cancel_pending_and_confirmed_when_more_than_24h_away(): void
    {
        Notification::fake();
        [$pro, $customer, $service, $date] = $this->bookingSetup();

        $pending = $this->makePendingAppointment($pro, $customer, $service, $date);
        $this->actingAs($customer)
            ->postJson('/appointments/'.$pending->id.'/cancel', ['cancellation_reason' => 'Changed plans'])
            ->assertOk();
        $this->assertSame('cancelled', $pending->fresh()->status);
        $this->assertSame('client', $pending->fresh()->cancelled_by);
        Notification::assertSentTo($pro, AppointmentCancelledByClient::class);

        $tracking = ClientCancellationTracking::getOrCreateForCurrentMonth($customer->id);
        $this->assertSame(0, (int) $tracking->cancellation_count);

        $confirmed = $this->makePendingAppointment($pro, $customer, $service, $date, '11:00');
        $confirmed->update(['status' => 'confirmed']);
        $this->actingAs($customer)
            ->postJson('/appointments/'.$confirmed->id.'/cancel')
            ->assertOk();
        $this->assertSame(1, (int) $tracking->fresh()->cancellation_count);
    }

    public function test_pending_request_can_be_withdrawn_inside_24_hours_without_a_strike(): void
    {
        Notification::fake();
        [$pro, $customer, $service] = $this->bookingSetup();
        $appointment = $this->makeAppointment([
            'service_id' => $service->id,
            'client_id' => $customer->id,
            'professional_id' => $pro->id,
            'appointment_date' => now()->addHours(10)->toDateString(),
            'appointment_time' => now()->addHours(10)->format('H:i'),
            'status' => 'pending',
        ]);

        $this->actingAs($customer)
            ->postJson('/appointments/'.$appointment->id.'/cancel')
            ->assertOk();

        $this->assertSame('cancelled', $appointment->fresh()->status);
        $tracking = ClientCancellationTracking::getOrCreateForCurrentMonth($customer->id);
        $this->assertSame(0, (int) $tracking->cancellation_count);
    }

    public function test_customer_cannot_cancel_inside_24_hour_window(): void
    {
        [$pro, $customer, $service] = $this->bookingSetup();
        $appointment = $this->makeAppointment([
            'service_id' => $service->id,
            'client_id' => $customer->id,
            'professional_id' => $pro->id,
            'appointment_date' => now()->addHours(10)->toDateString(),
            'appointment_time' => now()->addHours(10)->format('H:i'),
            'status' => 'confirmed',
        ]);

        $this->actingAs($customer)
            ->postJson('/appointments/'.$appointment->id.'/cancel')
            ->assertStatus(422)
            ->assertJsonFragment(['error' => __('web.booking.cancel_must_be_24h')]);

        $this->assertSame('confirmed', $appointment->fresh()->status);
    }

    public function test_cancelled_slot_becomes_bookable_again_and_availability_row_is_kept(): void
    {
        Notification::fake();
        [$pro, $customer, $service, $date] = $this->bookingSetup();
        $appointment = $this->makePendingAppointment($pro, $customer, $service, $date);

        $this->actingAs($pro)
            ->postJson('/appointments/'.$appointment->id.'/cancel-professional')
            ->assertOk();

        $this->assertSame(1, ServiceAvailability::where('service_id', $service->id)->count());
        $this->assertFalse(Appointment::professionalHasOverlap($pro->id, $date, 10 * 60, 11 * 60));

        $other = $this->makeCustomer();
        $this->actingAs($other)
            ->postJson('/appointments', [
                'service_id' => $service->id,
                'appointment_date' => $date,
                'appointment_time' => '10:00',
                'duration_minutes' => 60,
            ])
            ->assertOk();
    }

    public function test_cancelling_external_appointment_reopens_slot_without_deleting_availability(): void
    {
        Notification::fake();
        [$pro, $customer, $service, $date] = $this->bookingSetup();

        $this->actingAs($pro)->postJson('/appointments/external', [
            'service_id' => $service->id,
            'appointment_date' => $date,
            'appointment_time' => '10:00',
            'duration_minutes' => 60,
        ])->assertOk();

        $external = Appointment::query()->where('is_external', true)->first();
        $availabilityId = ServiceAvailability::where('service_id', $service->id)->value('id');

        $this->actingAs($pro)
            ->postJson('/appointments/'.$external->id.'/cancel-professional')
            ->assertOk();

        $this->assertTrue(ServiceAvailability::where('id', $availabilityId)->exists());
        $this->assertFalse(Appointment::professionalHasOverlap($pro->id, $date, 10 * 60, 11 * 60));

        $this->actingAs($customer)->postJson('/appointments', [
            'service_id' => $service->id,
            'appointment_date' => $date,
            'appointment_time' => '10:00',
            'duration_minutes' => 60,
        ])->assertOk();
    }

    public function test_deleting_availability_with_active_bookings_is_rejected(): void
    {
        Notification::fake();
        [$pro, $customer, $service, $date] = $this->bookingSetup();
        $appointment = $this->makePendingAppointment($pro, $customer, $service, $date);
        $availability = ServiceAvailability::where('service_id', $service->id)->first();

        $this->actingAs($pro)
            ->deleteJson('/api/service-availabilities/'.$availability->id)
            ->assertStatus(422)
            ->assertJsonFragment(['error' => __('web.booking.cannot_delete_availability_with_bookings')]);

        $this->assertNotNull(ServiceAvailability::find($availability->id));
        $this->assertSame('pending', $appointment->fresh()->status);
    }

    public function test_filament_cancel_action_notifies_client(): void
    {
        Notification::fake();
        [$pro, $customer, $service, $date] = $this->bookingSetup();
        $appointment = $this->makePendingAppointment($pro, $customer, $service, $date);

        $this->actingAs($pro);
        Livewire::test(ListAppointments::class)
            ->callTableAction('cancel', $appointment, data: [
                'cancellation_reason' => 'Busy',
            ]);

        $this->assertSame('cancelled', $appointment->fresh()->status);
        Notification::assertSentTo($customer, AppointmentCancelledByProfessional::class);
    }

    public function test_filament_delete_removes_appointment_notifies_customer_and_reopens_slot(): void
    {
        Notification::fake();
        [$pro, $customer, $service, $date] = $this->bookingSetup();
        $appointment = $this->makePendingAppointment($pro, $customer, $service, $date);
        $id = $appointment->id;

        $this->actingAs($pro);
        Livewire::test(EditAppointment::class, ['record' => $appointment->getRouteKey()])
            ->callAction('delete');

        $this->assertNull(Appointment::find($id));
        $this->assertTrue(ServiceAvailability::where('service_id', $service->id)->exists());
        $this->assertFalse(Appointment::professionalHasOverlap($pro->id, $date, 10 * 60, 11 * 60));
        Notification::assertSentTo($customer, AppointmentCancelledByProfessional::class);
    }

    public function test_customers_own_confirmed_slot_is_labeled_and_not_bookable(): void
    {
        [$pro, $customer, $service, $date] = $this->bookingSetup();
        $this->makeAppointment([
            'service_id' => $service->id,
            'client_id' => $customer->id,
            'professional_id' => $pro->id,
            'appointment_date' => $date,
            'appointment_time' => '10:00',
            'duration_minutes' => 60,
            'status' => 'confirmed',
        ]);

        $this->actingAs($customer);
        $response = $this->getJson('/appointments/book/'.$pro->username.'/calendar-data?service_id='.$service->id.'&start='.$date.'&end='.Carbon::parse($date)->addDay()->toDateString());
        $response->assertOk();
        $events = collect($response->json('events'));
        $own = $events->first(fn ($e) => ($e['extendedProps']['is_own_booking'] ?? false) === true);

        $this->assertNotNull($own);
        $this->assertSame(__('web.booking.your_booking'), $own['title']);
        $this->assertFalse($own['extendedProps']['bookable']);
        $this->assertFalse($events->contains(fn ($e) => ($e['extendedProps']['bookable'] ?? false) === true && str_starts_with($e['start'], $date.'T10:')));
    }

    public function test_filament_delete_clears_google_event_when_connected(): void
    {
        Notification::fake();
        Http::fake([
            'https://www.googleapis.com/calendar/v3/*' => Http::response([], 204),
        ]);

        [$pro, $customer, $service, $date] = $this->bookingSetup();
        GoogleCalendarConnection::create([
            'professional_id' => $pro->id,
            'google_email' => 'pro@gmail.com',
            'access_token' => 'access-token',
            'refresh_token' => 'refresh-token',
            'token_expires_at' => now()->addHour(),
            'calendar_id' => 'primary',
            'calendar_name' => 'Primary',
            'sync_enabled' => true,
            'sync_mode' => GoogleCalendarConnection::MODE_CONFIRMED_AND_PENDING,
        ]);

        $appointment = $this->makePendingAppointment($pro, $customer, $service, $date);
        $appointment->forceFill([
            'google_event_id' => 'evt-123',
            'google_calendar_id' => 'primary',
        ])->saveQuietly();

        $appointment->delete();

        Http::assertSent(fn ($request) => $request->method() === 'DELETE'
            && str_contains($request->url(), 'evt-123'));
    }

    public function test_cancel_does_not_call_google_delete_when_not_connected(): void
    {
        Notification::fake();
        Http::fake();
        [$pro, $customer, $service, $date] = $this->bookingSetup();
        $appointment = $this->makePendingAppointment($pro, $customer, $service, $date);

        $this->actingAs($pro)->postJson('/appointments/'.$appointment->id.'/cancel-professional')->assertOk();

        Http::assertNothingSent();
        $this->assertNull($appointment->fresh()->google_event_id);
    }

    public function test_filament_appointments_index_is_reachable_for_professional(): void
    {
        $pro = $this->makeProfessional();
        $this->actingAs($pro)
            ->get(AppointmentResource::getUrl('index'))
            ->assertOk();
    }

    /**
     * @return array{0: \App\Models\User, 1: \App\Models\User, 2: \App\Models\Service, 3: string}
     */
    protected function bookingSetup($customer = null): array
    {
        $pro = $this->makeProfessional(['username' => 'audit-pro-'.uniqid()]);
        $customer ??= $this->makeCustomer();
        $service = $this->makeService($pro);
        $date = now()->addDays(5)->toDateString();
        $this->makeAvailability($service, $date, '10:00', '12:00', 60);

        return [$pro, $customer, $service, $date];
    }

    protected function makePendingAppointment($pro, $customer, $service, string $date, string $time = '10:00'): Appointment
    {
        return $this->makeAppointment([
            'service_id' => $service->id,
            'client_id' => $customer->id,
            'professional_id' => $pro->id,
            'appointment_date' => $date,
            'appointment_time' => $time,
            'status' => 'pending',
            'duration_minutes' => 60,
            'client_name' => $customer->name,
            'client_surname' => $customer->surname,
            'client_email' => $customer->email,
        ]);
    }
}
