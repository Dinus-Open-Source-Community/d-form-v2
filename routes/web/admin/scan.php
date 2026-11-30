<?php

use App\Http\Controllers\Dashboard\Scan\GlobalScanController;
use App\Http\Controllers\Dashboard\Scan\GlobalScanExportController;
use App\Http\Controllers\Dashboard\Scan\GlobalScanFeedController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')
    ->prefix('/admin/scan')
    ->name('dashboard.scan.')
    ->group(function () {
        Route::get('/', [GlobalScanController::class, 'show'])
            ->middleware('throttle:scan-page')
            ->name('index');

        Route::get('/feed', [GlobalScanFeedController::class, 'feed'])
            ->middleware('throttle:scan-feed')
            ->name('feed');

        Route::get('/export', [GlobalScanExportController::class, 'export'])
            ->middleware('throttle:scan-export')
            ->name('export');

        Route::post('/', [GlobalScanController::class, 'store'])
            ->middleware('throttle:scan-store')
            ->name('store');
    });
