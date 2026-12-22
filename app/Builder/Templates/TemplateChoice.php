<?php

declare(strict_types=1);

namespace App\Builder\Templates;

use App\Builder\Blocks\BuilderSections;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Schema\ContentType;

/** The "Template" panel of an entry's editor: its own layout, or the one of its type. */
final readonly class TemplateChoice
{
    public function __construct(private BuilderSections $sections) {}

    /** @return array{type: string, id: string, value: string, automatic: string|null, options: list<array{value: string, label: string, draft: bool}>}|null null when there is nothing to choose */
    public function data(ContentType $type, Entry $entry): ?array
    {
        if (! $type->public || $type->access !== null) {
            return null;
        }

        $templates = $this->sections->templatesFor($type->key);
        $ids = array_map(fn (Entry $template): string => $template->id, $templates);
        $chosen = in_array($entry->template, $ids, true) ? (string) $entry->template : '';

        // One template every entry gets anyway is no choice.
        if ($templates === [] || (count($templates) === 1 && $chosen === '' && ! BuilderSections::isOnlyChosen($templates[0]) && $templates[0]->status === EntryStatus::Published)) {
            return null;
        }

        $plain = new Entry;
        $plain->type = $type->key;

        return [
            'type' => $type->key,
            'id' => $entry->id,
            'value' => $chosen,
            'automatic' => $this->sections->templateFor($plain, publishedOnly: true)?->title,
            'options' => array_map(fn (Entry $template): array => [
                'value' => $template->id,
                'label' => $template->title,
                'draft' => $template->status !== EntryStatus::Published,
            ], $templates),
        ];
    }

    public function isFor(ContentType $type, string $template): bool
    {
        foreach ($this->sections->templatesFor($type->key) as $known) {
            if ($known->id === $template) {
                return true;
            }
        }

        return false;
    }
}
