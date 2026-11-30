<?php

use App\Enums\SocialProvider;
use App\Http\Controllers\Auth\OAuthController;
use App\Http\Controllers\Dashboard\ProfileController;
use App\Http\Controllers\Dashboard\TwoFactorSettingsController;
use Illuminate\Support\Facades\Route;

$oauthProviders = array_map(fn (SocialProvider $p) => $p->value, SocialProvider::cases());

Route::middleware('auth')->prefix('/profile')->group(function () use ($oauthProviders) {
    Route::get('/', [ProfileController::class, 'show'])->name('dashboard.profile');

    Route::middleware('throttle:10,1')->group(function () {
        Route::patch('/', [ProfileController::class, 'update'])->name('dashboard.profile.update');
        Route::post('/avatar', [ProfileController::class, 'updateAvatar'])->name('dashboard.profile.avatar.update');
        Route::delete('/avatar', [ProfileController::class, 'destroyAvatar'])->name('dashboard.profile.avatar.destroy');
        Route::put('/password', [ProfileController::class, 'updatePassword'])->name('dashboard.profile.password.update');
    });

    // Pengaturan PIN faktor kedua: hanya bisa diubah setelah faktor kedua lolos pada sesi ini.
    Route::middleware('two-factor')
        ->prefix('/two-factor')
        ->name('profile.two-factor.')
        ->group(function () {
            Route::post('/', [TwoFactorSettingsController::class, 'enable'])->name('enable');
            Route::put('/', [TwoFactorSettingsController::class, 'change'])->name('change');
            Route::delete('/', [TwoFactorSettingsController::class, 'disable'])->name('disable');
        });

    // Koneksi OAuth / SSO
    Route::middleware('throttle:oauth-connection')
        ->prefix('/connections/{provider}')
        ->whereIn('provider', $oauthProviders)
        ->name('dashboard.profile.connection.')
        ->group(function () {
            Route::get('/', [OAuthController::class, 'redirectToProvider'])->name('redirect');
            Route::delete('/', [ProfileController::class, 'destroyConnection'])->name('destroy');
        });
});
