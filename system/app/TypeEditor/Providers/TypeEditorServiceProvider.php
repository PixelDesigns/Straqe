<?php

declare(strict_types=1);

namespace App\TypeEditor\Providers;

use App\Content\Schema\SchemaFolders;
use App\Core\Backup\BackupFolders;
use App\TypeEditor\Http\DefinitionController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * The type editor module (D-185): content types, taxonomies and fields made
 * in the admin. Switched off, the types made with it are not there either;
 * their files and their content wait for it.
 */
class TypeEditorServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->make(SchemaFolders::class)->setOwn(config()->string('cms.own_types_path'));
    }

    public function boot(): void
    {
        $this->callAfterResolving(BackupFolders::class, fn (BackupFolders $folders) => $folders->add('content-types', config()->string('cms.own_types_path'), ['json']));

        if ($this->app->routesAreCached()) {
            return;
        }

        Route::middleware(['web', 'auth', 'can:developer.schema'])->prefix(config()->string('cms.admin_path').'/system/schema')
            ->controller(DefinitionController::class)->name('schema.own.')->group(function (): void {
                Route::get('export', 'export')->name('export');
                Route::post('import', 'import')->name('import');
                Route::get('new/{kind}', 'create')->name('create')->whereIn('kind', ['type', 'taxonomy']);
                Route::prefix('{kind}')->whereIn('kind', ['type', 'taxonomy'])->group(function (): void {
                    Route::post('/', 'store')->name('store');
                    Route::get('{key}', 'edit')->name('edit');
                    Route::put('{key}', 'update')->name('update');
                    Route::delete('{key}', 'destroy')->name('destroy');
                    Route::get('{key}/filled', 'filled')->name('filled');
                });
            });
    }
}
