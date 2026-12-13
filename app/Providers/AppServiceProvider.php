<?php

namespace App\Providers;

use App\Http\Responses\Filament\AdminLogoutResponse;
use App\Models\Appointment;
use App\Models\Category;
use App\Models\ProfileMedia;
use App\Models\Service;
use App\Observers\AppointmentObserver;
use App\Observers\ProfileMediaObserver;
use App\Observers\ServiceObserver;
use Filament\Http\Responses\Auth\Contracts\LogoutResponse as FilamentLogoutResponseContract;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(FilamentLogoutResponseContract::class, AdminLogoutResponse::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        ProfileMedia::observe(ProfileMediaObserver::class);
        Service::observe(ServiceObserver::class);
        Appointment::observe(AppointmentObserver::class);

        // Share active categories with views when the table exists (skip during early boot/migrate).
        $categories = collect();
        try {
            if (Schema::hasTable('categories')) {
                $categories = Category::with(['gigs' => function ($query) {
                    $query->where('gigs.is_active', true);
                }, 'subcategories'])
                    ->where('categories.is_active', true)
                    ->get();
            }
        } catch (\Throwable $e) {
            $categories = collect();
        }

        view()->share('active_categories', $categories);
    }
}
