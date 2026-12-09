<?php

namespace App\Providers;

use App\Services\ShellData;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Satu instance per request: notifikasi & SLA dihitung sekali.
        $this->app->scoped(ShellData::class);
        $this->app->scoped(\App\Services\AppSettings::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Header, sidebar, dan layout mobile memakai data shell yang sama.
        View::composer(
            ['partials.glass-header', 'partials.glass-sidebar', 'layouts.glass-mobile'],
            function ($view): void {
                $view->with('shell', app(ShellData::class));
            }
        );
    }
}
