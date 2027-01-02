<?php

declare(strict_types=1);

namespace App\Forms;

use App\Core\Money\Price;
use App\Core\Payments\Gateways;
use App\Core\System\Value;
use App\Forms\Logic\FormLogic;
use App\Forms\Logic\Formula;
use App\Forms\Newsletter\Newsletters;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * What a form may hold (MENUS-FORMS.md 4.): its fields and settings,
 * checked and trimmed when saved, and the rules of what a visitor sends.
 */
final class FormDefinition
{
    public const array TYPES = ['text', 'name', 'email', 'tel', 'textarea', 'number', 'select', 'radio', 'checkboxes', 'checkbox', 'newsletter', 'date', 'file', 'hidden', 'content', 'step', 'calculation'];

    /** Types that take no answer of their own (M13.4: a step starts a page, a calculation is worked out). */
    public const array NO_INPUT = ['content', 'step', 'calculation'];

    /** Types an amount to pay can come from (D-148). */
    public const array AMOUNTS = ['calculation', 'number'];

    public const int MAX_RULES = 10;

    /** What a visitor may send as a file (D-083): documents and photos, nothing that runs or hides its content. */
    public const array FILE_TYPES = ['pdf', 'doc', 'docx', 'odt', 'xls', 'xlsx', 'ods', 'txt', 'jpg', 'png', 'webp'];

    public const array FILE_DEFAULT = ['pdf', 'doc', 'docx', 'jpg', 'png'];

    /** Largest file a field may allow, in MB; the host's own limit may be lower. */
    public const int FILE_MAX_MB = 50;

    public const int MAX_RECIPIENTS = 10;

    /** Types with a list of choices. */
    public const array CHOICES = ['select', 'radio', 'checkboxes'];

    public const array WIDTHS = ['full', 'half', 'third'];

    /** The HTML autocomplete tokens a text or date field may carry. */
    public const array AUTOCOMPLETE = ['organization', 'street-address', 'postal-code', 'address-level2', 'country-name', 'given-name', 'family-name', 'bday', 'url'];

    public const int MAX_FIELDS = 60;

    public const int MAX_OPTIONS = 100;

    /** Longest answer by type, when the field sets none. */
    private const array MAX_LENGTH = ['text' => 255, 'email' => 254, 'tel' => 30, 'textarea' => 5000, 'hidden' => 500];

    /**
     * @param  array<mixed>  $fields
     * @return list<array<string, mixed>>
     *
     * @throws ValidationException
     */
    public static function fields(array $fields): array
    {
        if (count($fields) > self::MAX_FIELDS) {
            throw ValidationException::withMessages(['fields' => __('forms.errors.too_many', ['max' => self::MAX_FIELDS])]);
        }

        $clean = [];
        $keys = [];

        foreach (array_values($fields) as $index => $field) {
            if (! is_array($field) || ! in_array($field['type'] ?? null, self::TYPES, true)) {
                throw ValidationException::withMessages(["fields.{$index}" => __('forms.errors.type')]);
            }

            $type = (string) $field['type'];
            $label = self::text($field['label'] ?? null, 200);
            $key = is_string($field['key'] ?? null) ? $field['key'] : '';

            if (preg_match('/^[a-z][a-z0-9_]{0,39}$/', $key) !== 1 || in_array($key, $keys, true)) {
                throw ValidationException::withMessages(["fields.{$index}" => __('forms.errors.key', ['label' => $label === '' ? $key : $label])]);
            }

            if ($label === '' && ! in_array($type, ['hidden', 'step'], true)) {
                throw ValidationException::withMessages(["fields.{$index}" => __('forms.errors.label')]);
            }

            $keys[] = $key;
            $item = [
                'key' => $key,
                'type' => $type,
                'label' => $label,
                // Signing up for a newsletter is never a condition of sending (GDPR).
                'required' => ($field['required'] ?? false) === true && ! in_array($type, ['hidden', 'content', 'newsletter', 'step', 'calculation'], true),
                'width' => in_array($field['width'] ?? null, self::WIDTHS, true) ? $field['width'] : 'full',
            ];

            // What a plain field holds of the sender, for the browser to fill in (WCAG 1.3.5).
            if (in_array($type, ['text', 'date'], true) && in_array($field['autocomplete'] ?? null, self::AUTOCOMPLETE, true)) {
                $item['autocomplete'] = $field['autocomplete'];
            }

            foreach (['placeholder' => 200, 'help' => 500, 'default' => 500] as $name => $max) {
                if (($value = self::text($field[$name] ?? null, $max)) !== '') {
                    $item[$name] = $value;
                }
            }

            if ($type === 'content') {
                $item['text'] = self::text($field['text'] ?? null, 5000, multiline: true);
            }

            if (in_array($type, self::CHOICES, true)) {
                $options = array_values(array_unique(array_filter(array_map(fn (mixed $option): string => self::text($option, 200), is_array($field['options'] ?? null) ? $field['options'] : []))));

                if ($options === [] || count($options) > self::MAX_OPTIONS) {
                    throw ValidationException::withMessages(["fields.{$index}" => __('forms.errors.options', ['label' => $label])]);
                }

                $item['options'] = $options;
                // What each choice counts in a calculation (M13.4).
                $values = is_array($field['values'] ?? null) ? $field['values'] : [];
                $item['values'] = array_filter(
                    array_combine($options, array_map(fn (string $option): mixed => $values[$option] ?? null, $options)),
                    is_numeric(...),
                );
                $item['values'] = array_map(floatval(...), $item['values']);

                if ($item['values'] === []) {
                    unset($item['values']);
                }
            }

            if ($type === 'checkbox' && is_numeric($field['value'] ?? null)) {
                $item['value'] = (float) $field['value'];
            }

            if ($type === 'calculation') {
                $formula = self::text($field['formula'] ?? null, 500);
                $earlier = array_slice($keys, 0, -1);

                // Only fields above it: so there is no circle, and the order is the counting order.
                if (Formula::parse($formula) === null || array_diff(Formula::references($formula), $earlier) !== []) {
                    throw ValidationException::withMessages(["fields.{$index}" => __('forms.errors.formula', ['label' => $label])]);
                }

                $item['formula'] = $formula;
                $item['decimals'] = max(0, min(4, is_numeric($field['decimals'] ?? null) ? (int) $field['decimals'] : 0));
                // The space in " Ft" counts: not trimmed.
                $item['prefix'] = is_string($field['prefix'] ?? null) ? mb_substr((string) preg_replace('/\p{C}/u', '', $field['prefix']), 0, 20) : '';
                $item['suffix'] = is_string($field['suffix'] ?? null) ? mb_substr((string) preg_replace('/\p{C}/u', '', $field['suffix']), 0, 20) : '';
            }

            if (is_array($field['conditions'] ?? null) && $type !== 'hidden' && $type !== 'step') {
                $item['conditions'] = $field['conditions'];
            }

            if ($type === 'checkbox' && is_array($field['link'] ?? null)) {
                $url = self::text($field['link']['url'] ?? null, 1000);
                $text = self::text($field['link']['text'] ?? null, 200);

                if ($url !== '' && $text !== '' && preg_match('~^(/|https?://)~i', $url) === 1) {
                    $item['link'] = ['url' => $url, 'text' => $text];
                }
            }

            if ($type === 'name') {
                // Two boxes, family name first; the newsletter services get them apart.
                $item['split'] = ($field['split'] ?? true) !== false;
            }

            if ($type === 'file') {
                $accept = array_values(array_intersect(self::FILE_TYPES, Value::strings($field['accept'] ?? null)));
                $item['accept'] = $accept === [] ? self::FILE_DEFAULT : $accept;
                $item['max_mb'] = max(1, min(self::FILE_MAX_MB, is_numeric($field['max_mb'] ?? null) ? (int) $field['max_mb'] : 10));
            }

            if (in_array($type, ['text', 'textarea', 'number'], true)) {
                foreach (['min', 'max'] as $bound) {
                    if (is_numeric($field[$bound] ?? null)) {
                        $item[$bound] = $type === 'number' ? (float) $field[$bound] : max(0, min(5000, (int) $field[$bound]));
                    }
                }
            }

            $clean[] = $item;
        }

        return self::conditions($clean);
    }

    /**
     * The conditions of the fields (M13.4): up to ten rules, each over
     * another field of the form, with a known comparison.
     *
     * @param  list<array<string, mixed>>  $fields
     * @return list<array<string, mixed>>
     */
    private static function conditions(array $fields): array
    {
        $keys = array_column($fields, 'key');

        foreach ($fields as $index => $field) {
            if (! isset($field['conditions'])) {
                continue;
            }

            /** @var array<mixed> $given */
            $given = $field['conditions'];
            $rules = [];

            foreach (array_slice(is_array($given['rules'] ?? null) ? $given['rules'] : [], 0, self::MAX_RULES) as $rule) {
                if (! is_array($rule) || ! in_array($rule['field'] ?? null, $keys, true) || $rule['field'] === $field['key'] || ! in_array($rule['op'] ?? null, FormLogic::OPERATORS, true)) {
                    throw ValidationException::withMessages(["fields.{$index}" => __('forms.errors.condition', ['label' => Value::string($field['label'] ?: $field['key'])])]);
                }

                $rules[] = ['field' => Value::string($rule['field']), 'op' => (string) $rule['op'], 'value' => self::text($rule['value'] ?? null, 200)];
            }

            if ($rules === []) {
                unset($fields[$index]['conditions']);
            } else {
                $fields[$index]['conditions'] = ['match' => ($given['match'] ?? 'all') === 'any' ? 'any' : 'all', 'rules' => $rules];
            }
        }

        return $fields;
    }

    /**
     * @param  array<mixed>  $settings
     * @param  string|null  $locale  of the form, for the texts that are not set: not of the admin who edits it
     * @return array{submit: string, success: string, redirect: string, notify: array{enabled: bool, to: list<string>, subject: string, body: string}, confirm: array{enabled: bool, field: string, subject: string, body: string}, captcha: bool, newsletter: array{provider: string, list: string, signup: bool, double_optin: bool, tags: list<string>, template: string}, payment: array{enabled: bool, currency: string, gateways: list<string>, amount: string, field: string, title: string}}
     */
    public static function settings(array $settings, ?string $locale = null): array
    {
        $redirect = self::text($settings['redirect'] ?? null, 1000);
        $notify = is_array($settings['notify'] ?? null) ? $settings['notify'] : [];
        $newsletter = is_array($settings['newsletter'] ?? null) ? $settings['newsletter'] : [];
        $tags = is_array($newsletter['tags'] ?? null) ? $newsletter['tags'] : explode(',', is_string($newsletter['tags'] ?? null) ? $newsletter['tags'] : '');
        $confirm = is_array($settings['confirm'] ?? null) ? $settings['confirm'] : [];
        $payment = is_array($settings['payment'] ?? null) ? $settings['payment'] : [];
        $recipients = is_array($notify['to'] ?? null) ? $notify['to'] : explode(',', is_string($notify['to'] ?? null) ? $notify['to'] : '');

        return [
            'submit' => self::text($settings['submit'] ?? null, 100) ?: (string) __('forms.defaults.submit', [], $locale),
            'success' => self::text($settings['success'] ?? null, 1000, multiline: true) ?: (string) __('forms.defaults.success', [], $locale),
            // Only a page of this site or a web address.
            'redirect' => preg_match('~^(/|https?://)~i', $redirect) === 1 ? $redirect : '',
            // To the site's people: who and what (MENUS-FORMS.md 5.).
            'notify' => [
                'enabled' => ($notify['enabled'] ?? true) !== false,
                'to' => array_slice(array_values(array_unique(array_filter(
                    array_map(fn (mixed $address): string => self::text($address, 254), $recipients),
                    fn (string $address): bool => filter_var($address, FILTER_VALIDATE_EMAIL) !== false,
                ))), 0, self::MAX_RECIPIENTS),
                'subject' => self::line($notify['subject'] ?? null) ?: (string) __('forms.defaults.notify_subject', [], $locale),
                'body' => self::text($notify['body'] ?? null, 5000, multiline: true) ?: (string) __('forms.defaults.notify_body', [], $locale),
            ],
            // To the visitor, to the address they gave in an e-mail field.
            'confirm' => [
                'enabled' => ($confirm['enabled'] ?? false) === true,
                'field' => is_string($confirm['field'] ?? null) && preg_match('/^[a-z][a-z0-9_]{0,39}$/', $confirm['field']) === 1 ? $confirm['field'] : '',
                'subject' => self::line($confirm['subject'] ?? null) ?: (string) __('forms.defaults.confirm_subject', [], $locale),
                'body' => self::text($confirm['body'] ?? null, 5000, multiline: true) ?: (string) __('forms.defaults.confirm_body', [], $locale),
            ],
            // The captcha of Settings → Integrations, for this form (D-081).
            'captcha' => ($settings['captcha'] ?? false) === true,
            // Signing up the sender to a newsletter service (D-086).
            'newsletter' => [
                'provider' => in_array($newsletter['provider'] ?? null, array_keys(Newsletters::PROVIDERS), true) ? (string) $newsletter['provider'] : '',
                'list' => self::text($newsletter['list'] ?? null, 100),
                // A form that is itself the sign-up: everybody who sends it is signed up, and confirms it by e-mail.
                'signup' => ($newsletter['signup'] ?? false) === true,
                'double_optin' => ($newsletter['double_optin'] ?? true) !== false || ($newsletter['signup'] ?? false) === true,
                'tags' => array_slice(array_values(array_unique(array_filter(array_map(fn (mixed $tag): string => self::text($tag, 50), $tags)))), 0, 10),
                'template' => ctype_digit($template = Value::string($newsletter['template'] ?? '')) ? $template : '',
            ],
            // Paid with the send (D-148): a fixed amount, or what a number or calculated field gives.
            'payment' => [
                'enabled' => ($payment['enabled'] ?? false) === true,
                'currency' => isset(Price::CURRENCIES[$currency = Value::string($payment['currency'] ?? '')]) ? $currency : 'HUF',
                // Empty: every provider that is ready.
                'gateways' => array_values(array_intersect(array_keys(Gateways::ALL), Value::strings($payment['gateways'] ?? null))),
                'amount' => is_string($payment['amount'] ?? null) && Price::parse($payment['amount']) !== null ? $payment['amount'] : '',
                'field' => is_string($payment['field'] ?? null) && preg_match('/^[a-z][a-z0-9_]{0,39}$/', $payment['field']) === 1 ? $payment['field'] : '',
                'title' => self::line($payment['title'] ?? null),
            ],
        ];
    }

    /**
     * A form that takes money needs an amount, and an address to reach the payer at.
     *
     * @param  list<array<string, mixed>>  $fields
     * @param  array{payment: array{enabled: bool, currency: string, gateways: list<string>, amount: string, field: string, title: string}}  $settings
     *
     * @throws ValidationException
     */
    public static function checkPayment(array $fields, array $settings): void
    {
        $payment = $settings['payment'];

        if (! $payment['enabled']) {
            return;
        }

        $isField = array_any($fields, fn (array $field): bool => $field['key'] === $payment['field'] && in_array($field['type'], self::AMOUNTS, true));
        $problem = match (true) {
            $payment['field'] === '' ? (Price::parse($payment['amount']) ?? 0) === 0 : ! $isField => 'payment_amount',
            ! array_any($fields, fn (array $field): bool => $field['type'] === 'email' && $field['required'] === true && ! isset($field['conditions'])) => 'payment_email',
            default => null,
        };

        if ($problem !== null) {
            throw ValidationException::withMessages(['settings.payment' => __("forms.errors.{$problem}")]);
        }
    }

    /** A subject: one line, so nothing can be slipped into the mail's headers. */
    private static function line(mixed $value): string
    {
        return self::text(is_string($value) ? str_replace(["\r", "\n"], ' ', $value) : null, 200);
    }

    /**
     * The rules of a send, by "f.key".
     *
     * @param  list<array<string, mixed>>  $fields
     * @param  array<string, bool>  $visible  a field hidden by its conditions is not checked (M13.4)
     * @return array{rules: array<string, list<mixed>>, attributes: array<string, string>}
     */
    public static function rules(array $fields, array $visible = []): array
    {
        $rules = [];
        $attributes = [];

        foreach ($fields as $field) {
            $type = Value::string($field['type']);

            if (in_array($type, self::NO_INPUT, true) || ! ($visible[Value::string($field['key'])] ?? true)) {
                continue;
            }

            $name = 'f.'.Value::string($field['key']);
            $attributes[$name] = Value::string($field['label']);

            if ($type === 'name' && ($field['split'] ?? true) === true) {
                $presence = $field['required'] === true ? 'required' : 'nullable';
                $rules[$name] = ['nullable', 'array'];
                $rules["{$name}.last"] = [$presence, 'string', 'max:100'];
                $rules["{$name}.first"] = [$presence, 'string', 'max:100'];
                $attributes["{$name}.last"] = (string) __('forms.public.last_name');
                $attributes["{$name}.first"] = (string) __('forms.public.first_name');

                continue;
            }
            $rule = [$field['required'] === true ? 'required' : 'nullable'];
            $max = isset($field['max']) && $type !== 'number' ? Value::int($field['max']) : (self::MAX_LENGTH[$type] ?? null);

            $rule = [...$rule, ...match ($type) {
                'email' => ['string', 'email:rfc', "max:{$max}"],
                'tel' => ['string', 'regex:/^[0-9+()\/ .-]{5,30}$/'],
                'number' => array_values(array_filter(['numeric', isset($field['min']) ? 'min:'.Value::string($field['min']) : null, isset($field['max']) ? 'max:'.Value::string($field['max']) : null])),
                'select', 'radio' => ['string', Rule::in(Value::strings($field['options']))],
                'checkboxes' => ['array', 'max:'.self::MAX_OPTIONS],
                'checkbox' => $field['required'] === true ? ['accepted'] : ['in:1,on,yes'],
                'newsletter' => ['in:1,on,yes'],
                'name' => ['string', 'max:200'],
                'date' => ['date_format:Y-m-d'],
                // The content is checked too (FormFiles::check), not only the name.
                'file' => ['file', 'max:'.(Value::int($field['max_mb'] ?? 10) * 1024), 'extensions:'.implode(',', self::extensionsOf($field))],
                default => array_values(array_filter(['string', isset($field['min']) ? 'min:'.Value::int($field['min']) : null, "max:{$max}"])),
            }];
            $rules[$name] = $rule;

            if ($type === 'checkboxes') {
                $rules["{$name}.*"] = ['string', Rule::in(Value::strings($field['options']))];
            }
        }

        return ['rules' => $rules, 'attributes' => $attributes];
    }

    /**
     * @param  array<string, mixed>  $field
     * @return list<string> with the other spellings ("jpeg")
     */
    public static function extensionsOf(array $field): array
    {
        /** @var list<string> $accept */
        $accept = $field['accept'] ?? self::FILE_DEFAULT;

        return in_array('jpg', $accept, true) ? [...$accept, 'jpeg'] : $accept;
    }

    private static function text(mixed $value, int $max, bool $multiline = false): string
    {
        if (! is_string($value)) {
            return '';
        }

        $value = str_replace("\r\n", "\n", $value);
        $value = $multiline ? (string) preg_replace('/[^\P{C}\n]/u', '', $value) : (string) preg_replace('/\p{C}/u', '', $value);

        return mb_substr(trim($value), 0, $max);
    }
}
