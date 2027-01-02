<?php

declare(strict_types=1);

namespace App\Media\Http\Controllers;

use App\Core\Activity\ActivityLogger;
use App\Core\Settings\Settings;
use App\Core\System\Value;
use App\Media\Images\ImageProcessor;
use App\Media\Images\MediaConfig;
use App\Media\Library\MediaService;
use App\Media\Uploads\FileTypes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Access is checked by the "can" middleware of the routes. */
class MediaSettingsController
{
    public function show(Settings $settings, ImageProcessor $processor, MediaConfig $config): Response
    {
        $allowed = $settings->get('media.allowed_types');

        return Inertia::render('media/Settings', [
            'values' => [
                'allowed_types' => is_array($allowed) ? $allowed : FileTypes::DEFAULT_ALLOWED,
                'max_upload_mb' => $settings->integer('media.max_upload_mb'),
            ],
            'types' => array_map(fn (string $extension): array => ['extension' => $extension, 'kind' => FileTypes::kind($extension)->value], FileTypes::extensions()),
            'server' => [
                'driver' => $processor->usesImagick() ? 'Imagick' : 'GD',
                'formats' => $processor->writableFormats(),
                'upload_max_filesize' => (string) ini_get('upload_max_filesize'),
                'post_max_size' => (string) ini_get('post_max_size'),
                'memory_limit' => (string) ini_get('memory_limit'),
                'sizes' => array_values(array_map(fn ($size): array => ['name' => $size->name, 'width' => $size->width, 'height' => $size->height, 'crop' => $size->crop], $config->sizes())),
                'max_dimension' => $config->maxDimension(),
            ],
            'limit' => MediaService::MAX_UPLOAD_MB_LIMIT,
        ]);
    }

    public function update(Request $request, Settings $settings, ActivityLogger $log): RedirectResponse
    {
        $request->validate([
            'allowed_types' => ['present', 'array'],
            'allowed_types.*' => [Rule::in(FileTypes::extensions())],
            'max_upload_mb' => ['required', 'integer', 'between:1,'.MediaService::MAX_UPLOAD_MB_LIMIT],
        ]);
        $settings->set([
            'media.allowed_types' => array_values(array_unique(Value::strings($request->array('allowed_types')))),
            'media.max_upload_mb' => $request->integer('max_upload_mb'),
        ]);
        $log->log('settings.updated', meta: ['section' => 'media']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('core.settings_saved')]);

        return back();
    }
}
