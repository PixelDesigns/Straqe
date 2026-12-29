<?php

declare(strict_types=1);

namespace App\Prices;

use App\Content\Embeds\EmbedResult;
use App\Content\Embeds\EmbedSource;
use App\Content\Locales;
use Illuminate\Http\Request;

/** A group of the price list, or all of it, in the "price-list" element. */
final readonly class PriceEmbed implements EmbedSource
{
    public const string KIND = 'price-list';

    public const string ALL = 'all';

    public function __construct(private PriceList $prices, private Locales $locales) {}

    public function options(): array
    {
        return [
            ['id' => self::ALL, 'name' => (string) __('prices.all')],
            ...array_map(fn (array $group): array => ['id' => $group['id'], 'name' => $this->prices->in($group['name'], $this->locales->default())], $this->prices->groups()),
        ];
    }

    public function render(string $id): string
    {
        $locale = $this->locales->current();
        $currency = $this->prices->currency();
        $html = '';

        foreach ($this->prices->groups() as $group) {
            if (($id !== self::ALL && $id !== $group['id']) || $group['items'] === []) {
                continue;
            }

            $rows = '';

            foreach ($group['items'] as $item) {
                $note = $this->prices->in($item['note'], $locale);
                $rows .= '<li><span class="b-pl-name">'.e($this->prices->in($item['name'], $locale)).'</span><span class="b-pl-dots" aria-hidden="true"></span>'
                    .'<span class="b-pl-price">'.e($this->prices->shown($item, $locale, $currency)).'</span>'
                    .($note === '' ? '' : '<span class="b-pl-note">'.e($note).'</span>').'</li>';
            }

            $html .= '<div class="b-pl-group"><h3 class="b-pl-heading">'.e($this->prices->in($group['name'], $locale)).'</h3><ul role="list">'.$rows.'</ul></div>';
        }

        return $html;
    }

    public function submit(string $id, Request $request): EmbedResult
    {
        return new EmbedResult(false, '', status: 404);
    }
}
