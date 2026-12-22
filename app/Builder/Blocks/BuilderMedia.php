<?php

declare(strict_types=1);

namespace App\Builder\Blocks;

use App\Core\Settings\Settings;
use App\Media\Library\MediaPresenter;
use App\Media\Models\Media;

/** What the templates need of the files: address, sizes for srcset, alt text. */
final readonly class BuilderMedia
{
    public function __construct(private MediaPresenter $presenter, private Settings $settings) {}

    /**
     * @param  list<string>  $ids
     * @return array<string, array{url: string, alt: string, width: int|null, height: int|null, srcset: string}>
     */
    public function forIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $locale = $this->settings->string('site.locale');
        $found = [];

        foreach (Media::query()->whereKey($ids)->get() as $media) {
            $found[$media->id] = [
                'url' => $this->presenter->url($media),
                'alt' => $media->text('alt', $locale),
                'width' => $media->width,
                'height' => $media->height,
                'srcset' => $this->presenter->srcset($media),
            ];
        }

        return $found;
    }
}
