<?php

declare(strict_types=1);

namespace App\Content\Entries;

use App\Content\ContentException;
use App\Content\ListPrefixes;
use App\Content\Locales;
use App\Content\Models\Entry;
use App\Content\Schema\ContentType;
use App\Content\Schema\SchemaRepository;
use App\Content\Views\ModulePages;
use App\Core\System\Value;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Slugs and full URL paths (spec 6.7). */
final readonly class EntryPaths
{
    private const int MAX_PATH = 512;

    private const int MAX_SLUG = 200;

    public function __construct(private SchemaRepository $schema, private ListPrefixes $lists, private ModulePages $modules) {}

    /** "Árvíztűrő tükörfúrógép" → "arvizturo-tukorfurogep" */
    public static function slug(string $text, string $locale = 'hu'): string
    {
        return rtrim(Str::limit(Str::slug($text, language: $locale), self::MAX_SLUG, ''), '-') ?: 'nevtelen';
    }

    /**
     * Sets slug and path from the parent and the wanted slug, with a number at
     * the end when the address is taken. Does not save.
     */
    public function assign(Entry $entry): void
    {
        $type = $this->schema->get()->type($entry->type);
        $entry->slug = self::slug($entry->slug !== '' ? $entry->slug : $entry->title, $entry->locale);

        if ($entry->isTrashed() || $type === null || ! $type->public) {
            $entry->path = null;

            return;
        }

        $parentPath = $entry->parent_id === null
            ? $this->lists->for($type, $entry->locale)
            : Value::string(Entry::query()->whereKey($entry->parent_id)->value('path'));
        $base = $entry->slug;

        for ($i = 2; $this->isTaken($entry, $path = "{$parentPath}/{$entry->slug}"); $i++) {
            $entry->slug = "{$base}-{$i}";
        }

        if (mb_strlen($path) > self::MAX_PATH) {
            throw ContentException::because('long_path');
        }

        $entry->path = $path;
    }

    /** Call after the entry was saved with a new path. */
    public function moved(Entry $entry, ?string $oldPath): void
    {
        if ($oldPath === $entry->path) {
            return;
        }

        $this->remember($entry, $oldPath);

        foreach (Entry::query()->where('parent_id', $entry->id)->get() as $child) {
            $old = $child->path;
            $this->assign($child);
            $child->timestamps = false;
            $child->save();
            $this->moved($child, $old);
        }
    }

    public function prefix(ContentType $type, ?Entry $parent, string $locale): string
    {
        return ($parent->path ?? $this->lists->for($type, $locale)).'/';
    }

    /** Only addresses that visitors may have seen are worth a redirect. */
    private function remember(Entry $entry, ?string $oldPath): void
    {
        if ($entry->path !== null) {
            // The address is in use again, it must not lead somewhere else.
            DB::table('entry_path_history')->where('locale', $entry->locale)->where('old_path', $entry->path)->delete();
        }

        if ($oldPath !== null && $entry->path !== null && $entry->published_at?->isPast()) {
            DB::table('entry_path_history')->updateOrInsert(
                ['locale' => $entry->locale, 'old_path' => $oldPath],
                ['entry_id' => $entry->id, 'created_at' => now()],
            );
        }
    }

    /** Addresses the system itself uses. */
    public function isReserved(string $path): bool
    {
        // The language codes too: "/en" is the start of the English pages (D-090).
        return in_array(ltrim($path, '/'), [config()->string('cms.admin_path'), 'api', 'assets', 'cache', 'cms-update-runner', 'index', 'install', 'media', 'public', 'site', 'storage', 'system', 'up', ...array_keys(Locales::NATIVE), ...$this->modules->paths()], true);
    }

    private function isTaken(Entry $entry, string $path): bool
    {
        return $this->isReserved($path)
            || Entry::query()
                ->where('locale', $entry->locale)
                ->where('path', $path)
                ->when($entry->exists, fn ($query) => $query->whereKeyNot($entry->id))
                ->exists();
    }
}
