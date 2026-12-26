<?php

declare(strict_types=1);

use App\Core\Http\Controllers\Install\AccountController;
use App\Core\Http\Controllers\Install\DatabaseController;
use App\Core\Http\Controllers\Install\SiteController;
use App\Core\Http\Controllers\Install\StartController;
use App\Core\Http\Middleware\EnsureInstallerIsUnlocked;
use Illuminate\Support\Facades\Route;

Route::get('/', [StartController::class, 'show'])->name('start');
Route::post('/', [StartController::class, 'store'])->middleware('throttle:10,1')->name('unlock');

Route::middleware(EnsureInstallerIsUnlocked::class)->group(function (): void {
    Route::get('database', [DatabaseController::class, 'show'])->name('database');
    Route::post('database', [DatabaseController::class, 'store'])->name('database.store');
    Route::get('site', [SiteController::class, 'show'])->name('site');
    Route::post('site', [SiteController::class, 'store'])->name('site.store');
    Route::get('account', [AccountController::class, 'show'])->name('account');
    Route::post('account', [AccountController::class, 'store'])->name('account.store');
});
