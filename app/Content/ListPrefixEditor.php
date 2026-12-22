<?php

declare(strict_types=1);

namespace App\Content;

use App\Content\Entries\EntryService;
use App\Content\Events\ListPrefixChanged;
use App\Content\Schema\ContentType;
use App\Content\Schema\SchemaRepository;
use App\Content\Schema\Taxonomy;
use App\Core\Activity\ActivityLogger;
use App\Core\Models\User;
use App\Core\Settings\Settings;

/**
 * Stores the address parts of the lists in the further languages (M13.3).
 * The entries of a changed type get their new addresses (the old ones
 * remembered), and the old list address leads to the new one.
 */
final readonly class ListPrefixEditor
{
    public function __construct(
        private SchemaRepository $schema,
        private Settings $settings,
        private ListPrefixes $lists,
        private PublicUrls $urls,
        private EntryService $entries,
        private ActivityLogger $log,
    ) {}

    /** @return list<ContentType|Taxonomy> what has a list of its own */
    public function listed(): array
    {
        $schema = $this->schema->get();

        return [
            ...array_values(array_filter($schema->types, fn (ContentType $type): bool => $type->public && $type->access === null && $type->urlPrefix !== '')),
            ...array_values(array_filter($schema->taxonomies, fn (Taxonomy $taxonomy): bool => $taxonomy->public && $taxonomy->urlPrefix !== '')),
        ];
    }

    /** @param  array<string, array<string, string>>  $prefixes  by item key and language, without the leading slash; empty for the file's own */
    public function save(array $prefixes, User $user): void
    {
        $before = [];

        foreach ($this->listed() as $item) {
            foreach ($prefixes[ListPrefixes::key($item)] ?? [] as $locale => $own) {
                $before[ListPrefixes::key($item)][$locale] = $this->lists->for($item, $locale);
            }
        }

        $this->settings->set([ListPrefixes::SETTING => array_filter(array_map(fn (array $byLocale): array => array_filter($byLocale, fn (string $value): bool => $value !== ''), $prefixes))]);

        foreach ($this->listed() as $item) {
            foreach ($before[ListPrefixes::key($item)] ?? [] as $locale => $old) {
                $new = $this->lists->for($item, $locale);

                if ($new === $old) {
                    continue;
                }

                if ($item instanceof ContentType) {
                    $this->entries->reprefix($item, $locale);
                }

                event(new ListPrefixChanged($this->urls->to($old, $locale), $this->urls->to($new, $locale)));
            }
        }

        $this->log->log('settings.updated', meta: ['section' => 'list_prefixes'], user: $user);
    }
}
