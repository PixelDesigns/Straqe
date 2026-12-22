<?php

declare(strict_types=1);

use App\Forms\Http\Controllers\FormController;
use App\Forms\Http\Controllers\IntegrationController;
use App\Forms\Http\Controllers\SubmissionController;
use Illuminate\Support\Facades\Route;

// Prefixed with config('cms.admin_path') by the Forms module's provider.
Route::middleware('auth')->prefix('forms')->name('forms.')->group(function (): void {
    Route::controller(FormController::class)->group(function (): void {
        Route::get('/', 'index')->middleware('can:forms.submissions')->name('index');

        Route::middleware('can:forms.manage')->group(function (): void {
            Route::post('/', 'store')->name('store');
            Route::get('{form}/edit', 'edit')->name('edit');
            Route::put('{form}', 'update')->name('update');
            Route::delete('{form}', 'destroy')->name('destroy');
            Route::post('{form}/translate', 'translate')->name('translate');
        });
    });

    Route::middleware('can:forms.submissions')->controller(SubmissionController::class)->group(function (): void {
        Route::get('{form}/submissions', 'index')->name('submissions.index');
        Route::get('{form}/submissions/export', 'export')->name('submissions.export');
        Route::delete('{form}/submissions', 'destroy')->name('submissions.destroy');
        Route::get('submissions/{submission}', 'show')->name('submissions.show');
        Route::put('submissions/{submission}', 'update')->name('submissions.update');
        Route::get('files/{file}', 'file')->name('files.show');
    });
});

// Settings → Integrations: the keys of the newsletter services.
Route::middleware(['auth', 'can:settings.general'])->controller(IntegrationController::class)->group(function (): void {
    Route::get('site/integrations', 'show')->name('forms.integrations');
    Route::put('site/integrations', 'update')->name('forms.integrations.update');
});

// The lists of a service, for the form editor; also tells whether the key works.
Route::middleware(['auth', 'can:forms.manage'])->get('forms/newsletter/{provider}/lists', [IntegrationController::class, 'lists'])
    ->whereIn('provider', ['mailchimp', 'mailerlite', 'brevo', 'sender'])->name('forms.newsletter.lists');
