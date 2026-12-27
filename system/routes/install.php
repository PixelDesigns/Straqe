<?php

declare(strict_types=1);

use App\Core\Http\Controllers\Install\AccountController;
use App\Core\Http\Controllers\Install\DatabaseController;
use App\Core\Http\Controllers\Install\KindController;
use App\Core\Http\Controllers\Install\ProfileController;
use App\Core\Http\Controllers\Install\RunController;
use App\Core\Http\Controllers\Install\SiteController;
use App\Core\Http\Controllers\Install\StartController;
use App\Core\Http\Middleware\EnsureInstallerIsUnlocked;
use Illuminate\Support\Facades\Route;

Route::get('/', [StartController::class, 'show'])->name('start');
Route::post('/', [StartController::class, 'store'])->middleware('throttle:10,1')->name('unlock');

Route::middleware(EnsureInstallerIsUnlocked::class)->group(function (): void {
    Route::get('database', [DatabaseController::class, 'show'])->name('database');
    Route::post('database', [DatabaseController::class, 'store'])->name('database.store');
    Route::get('account', [AccountController::class, 'show'])->name('account');
    Route::post('account', [AccountController::class, 'store'])->name('account.store');
    Route::get('profile', [ProfileController::class, 'show'])->name('profile');
    Route::post('profile', [ProfileController::class, 'store'])->name('profile.store');
    // Light or dark: only this browser remembers it, nothing is sent.
    Route::inertia('appearance', 'install/Appearance')->name('appearance');
    Route::get('site', [SiteController::class, 'show'])->name('site');
    Route::post('site', [SiteController::class, 'store'])->name('site.store');
    Route::get('kind', [KindController::class, 'show'])->name('kind');
    Route::post('kind', [KindController::class, 'store'])->name('kind.store');
    Route::get('run', [RunController::class, 'show'])->name('run');
    // One at a time: a page loaded again must not make the same table twice.
    Route::post('run', [RunController::class, 'store'])->block(60, 60)->name('run.store');
});
