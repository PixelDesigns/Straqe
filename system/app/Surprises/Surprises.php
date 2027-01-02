<?php

declare(strict_types=1);

namespace App\Surprises;

use App\Content\Locales;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Core\Modules\Modules;
use App\Core\Settings\Settings;
use App\Core\System\Value;

/**
 * The small surprises of the site (D-184), each switched on by itself: a
 * word on the tab left behind, words in the source, a secret word, and
 * confetti when something was sent or ordered. Nothing is kept in the
 * browser and nothing is sent anywhere.
 */
final readonly class Surprises
{
    public const string SOURCE = 'surprises.source';

    public const string TAB = 'surprises.tab';

    public const string SECRET = 'surprises.secret';

    public const string DONE = 'surprises.done';

    /** Where the popups live (App\Popups); without that module there is none to open. */
    public const string POPUP = 'popup';

    public function __construct(private Settings $settings, private Locales $locales, private Modules $modules) {}

    /** @return array{on: bool, text: string} */
    public function source(): array
    {
        $value = $this->value(self::SOURCE);

        return ['on' => ($value['on'] ?? false) === true, 'text' => self::text($value['text'] ?? null)];
    }

    /** @return array{on: bool, when: string, texts: array<string, array{away: string, cart: string}>} */
    public function tab(): array
    {
        $value = $this->value(self::TAB);
        $texts = [];

        foreach ($this->locales->all() as $locale) {
            $own = Value::array(Value::array($value['texts'] ?? null)[$locale] ?? null);
            $texts[$locale] = ['away' => self::text($own['away'] ?? null), 'cart' => self::text($own['cart'] ?? null)];
        }

        return ['on' => ($value['on'] ?? false) === true, 'when' => ($value['when'] ?? '') === 'cart' ? 'cart' : 'always', 'texts' => $texts];
    }

    /** @return array{on: bool, by: string, word: string, confetti: bool, popup: string, texts: array<string, string>} */
    public function secret(): array
    {
        $value = $this->value(self::SECRET);
        $texts = [];

        foreach ($this->locales->all() as $locale) {
            $texts[$locale] = self::text(Value::array($value['texts'] ?? null)[$locale] ?? null);
        }

        return [
            'on' => ($value['on'] ?? false) === true,
            'by' => ($value['by'] ?? '') === 'arrows' ? 'arrows' : 'word',
            'word' => self::text($value['word'] ?? null),
            'confetti' => ($value['confetti'] ?? true) === true,
            'popup' => self::text($value['popup'] ?? null),
            'texts' => $texts,
        ];
    }

    public function done(): bool
    {
        return $this->settings->get(self::DONE) === true;
    }

    public function hasShop(): bool
    {
        return $this->modules->isEnabled('shop');
    }

    public function hasPopups(): bool
    {
        return $this->modules->isEnabled('popups');
    }

    /** What comes at the end of a page: only the scripts of what is on. */
    public function markup(): string
    {
        $locale = $this->locales->current();
        $tab = $this->tab();
        $secret = $this->secret();
        $isSecret = $secret['on'] && ($secret['by'] === 'arrows' || $secret['word'] !== '');
        $html = '';

        if ($tab['on']) {
            $away = $tab['texts'][$locale]['away'] ?? '';
            $cart = $tab['texts'][$locale]['cart'] ?? '';
            $cartOnly = $tab['when'] === 'cart' && $this->hasShop();
            $html .= self::script('tab', [
                'away' => $cartOnly ? '' : ($away !== '' ? $away : (string) __('public.surprises.away')),
                'cart' => $this->hasShop() ? ($cart !== '' ? $cart : (string) __('public.surprises.cart')) : '',
            ]);
        }

        if (($isSecret && $secret['confetti']) || $this->done()) {
            $html .= self::script('confetti');
        }

        if ($isSecret) {
            $text = $secret['texts'][$locale] ?? '';
            $html .= self::script('secret', [
                'word' => $secret['by'] === 'word' ? $secret['word'] : '',
                'confetti' => $secret['confetti'],
                'popup' => $this->popupName($secret['popup']),
                'text' => $text !== '' ? $text : (string) __('public.surprises.found'),
            ]);
        }

        return $this->done() ? $html.self::script('done') : $html;
    }

    /** The popup answers to its slug, that of the language drawn (BuilderSections::popupsFor). */
    private function popupName(string $id): string
    {
        $popup = $id === '' || ! $this->hasPopups() ? null : Entry::query()->where('type', self::POPUP)->where('status', EntryStatus::Published)->find($id, ['id', 'slug', 'locale', 'translation_group']);

        if ($popup === null || $popup->locale === $this->locales->current()) {
            return (string) $popup?->slug;
        }

        $translated = Entry::query()->where('translation_group', $popup->translation_group)->where('locale', $this->locales->current())->where('status', EntryStatus::Published)->value('slug');

        return is_string($translated) ? $translated : (string) $popup->slug;
    }

    /**
     * A script of resources/surprises without its comments and indents, which
     * are whole lines there; "T" is what it is told.
     *
     * @param  array<string, bool|string>  $told
     */
    private static function script(string $name, array $told = []): string
    {
        $lines = array_map(trim(...), explode("\n", (string) file_get_contents(resource_path("surprises/{$name}.js"))));
        $code = implode("\n", array_filter($lines, fn (string $line): bool => $line !== '' && ! str_starts_with($line, '//')));

        return '<script>(function(T){'.$code.'})('.json_encode((object) $told, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS).')</script>';
    }

    /** @return array<mixed> */
    private function value(string $key): array
    {
        $value = $this->settings->get($key);

        return is_array($value) ? $value : [];
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
