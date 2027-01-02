<?php

declare(strict_types=1);

namespace App\Shop\Http\Requests;

use App\Content\Fields\MediaLibrary;
use App\Content\Models\Entry;
use App\Core\Money\Price;
use App\Core\Settings\SiteTime;
use App\Core\System\Value;
use App\Shop\Models\Product;
use App\Shop\Models\Variant;
use App\Shop\Products\ProductService;
use App\Shop\ShopSettings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ProductRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(ShopSettings $shop): array
    {
        $id = ['required', 'string', 'regex:/^[a-z0-9]{4,8}$/'];

        return [
            'kind' => ['required', 'in:'.implode(',', Product::KINDS)],
            'vat' => ['required', 'string', 'in:'.implode(',', array_column($shop->rates(), 'key'))],
            'track_stock' => ['required', 'boolean'],
            'no_withdrawal' => ['boolean'],
            'options' => ['present', 'list', 'max:'.ProductService::MAX_OPTIONS],
            'options.*.id' => [...$id, 'distinct'],
            'options.*.name' => ['required', 'string', 'max:60'],
            'options.*.look' => ['in:'.implode(',', Product::LOOKS)],
            'options.*.values' => ['required', 'list', 'min:1', 'max:'.ProductService::MAX_VALUES],
            'options.*.values.*.id' => [...$id, 'distinct'],
            'options.*.values.*.name' => ['required', 'string', 'max:60'],
            'options.*.values.*.color' => ['nullable', 'string', 'regex:/^#[0-9a-f]{6}$/i'],
            'options.*.values.*.image' => ['nullable', 'string'],
            'variants' => ['required', 'list', 'min:1', 'max:'.ProductService::MAX_VARIANTS],
            'variants.*.id' => ['present', 'nullable', 'string', 'distinct'],
            'variants.*.values' => ['present', 'list'],
            'variants.*.values.*' => ['string'],
            'variants.*.sku' => ['present', 'nullable', 'string', 'max:64', 'distinct:ignore_case'],
            'variants.*.price' => ['present', 'nullable', 'string', 'regex:/^\d{1,9}(\.\d{1,4})?$/'],
            'variants.*.sale_price' => ['nullable', 'string', 'regex:/^\d{1,9}(\.\d{1,4})?$/'],
            'sale_from' => ['nullable', 'date_format:'.SiteTime::INPUT_FORMAT],
            'sale_until' => ['nullable', 'date_format:'.SiteTime::INPUT_FORMAT, 'after:sale_from'],
            'variants.*.price_key' => ['nullable', 'string', 'regex:/^[a-z][a-z0-9_]{0,39}$/'],
            'variants.*.stock' => ['required', 'integer', 'between:0,10000000'],
            'variants.*.stock_before' => ['required', 'integer', 'between:-10000000,10000000'],
            'variants.*.weight' => ['present', 'nullable', 'integer', 'between:0,10000000'],
            'variants.*.media' => ['present', 'nullable', 'string'],
            'variants.*.enabled' => ['required', 'boolean'],
            'downloads' => ['array', 'max:20'],
            'downloads.*' => ['string', 'distinct'],
            'download_days' => ['nullable', 'integer', 'between:1,3650'],
            'download_count' => ['nullable', 'integer', 'between:1,1000'],
            'fields' => ['array', 'list', 'max:10'],
            'fields.*.id' => [...$id, 'distinct'],
            'fields.*.type' => ['required', 'in:'.implode(',', Product::FIELD_TYPES)],
            'fields.*.required' => ['required', 'boolean'],
            'fields.*.label' => ['required', 'string', 'max:100'],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isEmpty()) {
                $this->checkVariants($validator);
            }
        }];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'options.*.name' => (string) __('shop.fields.option'),
            'options.*.values' => (string) __('shop.fields.values'),
            'options.*.values.*.name' => (string) __('shop.fields.value'),
            'variants.*.sku' => (string) __('shop.fields.sku'),
            'variants.*.price' => (string) __('shop.fields.price'),
            'variants.*.stock' => (string) __('shop.fields.stock'),
            'variants.*.sale_price' => (string) __('shop.fields.sale_price'),
            'sale_from' => (string) __('shop.fields.sale_from'),
            'sale_until' => (string) __('shop.fields.sale_until'),
            'variants.*.weight' => (string) __('shop.fields.weight'),
            'fields.*.label' => (string) __('shop.fields.field_label'),
            'download_days' => (string) __('shop.fields.download_days'),
            'download_count' => (string) __('shop.fields.download_count'),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['variants.*.price.regex' => (string) __('shop.errors.price')];
    }

    /** @return array{kind: string, vat: string, track_stock: bool, no_withdrawal: bool, options: list<array{id: string, name: string, look?: string, values: list<array{id: string, name: string, color?: string|null, image?: string|null}>}>, variants: list<array{id: string|null, values: list<string>, sku: string|null, price: string|null, stock: int, stock_before: int, weight: int|null, media: string|null, enabled: bool, sale_price: string|null, price_key: string|null}>, sale_from: CarbonImmutable|null, sale_until: CarbonImmutable|null, downloads: list<string>, download_days: int|null, download_count: int|null, fields: list<array{id: string, type: string, required: bool, label: string}>} */
    public function product(): array
    {
        $data = $this->validated();
        $data['track_stock'] = (bool) $data['track_stock'];
        $data['no_withdrawal'] = (bool) ($data['no_withdrawal'] ?? false);
        $data['downloads'] = Value::strings($data['downloads'] ?? null);
        $data['download_days'] = isset($data['download_days']) ? Value::int($data['download_days']) : null;
        $data['download_count'] = isset($data['download_count']) ? Value::int($data['download_count']) : null;
        $data['fields'] = array_map(fn (array $field): array => ['id' => $field['id'], 'type' => $field['type'], 'required' => (bool) $field['required'], 'label' => trim(Value::string($field['label']))], Value::rows($data['fields'] ?? null));

        $time = app(SiteTime::class);
        $data['sale_from'] = isset($data['sale_from']) ? $time->fromInput(Value::string($data['sale_from'])) : null;
        $data['sale_until'] = isset($data['sale_until']) ? $time->fromInput(Value::string($data['sale_until'])) : null;

        $data['variants'] = array_map(fn (array $variant): array => [
            ...$variant,
            'sale_price' => $variant['sale_price'] ?? null,
            'price_key' => $variant['price_key'] ?? null,
            'stock' => Value::int($variant['stock']),
            'stock_before' => Value::int($variant['stock_before']),
            'weight' => $variant['weight'] === null ? null : Value::int($variant['weight']),
            'enabled' => (bool) $variant['enabled'],
        ], Value::rows($data['variants']));

        /** @var array{kind: string, vat: string, track_stock: bool, no_withdrawal: bool, options: list<array{id: string, name: string, look?: string, values: list<array{id: string, name: string, color?: string|null, image?: string|null}>}>, variants: list<array{id: string|null, values: list<string>, sku: string|null, price: string|null, stock: int, stock_before: int, weight: int|null, media: string|null, enabled: bool, sale_price: string|null, price_key: string|null}>, sale_from: CarbonImmutable|null, sale_until: CarbonImmutable|null, downloads: list<string>, download_days: int|null, download_count: int|null, fields: list<array{id: string, type: string, required: bool, label: string}>} */
        return $data;
    }

    /** Each variant picks one value of every option, no two pick the same; what it points to exists. */
    private function checkVariants(Validator $validator): void
    {
        /** @var Entry $entry */
        $entry = $this->route('product');
        $input = $this->product();
        $product = ProductService::of($entry);
        $own = $product === null ? [] : $product->variants->pluck('id')->all();
        $allowed = array_map(fn (array $option): array => array_column($option['values'], 'id'), $input['options']);
        $skus = array_filter(array_column($input['variants'], 'sku'), fn (?string $sku): bool => $sku !== null);
        $taken = Variant::query()->whereIn('sku', $skus)->whereKeyNot($own)->pluck('sku')->map(fn (mixed $sku): string => mb_strtolower(Value::string($sku)))->all();
        $images = app(MediaLibrary::class)->existing(array_values(array_filter(array_column($input['variants'], 'media'))), ['image']);
        $seen = [];

        foreach ($input['options'] as $index => $option) {
            $swatches = array_values(array_filter(array_column($option['values'], 'image')));

            if ($swatches !== [] && array_diff($swatches, app(MediaLibrary::class)->existing($swatches, ['image'])) !== []) {
                $validator->errors()->add("options.{$index}.values", (string) __('shop.errors.image'));
            }
        }

        foreach ($input['variants'] as $index => $variant) {
            $fits = count($variant['values']) === count($allowed)
                && ! array_any($variant['values'], fn (string $value, int $option): bool => ! in_array($value, $allowed[$option], true));
            $choice = implode('-', $variant['values']);

            if (! $fits || isset($seen[$choice]) || ($variant['id'] !== null && ! in_array($variant['id'], $own, true))) {
                // Changed somewhere else meanwhile, or not from the editor.
                $validator->errors()->add("variants.{$index}.values", (string) __('shop.errors.variant'));
            }

            if ($variant['sku'] !== null && in_array(mb_strtolower($variant['sku']), $taken, true)) {
                $validator->errors()->add("variants.{$index}.sku", (string) __('shop.errors.sku_taken'));
            }

            if ($variant['sale_price'] !== null && ($variant['price'] === null || Price::parse($variant['sale_price']) >= Price::parse($variant['price']))) {
                $validator->errors()->add("variants.{$index}.sale_price", (string) __('shop.errors.sale_price'));
            }

            if ($variant['media'] !== null && ! in_array($variant['media'], $images, true)) {
                $validator->errors()->add("variants.{$index}.media", (string) __('shop.errors.image'));
            }

            $seen[$choice] = true;
        }

        // Only a protected file: one in a public folder could be had without buying.
        foreach ($input['downloads'] as $index => $media) {
            if (app(MediaLibrary::class)->privateFile($media) === null) {
                $validator->errors()->add("downloads.{$index}", (string) __('shop.errors.download_public'));
            }
        }

        if ($input['kind'] === 'download' && $input['downloads'] === []) {
            $validator->errors()->add('downloads', (string) __('shop.errors.download_missing'));
        }
    }
}
