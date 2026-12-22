<?php

declare(strict_types=1);

namespace App\Rendering\Redirects;

use App\Content\Locales;
use App\Content\Models\Entry;
use App\Content\PublicUrls;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

/**
 * Where an old address leads (FRONTEND.md 7.): a rule of Settings →
 * Redirects first (exact, then the longest prefix), and an entry's former
 * address after it (entry_path_history), always 301.
 */
final readonly class Redirector
{
    public function __construct(private Locales $locales, private PublicUrls $urls) {}

    /** A rule for the address: it wins even over a page that still exists there. */
    public function byRule(string $path, ?string $query): ?RedirectResponse
    {
        $rules = Redirect::query()->where('source', $path)->orWhere('prefix', true)->get();
        $exact = $rules->first(fn (Redirect $rule): bool => ! $rule->prefix && $rule->source === $path);
        $prefix = $rules
            ->filter(fn (Redirect $rule): bool => $rule->prefix && ($path === $rule->source || str_starts_with($path, rtrim($rule->source, '/').'/')))
            ->sortByDesc(fn (Redirect $rule): int => strlen($rule->source))
            ->first();
        $rule = $exact ?? $prefix;

        if ($rule === null) {
            return null;
        }

        $rest = $rule->prefix ? ltrim(substr($path, strlen(rtrim($rule->source, '/'))), '/\\') : '';
        // One slash only: "//valami.hu" would be another site.
        $target = $rule->prefix ? rtrim($rule->target, '/').($rest === '' ? '' : '/'.$rest) : $rule->target;

        if (self::same($target, $path)) {
            return null;
        }

        Redirect::query()->whereKey($rule->id)->update(['hits' => DB::raw('hits + 1'), 'last_hit_at' => now()]);

        return redirect()->away(self::withQuery($target === '' ? '/' : $target, $query), $rule->status);
    }

    /** An entry that moved: its old address leads to its current one. */
    /** @param  string  $path  without the language prefix, in the language being drawn */
    public function byHistory(string $path, ?string $query): ?RedirectResponse
    {
        $entryId = DB::table('entry_path_history')->where('locale', $this->locales->current())->where('old_path', $path)->value('entry_id');

        if (! is_string($entryId)) {
            return null;
        }

        $entry = Entry::query()->whereKey($entryId)->where('status', 'published')->first();
        $target = $entry === null ? null : $this->urls->entry($entry);

        return ! is_string($target) || self::same($target, $this->urls->to($path)) ? null : redirect()->away(self::withQuery($target, $query), 301);
    }

    private static function same(string $target, string $path): bool
    {
        return rtrim($target, '/') === rtrim($path, '/');
    }

    /** The visitor's query goes along (e.g. a campaign's utm_ codes), unless the target has its own. */
    private static function withQuery(string $target, ?string $query): string
    {
        return $query === null || $query === '' || str_contains($target, '?') ? $target : "{$target}?{$query}";
    }
}
