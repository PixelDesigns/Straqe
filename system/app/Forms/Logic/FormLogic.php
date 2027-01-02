<?php

declare(strict_types=1);

namespace App\Forms\Logic;

use App\Core\System\Value;

/**
 * Which fields of a send count and what the calculated ones give (M13.4).
 * The browser does the same for the visitor (resources/forms/logic.cjs);
 * the server does not believe it, it works it out again from the answers.
 */
final class FormLogic
{
    public const array OPERATORS = ['is', 'not', 'contains', 'filled', 'empty', 'gt', 'lt'];

    /**
     * The answers as the conditions see them: a list for several choices,
     * the two parts of a name together, '' for nothing.
     *
     * @param  list<array<string, mixed>>  $fields
     * @param  array<mixed>  $input  the "f" of the send
     * @return array<string, string|list<string>>
     */
    public static function answers(array $fields, array $input): array
    {
        $answers = [];

        foreach ($fields as $field) {
            $key = Value::string($field['key']);
            $value = $input[$key] ?? null;

            $answers[$key] = match (true) {
                is_array($value) && $field['type'] === 'name' => trim(implode(' ', array_filter([$value['last'] ?? null, $value['first'] ?? null], is_string(...)))),
                is_array($value) => array_values(array_map(strval(...), array_filter($value, is_scalar(...)))),
                is_scalar($value) => (string) $value,
                default => '',
            };
        }

        return $answers;
    }

    /**
     * @param  array{match?: string, rules?: list<array{field: string, op: string, value?: string}>}|null  $conditions
     * @param  array<string, string|list<string>>  $answers
     */
    public static function shows(?array $conditions, array $answers): bool
    {
        $rules = $conditions['rules'] ?? [];

        if ($rules === []) {
            return true;
        }

        $results = array_map(function (array $rule) use ($answers): bool {
            $answer = $answers[$rule['field']] ?? '';
            $list = is_array($answer) ? $answer : ($answer === '' ? [] : [$answer]);
            $wanted = (string) ($rule['value'] ?? '');

            return match ($rule['op']) {
                'filled' => $list !== [],
                'empty' => $list === [],
                'is' => in_array($wanted, $list, true),
                'not' => ! in_array($wanted, $list, true),
                'contains' => array_filter($list, fn (string $item): bool => str_contains(mb_strtolower($item), mb_strtolower($wanted))) !== [],
                'gt' => $list !== [] && (float) $list[0] > (float) $wanted,
                'lt' => $list !== [] && (float) $list[0] < (float) $wanted,
                default => true,
            };
        }, $rules);

        return ($conditions['match'] ?? 'all') === 'any' ? in_array(true, $results, true) : ! in_array(false, $results, true);
    }

    /**
     * The fields that show for these answers. A field behind a hidden one
     * does not see its answer: a hidden field has none.
     *
     * @param  list<array<string, mixed>>  $fields
     * @param  array<string, string|list<string>>  $answers
     * @return array<string, bool>
     */
    public static function visible(array $fields, array $answers): array
    {
        $visible = [];

        foreach ($fields as $field) {
            /** @var array{match?: string, rules?: list<array{field: string, op: string, value?: string}>}|null $conditions */
            $conditions = $field['conditions'] ?? null;
            $visible[Value::string($field['key'])] = self::shows($conditions, $answers);
        }

        return $visible;
    }

    /**
     * The numbers of the fields, in their order, the calculated ones
     * included: a number field its value, a choice the value of the options
     * picked, a tick box its value when ticked; a hidden field 0.
     *
     * @param  list<array<string, mixed>>  $fields
     * @param  array<string, string|list<string>>  $answers
     * @param  array<string, bool>  $visible
     * @return array<string, float>
     */
    public static function numbers(array $fields, array $answers, array $visible): array
    {
        $values = [];

        foreach ($fields as $field) {
            $key = Value::string($field['key']);
            $answer = $answers[$key] ?? '';

            if (! ($visible[$key] ?? true)) {
                $values[$key] = 0.0;

                continue;
            }

            /** @var array<string, float> $optionValues */
            $optionValues = $field['values'] ?? [];
            $values[$key] = match ($field['type']) {
                'calculation' => Formula::calculate(Value::string($field['formula'] ?? ''), $values),
                'select', 'radio', 'checkboxes' => array_sum(array_map(fn (string $option): float => self::optionValue($option, $optionValues), is_array($answer) ? $answer : ($answer === '' ? [] : [$answer]))),
                'checkbox' => $answer !== '' && $answer !== [] ? Value::float($field['value'] ?? 0) : 0.0,
                default => is_string($answer) && is_numeric($answer) ? (float) $answer : 0.0,
            };
        }

        return $values;
    }

    /**
     * The number of a choice: its own value, or the option itself when it is
     * a number ("3"), else 0. The page gets the same (data-value).
     *
     * @param  array<string, float>  $values
     */
    public static function optionValue(string $option, array $values): float
    {
        return (float) ($values[$option] ?? (is_numeric($option) ? $option : 0));
    }

    /** "152 000 Ft": the number as the language writes it, with the field's text around it. */
    public static function format(float $value, int $decimals, string $prefix, string $suffix, string $locale): string
    {
        [$point, $thousands] = match ($locale) {
            'en' => ['.', ','],
            'de' => [',', '.'],
            default => [',', "\u{a0}"],
        };

        return $prefix.number_format($value, $decimals, $point, $thousands).$suffix;
    }
}
