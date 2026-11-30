<?php

use App\Http\Controllers\Dashboard\User\TeamInvitationController;
use App\Http\Controllers\Dashboard\User\UserBrowseEventsController;
use App\Http\Controllers\Dashboard\User\UserEventPortalController;
use App\Http\Controllers\Dashboard\User\UserEventRegistrationController;
use App\Http\Controllers\Dashboard\User\UserJoinedEventsController;
use Illuminate\Support\Facades\Route;

// Redirect lawas skema /user/dashboard/* (dari backup-oprec-removal) — target
// route-name terverifikasi hidup di skema /joined.
Route::prefix('/user/dashboard')->group(function () {
    Route::get(
        '/events/{event_segment}/registration',
        fn (string $event_segment) => redirect()->route('dashboard.user.events.registration', ['event_segment' => $event_segment], 301)
    );
    Route::get(
        '/team-invitations/{token}',
        fn (string $token) => redirect()->route('dashboard.user.team-invitations.show', ['token' => $token], 301)
    );
    Route::get(
        '/events/{event_segment}',
        fn (string $event_segment) => redirect()->route('dashboard.user.events.show', ['event_segment' => $event_segment], 301)
    );
});

Route::middleware('auth')
    ->get('/joined/profile', fn () => redirect()->route('dashboard.profile'))
    ->name('dashboard.user.profile');

Route::middleware(['auth', 'member_portal'])->group(function () {
    Route::get('/browse', UserBrowseEventsController::class)
        ->name('dashboard.user.events.browse');

    Route::prefix('/joined')->name('dashboard.user.')->group(function () {
        Route::get('/', UserJoinedEventsController::class)->name('events');

        Route::get('/{event_segment}/registration', UserEventRegistrationController::class)
            ->name('events.registration');

        Route::get('/team-invitations/{token}', [TeamInvitationController::class, 'show'])
            ->name('team-invitations.show');
        Route::post('/team-invitations/{token}', [TeamInvitationController::class, 'update'])
            ->name('team-invitations.update');

        Route::get('/{event_segment}', UserEventPortalController::class)->name('events.show');
    });
});
