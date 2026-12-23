<?php

declare(strict_types=1);

namespace App\Builder\Templates;

use App\Builder\Rendering\Html;
use App\Content\Breadcrumbs;
use App\Content\Models\Entry;
use App\Content\PublicUrls;
use App\Content\Schema\SchemaRepository;

/**
 * The items of the breadcrumbs element after the home page, drawn by the
 * server like the menus (D-135): the home item is the element's own, with
 * its own name. The page shown is the last one and is no link.
 */
final readonly class BreadcrumbMarkup
{
    public function __construct(private Breadcrumbs $breadcrumbs, private SchemaRepository $schema, private PublicUrls $urls) {}

    /**
     * @param  Entry|null  $entry  the page drawn; null for a list or a module's page
     * @param  string|null  $title  the name of that list or page
     */
    public function render(?Entry $entry, ?string $title = null): string
    {
        if ($entry === null) {
            return ($title ?? '') === '' ? '' : self::items([['name' => (string) $title, 'url' => '']]);
        }

        $type = $this->schema->get()->type($entry->type);

        // The home page is where the way starts: it has none.
        if ($type === null || $this->urls->isPicked($entry, 'content.home')) {
            return '';
        }

        return self::items($this->breadcrumbs->of($entry, $type));
    }

    /** What the canvas shows where no page is drawn (a header on its own). */
    public function sample(): string
    {
        return self::items([['name' => (string) __('builder.breadcrumbs.sample_parent'), 'url' => '#'], ['name' => (string) __('builder.breadcrumbs.sample_page'), 'url' => '']]);
    }

    /** @param list<array{name: string, url: string}> $items */
    private static function items(array $items): string
    {
        $html = '';
        $last = count($items) - 1;

        foreach ($items as $index => $item) {
            $html .= $index === $last || $item['url'] === ''
                ? '<li><span aria-current="page">'.Html::escape($item['name']).'</span></li>'
                : '<li><a href="'.Html::escape($item['url']).'">'.Html::escape($item['name']).'</a></li>';
        }

        return $html;
    }
}
