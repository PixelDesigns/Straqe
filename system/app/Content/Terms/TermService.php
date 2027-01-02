<?php

declare(strict_types=1);

namespace App\Content\Terms;

use App\Content\ContentException;
use App\Content\Entries\EntryPaths;
use App\Content\Models\Term;
use App\Content\Schema\Taxonomy;
use App\Core\Activity\ActivityLogger;
use App\Core\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final readonly class TermService
{
    public function __construct(private Settings $settings, private ActivityLogger $log) {}

    /** @param array<string, mixed> $fields */
    public function save(?Term $term, Taxonomy $taxonomy, string $name, string $slug, ?string $parentId, ?string $description, array $fields, ?string $locale = null): Term
    {
        if ($term === null) {
            $term = new Term;
            $term->taxonomy = $taxonomy->key;
            $term->locale = $locale ?? $this->settings->string('site.locale');
            $term->translation_group = strtolower((string) Str::ulid());
        }

        $parentId = $taxonomy->hierarchical ? $parentId : null;
        $this->ensureValidParent($term, $parentId);

        $term->name = $name;
        $term->slug = $this->uniqueSlug($term, $slug !== '' ? $slug : $name);
        $term->parent_id = $parentId;
        $term->description = $description;
        $term->fields = $fields;
        $term->save();

        return $term;
    }

    /** The translation of a term (D-090): same name and fields, parent in that language. */
    public function translate(Term $source, string $locale): Term
    {
        $existing = Term::query()->where('translation_group', $source->translation_group)->where('locale', $locale)->first();

        if ($existing !== null) {
            return $existing;
        }

        $term = new Term;
        $term->taxonomy = $source->taxonomy;
        $term->locale = $locale;
        $term->translation_group = $source->translation_group;
        $term->name = $source->name;
        $term->slug = $this->uniqueSlug($term, $source->name);
        $term->parent_id = $source->parent_id === null ? null : Term::query()
            ->where('translation_group', Term::query()->whereKey($source->parent_id)->value('translation_group'))
            ->where('locale', $locale)->first('id')?->id;
        $term->description = $source->description;
        $term->fields = $source->fields;
        $term->sort_order = $source->sort_order;
        $term->save();
        $this->log->log('term.translated', $term, ['name' => $term->name, 'locale' => $locale]);

        return $term;
    }

    /** Its children move one level up, the entries only lose the term. */
    public function delete(Term $term, Taxonomy $taxonomy): void
    {
        DB::transaction(function () use ($term, $taxonomy): void {
            Term::query()->where('parent_id', $term->id)->update(['parent_id' => $term->parent_id]);
            $term->delete();
            $this->log->log('term.deleted', $term, ['name' => $term->name, 'type' => $taxonomy->singular]);
        });
    }

    private function ensureValidParent(Term $term, ?string $parentId): void
    {
        $ancestorId = $parentId;

        while ($ancestorId !== null) {
            $ancestor = Term::query()->where('taxonomy', $term->taxonomy)->find($ancestorId);

            if ($ancestor === null || ($term->exists && $ancestor->id === $term->id)) {
                throw ContentException::because('bad_parent');
            }

            $ancestorId = $ancestor->parent_id;
        }
    }

    private function uniqueSlug(Term $term, string $wanted): string
    {
        $base = $slug = EntryPaths::slug($wanted, $term->locale);
        $isTaken = fn (string $slug): bool => Term::query()
            ->where('taxonomy', $term->taxonomy)
            ->where('locale', $term->locale)
            ->where('slug', $slug)
            ->when($term->exists, fn ($query) => $query->whereKeyNot($term->id))
            ->exists();

        for ($i = 2; $isTaken($slug); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
