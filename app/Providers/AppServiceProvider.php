<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use App\Models\ConcernCategory;
use App\Models\Barangay;

/** Place for app-wide setup. Nothing is needed here yet. */
class AppServiceProvider extends ServiceProvider
{
    /** Runs first: register services (none yet). */
    public function register(): void {}

    /** Runs after everything is registered: app-wide setup (none yet). */
    public function boot(): void
    {
        RateLimiter::for('login', function (Request $request) {
            $identity = strtolower(trim((string) $request->input(
                'identity',
                $request->input('email', '')
            )));

            return [
                Limit::perMinute(6)->by('identity:'.hash('sha256', $identity)),
                Limit::perMinute(30)->by('ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('citizen-id-recovery', function (Request $request) {
            $email = mb_strtolower(trim((string) $request->input('email', '')));

            return [
                Limit::perMinutes(10, 10)->by(
                    'citizen-id-email:'.hash('sha256', $email)
                ),
                Limit::perMinutes(10, 30)->by(
                    'citizen-id-ip:'.$request->ip()
                ),
            ];
        });

        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        if (app()->runningInConsole() && ! env('DB_CONNECTION')) return;
        try {
            if (Schema::hasTable('concern_categories')) {
                $categories = [];
                $defaults = config('concerns.categories');
                $environmentCategoryKeys = ConcernCategory::pluck('key')->all();
                foreach (ConcernCategory::where('is_active', true)->get() as $category) {
                    $categories[$category->key] = [
                        'label' => $category->name,
                        'cls' => $category->key === 'flood' ? 'flood' : ($category->key === 'health' ? 'health' : ($category->key === 'road' ? 'road' : ($category->key === 'fire' ? 'fire' : ($category->key === 'other' ? 'other' : 'waste')))),
                        'kw' => $category->keywords_en ?: [],
                        'selectable' => $defaults[$category->key]['selectable'] ?? true,
                    ];
                }
                foreach ($defaults as $key => $category) {
                    if (($category['selectable'] ?? true) === false && ! isset($categories[$key])) {
                        $categories[$key] = $category;
                    }
                }
                if ($categories) config(['concerns.categories' => $categories]);
                if ($environmentCategoryKeys) {
                    config(['concerns.environment_category_keys' => $environmentCategoryKeys]);
                }
            }
            if (Schema::hasTable('barangays')) {
                $barangays = Barangay::where('is_active', true)->orderBy('name')->pluck('name')->all();
                $coordinates = Barangay::where('is_active', true)->get()->mapWithKeys(fn ($barangay) => [$barangay->name => [(float)$barangay->latitude,(float)$barangay->longitude]])->all();
                if ($barangays) config(['concerns.barangays' => $barangays, 'concerns.barangay_coordinates' => $coordinates]);
            }
        } catch (\Throwable) {
            // Keep configured fallback values during migrations and setup.
        }
    }
}
