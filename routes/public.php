<?php

declare(strict_types=1);

use App\Rendering\Http\Controllers\PageController;
use App\Rendering\Http\Middleware\MeasureRendering;
use Illuminate\Support\Facades\Route;

// Public routes run without the "web" middleware group: no session, no
// cookie of their own, so the pages can be stored as files (FRONTEND.md 4.).
Route::get('{path?}', [PageController::class, 'show'])->where('path', '.*')->middleware(MeasureRendering::class)->name('home');
// A protected page's password, or a form sent from the page (D-085).
Route::post('{path?}', [PageController::class, 'post'])->where('path', '.*')->name('page.post');
