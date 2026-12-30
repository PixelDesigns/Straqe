<?php

declare(strict_types=1);

use App\Builder\Http\Controllers\BuilderController;
use App\Builder\Http\Controllers\DesignController;
use App\Builder\Http\Controllers\EntryTemplateController;
use App\Builder\Http\Controllers\TextElementController;
use Illuminate\Support\Facades\Route;

// Prefixed with config('cms.admin_path') in bootstrap/app.php.
Route::middleware(['auth', 'can:developer.builder'])->controller(DesignController::class)->prefix('design')->name('builder.design')->group(function (): void {
    Route::get('/', 'show')->name('');
    Route::put('/', 'update')->name('.update');
    Route::get('export', 'export')->name('.export');
    Route::post('import', 'import')->name('.import');
    Route::post('classes', 'storeClasses')->name('.classes.store');
    Route::put('classes/{class}', 'updateClass')->name('.classes.update');
    Route::delete('classes/{class}', 'destroyClass')->name('.classes.destroy');
});

Route::middleware(['auth', 'can:developer.builder'])->controller(BuilderController::class)->group(function (): void {
    Route::get('builder-sections', 'showSection')->name('builder.sections.show');
    Route::get('builder-sample/{template}', 'sample')->name('builder.sample');
    Route::post('builder-queries', 'queries')->name('builder.queries');
    Route::post('builder-sections', 'storeSection')->name('builder.sections.store');
    // The template of a module's page (the cart), made the first time.
    Route::get('module-pages/{kind}/{id}', 'modulePage')->where(['kind' => '[a-z-]+', 'id' => '[a-z0-9-]+'])->name('builder.module-page');
});

// Clients too, in client mode: the server keeps whatever they may not change (ClientTree).
Route::middleware(['auth', 'can:builder.content'])->controller(BuilderController::class)->group(function (): void {
    Route::get('builder-media', 'media')->name('builder.media');
    // Asks for the right to upload itself.
    Route::post('builder-video-poster', 'videoPoster')->middleware('throttle:20,1')->name('builder.video-poster');
    // The settings of the elements in a written text (D-175).
    Route::get('text-elements', TextElementController::class)->name('builder.text-elements');
    Route::get('builder/{contentType}/{entry}', 'edit')->name('builder.edit');
    Route::put('builder/{contentType}/{entry}', 'update')->name('builder.update');
    Route::post('builder/{contentType}/{entry}/autosave', 'autosave')->name('builder.autosave');
});

// Which template an entry uses: whoever may edit the entry (the controller asks its policy).
Route::middleware(['auth', 'can:builder.content'])->put('entry-template/{contentType}/{entry}', EntryTemplateController::class)->name('builder.entry-template');
