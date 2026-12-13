<?php

namespace Tests\Feature;

use App\Filament\Resources\UserResource\Pages\CreateUser;
use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\CreatesBookingFixtures;
use Tests\TestCase;

class BookingUxFollowupsTest extends TestCase
{
    use RefreshDatabase;
    use CreatesBookingFixtures;

    public function test_booking_without_date_of_birth_returns_422_with_profile_link_payload(): void
    {
        $pro = $this->makeProfessional(['username' => 'dobpro']);
        $customer = $this->makeCustomer();
        $customer->profile->update(['date_of_birth' => null]);
        $service = $this->makeService($pro);
        $date = now()->addDays(3)->toDateString();
        $this->makeAvailability($service, $date, '10:00', '11:00', 60);

        $this->actingAs($customer->fresh(['profile']));

        $response = $this->postJson('/appointments', [
            'service_id' => $service->id,
            'appointment_date' => $date,
            'appointment_time' => '10:00',
            'duration_minutes' => 60,
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('code', 'profile_incomplete')
            ->assertJsonPath('error', __('web.booking.dob_required_booking'))
            ->assertJsonPath('profile_url', route('customer.profile'));
    }

    public function test_create_user_form_shows_optional_profile_fields_for_customer_type(): void
    {
        $admin = User::factory()->admin()->create([
            'email' => 'admin-fields@example.com',
            'email_verified_at' => now(),
        ]);
        UserProfile::create(['user_id' => $admin->id]);

        $this->actingAs($admin);

        Livewire::test(CreateUser::class)
            ->fillForm([
                'user_type' => 2,
            ])
            ->assertFormFieldExists('profile.date_of_birth')
            ->assertFormFieldExists('profile.phone')
            ->assertFormFieldExists('profile.country')
            ->assertFormFieldExists('profile.city');
    }

    public function test_admin_can_create_customer_with_optional_profile_fields(): void
    {
        $admin = User::factory()->admin()->create([
            'email' => 'admin-create@example.com',
            'email_verified_at' => now(),
        ]);
        UserProfile::create(['user_id' => $admin->id]);

        $this->actingAs($admin);

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Jane',
                'surname' => 'Doe',
                'username' => 'jane-doe-ux',
                'email' => 'jane.doe.ux@example.com',
                'password' => 'secret12',
                'user_type' => 2,
                'email_verified' => true,
                'profile.date_of_birth' => '1995-04-12',
                'profile.phone' => '3334445555',
                'profile.country' => 'IT',
                'profile.city' => 'Milan',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $created = User::where('email', 'jane.doe.ux@example.com')->first();
        $this->assertNotNull($created);
        $this->assertSame(2, (int) $created->user_type);
        $this->assertNotNull($created->profile);
        $this->assertSame('3334445555', $created->profile->phone);
        $this->assertSame('IT', $created->profile->country);
        $this->assertSame('Milan', $created->profile->city);
        $this->assertSame('1995-04-12', optional($created->profile->date_of_birth)->format('Y-m-d'));
    }

    public function test_admin_can_edit_customer_phone_and_date_of_birth(): void
    {
        $admin = User::factory()->admin()->create([
            'email' => 'admin-edit@example.com',
            'email_verified_at' => now(),
        ]);
        UserProfile::create(['user_id' => $admin->id]);

        $customer = $this->makeCustomer([
            'email' => 'edit-customer@example.com',
            'username' => 'edit-customer-ux',
        ]);

        $this->actingAs($admin);

        Livewire::test(EditUser::class, ['record' => $customer->getRouteKey()])
            ->assertFormFieldExists('profile.date_of_birth')
            ->assertFormFieldExists('profile.phone')
            ->fillForm([
                'profile.date_of_birth' => '1990-01-15',
                'profile.phone' => '9998887777',
                'profile.country' => 'IT',
                'profile.city' => 'Rome',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $customer->refresh()->load('profile');
        $this->assertSame('9998887777', $customer->profile->phone);
        $this->assertSame('1990-01-15', optional($customer->profile->date_of_birth)->format('Y-m-d'));
    }
}
