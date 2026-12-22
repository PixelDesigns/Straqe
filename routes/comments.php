<?php

declare(strict_types=1);

use App\Comments\Http\Controllers\CommentController;
use Illuminate\Support\Facades\Route;

// Prefixed with config('cms.admin_path') by the Comments module's provider.
Route::middleware(['auth', 'can:comments.moderate'])->prefix('comments')->name('comments.')->controller(CommentController::class)->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::post('{comment}/approve', 'approve')->name('approve');
    Route::post('{comment}/hold', 'hold')->name('hold');
    Route::post('{comment}/spam', 'spam')->name('spam');
    Route::post('{comment}/reply', 'reply')->name('reply');
    Route::delete('{comment}', 'destroy')->name('destroy');
});
