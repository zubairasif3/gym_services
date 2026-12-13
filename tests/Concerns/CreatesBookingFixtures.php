<?php

namespace Tests\Concerns;

use App\Models\Appointment;
use App\Models\Category;
use App\Models\Service;
use App\Models\ServiceAvailability;
use App\Models\Subcategory;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Support\Str;

trait CreatesBookingFixtures
{
    protected function makeCategory(): Category
    {
        return Category::create([
            'name' => 'Fitness',
            'slug' => 'fitness-'.Str::random(6),
            'is_active' => true,
        ]);
    }

    protected function makeSubcategory(Category $category): Subcategory
    {
        return Subcategory::create([
            'category_id' => $category->id,
            'name' => 'PT',
            'slug' => 'pt-'.Str::random(6),
            'is_active' => true,
        ]);
    }

    protected function makeProfessional(array $overrides = []): User
    {
        $user = User::factory()->professional()->create($overrides);
        UserProfile::create([
            'user_id' => $user->id,
            'phone' => '1234567890',
            'city' => 'Rome',
            'country' => 'IT',
        ]);

        return $user->fresh();
    }

    protected function makeCustomer(array $overrides = []): User
    {
        $user = User::factory()->customer()->create($overrides);
        UserProfile::create([
            'user_id' => $user->id,
            'phone' => '1234567890',
            'city' => 'Rome',
            'country' => 'IT',
            'date_of_birth' => now()->subYears(25)->toDateString(),
        ]);

        return $user->fresh(['profile']);
    }

    protected function makeService(User $professional, ?Category $category = null, ?Subcategory $subcategory = null, array $overrides = []): Service
    {
        $category ??= $this->makeCategory();
        $subcategory ??= $this->makeSubcategory($category);

        return Service::create(array_merge([
            'user_id' => $professional->id,
            'title' => 'Personal Training',
            'price' => 50,
            'description' => 'Test service',
            'delivery' => 1,
            'category_id' => $category->id,
            'sub_category_id' => $subcategory->id,
            'is_active' => true,
        ], $overrides));
    }

    protected function makeAvailability(Service $service, string $date, string $start, string $end, int $slotDuration = 60): ServiceAvailability
    {
        return ServiceAvailability::create([
            'service_id' => $service->id,
            'availability_date' => $date,
            'start_time' => $start,
            'end_time' => $end,
            'slot_duration_minutes' => $slotDuration,
            'is_active' => true,
        ]);
    }

    protected function makeAppointment(array $attrs): Appointment
    {
        return Appointment::create(array_merge([
            'status' => 'pending',
            'duration_minutes' => 60,
            'client_name' => 'Test',
            'client_surname' => 'Client',
            'client_email' => 'client@example.com',
            'client_date_of_birth' => now()->subYears(25)->toDateString(),
            'is_external' => false,
        ], $attrs));
    }
}
