<?php

declare(strict_types=1);

namespace App\Rendering\Pages;

use App\Builder\Templates\DynamicData;
use App\Content\Conditions\Conditions;
use App\Content\Conditions\Facts;
use App\Content\Conditions\Guards;
use App\Content\Conditions\Visitor;
use App\Content\Locales;
use App\Content\Models\Entry;
use App\Content\PublicUrls;
use App\Content\Schema\ContentType;
use App\Content\Schema\SchemaRepository;
use App\Core\Modules\ModuleState;
use App\Core\Settings\SiteTime;
use App\Rendering\Cache\PageCache;

/** Who sees the page of an entry, by the conditions in its page settings (D-166). */
final readonly class PageAccess
{
    public function __construct(
        private SchemaRepository $schema,
        private Locales $locales,
        private SiteTime $time,
        private ModuleState $modules,
        private PageCache $cache,
        private PublicUrls $urls,
        private Guards $guards,
    ) {}

    public function allows(Entry $entry, Visitor $visitor): bool
    {
        // A module keeps it for some (a document of the library).
        if (! $this->guards->admits($entry, $visitor)) {
            return false;
        }

        $conditions = $entry->page['conditions'] ?? [];

        if ($conditions === []) {
            return true;
        }

        $type = $this->schema->get()->type($entry->type);
        $now = $this->time->toInput(now());
        $turns = Conditions::nextChange($conditions, $now);

        // The page as it is stored now is wrong from then on.
        if ($turns !== null) {
            $this->cache->expireAt($turns);
        }

        return $type !== null && Conditions::hold($conditions, new Facts($visitor, $this->locales->current(), $now, $this->values($entry, $type), Facts::page($entry)));
    }

    /** Where somebody it is not for is sent, or null: then there is no such page. */
    public function otherwise(Entry $entry): ?string
    {
        $target = $entry->page['otherwise'] ?? null;

        // Not to itself, over and over.
        return is_string($target) && $target !== $this->urls->entry($entry) ? $target : null;
    }

    /** @return array<string, array{kind: string, value: string}> what the "value of a field" conditions look at */
    public function values(Entry $entry, ContentType $type): array
    {
        if ($this->modules->isModuleEnabled('builder')) {
            return app(DynamicData::class)->values($entry, $type, whole: false);
        }

        // Without the builder the fields as they are kept.
        $values = ['title' => ['kind' => 'text', 'value' => $entry->title]];

        foreach ($entry->fields as $key => $value) {
            $values["fields.{$key}"] = ['kind' => 'text', 'value' => match (true) {
                is_scalar($value) => (string) $value,
                is_array($value) => implode(', ', array_filter($value, is_scalar(...))) ?: ($value === [] ? '' : '1'),
                default => '',
            }];
        }

        return $values;
    }
}
