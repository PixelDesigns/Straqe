<?php

declare(strict_types=1);

namespace App\Builder\Blocks;

use App\Builder\Media\SvgLines;
use App\Builder\Media\YoutubeLists;
use App\Builder\Styles\StyleCompiler;
use App\Core\Settings\Settings;
use App\Core\System\Value;
use App\Media\Library\MediaPresenter;
use App\Media\Library\MediaStorage;
use App\Media\Models\Media;
use App\Media\Models\MediaKind;

/** What the templates need of the files: address, sizes for srcset, alt text. */
final readonly class BuilderMedia
{
    public function __construct(private MediaPresenter $presenter, private MediaStorage $storage, private Settings $settings) {}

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

        foreach ($ids as $id) {
            // The picture of a video from a YouTube list: not in the library.
            $kept = YoutubeLists::media($id);

            if ($kept !== null) {
                $found[$id] = $kept;
            }
        }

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

    /**
     * The uploaded icons of the trees that draw themselves: their lines,
     * written anew (SvgLines). Never from a protected file.
     *
     * @param  list<array<string, mixed>>  $tree
     * @return array<string, string> by file id
     */
    public function drawings(array $tree): array
    {
        $ids = [];

        foreach (StyleCompiler::flatten($tree) as $node) {
            $settings = is_array($node['settings'] ?? null) ? $node['settings'] : [];

            $draws = match ($node['type'] ?? null) {
                'icon' => ($settings['source'] ?? null) === 'upload' && ($settings['motion'] ?? null) === 'draw',
                'drawn-line' => ($settings['shape'] ?? null) === 'own',
                default => false,
            };

            if ($draws && is_string($settings['image'] ?? null)) {
                $ids[] = $settings['image'];
            }
        }

        $drawings = [];

        foreach ($ids === [] ? [] : Media::query()->whereKey(array_unique($ids))->where('extension', 'svg')->where('protected', false)->where('size', '<=', SvgLines::MAX_BYTES)->get() as $media) {
            $file = $this->storage->pathFor($media, $media->path);
            $drawings[$media->id] = is_file($file) ? SvgLines::draw((string) file_get_contents($file)) : '';
        }

        return $drawings;
    }

    /** The orders a gallery can show a folder in. */
    public const array ORDERS = ['az', 'za', 'newest', 'oldest'];

    public const int MAX_SET = 200;

    /**
     * What names the pictures of a gallery that shows a folder: the folder,
     * the order and how many. Null for a gallery of picked pictures.
     *
     * @param  array<string, mixed>  $settings
     */
    public static function setKey(array $settings): ?string
    {
        $folder = $settings['folder'] ?? null;

        if (($settings['source'] ?? null) !== 'folder' || ! is_string($folder) || preg_match('/^[0-9a-hjkmnp-tv-z]{26}$/', $folder) !== 1) {
            return null;
        }

        $order = in_array($settings['order'] ?? null, self::ORDERS, true) ? $settings['order'] : 'az';
        $limit = is_int($settings['limit'] ?? null) ? max(0, min(self::MAX_SET, $settings['limit'])) : 0;

        return "{$folder}:{$order}:{$limit}";
    }

    /**
     * The pictures of every gallery (or content slides) of the trees that shows a folder of the
     * media library, by setKey(). Only pictures, and never from a protected
     * folder: those are not for the public.
     *
     * @param  list<array<string, mixed>>  $tree
     * @return array<string, list<string>> ids of the files, in the order asked
     */
    public function sets(array $tree): array
    {
        $sets = [];

        foreach (StyleCompiler::flatten($tree) as $node) {
            $key = in_array($node['type'] ?? null, ['gallery', 'content-slides'], true) && is_array($node['settings'] ?? null) ? self::setKey(Value::map($node['settings'])) : null;

            if ($key === null || isset($sets[$key])) {
                continue;
            }

            [$folder, $order, $limit] = explode(':', $key);
            $query = Media::query()->where('folder_id', $folder)->where('kind', MediaKind::Image)->where('protected', false);
            match ($order) {
                'za' => $query->orderByDesc('original_name')->orderByDesc('id'),
                'newest' => $query->orderByDesc('created_at')->orderByDesc('id'),
                'oldest' => $query->orderBy('created_at')->orderBy('id'),
                default => $query->orderBy('original_name')->orderBy('id'),
            };
            /** @var list<string> $ids */
            $ids = $query->limit((int) $limit > 0 ? (int) $limit : self::MAX_SET)->pluck('id')->all();
            $sets[$key] = $ids;
        }

        return $sets;
    }
}
