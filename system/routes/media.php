<?php

declare(strict_types=1);

use App\Media\Http\Controllers\MediaController;
use App\Media\Http\Controllers\MediaFolderController;
use App\Media\Http\Controllers\MediaSettingsController;
use App\Media\Http\Controllers\MediaUploadController;
use App\Media\Http\Controllers\MediaVersionController;
use Illuminate\Support\Facades\Route;

// Prefixed with config('cms.admin_path') in bootstrap/app.php.
Route::middleware('auth')->prefix('media')->name('media.')->group(function (): void {
    Route::middleware('can:media.view')->controller(MediaController::class)->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::get('browse', 'browse')->name('browse');
        Route::get('status', 'status')->name('status');
        Route::get('{media}', 'show')->whereUlid('media')->name('show');
        Route::get('{media}/file', 'file')->whereUlid('media')->name('file');
    });

    // The earlier files of a replaced one (D-182).
    Route::controller(MediaVersionController::class)->prefix('{media}/versions/{version}')->whereUlid(['media', 'version'])->name('versions.')->group(function (): void {
        Route::get('/', 'file')->middleware('can:media.view')->name('file');
        Route::post('restore', 'restore')->middleware('can:media.upload')->name('restore');
        Route::delete('/', 'destroy')->middleware('can:media.delete')->name('destroy');
    });

    Route::middleware('can:media.upload')->controller(MediaUploadController::class)->prefix('uploads')->name('uploads.')->group(function (): void {
        Route::post('/', 'start')->name('start');
        Route::post('{token}', 'chunk')->name('chunk');
        Route::post('{token}/finish', 'finish')->name('finish');
    });

    Route::middleware('can:media.edit')->group(function (): void {
        Route::put('{media}', [MediaController::class, 'update'])->whereUlid('media')->name('update');
        Route::post('move', [MediaController::class, 'move'])->name('move');
        Route::post('folders', [MediaFolderController::class, 'store'])->name('folders.store');
        Route::put('folders/{folder}', [MediaFolderController::class, 'update'])->name('folders.update');
        Route::delete('folders/{folder}', [MediaFolderController::class, 'destroy'])->name('folders.destroy');
        Route::put('folders/{folder}/protect', [MediaFolderController::class, 'protect'])->name('folders.protect');
        Route::post('{media}/share', [MediaController::class, 'share'])->whereUlid('media')->name('share');
    });

    Route::middleware('can:media.delete')->group(function (): void {
        Route::delete('{media}', [MediaController::class, 'destroy'])->whereUlid('media')->name('destroy');
        Route::post('delete', [MediaController::class, 'destroyMany'])->name('destroy_many');
    });
});

Route::middleware(['auth', 'can:settings.system'])->group(function (): void {
    Route::get('site/media', [MediaSettingsController::class, 'show'])->name('site.media');
    Route::put('site/media', [MediaSettingsController::class, 'update'])->name('site.media.update');
});
