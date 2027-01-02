<?php

declare(strict_types=1);

namespace App\Documents\Shop;

use App\Content\Locales;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Models\Term;
use App\Core\Settings\SiteTime;
use App\Core\System\Value;
use App\Documents\DocumentService;
use App\Documents\Models\Document;
use App\Documents\Shop\Models\Requirement;
use App\Shop\Products\ProductService;

/** Which published product has no document of a type it needs, or only an expired one. */
final readonly class Gaps
{
    public const string MISSING = 'missing';

    public const string EXPIRED = 'expired';

    public function __construct(private ProductDocuments $products, private Locales $locales, private SiteTime $time) {}

    /** @return list<array{product: string, title: string, url: string, type: string, reason: string}> */
    public function list(int $limit = 5000): array
    {
        $requirements = Requirement::query()->get();

        if ($requirements->isEmpty()) {
            return [];
        }

        $names = Term::query()->where('taxonomy', 'document_type')->whereIn('translation_group', $requirements->pluck('type_id'))->orderByRaw('locale = ? desc', [$this->locales->default()])->get()->unique('translation_group')->pluck('name', 'translation_group');
        $today = substr($this->time->toInput(now()), 0, 10);
        $types = $this->types();
        $dates = Document::query()->whereNotNull('current_release_id')->get(['id', 'valid_until'])->keyBy('id');
        $gaps = [];

        // A shop can have many thousands: some hundred at a time.
        Entry::query()->where('type', ProductService::TYPE)->where('locale', $this->locales->default())->where('status', EntryStatus::Published)->select(['id', 'title', 'translation_group'])->orderBy('title')->orderBy('id')
            ->chunk(300, function ($entries) use ($requirements, $names, $types, $dates, $today, $limit, &$gaps): bool {
                $groups = array_values($entries->map(fn (Entry $entry): string => $entry->translation_group)->all());
                $documents = $this->products->of($groups);
                $categories = $this->products->categories($groups);

                foreach ($entries as $entry) {
                    foreach ($requirements as $requirement) {
                        if (! isset($names[$requirement->type_id]) || ($requirement->category_id !== null && ! in_array($requirement->category_id, $categories[$entry->translation_group], true))) {
                            continue;
                        }

                        $having = array_filter(array_keys($documents[$entry->translation_group]), fn (string $id): bool => isset($dates[$id]) && in_array($requirement->type_id, $types[$id] ?? [], true));
                        $good = array_any($having, fn (string $id): bool => ($dates[$id]?->valid_until?->format('Y-m-d') ?? '9999') >= $today);

                        // Asked for by two rules: told once.
                        if (! $good) {
                            $gaps["{$entry->id}-{$requirement->type_id}"] = ['product' => $entry->id, 'title' => $entry->title, 'url' => route('content.edit', [ProductService::TYPE, $entry->id], false), 'type' => Value::string($names[$requirement->type_id]), 'reason' => $having === [] ? self::MISSING : self::EXPIRED];
                        }
                    }
                }

                return count($gaps) < $limit;
            });

        return array_slice(array_values($gaps), 0, $limit);
    }

    /** @return array<string, list<string>> the types of each published document, by the groups of both */
    private function types(): array
    {
        $types = [];

        foreach (Entry::query()->where('type', DocumentService::TYPE)->where('status', EntryStatus::Published)->with('terms')->select(['id', 'translation_group'])->lazyById(500) as $entry) {
            foreach ($entry->terms->where('taxonomy', 'document_type') as $term) {
                $types[$entry->translation_group][] = $term->translation_group;
            }
        }

        return $types;
    }
}
