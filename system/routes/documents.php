<?php

declare(strict_types=1);

use App\Documents\Http\Controllers\BulkController;
use App\Documents\Http\Controllers\DocumentController;
use App\Documents\Http\Controllers\LinkController;
use Illuminate\Support\Facades\Route;

// Prefixed with config('cms.admin_path') by the Documents module's provider.
// "bulk" is no document: these come first.
Route::middleware(['auth', 'can:entries.document.create'])->prefix('documents/bulk')->name('documents.')->controller(BulkController::class)->group(function (): void {
    Route::get('/', 'show')->name('bulk');
    Route::post('/', 'store')->name('bulk.store');
    Route::post('match', 'match')->name('bulk.match');
    Route::post('uploads', 'startUpload')->name('bulk.start');
    Route::post('uploads/{token}', 'chunk')->name('bulk.chunk');
    Route::post('uploads/{token}/finish', 'finishUpload')->name('bulk.finish');
});

Route::middleware('auth')->prefix('documents/{document}')->name('documents.')->controller(DocumentController::class)->group(function (): void {
    Route::post('uploads', 'startUpload')->name('uploads.start');
    Route::post('uploads/{token}', 'chunk')->name('uploads.chunk');
    Route::post('uploads/{token}/finish', 'finishUpload')->name('uploads.finish');
    Route::post('releases', 'publish')->name('releases.publish');
    Route::put('releases/{release}', 'describe')->name('releases.describe');
    Route::post('releases/{release}/current', 'makeCurrent')->name('releases.current');
    Route::delete('releases/{release}', 'removeRelease')->name('releases.remove');
    Route::put('settings', 'configure')->name('settings');
    Route::get('qr', 'qr')->name('qr');
});

Route::middleware('auth')->prefix('documents/{document}')->name('documents.')->controller(LinkController::class)->group(function (): void {
    Route::post('links', 'store')->middleware('throttle:30,1')->name('links.store');
    Route::delete('links/{link}', 'destroy')->name('links.destroy');
    Route::get('readers', 'readers')->name('readers');
});
