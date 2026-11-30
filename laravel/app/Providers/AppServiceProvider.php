<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Política de contraseñas: el frontend aplica la misma regla.
        Password::defaults(fn () => Password::min(8)->max(72)->letters()->numbers());

        // Formularios públicos de autenticación (registro, OTP, recuperación).
        RateLimiter::for('autenticacion', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));

        // Chatbot público: limita el uso por usuario o IP (cada mensaje puede consultar la IA).
        RateLimiter::for('chatbot', fn (Request $request) => Limit::perMinute(20)->by($request->user()?->id ?: $request->ip()));
    }
}
