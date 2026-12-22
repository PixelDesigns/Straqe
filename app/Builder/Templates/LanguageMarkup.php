<?php

declare(strict_types=1);

namespace App\Builder\Templates;

use App\Builder\Rendering\Html;
use App\Content\Locales;
use App\Content\Models\Entry;
use App\Content\PublicUrls;

/**
 * The list of the language switcher element (MULTILINGUAL.md 4.), drawn by
 * the server like the menus: each language in its own words, leading to
 * this page's translation, or to that language's home page.
 */
final readonly class LanguageMarkup
{
    public function __construct(private Locales $locales, private PublicUrls $urls) {}

    /**
     * @param  Entry|null  $entry  the page drawn; null for a list or a search
     * @param  array<string, string>  $lists  the addresses of that list, by language
     */
    public function render(?Entry $entry, array $lists = []): string
    {
        if (! $this->locales->isMultilingual()) {
            return '';
        }

        $current = $this->locales->current();
        $html = '<ul class="b-lang-list">';

        foreach ($this->urls->alternates($entry, $lists) as $alternate) {
            $locale = $alternate['locale'];
            $isCurrent = $locale === $current;
            $html .= '<li class="b-lang-item'.($isCurrent ? ' is-current' : '').'">'
                .'<a class="b-lang-link" href="'.Html::escape($alternate['url']).'" hreflang="'.$locale.'" lang="'.$locale.'"'.($isCurrent ? ' aria-current="true"' : '').'>'
                .'<span class="b-lang-code">'.strtoupper($locale).'</span>'
                .'<span class="b-lang-name">'.Html::escape($this->locales->nativeName($locale)).'</span></a></li>';
        }

        return $html.'</ul>';
    }
}
