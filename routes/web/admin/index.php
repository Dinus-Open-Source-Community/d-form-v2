<?php

use App\Http\Controllers\Dashboard\Events\Exports\EventRegistrationsCsvExportController;
use App\Http\Controllers\Dashboard\HomeController as DashboardHomeController;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('/admin', fn () => to_route('dashboard'))->name('admin.index');
    Route::get('/admin/dashboard', fn () => redirect()->route('dashboard'))->name('dashboard.home');

    /** Dasbor utama hanya untuk penyelenggara (events.list); user lain mendapat 404. */
    Route::get('/dashboard', function () {
        $user = Auth::user();

        abort_if(! $user instanceof User || ! $user->can('events.list'), 404);

        return app(DashboardHomeController::class)(request());
    })->name('dashboard');
});

Route::middleware(['auth', 'organizer'])->prefix('/admin')->group(function () {
    Route::get('/reports', fn () => redirect()->route('dashboard.events.index'))->name('dashboard.reports.index');

    Route::middleware('event.not-archived')
        ->prefix('/events/{event}')
        ->name('dashboard.events.')
        ->group(function () {
            Route::get('/exports/registrations.csv', EventRegistrationsCsvExportController::class)
                ->middleware('throttle:recruitment-export')
                ->name('exports.registrations-csv');

            Route::get('/scan', fn () => to_route('dashboard.scan.index'))->name('scan');
        });
});

// Sisanya dipindahkan ke file berikut
// require /routes/web/admin/scan.php';
// require /routes/web/profile.php';
// require /routes/web/portal.php';
