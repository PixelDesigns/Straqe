<?php

declare(strict_types=1);

namespace App\Content;

use App\Core\Settings\Settings;
use Closure;

/**
 * The languages of the content (MULTILINGUAL.md 3.): the site's own one
 * first, then the others the Languages module adds. Without the module the
 * site has one language, and the translations stay hidden.
 */
final class Locales
{
    /** Each language in its own words, for the language switcher of the visitors. */
    public const array NATIVE = [
        'hu' => 'Magyar', 'en' => 'English', 'de' => 'Deutsch', 'sk' => 'Slovenčina', 'ro' => 'Română',
        'hr' => 'Hrvatski', 'sr' => 'Srpski', 'sl' => 'Slovenščina', 'uk' => 'Українська', 'cs' => 'Čeština',
        'pl' => 'Polski', 'it' => 'Italiano', 'fr' => 'Français', 'es' => 'Español',
    ];

    /** @var (Closure(): list<string>)|null */
    private ?Closure $others = null;

    /** The language of what is being drawn now: a public page's, or the edited entry's. */
    private ?string $current = null;

    public function __construct(private readonly Settings $settings) {}

    /** @param  Closure(): list<string>  $others  the further languages, in the order of the switcher */
    public function using(Closure $others): void
    {
        $this->others = $others;
    }

    /** From now on in this request, things are drawn in this language (MULTILINGUAL.md 4.). */
    public function use(string $locale): void
    {
        $this->current = $this->has($locale) ? $locale : null;
    }

    public function current(): string
    {
        return $this->current ?? $this->default();
    }

    /**
     * Something the visitors see, drawn inside the admin (the builder's canvas):
     * in the language of the content, not of who edits it.
     *
     * @template T
     *
     * @param  Closure(): T  $draw
     * @return T
     */
    public function drawing(Closure $draw): mixed
    {
        $admin = app()->getLocale();
        app()->setLocale($this->current());

        try {
            return $draw();
        } finally {
            app()->setLocale($admin);
        }
    }

    /**
     * The same for a visitor's request that has no page (the cookie banner's),
     * in the language of the page it came from.
     *
     * @template T
     *
     * @param  Closure(): T  $draw
     * @return T
     */
    public function during(string $locale, Closure $draw): mixed
    {
        $before = $this->current;
        $this->use($locale);

        try {
            return $this->drawing($draw);
        } finally {
            $this->current = $before;
        }
    }

    public function nativeName(string $locale): string
    {
        return self::NATIVE[$locale] ?? $this->name($locale);
    }

    public function default(): string
    {
        return $this->settings->string('site.locale') ?: 'hu';
    }

    /** @return list<string> the default one first */
    public function all(): array
    {
        // Not from the language file: on an English page that is not the Hungarian one.
        $known = array_keys(self::NATIVE);
        $others = $this->others === null ? [] : ($this->others)();

        return array_values(array_unique([$this->default(), ...array_intersect($others, $known)]));
    }

    public function isMultilingual(): bool
    {
        return count($this->all()) > 1;
    }

    public function has(string $locale): bool
    {
        return in_array($locale, $this->all(), true);
    }

    public function name(string $locale): string
    {
        $name = trans("locales.{$locale}");

        return is_string($name) ? $name : $locale;
    }

    /** @return list<array{code: string, name: string}> */
    public function options(): array
    {
        return array_map(fn (string $code): array => ['code' => $code, 'name' => $this->name($code)], $this->all());
    }
}
