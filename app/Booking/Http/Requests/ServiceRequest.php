<?php

declare(strict_types=1);

namespace App\Booking\Http\Requests;

use App\Booking\Hours;
use App\Booking\Models\Service;
use App\Content\Locales;
use App\Core\Money\Price;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ServiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $default = app(Locales::class)->default();

        return [
            'names' => ['required', 'array'], "names.{$default}" => ['required', 'string', 'max:160'], 'names.*' => ['nullable', 'string', 'max:160'], 'texts' => ['nullable', 'array'], 'texts.*' => ['nullable', 'string', 'max:1000'],
            'kind' => ['required', Rule::in(Service::KINDS)], 'minutes' => ['required', 'integer', 'between:5,1440'], 'units_min' => ['required', 'integer', 'between:1,366'], 'units_max' => ['required', 'integer', 'gte:units_min', 'max:366'],
            'step' => ['nullable', 'integer', 'between:5,1440'], 'buffer_before' => ['required', 'integer', 'between:0,480'], 'buffer_after' => ['required', 'integer', 'between:0,480'],
            'price' => ['nullable', 'string', 'regex:/^\d{1,9}(\.\d{1,4})?$/', Rule::requiredIf(fn (): bool => $this->input('payment') !== 'none')], 'payment' => ['required', Rule::in(Service::PAYMENTS)],
            'deposit' => ['nullable', 'required_if:payment,percent,fixed', 'string', $this->input('payment') === 'percent' ? 'regex:/^([1-9]\d?|100)$/' : 'regex:/^\d{1,9}(\.\d{1,4})?$/'],
            'notice_hours' => ['required', 'integer', 'between:0,2160'], 'horizon_days' => ['required', 'integer', 'between:1,730'], 'approval' => ['required', 'boolean'], 'holds' => ['required', 'boolean'],
            'capacity' => ['required', 'integer', 'between:1,1000'], 'weeks_max' => ['required', 'integer', 'between:1,26'], 'hours' => ['nullable', 'array'], 'staff' => ['nullable', 'list'], 'staff.*' => [Rule::exists('booking_staff', 'id')],
            'locations' => ['nullable', 'list'], 'locations.*' => [Rule::exists('booking_locations', 'id')], 'color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'], 'enabled' => ['required', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [...array_map(strval(...), (array) trans('booking.fields')), 'names.'.app(Locales::class)->default() => (string) __('booking.fields.names')];
    }

    /** @return array<string, mixed> */
    public function service(): array
    {
        $input = $this->validated();
        $texts = fn (string $key): array => array_filter(array_map(fn (?string $text): string => trim((string) $text), array_intersect_key($input[$key] ?? [], array_flip(app(Locales::class)->all()))), fn (string $text): bool => $text !== '');
        $kind = $input['kind'];
        $payment = $kind === 'request' ? 'none' : $input['payment'];

        return [
            'names' => $texts('names'), 'texts' => $texts('texts'), 'kind' => $kind, 'minutes' => (int) $input['minutes'],
            'units_min' => in_array($kind, ['time', 'days'], true) ? (int) $input['units_min'] : 1, 'units_max' => in_array($kind, ['time', 'days'], true) ? (int) $input['units_max'] : 1,
            'step' => isset($input['step']) ? (int) $input['step'] : null, 'buffer_before' => (int) $input['buffer_before'], 'buffer_after' => (int) $input['buffer_after'],
            'price' => isset($input['price']) ? Price::parse($input['price']) : null, 'payment' => $payment, 'deposit' => match ($payment) {
                'percent' => (int) $input['deposit'], 'fixed' => Price::parse($input['deposit']), default => null
            },
            'notice_hours' => (int) $input['notice_hours'], 'horizon_days' => (int) $input['horizon_days'], 'approval' => $this->boolean('approval'), 'holds' => $this->boolean('holds'), 'capacity' => (int) $input['capacity'],
            'weeks_max' => $kind === 'time' ? (int) $input['weeks_max'] : 1, 'hours' => is_array($input['hours'] ?? null) ? Hours::clean($input['hours']) : null,
            'staff' => ($input['staff'] ?? null) ?: null, 'locations' => ($input['locations'] ?? null) ?: null, 'color' => strtolower((string) ($input['color'] ?? '')), 'enabled' => $this->boolean('enabled'),
        ];
    }
}
