<?php

declare(strict_types=1);

use App\Booking\Http\Controllers\BookingController;
use App\Booking\Http\Controllers\ServiceController;
use App\Booking\Http\Controllers\SettingsController;
use Illuminate\Support\Facades\Route;

// Prefixed with config('cms.admin_path') by the Booking module's provider.
Route::middleware('auth')->prefix('booking')->name('booking.')->group(function (): void {
    Route::middleware('can:booking.settings')->controller(ServiceController::class)->group(function (): void {
        Route::get('services', 'index')->name('services.index');
        Route::post('services', 'store')->name('services.store');
        Route::put('services/order', 'order')->name('services.order');
        Route::put('services/{service}', 'update')->name('services.update');
        Route::delete('services/{service}', 'destroy')->name('services.destroy');
        Route::post('services/{service}/sessions', 'addSessions')->name('sessions.store');
        Route::delete('sessions/{session}', 'cancelSession')->name('sessions.destroy');
    });

    Route::middleware('can:booking.settings')->controller(SettingsController::class)->group(function (): void {
        Route::get('settings', 'show')->name('settings');
        Route::put('settings/{part}', 'update')->whereIn('part', SettingsController::PARTS)->name('settings.update');
        Route::post('feed', 'feed')->name('feed');
    });

    Route::middleware('can:booking.manage')->controller(BookingController::class)->group(function (): void {
        Route::get('list', 'index')->name('index');
        Route::post('list', 'store')->name('store');
        Route::get('list/export', 'export')->name('export');
        Route::put('list/{booking}', 'update')->name('update');
        Route::delete('list/{booking}', 'destroy')->name('destroy');
    });
});
