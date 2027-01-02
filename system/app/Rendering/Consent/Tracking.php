<?php

declare(strict_types=1);

namespace App\Rendering\Consent;

use App\Content\Locales;
use App\Content\PublicUrls;
use App\Core\Leads\LeadSources;
use App\Core\Settings\Settings;
use App\Core\System\Value;

/**
 * The measuring codes of the site and the cookie banner that lets them in
 * (D-095): Google Consent Mode v2 "denied" until the visitor agrees, then
 * "granted"; Meta Pixel and the site's own code only after agreeing.
 */
final readonly class Tracking
{
    public const array MODES = ['basic', 'advanced'];

    public const array CATEGORIES = ['statistics', 'marketing'];

    /** @param  list<string>  $waits  what the page drawn waits for beside the site's own codes (PageExtras) */
    public function __construct(private Settings $settings, private Locales $locales, private PublicUrls $urls, private array $waits = []) {}

    /** @param list<string> $waits */
    public function with(array $waits): self
    {
        return new self($this->settings, $this->locales, $this->urls, $waits);
    }

    public function ga4(): string
    {
        $id = strtoupper(trim($this->settings->string('tracking.ga4')));

        return preg_match('/^G-[A-Z0-9]{4,20}$/', $id) === 1 ? $id : '';
    }

    public function gtm(): string
    {
        $id = strtoupper(trim($this->settings->string('tracking.gtm')));

        return preg_match('/^GTM-[A-Z0-9]{4,12}$/', $id) === 1 ? $id : '';
    }

    public function pixel(): string
    {
        $id = trim($this->settings->string('tracking.meta_pixel'));

        return preg_match('/^\d{6,20}$/', $id) === 1 ? $id : '';
    }

    /** "advanced": the Google tag loads before consent, without cookies; "basic": only after. */
    public function mode(): string
    {
        $mode = $this->settings->string('consent.mode');

        return in_array($mode, self::MODES, true) ? $mode : 'basic';
    }

    /** @return array{code: string, category: string} the site's own code, kept for after consent */
    public function custom(): array
    {
        $category = $this->settings->string('tracking.custom_category');

        return [
            'code' => trim($this->settings->string('tracking.custom_code')),
            'category' => in_array($category, self::CATEGORIES, true) ? $category : 'marketing',
        ];
    }

    /** @return array<string, array{id: string, category: string}> the further services (Trackers) */
    public function services(): array
    {
        return Trackers::from($this->settings->get('tracking.services'));
    }

    /** @return list<array{name: string, category: string, purpose: string, kept: string}> what the site itself wrote in the cookie list, in the language drawn: the tags of a Tag Manager container, an own code */
    public function rows(): array
    {
        $rows = [];
        $word = fn (mixed $words): string => is_array($words) ? Value::string(($words[$this->locales->current()] ?? '') ?: ($words[$this->locales->default()] ?? '')) : '';

        foreach ((array) $this->settings->get('consent.rows') as $row) {
            if (is_array($row) && is_string($row['name'] ?? null) && $row['name'] !== '') {
                $rows[] = ['name' => $row['name'], 'category' => in_array($row['category'] ?? null, ['necessary', ...self::CATEGORIES], true) ? (string) $row['category'] : 'marketing', 'purpose' => $word($row['purpose'] ?? null), 'kept' => $word($row['kept'] ?? null)];
            }
        }

        return $rows;
    }

    /** @return list<string> the beginnings of the names of a category's cookies, deleted when its consent is taken back */
    public function prefixes(string $category): array
    {
        return array_merge(...array_map(
            fn (string $key, array $service): array => $service['category'] === $category ? Trackers::ALL[$key]['prefixes'] : [], array_keys($this->services()), $this->services(),
        ));
    }

    /** Which consent lets the Tag Manager container in: "statistics", "marketing", or "any" of the two. */
    public function gtmCategory(): string
    {
        $category = $this->settings->string('tracking.gtm_category');

        return in_array($category, [...self::CATEGORIES, 'any'], true) ? $category : 'marketing';
    }

    /** Whether purchases and sent forms are told to the measuring codes (D-146). */
    public function measures(): bool
    {
        return $this->settings->get('tracking.events') === true && ($this->ga4() !== '' || $this->gtm() !== '' || $this->pixel() !== '' || isset($this->services()['tiktok']));
    }

    /** @return list<string> the categories something is waiting for */
    public function categories(): array
    {
        $custom = $this->custom();
        $gtm = $this->gtm() === '' ? '' : $this->gtmCategory();
        $services = array_column($this->services(), 'category');

        return array_values(array_filter([
            in_array('statistics', $this->waits, true) || in_array('statistics', $services, true) || $this->ga4() !== '' || in_array($gtm, ['statistics', 'any'], true) || ($custom['code'] !== '' && $custom['category'] === 'statistics') ? 'statistics' : null,
            in_array('marketing', $this->waits, true) || in_array('marketing', $services, true) || $this->pixel() !== '' || in_array($gtm, ['marketing', 'any'], true) || ($custom['code'] !== '' && $custom['category'] === 'marketing') || $this->settings->get(LeadSources::SETTING) === true ? 'marketing' : null,
        ]));
    }

    /** Whether the banner is shown: something is waiting for consent, or it is switched on anyway. */
    public function active(): bool
    {
        return $this->categories() !== [] || $this->settings->get('consent.always') === true;
    }

    /** A new number makes every visitor choose again: changed codes, changed texts. */
    public function version(): int
    {
        return max(1, $this->settings->integer('consent.version'));
    }

    /** @return array{title: string, text: string} the banner's text in the language drawn */
    public function texts(): array
    {
        $saved = $this->settings->get('consent.texts');
        $mine = is_array($saved) && is_array($saved[$this->locales->current()] ?? null) ? $saved[$this->locales->current()] : [];

        return [
            'title' => is_string($mine['title'] ?? null) && $mine['title'] !== '' ? $mine['title'] : (string) __('public.consent_title'),
            'text' => is_string($mine['text'] ?? null) && $mine['text'] !== '' ? $mine['text'] : (string) __('public.consent_text'),
        ];
    }

    public function language(): string
    {
        return $this->locales->current();
    }

    /** The privacy notice in the language drawn, if one is picked and published. */
    public function privacyUrl(): ?string
    {
        return $this->urls->page('consent.privacy_page');
    }
}
