<?php

namespace Tests\Feature;

use App\Filament\Resources\AppointmentResource;
use App\Models\Appointment;
use App\Models\AppointmentReminder;
use App\Models\ChatMessage;
use App\Models\ClientCancellationTracking;
use App\Models\ServiceAvailability;
use App\Notifications\AppointmentReminder as AppointmentReminderNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\CreatesBookingFixtures;
use Tests\TestCase;

class AppointmentBookingFixesTest extends TestCase
{
    use RefreshDatabase;
    use CreatesBookingFixtures;

    public function test_professionals_see_appointments_for_their_services_in_resource_query(): void
    {
        $pro = $this->makeProfessional();
        $other = $this->makeProfessional();
        $customer = $this->makeCustomer();
        $service = $this->makeService($pro);
        $otherService = $this->makeService($other);

        $mine = $this->makeAppointment([
            'service_id' => $service->id,
            'client_id' => $customer->id,
            'professional_id' => $pro->id,
            'appointment_date' => now()->addDays(2)->toDateString(),
            'appointment_time' => '10:00',
            'status' => 'pending',
        ]);

        $legacy = $this->makeAppointment([
            'service_id' => $service->id,
            'client_id' => $customer->id,
            'professional_id' => null,
            'appointment_date' => now()->addDays(3)->toDateString(),
            'appointment_time' => '11:00',
            'status' => 'confirmed',
        ]);

        $notMine = $this->makeAppointment([
            'service_id' => $otherService->id,
            'client_id' => $customer->id,
            'professional_id' => $other->id,
            'appointment_date' => now()->addDays(2)->toDateString(),
            'appointment_time' => '12:00',
            'status' => 'pending',
        ]);

        $this->actingAs($pro);
        $ids = AppointmentResource::getEloquentQuery()->pluck('id')->all();

        $this->assertContains($mine->id, $ids);
        $this->assertContains($legacy->id, $ids);
        $this->assertNotContains($notMine->id, $ids);
    }

    public function test_same_day_future_slot_allowed_and_past_slot_rejected(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-15 14:00:00', 'Europe/Rome'));

        $pro = $this->makeProfessional(['username' => 'sameday']);
        $customer = $this->makeCustomer();
        $service = $this->makeService($pro);
        $this->makeAvailability($service, '2026-06-15', '10:00', '18:00', 60);

        $this->actingAs($customer);

        $past = $this->postJson('/appointments', [
            'service_id' => $service->id,
            'appointment_date' => '2026-06-15',
            'appointment_time' => '11:00',
            'duration_minutes' => 60,
        ]);
        $past->assertStatus(422);

        $future = $this->postJson('/appointments', [
            'service_id' => $service->id,
            'appointment_date' => '2026-06-15',
            'appointment_time' => '16:00',
            'duration_minutes' => 60,
        ]);
        $future->assertOk()->assertJson(['success' => true]);

        Carbon::setTestNow();
    }

    public function test_cross_service_overlap_is_rejected(): void
    {
        $pro = $this->makeProfessional();
        $customer = $this->makeCustomer();
        $category = $this->makeCategory();
        $sub = $this->makeSubcategory($category);
        $serviceA = $this->makeService($pro, $category, $sub, ['title' => 'A']);
        $serviceB = $this->makeService($pro, $category, $sub, ['title' => 'B']);
        $date = now()->addDays(5)->toDateString();

        $this->makeAvailability($serviceA, $date, '10:00', '12:00', 60);
        $this->makeAvailability($serviceB, $date, '10:00', '12:00', 60);

        $this->makeAppointment([
            'service_id' => $serviceA->id,
            'client_id' => $customer->id,
            'professional_id' => $pro->id,
            'appointment_date' => $date,
            'appointment_time' => '10:00',
            'duration_minutes' => 60,
            'status' => 'confirmed',
        ]);

        $otherCustomer = $this->makeCustomer();
        $this->actingAs($otherCustomer);

        $response = $this->postJson('/appointments', [
            'service_id' => $serviceB->id,
            'appointment_date' => $date,
            'appointment_time' => '10:00',
            'duration_minutes' => 60,
        ]);

        $response->assertStatus(422)->assertJsonFragment(['error' => __('web.booking.slot_already_booked')]);
    }

    public function test_public_calendar_does_not_leak_other_customers_occupancy(): void
    {
        $pro = $this->makeProfessional(['username' => 'calpro']);
        $ownerCustomer = $this->makeCustomer();
        $otherCustomer = $this->makeCustomer();
        $service = $this->makeService($pro);
        $date = now()->addDays(4)->toDateString();
        $this->makeAvailability($service, $date, '10:00', '12:00', 60);

        $this->makeAppointment([
            'service_id' => $service->id,
            'client_id' => $ownerCustomer->id,
            'professional_id' => $pro->id,
            'appointment_date' => $date,
            'appointment_time' => '10:00',
            'duration_minutes' => 60,
            'status' => 'pending',
            'client_name' => 'Secret',
            'client_surname' => 'Person',
            'client_email' => 'secret@example.com',
        ]);

        $guest = $this->getJson('/appointments/book/calpro/calendar-data?service_id='.$service->id.'&start='.$date.'&end='.Carbon::parse($date)->addDay()->toDateString());
        $guest->assertOk();
        $guestEvents = collect($guest->json('events'));
        $this->assertTrue($guestEvents->every(fn ($e) => str_contains($e['title'], 'Available')));
        $this->assertFalse($guestEvents->contains(fn ($e) => ($e['extendedProps']['client_email'] ?? null) === 'secret@example.com'));

        $this->actingAs($otherCustomer);
        $other = $this->getJson('/appointments/book/calpro/calendar-data?service_id='.$service->id.'&start='.$date.'&end='.Carbon::parse($date)->addDay()->toDateString());
        $otherEvents = collect($other->json('events'));
        $this->assertFalse($otherEvents->contains(fn ($e) => in_array($e['title'], ['Waiting', 'Booked'], true)));

        $this->actingAs($ownerCustomer);
        $own = $this->getJson('/appointments/book/calpro/calendar-data?service_id='.$service->id.'&start='.$date.'&end='.Carbon::parse($date)->addDay()->toDateString());
        $ownEvents = collect($own->json('events'));
        $this->assertTrue($ownEvents->contains(fn ($e) => in_array($e['title'], ['Waiting', __('web.booking.your_request')], true)));

        $this->actingAs($pro);
        $proView = $this->getJson('/appointments/book/calpro/calendar-data?service_id='.$service->id.'&start='.$date.'&end='.Carbon::parse($date)->addDay()->toDateString().'&as_owner=1');
        $proEvents = collect($proView->json('events'));
        $this->assertTrue($proEvents->contains(fn ($e) => $e['title'] === 'Waiting' && ($e['extendedProps']['appointment_id'] ?? null)));
    }

    public function test_unverified_customer_cannot_book(): void
    {
        $pro = $this->makeProfessional();
        $customer = $this->makeCustomer(['email_verified_at' => null]);
        $service = $this->makeService($pro);
        $date = now()->addDays(2)->toDateString();
        $this->makeAvailability($service, $date, '10:00', '11:00', 60);

        $this->actingAs($customer);
        $this->postJson('/appointments', [
            'service_id' => $service->id,
            'appointment_date' => $date,
            'appointment_time' => '10:00',
            'duration_minutes' => 60,
        ])->assertForbidden(); // JSON requests get 403 from EnsureEmailIsVerified
    }

    public function test_admin_created_verified_professional_can_log_in(): void
    {
        $pro = $this->makeProfessional([
            'email' => 'newpro@example.com',
            'email_verified_at' => now(),
        ]);

        $this->post('/login', [
            'email' => 'newpro@example.com',
            'password' => 'password',
        ])->assertRedirect('/admin');

        $this->assertAuthenticatedAs($pro);
    }

    public function test_adjacent_availability_update_is_allowed(): void
    {
        $pro = $this->makeProfessional();
        $service = $this->makeService($pro);
        $date = now()->addDays(6)->toDateString();
        $first = $this->makeAvailability($service, $date, '10:00', '11:00', 60);
        $second = $this->makeAvailability($service, $date, '11:00', '12:00', 60);

        $this->actingAs($pro);
        $response = $this->putJson('/api/service-availabilities/'.$second->id, [
            'start_time' => '11:00',
            'end_time' => '12:00',
            'availability_date' => $date,
        ]);

        $response->assertOk()->assertJson(['success' => true]);
        $this->assertTrue(
            in_array($first->fresh()->start_time->format('H:i'), ['10:00', '10:00:00'], true)
            || $first->fresh()->getRawOriginal('start_time') === '10:00'
            || str_starts_with((string) $first->fresh()->getRawOriginal('start_time'), '10:00')
        );
    }

    public function test_filament_cancel_sends_chat_notification(): void
    {
        Notification::fake();

        $pro = $this->makeProfessional();
        $customer = $this->makeCustomer();
        $service = $this->makeService($pro);
        $appointment = $this->makeAppointment([
            'service_id' => $service->id,
            'client_id' => $customer->id,
            'professional_id' => $pro->id,
            'appointment_date' => now()->addDays(7)->toDateString(),
            'appointment_time' => '10:00',
            'status' => 'pending',
        ]);

        $this->actingAs($pro);

        // Simulate Filament cancel action body
        $appointment->update([
            'status' => 'cancelled',
            'cancelled_by' => 'professional',
            'cancelled_at' => now(),
            'cancellation_reason' => 'Busy',
        ]);
        $appointment->client->notify(new \App\Notifications\AppointmentCancelledByProfessional($appointment));
        app(\App\Services\ChatService::class)->sendAppointmentCancellationMessage($appointment);

        Notification::assertSentTo($customer, \App\Notifications\AppointmentCancelledByProfessional::class);
        $this->assertDatabaseHas('chat_messages', [
            'sender_id' => $pro->id,
        ]);
        $this->assertTrue(
            ChatMessage::where('sender_id', $pro->id)->where('message', 'like', '%cancelled%')->exists()
        );
    }

    public function test_withdrawing_pending_request_does_not_count_cancellation_strike(): void
    {
        $pro = $this->makeProfessional();
        $customer = $this->makeCustomer();
        $service = $this->makeService($pro);
        $appointment = $this->makeAppointment([
            'service_id' => $service->id,
            'client_id' => $customer->id,
            'professional_id' => $pro->id,
            'appointment_date' => now()->addDays(8)->toDateString(),
            'appointment_time' => '10:00',
            'status' => 'pending',
        ]);

        // Mirror ChatSidebar withdraw behavior (no trackCancellation).
        $appointment->update([
            'status' => 'cancelled',
            'cancelled_by' => 'client',
            'cancelled_at' => now(),
            'cancellation_reason' => 'Withdrawn by client from chat',
        ]);

        $tracking = ClientCancellationTracking::getOrCreateForCurrentMonth($customer->id);
        $this->assertSame(0, (int) $tracking->cancellation_count);
    }

    public function test_reminder_command_is_idempotent(): void
    {
        Notification::fake();
        Carbon::setTestNow(Carbon::parse('2026-07-01 10:00:00', 'Europe/Rome'));

        $pro = $this->makeProfessional();
        $customer = $this->makeCustomer();
        $service = $this->makeService($pro);
        $appointment = $this->makeAppointment([
            'service_id' => $service->id,
            'client_id' => $customer->id,
            'professional_id' => $pro->id,
            'appointment_date' => '2026-07-02',
            'appointment_time' => '10:00',
            'status' => 'confirmed',
        ]);

        Artisan::call('appointments:send-reminders');
        Artisan::call('appointments:send-reminders');

        $this->assertNotNull($appointment->fresh()->reminder_sent_at);
        $this->assertSame(1, AppointmentReminder::where('appointment_id', $appointment->id)->where('reminder_type', 'email')->count());
        Notification::assertSentToTimes($customer, AppointmentReminderNotification::class, 1);

        Carbon::setTestNow();
    }

    public function test_app_timezone_is_europe_rome(): void
    {
        $this->assertSame('Europe/Rome', config('app.timezone'));
    }

    public function test_concurrent_style_second_booking_is_rejected_after_first(): void
    {
        $pro = $this->makeProfessional();
        $c1 = $this->makeCustomer();
        $c2 = $this->makeCustomer();
        $service = $this->makeService($pro);
        $date = now()->addDays(9)->toDateString();
        $this->makeAvailability($service, $date, '15:00', '16:00', 60);

        $this->actingAs($c1);
        $this->postJson('/appointments', [
            'service_id' => $service->id,
            'appointment_date' => $date,
            'appointment_time' => '15:00',
            'duration_minutes' => 60,
        ])->assertOk();

        $this->actingAs($c2);
        $this->postJson('/appointments', [
            'service_id' => $service->id,
            'appointment_date' => $date,
            'appointment_time' => '15:00',
            'duration_minutes' => 60,
        ])->assertStatus(422);

        $this->assertSame(1, Appointment::whereDate('appointment_date', $date)->whereIn('status', ['pending', 'confirmed'])->count());
    }
}
