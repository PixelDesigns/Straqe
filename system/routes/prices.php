<?php

declare(strict_types=1);

use App\Prices\Http\Controllers\PriceController;
use Illuminate\Support\Facades\Route;

// Prefixed with config('cms.admin_path') by the Prices module's provider.
Route::middleware(['auth', 'can:prices.manage'])->prefix('prices')->name('prices.')->controller(PriceController::class)->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::put('/', 'update')->name('update');
    Route::post('publish', 'publish')->name('publish');
    Route::delete('draft', 'discard')->name('discard');
    Route::post('{version}/take-back', 'takeBack')->name('take-back');
});
