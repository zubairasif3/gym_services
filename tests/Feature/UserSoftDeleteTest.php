<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesBookingFixtures;
use Tests\TestCase;

class UserSoftDeleteTest extends TestCase
{
    use RefreshDatabase;
    use CreatesBookingFixtures;

    public function test_soft_delete_restore_and_force_delete(): void
    {
        $user = $this->makeProfessional(['email' => 'pro@example.com', 'username' => 'prouser']);

        $user->delete();
        $this->assertSoftDeleted('users', ['id' => $user->id]);
        $this->assertDatabaseMissing('users', ['email' => 'pro@example.com', 'deleted_at' => null]);

        $trashed = User::withTrashed()->findOrFail($user->id);
        $this->assertStringContainsString('__deleted_'.$user->id, $trashed->email);
        $this->assertStringContainsString('__deleted_'.$user->id, $trashed->username);

        $trashed->restore();
        $restored = $user->fresh();
        $this->assertNull($restored->deleted_at);
        $this->assertSame('pro@example.com', $restored->email);
        $this->assertSame('prouser', $restored->username);

        $restored->forceDelete();
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
    }

    public function test_soft_deleted_user_cannot_log_in(): void
    {
        $user = $this->makeCustomer(['email' => 'cust@example.com']);
        $user->delete();

        $response = $this->post('/login', [
            'email' => 'cust@example.com',
            'password' => 'password',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_soft_deleted_professional_profile_and_booking_return_404(): void
    {
        $pro = $this->makeProfessional(['username' => 'gonepro']);
        $pro->delete();

        $this->get('/@gonepro')->assertNotFound();
        $this->get('/appointments/book/gonepro')->assertNotFound();
    }

    public function test_historical_appointments_still_readable_with_trashed_users(): void
    {
        $pro = $this->makeProfessional(['username' => 'histpro']);
        $customer = $this->makeCustomer();
        $service = $this->makeService($pro);

        $appointment = $this->makeAppointment([
            'service_id' => $service->id,
            'client_id' => $customer->id,
            'professional_id' => $pro->id,
            'appointment_date' => now()->addDays(3)->toDateString(),
            'appointment_time' => '10:00',
            'status' => 'confirmed',
        ]);

        $customer->delete();
        $pro->delete();

        $loaded = Appointment::with(['client', 'professional', 'service.user'])->findOrFail($appointment->id);
        $this->assertNotNull($loaded->client);
        $this->assertTrue($loaded->client->trashed());
        $this->assertNotNull($loaded->professional);
        $this->assertTrue($loaded->professional->trashed());
        $this->assertNotNull($loaded->service->user);
    }

    public function test_soft_deleted_email_can_be_reused_by_new_registration_row(): void
    {
        $old = $this->makeCustomer(['email' => 'reuse@example.com']);
        $old->delete();

        $new = User::factory()->customer()->create(['email' => 'reuse@example.com']);
        $this->assertSame('reuse@example.com', $new->email);
        $this->assertNotEquals($old->id, $new->id);
    }
}
