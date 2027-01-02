<?php

declare(strict_types=1);

namespace App\Content\Entries;

use App\Core\System\Value;

/**
 * What an entry tells search engines, AI assistants and shares (D-071,
 * D-166). The editor and the page settings of the builder send the same
 * values, and both go through here.
 */
final class SeoData
{
    /** The kinds of page schema.org knows beside a plain one. */
    public const array SCHEMAS = ['AboutPage', 'ContactPage', 'CollectionPage', 'ProfilePage', 'Article'];

    private const array TEXTS = ['title' => 120, 'description' => 320, 'social_title' => 120, 'social_description' => 320, 'ai_summary' => 600];

    /** Off unless switched on. */
    private const array FLAGS = ['noindex', 'nofollow', 'nosnippet', 'noai', 'nollms'];

    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        $rules = [
            'seo' => ['nullable', 'array'],
            'seo.image' => ['nullable', 'ulid'],
            'seo.canonical' => ['nullable', 'url:https,http', 'max:500'],
            'seo.card' => ['nullable', 'in:summary'],
            'seo.schema' => ['nullable', 'in:'.implode(',', self::SCHEMAS)],
        ];

        foreach (self::TEXTS as $key => $max) {
            $rules["seo.{$key}"] = ['nullable', 'string', "max:{$max}"];
        }

        foreach (self::FLAGS as $key) {
            $rules["seo.{$key}"] = ['boolean'];
        }

        return $rules;
    }

    /**
     * The values to keep: empty ones are left out; the canonical address is
     * the developer's, others keep the one stored.
     *
     * @param  array<mixed>  $input  checked by rules()
     * @param  array<string, mixed>|null  $stored
     * @return array<string, string|bool>
     */
    public static function clean(array $input, ?array $stored, bool $asDeveloper): array
    {
        $text = fn (string $key): string => is_scalar($input[$key] ?? null) ? trim((string) preg_replace('/\s+/u', ' ', (string) $input[$key])) : '';
        $values = [];

        foreach (array_keys(self::TEXTS) as $key) {
            $values[$key] = $text($key);
        }

        foreach (self::FLAGS as $key) {
            $values[$key] = filter_var($input[$key] ?? false, FILTER_VALIDATE_BOOLEAN);
        }

        $values['image'] = strtolower($text('image'));
        $values['card'] = $text('card');
        $values['schema'] = $text('schema');
        $values['canonical'] = $asDeveloper ? $text('canonical') : Value::string($stored['canonical'] ?? '');

        return array_filter($values, fn (string|bool $value): bool => $value !== '' && $value !== false);
    }

    /**
     * Every value, for a form.
     *
     * @param  array<string, mixed>|null  $seo
     * @return array<string, string|bool>
     */
    public static function form(?array $seo): array
    {
        $values = [];

        foreach ([...array_keys(self::TEXTS), 'image', 'canonical', 'card', 'schema'] as $key) {
            $values[$key] = is_string($seo[$key] ?? null) ? $seo[$key] : '';
        }

        foreach (self::FLAGS as $key) {
            $values[$key] = ($seo[$key] ?? false) === true;
        }

        return $values;
    }

    /**
     * The "robots" of the page: what it asks of those who read it by machine.
     *
     * @param  array<string, mixed>  $seo
     * @return list<string>
     */
    public static function robots(array $seo, bool $noindex): array
    {
        return array_keys(array_filter([
            'noindex' => $noindex,
            'nofollow' => ($seo['nofollow'] ?? false) === true,
            // Google keeps it out of the AI overviews too.
            'nosnippet' => ($seo['nosnippet'] ?? false) === true,
            'noai' => ($seo['noai'] ?? false) === true,
            'noimageai' => ($seo['noai'] ?? false) === true,
        ]));
    }
}
