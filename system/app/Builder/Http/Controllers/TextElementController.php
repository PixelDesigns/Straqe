<?php

declare(strict_types=1);

namespace App\Builder\Http\Controllers;

use App\Builder\Blocks\BuilderSections;
use App\Builder\Blocks\TextBlocks;
use App\Builder\Design\DesignSystem;
use App\Builder\Elements\ElementDefinition;
use App\Builder\Elements\ElementRegistry;
use App\Builder\Templates\PanelData;
use App\Builder\Templates\PublicTypes;
use App\Content\Embeds\Embeds;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use Illuminate\Http\JsonResponse;

/**
 * What the settings of an element standing in a text need (D-175): the
 * types on offer, the forms and sections to pick, the colours of the design.
 * Asked only when an element is first added or opened.
 */
final readonly class TextElementController
{
    public function __invoke(TextBlocks $texts, ElementRegistry $elements, Embeds $embeds, PanelData $panel, DesignSystem $design): JsonResponse
    {
        $options = [];

        // Only their names: the text shows them as the server draws them.
        foreach ($embeds->kinds() as $kind) {
            $options[$kind] = array_map(fn (array $option): array => [...$option, 'html' => ''], $embeds->source($kind)?->options() ?? []);
        }

        return response()->json([
            'types' => $texts->types(),
            'siteElements' => array_values(array_map(fn (ElementDefinition $element): array => $element->toBuilder(), $elements->site())),
            'embeds' => (object) $options,
            'globalSections' => Entry::query()->where('type', BuilderSections::GLOBAL)->whereNot('status', EntryStatus::Trash)->orderBy('title')->get(['id', 'title'])
                ->map(fn (Entry $entry): array => ['id' => $entry->id, 'title' => $entry->title])->values(),
            'queryTypes' => $panel->queryTypes(),
            'typeSources' => (object) $panel->typeSources(),
            'typeNames' => (object) app(PublicTypes::class)->names(),
            'mediaFolders' => $panel->mediaFolders(),
            'design' => $design->get(),
        ]);
    }
}
