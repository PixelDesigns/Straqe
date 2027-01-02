<?php

declare(strict_types=1);

namespace App\Rendering\Consent;

use App\Content\Embeds\EmbedResult;
use App\Content\Embeds\EmbedSource;
use App\Content\Locales;
use App\Core\Privacy\Disclosures;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * What the site keeps in a browser and who gets data, for the visitor
 * (D-202): in the banner by the kinds of consent, and whole on a page (the
 * "cookie-list" element). It is made of what is set up now, so it can not
 * be out of date.
 */
final readonly class CookieList implements EmbedSource
{
    public const string KIND = 'cookie-list';

    /** What can be shown: everything, or only the cookies. */
    private const array SCOPES = ['all', 'storage'];

    /** Under which kind of consent of the banner a line stands. What is only loaded on a click, or comes with an order, is no question of the banner. */
    private const array BANNER = ['necessary' => 'necessary', 'action' => 'necessary', 'statistics' => 'statistics', 'marketing' => 'marketing'];

    private const string CACHE = 'consent.cookies';

    public function __construct(private Disclosures $disclosures, private Locales $locales) {}

    public function options(): array
    {
        return array_map(fn (string $scope): array => ['id' => $scope, 'name' => (string) __("disclosures.scopes.{$scope}")], self::SCOPES);
    }

    public function render(string $id): string
    {
        $all = $this->known();
        $groups = $id === 'storage' ? ['storage'] : array_keys($all);
        $html = '';

        foreach ($groups as $group) {
            $rows = $all[$group];

            if ($rows === []) {
                continue;
            }

            $html .= '<div class="b-cl-group"><h3 class="b-cl-heading">'.e(__("disclosures.groups.{$group}")).'</h3><ul class="b-cl-list" role="list">'
                .implode('', array_map(fn (array $row): string => '<li class="b-cl-item"><p class="b-cl-name">'.e($row['name']).'</p><p class="b-cl-purpose">'.e($row['purpose']).'</p><dl class="b-cl-facts">'
                    .'<div><dt>'.e(__('disclosures.kept')).'</dt><dd>'.e($row['kept']).'</dd></div><div><dt>'.e(__('disclosures.why')).'</dt><dd>'.e($row['basis']).'</dd></div></dl></li>', $rows))
                .'</ul>'
                // What counts without a cookie can be told not to (the Statistics module draws the button's words).
                .($group === 'own' ? '<p class="b-cl-off"><button type="button" class="b-cl-switch" data-cms-stat-off data-off="'.e(__('disclosures.visits_off.do')).'" data-on="'.e(__('disclosures.visits_off.undo')).'" hidden></button></p>' : '')
                .'</div>';
        }

        // Shown by the banner's script: without a banner there is nothing to open.
        return $html === '' ? '' : $html.'<p class="b-cl-open" hidden><a href="#suti-beallitasok">'.e(__('disclosures.open')).'</a></p>';
    }

    public function submit(string $id, Request $request): EmbedResult
    {
        return new EmbedResult(false, status: 404);
    }

    /**
     * The lines of the banner. Asked for when a visitor opens the settings,
     * so no page is longer for it.
     *
     * @return array<string, list<array{name: string, purpose: string, kept: string}>> by the kind of consent
     */
    public function forBanner(): array
    {
        $lines = [];
        $all = $this->known();

        foreach ([...$all['storage'], ...array_filter($all['services'], fn (array $row): bool => in_array($row['group'], ['statistics', 'marketing'], true)), ...$all['own']] as $row) {
            $kind = self::BANNER[$row['group']] ?? null;

            if ($kind !== null) {
                $lines[$kind][] = ['name' => $row['name'], 'purpose' => $row['purpose'], 'kept' => $row['kept']];
            }
        }

        return $lines;
    }

    /**
     * Worked out once an hour: the modules look through the pages for it.
     *
     * @return array{storage: list<array{name: string, purpose: string, kept: string, basis: string, group: string}>, services: list<array{name: string, purpose: string, kept: string, basis: string, group: string}>, own: list<array{name: string, purpose: string, kept: string, basis: string, group: string}>}
     */
    private function known(): array
    {
        /** @var array{storage: list<array{name: string, purpose: string, kept: string, basis: string, group: string}>, services: list<array{name: string, purpose: string, kept: string, basis: string, group: string}>, own: list<array{name: string, purpose: string, kept: string, basis: string, group: string}>} */
        return Cache::remember(self::CACHE.'.'.app()->getLocale(), 3600, $this->disclosures->all(...));
    }

    /** With the stored pages: anything they show may have changed. */
    public function forget(): void
    {
        foreach ($this->locales->all() as $locale) {
            Cache::forget(self::CACHE.'.'.$locale);
        }
    }
}
