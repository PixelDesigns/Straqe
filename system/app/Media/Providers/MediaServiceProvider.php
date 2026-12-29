<?php

declare(strict_types=1);

namespace App\Media\Providers;

use App\Content\Entries\EntryMediaChanged;
use App\Content\Fields\MediaLibrary;
use App\Core\Access\CapabilityRegistry;
use App\Core\Backup\BackupFolders;
use App\Core\Install\Installation;
use App\Core\Navigation\Navigation;
use App\Core\Settings\Settings;
use App\Core\System\Check;
use App\Core\System\CheckStatus;
use App\Core\System\Layout;
use App\Core\System\MaintenanceRan;
use App\Core\System\SystemHealth;
use App\Media\Http\Controllers\ProtectedMediaController;
use App\Media\Images\ImageProcessor;
use App\Media\Images\MediaConfig;
use App\Media\Library\MediaLookup;
use App\Media\Library\MediaService;
use App\Media\Library\MediaStorage;
use App\Media\Library\MediaVersions;
use App\Media\Library\ProtectedFiles;
use App\Media\Uploads\ChunkedUpload;
use App\Media\Uploads\FileTypes;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class MediaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(MediaLibrary::class, MediaLookup::class);
        $this->app->singleton(MediaStorage::class);
        // The files of the media library go into a backup, the protected ones too (M14).
        $this->callAfterResolving(BackupFolders::class, function (BackupFolders $folders): void {
            $folders->add('media', $this->app->make(MediaStorage::class)->root(), FileTypes::extensions());
            $folders->add('protected-media', $this->app->make(ProtectedFiles::class)->root(), FileTypes::extensions());
            $folders->add(MediaVersions::FOLDER, MediaVersions::root(), FileTypes::extensions());
        });
        $this->app->singleton(ImageProcessor::class);
        $this->app->singleton(MediaConfig::class, function (): MediaConfig {
            $path = config()->string('cms.site_path');

            return new MediaConfig(Layout::path($path).'/config/media.json');
        });
    }

    public function boot(Settings $settings, CapabilityRegistry $capabilities, Navigation $navigation): void
    {
        $settings->define('media.allowed_types', null);
        $settings->define('media.max_upload_mb', 64);

        Event::listen(fn (EntryMediaChanged $event) => $this->app->make(MediaService::class)->syncUsages($event->entryId, $event->media));
        Event::listen(fn (MaintenanceRan $event) => $this->app->make(ChunkedUpload::class)->clean());

        if (! $this->app->make(Installation::class)->isInstalled()) {
            return;
        }

        // A file of a protected folder at its usual address: the web server finds nothing
        // in public/media, so it comes here (M11.4). With a session, to know who asks.
        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->get('media/{path}', ProtectedMediaController::class)->where('path', '.+')->name('media.private');
        }

        $capabilities->register('media', ['media.view', 'media.upload', 'media.edit', 'media.delete']);
        $capabilities->register('media', ['media.svg'], developerOnly: true);

        // After the content types.
        $navigation->register('content', 'media', 'media.index', 'image', 'media.view', 900);
        $navigation->register('site', 'media_settings', 'site.media', 'image', 'settings.system', 165, section: 'settings');

        $this->callAfterResolving(SystemHealth::class, fn (SystemHealth $health) => $health->extend(function (): Check {
            $storage = $this->app->make(MediaStorage::class);
            $storage->prepare();
            $writable = is_writable($storage->root()) && $storage->isProtected();

            return new Check(
                'media_folder',
                $writable ? CheckStatus::Ok : CheckStatus::Error,
                $writable ? __('system.values.writable') : __('system.values.unprotected'),
                __('system.hints.media_folder'),
            );
        }));

        $this->callAfterResolving(SystemHealth::class, fn (SystemHealth $health) => $health->extend(function (): Check {
            $processor = $this->app->make(ImageProcessor::class);
            $formats = $processor->writableFormats();
            $problems = $this->app->make(MediaConfig::class)->problems();

            return new Check(
                'image_formats',
                $problems !== [] ? CheckStatus::Error : (in_array('webp', $formats, true) ? CheckStatus::Ok : CheckStatus::Warning),
                $problems !== [] ? implode(' ', $problems) : ($processor->usesImagick() ? 'Imagick' : 'GD').': '.implode(', ', array_map(strtoupper(...), $formats)),
                __('system.hints.image_formats'),
            );
        }));
    }
}
