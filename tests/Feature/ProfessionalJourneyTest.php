<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Subcategory;
use App\Models\User;
use App\Notifications\VerifyEmailProfessional;
use App\Support\PublicListingImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesBookingFixtures;
use Tests\TestCase;

class ProfessionalJourneyTest extends TestCase
{
    use RefreshDatabase;
    use CreatesBookingFixtures;

    public function test_homepage_lists_distinct_subcategories_and_does_not_use_missing_fallback_image(): void
    {
        $categoryA = Category::create([
            'name' => 'Centri Sportivi / Associazioni',
            'slug' => 'centri-'.Str::random(6),
            'is_active' => true,
        ]);
        $categoryB = Category::create([
            'name' => 'Liberi Professionisti',
            'slug' => 'liberi-'.Str::random(6),
            'is_active' => true,
        ]);

        $gym = Subcategory::create([
            'category_id' => $categoryA->id,
            'name' => 'Palestra / Bodybuilding / Fitness',
            'slug' => 'palestra-'.Str::random(6),
            'is_active' => true,
            'image' => 'subcategories/gym.png',
        ]);
        $pt = Subcategory::create([
            'category_id' => $categoryB->id,
            'name' => 'Personal Trainer / Allenamento funzionale',
            'slug' => 'pt-'.Str::random(6),
            'is_active' => true,
        ]);

        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee($gym->name, false);
        $response->assertSee($pt->name, false);
        $html = $response->getContent();
        $this->assertStringContainsString('professional-images/', $html);
        $this->assertStringNotContainsString('web/images/listings/g-1.jpg', $html);
        $this->assertStringNotContainsString('storage/subcategories/gym.png', $html);
        $this->assertNotSame($gym->imageUrl(), $pt->imageUrl());
    }

    public function test_register_page_embeds_categories_and_subcategories_without_stripe_debug_ui(): void
    {
        [$category, $subcategory] = $this->seedRegisterCatalog();

        $response = $this->get('/register');

        $response->assertOk();
        $response->assertSee($category->name, false);
        $response->assertSee($subcategory->name, false);
        $response->assertSee('registerSubcategoriesByCategory', false);
        $response->assertDontSee('Configuration Issue Detected', false);
        $response->assertDontSee('Live mode keys detected', false);
        $response->assertDontSee('Test Mode Active', false);
        $response->assertDontSee('pk_test_', false);
        $response->assertDontSee('STRIPE_SECRET', false);
        $response->assertDontSee('/api/check-stripe-config', false);
    }

    public function test_subcategories_api_returns_active_rows_for_a_category(): void
    {
        [$category, $subcategory] = $this->seedRegisterCatalog();
        Subcategory::create([
            'category_id' => $category->id,
            'name' => 'Hidden',
            'slug' => 'hidden-'.Str::random(6),
            'is_active' => false,
        ]);

        $this->getJson('/api/subcategories/'.$category->id)
            ->assertOk()
            ->assertJsonFragment(['id' => $subcategory->id, 'name' => $subcategory->name])
            ->assertJsonMissing(['name' => 'Hidden']);
    }

    public function test_professional_registration_validation_uses_friendly_translated_messages(): void
    {
        $this->from('/register')->post('/register', [
            'user_type' => 3,
            'name' => 'Mario',
            'surname' => 'Rossi',
            'username' => 'mariorossi',
            'email' => 'mario@example.com',
            'password' => 'secret12',
            'password_confirmation' => 'secret12',
            'country' => 'Italy',
            'city' => 'Rome',
            'cap' => '00100',
            'privacy_consent' => '1',
        ])->assertRedirect('/register')
            ->assertSessionHasErrors(['category_id', 'subcategory_1']);

        $this->assertSame(
            __('web.register.validation.category_required'),
            session('errors')->first('category_id')
        );
        $this->assertSame(
            __('web.register.validation.subcategory_required'),
            session('errors')->first('subcategory_1')
        );

        $this->from('/register')->withSession(['locale' => 'it'])->post('/register', [
            'user_type' => 3,
            'name' => 'Mario',
            'surname' => 'Rossi',
            'username' => 'mariorossi2',
            'email' => 'mario2@example.com',
            'password' => 'secret12',
            'password_confirmation' => 'secret12',
            'country' => 'Italia',
            'city' => 'Roma',
            'cap' => '00100',
            'privacy_consent' => '1',
        ])->assertSessionHasErrors(['category_id']);

        $this->assertSame(
            'Seleziona una categoria.',
            session('errors')->first('category_id')
        );
    }

    public function test_professional_can_register_select_category_verify_login_set_availability_and_receive_a_booking(): void
    {
        Notification::fake();

        [$category, $subcategory] = $this->seedRegisterCatalog();
        $secondSub = Subcategory::create([
            'category_id' => $category->id,
            'name' => 'Yoga',
            'slug' => 'yoga-'.Str::random(6),
            'is_active' => true,
        ]);

        $this->from('/register')->post('/register', [
            'user_type' => 3,
            'name' => 'Giulia',
            'surname' => 'Bianchi',
            'username' => 'giuliapro',
            'email' => 'giulia.pro@example.com',
            'password' => 'secret12',
            'password_confirmation' => 'secret12',
            'country' => 'Italy',
            'city' => 'Milan',
            'cap' => '20100',
            'address' => 'Via Roma 1',
            'category_id' => $category->id,
            'subcategory_1' => $subcategory->id,
            'subcategory_2' => $secondSub->id,
            'privacy_consent' => '1',
        ])->assertRedirect(route('verification.notice'))
            ->assertSessionHas('registered', true)
            ->assertSessionMissing('error');

        $professional = User::where('email', 'giulia.pro@example.com')->first();
        $this->assertNotNull($professional);
        $this->assertSame(3, (int) $professional->user_type);
        $this->assertNull($professional->email_verified_at);
        $this->assertDatabaseHas('user_subcategories', [
            'user_id' => $professional->id,
            'subcategory_id' => $subcategory->id,
            'priority' => 1,
        ]);
        $this->assertDatabaseHas('user_subcategories', [
            'user_id' => $professional->id,
            'subcategory_id' => $secondSub->id,
            'priority' => 2,
        ]);

        Notification::assertSentTo($professional, VerifyEmailProfessional::class);

        $verifyUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $professional->id, 'hash' => sha1($professional->email)]
        );

        $this->get($verifyUrl)->assertRedirect('/admin');
        $this->assertNotNull($professional->fresh()->email_verified_at);
        $this->assertAuthenticatedAs($professional->fresh());

        $this->get('/admin')->assertOk();
        $this->get(route('professional.profile', 'giuliapro'))->assertOk();

        $this->post('/logout');
        $this->assertGuest();

        $this->post('/login', [
            'email' => 'giulia.pro@example.com',
            'password' => 'secret12',
        ])->assertRedirect('/admin');
        $this->assertAuthenticatedAs($professional->fresh());

        $service = $this->makeService($professional->fresh(), $category, $subcategory);
        $date = now()->addDays(5)->toDateString();

        $this->postJson('/api/service-availabilities', [
            'service_id' => $service->id,
            'availability_date' => $date,
            'start_time' => '10:00',
            'end_time' => '11:00',
        ])->assertOk()->assertJson(['success' => true]);

        $this->assertSame(
            1,
            \App\Models\ServiceAvailability::where('service_id', $service->id)->count()
        );

        $this->post('/logout');

        $customer = $this->makeCustomer(['email' => 'client.book@example.com']);
        $this->actingAs($customer);

        $this->postJson('/appointments', [
            'service_id' => $service->id,
            'appointment_date' => $date,
            'appointment_time' => '10:00',
            'duration_minutes' => 60,
        ])->assertOk()->assertJson(['success' => true]);

        $this->assertTrue(
            \App\Models\Appointment::where('service_id', $service->id)
                ->where('client_id', $customer->id)
                ->where('professional_id', $professional->id)
                ->exists()
        );
    }

    public function test_setup_intent_endpoint_never_exposes_technical_stripe_details(): void
    {
        config(['services.stripe.secret' => null]);

        $this->postJson('/api/create-setup-intent-for-registration', [
            'email' => 'pro@example.com',
            'name' => 'Pro',
        ])->assertStatus(503)
            ->assertJson([
                'error' => true,
                'message' => __('web.register.payment_failed'),
            ])
            ->assertJsonMissing(['pk_test_'])
            ->assertDontSee('STRIPE_SECRET')
            ->assertDontSee('Live mode');
    }

    /**
     * @return array{0: Category, 1: Subcategory}
     */
    private function seedRegisterCatalog(): array
    {
        $category = Category::create([
            'name' => 'Liberi Professionisti',
            'slug' => 'liberi-'.Str::random(6),
            'is_active' => true,
        ]);
        $subcategory = Subcategory::create([
            'category_id' => $category->id,
            'name' => 'Personal Trainer / Allenamento funzionale / Preparazione atletica',
            'slug' => 'pt-'.Str::random(6),
            'is_active' => true,
        ]);

        return [$category, $subcategory];
    }
}
