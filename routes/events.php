<?php

declare(strict_types=1);

use App\Events\Http\Controllers\ProgramController;
use Illuminate\Support\Facades\Route;

// Prefixed with config('cms.admin_path') by the Events module's provider.
Route::middleware('auth')->prefix('events')->name('events.')->controller(ProgramController::class)->group(function (): void {
    Route::get('{event}/program', 'export')->name('program');
    Route::post('{event}/program', 'import')->name('program.import');
});
