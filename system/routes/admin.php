<?php

declare(strict_types=1);

use App\Core\Http\Controllers\AccessController;
use App\Core\Http\Controllers\AnalyticsController;
use App\Core\Http\Controllers\AvatarController;
use App\Core\Http\Controllers\BackupCloudController;
use App\Core\Http\Controllers\BackupController;
use App\Core\Http\Controllers\BackupDestinationController;
use App\Core\Http\Controllers\DashboardController;
use App\Core\Http\Controllers\InvitationController;
use App\Core\Http\Controllers\JobsController;
use App\Core\Http\Controllers\LeadController;
use App\Core\Http\Controllers\PaymentController;
use App\Core\Http\Controllers\PaymentSettingsController;
use App\Core\Http\Controllers\PrivacyController;
use App\Core\Http\Controllers\ProfileController;
use App\Core\Http\Controllers\RoleController;
use App\Core\Http\Controllers\SecurityController;
use App\Core\Http\Controllers\SiteSettingsController;
use App\Core\Http\Controllers\SocialController;
use App\Core\Http\Controllers\SystemController;
use App\Core\Http\Controllers\TwoFactorSetupController;
use App\Core\Http\Controllers\UpdateController;
use App\Core\Http\Controllers\UserController;
use App\Core\Http\Controllers\WelcomeController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

// Prefixed with config('cms.admin_path') in bootstrap/app.php.
Route::middleware(['guest', 'signed'])->controller(InvitationController::class)->group(function (): void {
    Route::get('invitation/{user}', 'show')->name('invitation.show');
    Route::post('invitation/{user}', 'store')->name('invitation.store');
});

// The end of the installation: the cookie of FirstLogin signs in once, anybody else goes to the login page.
Route::get('welcome', WelcomeController::class)->middleware('throttle:20,1')->name('welcome');

Route::middleware('auth')->group(function (): void {
    Route::get('/', DashboardController::class)->name('dashboard');
    // "Stay signed in": any answer of the server starts the session's clock again; nothing is read or changed.
    Route::get('session/keep', fn () => response()->noContent())->name('session.keep');
    Route::get('dashboard/analytics', [AnalyticsController::class, 'report'])->middleware('can:analytics.view')->name('dashboard.analytics');
    Route::middleware('can:settings.general')->controller(AnalyticsController::class)->group(function (): void {
        Route::get('site/analytics', 'show')->name('site.analytics');
        Route::put('site/analytics', 'update')->name('site.analytics.update');
        Route::post('site/analytics/check', 'check')->name('site.analytics.check');
    });
    Route::middleware('can:settings.general')->controller(LeadController::class)->group(function (): void {
        Route::get('site/leads', 'show')->name('site.leads');
        Route::put('site/leads', 'update')->name('site.leads.update');
        Route::get('site/leads/google-ads', 'googleAds')->name('site.leads.google-ads');
    });
    Route::middleware('can:settings.general')->controller(PaymentSettingsController::class)->group(function (): void {
        Route::get('site/payments', 'show')->name('site.payments');
        Route::put('site/payments', 'update')->name('site.payments.update');
    });
    // Whether the person may: PaymentController asks the module the payment is of.
    Route::controller(PaymentController::class)->group(function (): void {
        Route::post('payments/{payment}/check', 'check')->name('payments.check');
        Route::post('payments/{payment}/refund', 'refund')->middleware('throttle:20,1')->name('payments.refund');
    });
    Route::middleware('can:privacy.manage')->controller(PrivacyController::class)->group(function (): void {
        Route::get('site/privacy', 'show')->name('site.privacy');
        Route::put('site/privacy', 'update')->name('site.privacy.update');
        Route::post('site/privacy/find', 'find')->name('site.privacy.find');
        Route::post('site/privacy/export', 'export')->name('site.privacy.export');
        Route::post('site/privacy/erase', 'erase')->name('site.privacy.erase');
    });
    Route::middleware('can:settings.general')->controller(SocialController::class)->group(function (): void {
        Route::get('site/social', 'show')->name('site.social');
        Route::put('site/social', 'update')->name('site.social.update');
    });

    Route::get('two-factor-setup', TwoFactorSetupController::class)
        ->middleware(RequirePassword::class)
        ->name('two-factor.setup');

    // The user's own account
    Route::get('account/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('account/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('account/avatar', [AvatarController::class, 'update'])->middleware('throttle:20,1')->name('avatar.update');
    Route::get('account/avatar/{user}', [AvatarController::class, 'show'])->name('avatar.show');
    Route::get('account/security', [SecurityController::class, 'edit'])
        ->middleware(RequirePassword::class)
        ->name('security.edit');
    Route::put('account/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');
    Route::inertia('account/appearance', 'account/Appearance')->name('appearance.edit');

    // Authorized in the controllers by UserPolicy and RolePolicy
    Route::controller(UserController::class)->prefix('users')->name('users.')->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('throttle:30,1')->name('store');
        Route::put('{user}', 'update')->name('update');
        Route::delete('{user}', 'destroy')->name('destroy');
        Route::post('{user}/invitation', 'resendInvitation')->middleware('throttle:30,1')->name('invitation');
        Route::post('{user}/disable', 'disable')->name('disable');
        Route::post('{user}/enable', 'enable')->name('enable');
        Route::post('{user}/reset-two-factor', 'resetTwoFactor')->name('reset-two-factor');
    });
    Route::get('roles/export', [RoleController::class, 'export'])->name('roles.export');
    Route::post('roles/import', [RoleController::class, 'import'])->name('roles.import');
    Route::resource('roles', RoleController::class)->except('show');
    Route::middleware('can:users.edit')->controller(AccessController::class)->group(function (): void {
        Route::get('access', 'show')->name('access');
        Route::get('access/explain', 'explain')->name('access.explain');
    });

    Route::controller(SiteSettingsController::class)->prefix('site')->name('site.')->group(function (): void {
        Route::middleware('can:settings.general')->group(function (): void {
            Route::get('general', 'general')->name('general');
            Route::put('general', 'updateGeneral')->name('general.update');
        });
        Route::middleware('can:settings.mail')->group(function (): void {
            Route::get('mail', 'mail')->name('mail');
            Route::put('mail', 'updateMail')->name('mail.update');
            Route::post('mail/test', 'testMail')->middleware('throttle:6,1')->name('mail.test');
            Route::put('mail/look', 'updateMailLook')->name('mail.look');
            Route::get('mail/preview', 'previewMail')->name('mail.preview');
        });
        Route::middleware('can:settings.system')->group(function (): void {
            Route::get('security', 'security')->name('security');
            Route::put('security', 'updateSecurity')->name('security.update');
        });
    });

    Route::controller(SystemController::class)->prefix('system')->name('system.')->group(function (): void {
        Route::get('health', 'health')->middleware('can:system.health')->name('health');
        Route::get('log', 'log')->middleware('can:system.logs')->name('log');
        Route::get('log/export', 'exportLog')->middleware('can:system.logs')->name('log.export');
    });
    // A backup holds everything: an open session alone does not open this page.
    Route::middleware(['can:backups.manage', RequirePassword::class])->controller(BackupController::class)->prefix('system/backups')->name('system.backups')->group(function (): void {
        Route::get('/', 'index');
        Route::post('/', 'store')->name('.store');
        Route::put('schedule', 'schedule')->name('.schedule');
        Route::controller(BackupDestinationController::class)->group(function (): void {
            Route::put('s3', 'updateS3')->name('.s3');
            Route::put('ftp', 'updateFtp')->name('.ftp');
            Route::post('test/{destination}', 'test')->name('.test');
            Route::post('{backup}/send/{destination}', 'send')->name('.send');
        });
        Route::controller(BackupCloudController::class)->prefix('cloud/{cloud}')->whereIn('cloud', ['google', 'dropbox'])->name('.cloud')->group(function (): void {
            Route::put('/', 'update')->name('.update');
            Route::post('connect', 'connect')->name('.connect');
            Route::get('callback', 'callback')->name('.callback');
            Route::delete('/', 'disconnect')->name('.disconnect');
        });
        Route::get('{backup}/download', 'download')->name('.download');
        // Bringing one back, and one from the computer, are the developer's (M14.2).
        Route::middleware('can:backups.restore')->group(function (): void {
            Route::post('{backup}/restore', 'restore')->name('.restore');
            Route::post('upload', 'upload')->name('.upload');
            Route::post('uploaded', 'uploaded')->name('.uploaded');
        });
        Route::delete('{backup}', 'destroy')->name('.destroy');
    });
    Route::middleware('can:system.health')->controller(JobsController::class)->prefix('system/jobs')->name('system.jobs')->group(function (): void {
        Route::get('/', 'index');
        Route::post('failed/retry', 'retryAll')->name('.retry_all');
        Route::post('failed/{uuid}/retry', 'retry')->name('.retry');
        Route::delete('failed/{uuid}', 'forget')->name('.forget');
    });
    Route::controller(UpdateController::class)->prefix('system/update')->name('system.update')
        ->middleware(['can:system.update', RequirePassword::class])
        ->group(function (): void {
            Route::get('/', 'show');
            Route::post('check', 'check')->middleware('throttle:10,1')->name('.check');
            Route::post('download', 'download')->name('.download');
            Route::post('upload', 'upload')->name('.upload');
            Route::post('verify', 'verify')->name('.verify');
            Route::post('extract', 'extract')->name('.extract');
            Route::post('start', 'start')->name('.start');
        });
});
