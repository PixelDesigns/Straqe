<?php

declare(strict_types=1);

namespace App\Prices\Http;

use App\Core\Money\Price;
use App\Core\System\Value;
use App\Prices\PriceList;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class PriceListRequest extends FormRequest
{
    private const int MAX_ITEMS = 300;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $texts = fn (string $key, int $max): array => [$key => ['nullable', 'array'], "{$key}.*" => ['nullable', 'string', "max:{$max}"]];

        return [
            'currency' => ['required', Rule::in(array_keys(Price::CURRENCIES))],
            'groups' => ['present', 'list', 'max:50'],
            'groups.*.id' => ['present', 'nullable', 'string', 'regex:'.PriceList::ID],
            ...$texts('groups.*.name', 120),
            'groups.*.items' => ['present', 'list'],
            'groups.*.items.*.id' => ['present', 'nullable', 'string', 'regex:'.PriceList::ID],
            ...$texts('groups.*.items.*.name', 160),
            'groups.*.items.*.amount' => ['present', 'nullable', 'string', 'regex:/^\d{1,9}(\.\d{1,4})?$/'],
            'groups.*.items.*.from' => ['required', 'boolean'],
            ...$texts('groups.*.items.*.unit', 60),
            ...$texts('groups.*.items.*.note', 300),
            ...$texts('groups.*.items.*.instead', 120),
        ];
    }

    /** @return list<\Closure(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $groups = is_array($given = $this->input('groups')) ? $given : [];
            $ids = [];
            $count = 0;
            $isNamed = fn (mixed $part): bool => is_array($part) && is_array($part['name'] ?? null) && array_filter($part['name'], fn (mixed $name): bool => is_string($name) && trim($name) !== '') !== [];

            foreach ($groups as $index => $group) {
                $isNamed($group) || $validator->errors()->add("groups.{$index}.name", (string) __('prices.errors.group'));
                $group = Value::array($group);
                $ids[] = $group['id'] ?? null;

                foreach (Value::array($group['items'] ?? null) as $at => $item) {
                    $isNamed($item) || $validator->errors()->add("groups.{$index}.items.{$at}.name", (string) __('prices.errors.name'));
                    $ids[] = Value::array($item)['id'] ?? null;
                    $count++;
                }
            }

            $ids = array_filter($ids, is_string(...));

            if ($count > self::MAX_ITEMS || count($ids) !== count(array_unique($ids))) {
                $validator->errors()->add('groups', (string) __('prices.errors.many', ['max' => self::MAX_ITEMS]));
            }
        }];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['groups.*.items.*.amount.regex' => (string) __('prices.errors.amount')];
    }

    /** @return list<array{id: string|null, name: array<string, string|null>, items: list<array{id: string|null, name: array<string, string|null>, amount: string|null, from: bool, unit?: array<string, string|null>, note?: array<string, string|null>, instead?: array<string, string|null>}>}> */
    public function groups(): array
    {
        /** @var list<array{id: string|null, name: array<string, string|null>, items: list<array{id: string|null, name: array<string, string|null>, amount: string|null, from: bool|int|string}>}> $groups */
        $groups = $this->validated('groups');

        return array_map(fn (array $group): array => [...$group, 'items' => array_map(fn (array $item): array => [...$item, 'from' => (bool) $item['from']], $group['items'])], $groups);
    }
}
