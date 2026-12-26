<?php

declare(strict_types=1);

namespace App\Shop\Import;

use App\Content\Fields\MediaLibrary;
use App\Core\Http\RemoteFile;
use App\Core\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * The images of an imported product, from the old site into the media
 * library. A slow site is gone on with in the next run.
 */
class ImportImages implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    private const int BUDGET = 40;

    public int $tries = 1;

    public int $timeout = 85;

    /**
     * @param  list<string>  $urls  of the product
     * @param  array<string, string>  $variants  url by variant id
     * @param  list<string>  $done  media ids of the urls before
     * @param  array<string, string>  $doneVariants  media id by variant id
     */
    public function __construct(public string $importId, public string $entryId, public array $urls, public array $variants, public array $done = [], public array $doneVariants = []) {}

    public function handle(MediaLibrary $media, ProductImport $imports): void
    {
        $import = ShopImport::query()->find($this->importId);
        $user = $import === null ? null : User::query()->find($import->user_id);

        if ($import === null || $user === null) {
            return;
        }

        $began = microtime(true);
        $failed = [];
        $take = function (string $url) use ($media, $user, &$failed): ?string {
            $file = RemoteFile::download($url);
            $id = $file === null ? null : $media->import($file['path'], $file['name'], $user);

            if ($file !== null) {
                @unlink($file['path']);
            }

            if ($id === null) {
                $failed[] = $url;
            }

            return $id;
        };

        while (($url = array_shift($this->urls)) !== null) {
            $this->done[] = $take($url) ?? '';

            if (microtime(true) - $began > self::BUDGET) {
                break;
            }
        }

        foreach ($this->urls === [] ? $this->variants : [] as $variant => $url) {
            unset($this->variants[$variant]);
            $id = $take($url);

            if ($id !== null) {
                $this->doneVariants[$variant] = $id;
            }

            if (microtime(true) - $began > self::BUDGET) {
                break;
            }
        }

        if ($failed !== []) {
            $import->refresh();
            $import->forceFill(['problems' => [...$import->problems ?? [], ...array_map(fn (string $url): string => (string) __('shop.import.image_failed', ['url' => mb_substr($url, 0, 200)]), $failed)]])->save();
        }

        if ($this->urls !== [] || $this->variants !== []) {
            self::dispatch($this->importId, $this->entryId, $this->urls, $this->variants, $this->done, $this->doneVariants);

            return;
        }

        $images = array_values(array_unique(array_filter($this->done)));
        $imports->attachImages($this->entryId, $images, $this->doneVariants, $user);
        ShopImport::query()->whereKey($this->importId)->increment('images', count($images) + count($this->doneVariants));
    }
}
