<?php

declare(strict_types=1);

namespace App\Shop\Http\Requests;

use App\Core\Money\Price;
use App\Core\Settings\SiteTime;
use App\Shop\Coupons\Coupon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CouponRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => Coupon::normalize($this->input('code'))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        if ($this->isMethod('DELETE')) {
            return [];
        }

        $price = ['nullable', 'string', 'regex:/^\d{1,9}(\.\d{1,4})?$/'];
        /** @var Coupon|null $coupon */
        $coupon = $this->route('coupon');

        return [
            'code' => ['required', 'string', 'min:3', 'max:40', 'regex:/^[\p{Lu}\p{N}_-]+$/u', Rule::unique('shop_coupons', 'code')->ignore($coupon?->id)],
            'kind' => ['required', Rule::in(Coupon::KINDS)],
            'percent' => ['nullable', 'required_if:kind,percent', 'integer', 'between:1,100'],
            'amount' => [...$price, 'required_if:kind,fixed'],
            'min_total' => $price,
            'max_uses' => ['nullable', 'integer', 'between:1,1000000'],
            'once_per_email' => ['boolean'],
            'not_on_sale' => ['boolean'],
            'categories' => ['array', 'max:50'],
            'categories.*' => ['string', 'max:26'],
            'starts_at' => ['nullable', 'date_format:'.SiteTime::INPUT_FORMAT],
            'ends_at' => ['nullable', 'date_format:'.SiteTime::INPUT_FORMAT, 'after:starts_at'],
            'enabled' => ['boolean'],
            'note' => ['nullable', 'string', 'max:200'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['code.regex' => (string) __('shop.coupons.code_rule')];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return array_map(strval(...), (array) trans('shop.coupons.fields'));
    }

    /** @return array<string, mixed> */
    public function coupon(): array
    {
        $time = app(SiteTime::class);
        $kind = $this->string('kind')->toString();
        $date = fn (string $key): mixed => $this->filled($key) ? $time->fromInput($this->string($key)->toString()) : null;
        $money = fn (string $key): ?int => $this->filled($key) ? Price::parse($this->string($key)->toString()) : null;

        return [
            'code' => $this->string('code')->toString(),
            'kind' => $kind,
            'percent' => $kind === 'percent' ? $this->integer('percent') : null,
            'amount' => $kind === 'fixed' ? $money('amount') : null,
            'min_total' => $money('min_total'),
            'max_uses' => $this->filled('max_uses') ? $this->integer('max_uses') : null,
            'once_per_email' => $this->boolean('once_per_email'),
            'not_on_sale' => $this->boolean('not_on_sale'),
            'categories' => array_values(array_unique(array_map(strval(...), (array) $this->input('categories', [])))) ?: null,
            'starts_at' => $date('starts_at'),
            'ends_at' => $date('ends_at'),
            'enabled' => $this->boolean('enabled'),
            'note' => $this->filled('note') ? trim($this->string('note')->toString()) : null,
        ];
    }
}
