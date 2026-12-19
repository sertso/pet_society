<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(\App\Support\RandomSource::class, \App\Support\SecureRandom::class);
        $this->app->bind(\App\Support\Auth\GoogleTokenVerifier::class, \App\Support\Auth\GoogleJwksVerifier::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $limit = \Illuminate\Cache\RateLimiting\Limit::class;
        \Illuminate\Support\Facades\RateLimiter::for('guest-signup', fn ($r) => $limit::perMinute(10)->by('guest:'.$r->ip()));
        \Illuminate\Support\Facades\RateLimiter::for('google-signin', fn ($r) => $limit::perMinute(10)->by('google:'.$r->ip()));
        \Illuminate\Support\Facades\RateLimiter::for('account', fn ($r) => $limit::perMinute(10)->by('account:'.$r->user()?->id));
        \Illuminate\Support\Facades\RateLimiter::for('ads-callback', fn ($r) => $limit::perMinute(300)->by('ads:'.$r->ip()));
        \Illuminate\Support\Facades\RateLimiter::for('game', fn ($r) => $limit::perMinute(120)->by('game:'.$r->user()?->id));
    }
}
