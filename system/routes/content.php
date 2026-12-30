<?php

declare(strict_types=1);

use App\Content\Http\Controllers\CollectionController;
use App\Content\Http\Controllers\ContentSettingsController;
use App\Content\Http\Controllers\EntryController;
use App\Content\Http\Controllers\MenuController;
use App\Content\Http\Controllers\ModuleController;
use App\Content\Http\Controllers\PinController;
use App\Content\Http\Controllers\ReplaceController;
use App\Content\Http\Controllers\RevisionController;
use App\Content\Http\Controllers\SavedFilterController;
use App\Content\Http\Controllers\SchemaController;
use App\Content\Http\Controllers\TermController;
use App\Content\Http\Controllers\UserRightsController;
use Illuminate\Support\Facades\Route;

// Prefixed with config('cms.admin_path') in bootstrap/app.php. The controllers
// check the rights, because they depend on the type and the entry.
Route::middleware('auth')->group(function (): void {
    Route::get('content-lookup', [EntryController::class, 'lookup'])->name('content.lookup');
    Route::get('content-browse', [EntryController::class, 'browse'])->name('content.browse');

    // Search and replace over all content (M13.2).
    Route::middleware('can:replace.run')->controller(ReplaceController::class)->group(function (): void {
        Route::get('content-replace', 'index')->name('content.replace');
        Route::post('content-replace/search', 'search')->name('content.replace.search');
        Route::post('content-replace', 'replace')->name('content.replace.run');
    });
    Route::get('users/{user}/rights', [UserRightsController::class, 'show'])->name('users.rights');
    Route::put('users/{user}/rights', [UserRightsController::class, 'update'])->name('users.rights.update');

    Route::get('content-pins', [PinController::class, 'index'])->name('content.pins');
    Route::post('content/{contentType}/{entry}/pin', [PinController::class, 'toggle'])->name('content.pin');

    Route::post('content/{contentType}/filters', [SavedFilterController::class, 'store'])->name('content.filters.store');
    Route::delete('content/{contentType}/filters/{filter}', [SavedFilterController::class, 'destroy'])->name('content.filters.destroy');

    Route::put('content/{contentType}/collections', [CollectionController::class, 'update'])->name('content.collections.update');
    Route::put('content/{contentType}/{entry}/collection', [CollectionController::class, 'assign'])->name('content.collection');

    Route::controller(EntryController::class)->prefix('content/{contentType}')->name('content.')->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::post('bulk', 'bulk')->name('bulk');
        Route::get('{entry}', 'edit')->name('edit');
        Route::put('{entry}', 'update')->name('update');
        Route::delete('{entry}', 'destroy')->name('destroy');
        Route::post('{entry}/autosave', 'autosave')->name('autosave');
        Route::delete('{entry}/autosave', 'discardAutosave')->name('autosave.discard');
        Route::post('{entry}/lock', 'lock')->name('lock');
        Route::post('{entry}/unlock', 'unlock')->name('unlock');
        Route::post('{entry}/move', 'move')->name('move');
        Route::post('{entry}/translate', 'translate')->name('translate');
        Route::post('{entry}/duplicate', 'duplicate')->name('duplicate');
    });

    Route::controller(RevisionController::class)->prefix('content/{contentType}/{entry}/revisions')->name('content.revisions.')->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('{revision}/restore', 'restore')->name('restore');
    });

    Route::controller(TermController::class)->prefix('taxonomies/{taxonomy}')->name('terms.')->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::put('{term}', 'update')->name('update');
        Route::delete('{term}', 'destroy')->name('destroy');
        Route::post('{term}/translate', 'translate')->name('translate');
    });

    Route::middleware('can:developer.schema')->group(function (): void {
        Route::get('system/schema', [SchemaController::class, 'show'])->name('schema.show');
        Route::post('system/schema/reindex', [SchemaController::class, 'reindex'])->name('schema.reindex');
    });

    Route::middleware('can:developer.modules')->controller(ModuleController::class)->group(function (): void {
        Route::get('system/modules', 'index')->name('system.modules');
        Route::put('system/modules/types/{type}', 'updateType')->name('system.modules.type');
        Route::put('system/modules/{module}', 'update')->name('system.modules.update');
        Route::delete('system/modules/{module}/offer', 'hideOffer')->name('system.modules.offer');
    });

    Route::middleware('can:menus.manage')->controller(MenuController::class)->group(function (): void {
        Route::get('site/menus', 'index')->name('menus.index');
        Route::post('site/menus', 'store')->name('menus.store');
        Route::put('site/menus/{menu}', 'update')->name('menus.update');
        Route::delete('site/menus/{menu}', 'destroy')->name('menus.destroy');
        Route::post('site/menus/{menu}/translate', 'translate')->name('menus.translate');
        Route::post('site/menus/{menu}/entries', 'addEntry')->name('menus.entries.store');
    });

    Route::middleware('can:settings.system')->group(function (): void {
        Route::get('site/content', [ContentSettingsController::class, 'show'])->name('site.content');
        Route::put('site/content', [ContentSettingsController::class, 'update'])->name('site.content.update');
    });
});
