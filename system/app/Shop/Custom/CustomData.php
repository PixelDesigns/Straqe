<?php

declare(strict_types=1);

namespace App\Shop\Custom;

use App\Content\Locales;
use App\Core\Http\ClientIp;
use App\Shop\Models\Product;
use finfo;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * What a customer gives for a product made to order (M15.9): texts, and
 * files whose content has to match their name, with a random name, outside
 * the public folder (spec 10).
 */
final readonly class CustomData
{
    public const string FOLDER = 'shop-uploads';

    /** The kinds of files a customer may give, by extension. */
    public const array FILE_TYPES = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'pdf' => 'application/pdf'];

    private const int MAX_BYTES = 10 * 1024 * 1024;

    private const array MAX_LENGTH = ['text' => 200, 'textarea' => 2000];

    /** A cart nobody ordered: its files go with it. */
    private const int KEPT_DAYS = 31;

    private const int FILES_PER_HOUR = 30;

    /** The files of every cart nobody ordered yet, at most. */
    private const int WAITING_BYTES = 2 * 1024 ** 3;

    public function __construct(private Locales $locales) {}

    /**
     * Reads the fields of the product from the form that puts it in the cart.
     *
     * @return array{list<array{id: string, type: string, label: string, value: string, upload?: string}>, list<string>} the data, and what is wrong with it
     */
    public function read(Product $product, Request $request): array
    {
        $custom = [];
        $problems = [];

        foreach ($product->fields ?? [] as $field) {
            $label = Product::nameIn($field['label'], $this->locales->current(), $this->locales->default());
            $entry = ['id' => $field['id'], 'type' => $field['type'], 'label' => $label, 'value' => ''];

            if ($field['type'] === 'file') {
                $file = $request->file("custom_files.{$field['id']}");

                if ($file instanceof UploadedFile) {
                    $problem = $this->check($file, $request);

                    if ($problem === null) {
                        $upload = $this->store($file);
                        $entry = [...$entry, 'value' => $upload->name, 'upload' => $upload->id];
                    } else {
                        $problems[] = (string) __("shop_public.custom.{$problem}", ['field' => $label]);
                    }
                }
            } else {
                $value = $request->input("custom.{$field['id']}");
                $value = is_string($value) ? trim((string) preg_replace('/[^\P{C}\n]+/u', '', str_replace("\r\n", "\n", $value))) : '';
                $value = $field['type'] === 'text' ? str_replace("\n", ' ', $value) : $value;

                if (mb_strlen($value) > self::MAX_LENGTH[$field['type']]) {
                    $problems[] = (string) __('shop_public.custom.too_long', ['field' => $label, 'max' => self::MAX_LENGTH[$field['type']]]);
                }

                $entry['value'] = $value;
            }

            if ($field['required'] && $entry['value'] === '') {
                $problems[] = (string) __('shop_public.custom.required', ['field' => $label]);
            }

            if ($entry['value'] !== '') {
                $custom[] = $entry;
            }
        }

        return [$custom, $problems];
    }

    /**
     * Ordered: its files are the order's from now on.
     *
     * @param  list<string>  $ids
     */
    public function claim(array $ids, string $orderId): void
    {
        if ($ids !== []) {
            Upload::query()->whereKey($ids)->whereNull('order_id')->update(['order_id' => $orderId]);
        }
    }

    public function path(Upload $upload): string
    {
        return Storage::disk('local')->path($upload->path);
    }

    /** The files of an order go (its customer's data is erased, or it is deleted). */
    public function forgetOrder(string $orderId): int
    {
        return $this->delete(array_values(Upload::query()->where('order_id', $orderId)->get()->all()));
    }

    /** Every night: files of carts nobody ordered, and of orders that are gone. */
    public function purge(): int
    {
        return $this->delete(array_values(Upload::query()->whereNull('order_id')->where('created_at', '<', now()->subDays(self::KEPT_DAYS))->limit(500)->get()->all()));
    }

    /** @param list<Upload> $uploads */
    private function delete(array $uploads): int
    {
        foreach ($uploads as $upload) {
            Storage::disk('local')->delete($upload->path);
            $upload->delete();
        }

        return count($uploads);
    }

    /** @return string|null what is wrong with it */
    private function check(UploadedFile $file, Request $request): ?string
    {
        $extension = Str::lower($file->getClientOriginalExtension());
        $extension = $extension === 'jpeg' ? 'jpg' : $extension;

        if (! $file->isValid() || ! isset(self::FILE_TYPES[$extension])) {
            return 'file_type';
        }

        if ((int) $file->getSize() > self::MAX_BYTES) {
            return 'file_size';
        }

        $detected = (new finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());

        // libmagic finds a PDF after a script too: such a file is never needed.
        if ($detected !== self::FILE_TYPES[$extension] || preg_match('/<\?(php|=)/i', (string) file_get_contents($file->getRealPath(), length: 4096)) === 1) {
            return 'file_type';
        }

        return RateLimiter::attempt('shop-uploads:'.ClientIp::key($request), self::FILES_PER_HOUR, fn (): bool => true, 3600) === true
            && (int) Upload::query()->whereNull('order_id')->sum('size') < self::WAITING_BYTES ? null : 'too_many';
    }

    private function store(UploadedFile $file): Upload
    {
        $extension = Str::lower($file->getClientOriginalExtension()) === 'jpeg' ? 'jpg' : Str::lower($file->getClientOriginalExtension());
        $path = self::FOLDER.'/'.now()->format('Y-m').'/'.Str::lower((string) Str::ulid()).'.'.$extension;
        Storage::disk('local')->putFileAs(dirname($path), $file, basename($path));
        $upload = (new Upload)->forceFill([
            'path' => $path,
            'name' => mb_substr((string) preg_replace('/[^\pL\pN ._()-]+/u', '_', $file->getClientOriginalName()), 0, 200),
            'mime' => self::FILE_TYPES[$extension],
            'size' => (int) $file->getSize(),
        ]);
        $upload->save();

        return $upload;
    }
}
