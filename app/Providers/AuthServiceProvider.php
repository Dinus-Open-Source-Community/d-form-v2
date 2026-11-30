<?php

namespace App\Providers;

use App\Auth\ExplicitColumnUserProvider;
use App\Enums\SocialProvider;
use App\Services\Auth\Socialite\DoscomSsoProvider;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\ServiceProvider;
use Laravel\Socialite\Facades\Socialite;

class AuthServiceProvider extends ServiceProvider
{
    /** Bootstrap auth providers and notification URL customization. */
    public function boot(): void
    {
        Socialite::extend(SocialProvider::DoscomSSO->value, function ($app) {
            $config = $app['config']['services.'.SocialProvider::DoscomSSO->value];

            return Socialite::buildProvider(DoscomSsoProvider::class, $config);
        });

        // Guard `web` memakai provider kolom eksplisit (tanpa `select *` pada setiap request).
        Auth::provider('explicit-columns', function ($app, array $config): ExplicitColumnUserProvider {
            return new ExplicitColumnUserProvider($app['hash'], $config['model']);
        });

        ResetPassword::createUrlUsing(function (object $notifiable, string $token): string {
            $path = route('password.reset', [
                'token' => $token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ], false);

            return rtrim((string) config('app.url'), '/').'/'.ltrim($path, '/');
        });
    }
}
