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

        // Resolve at render time so tests/migrate are not stuck with an empty boot-time snapshot.
        view()->composer('*', function ($view) {
            if ($view->offsetExists('active_categories')) {
                return;
            }

            $categories = collect();
            try {
                if (Schema::hasTable('categories')) {
                    $categories = Category::with(['gigs' => function ($query) {
                        $query->where('gigs.is_active', true);
                    }, 'subcategories' => function ($query) {
                        $query->where('is_active', true)->orderBy('name');
                    }])
                        ->where('categories.is_active', true)
                        ->orderBy('display_order')
                        ->orderBy('name')
                        ->get();
                }
            } catch (\Throwable $e) {
                $categories = collect();
            }

            $view->with('active_categories', $categories);
            $view->with('registerSubcategoriesByCategory', $categories->mapWithKeys(function ($category) {
                return [
                    (string) $category->id => $category->subcategories
                        ->map(fn ($subcategory) => [
                            'id' => $subcategory->id,
                            'name' => $subcategory->name,
                        ])
                        ->values(),
                ];
            }));
        });
    }
}
