<?php

declare(strict_types=1);

namespace App\Events;

use App\Content\Embeds\EmbedResult;
use App\Content\Embeds\EmbedSource;
use App\Content\Locales;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Models\Term;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** What a page can show of the events: the program of one, a list of all, the one on now. */
final readonly class EventEmbed implements EmbedSource
{
    public const string PROGRAM = 'event-program';

    public const string LIST = 'event-list';

    public const string LIVE = 'event-live';

    /** The nearest one, whichever it is. */
    private const string NEXT = 'next';

    /** Events offered in the builder: the latest changed ones. */
    private const int OFFERED = 50;

    public function __construct(private string $kind, private Occurrences $occurrences, private EventMarkup $markup, private Locales $locales) {}

    public function options(): array
    {
        if ($this->kind === self::LIST) {
            $options = [];

            foreach (['upcoming', 'past', 'all'] as $which) {
                $options[] = ['id' => $which, 'name' => (string) __("events.lists.{$which}")];
            }

            foreach (Term::query()->where('taxonomy', 'event_category')->where('locale', $this->locales->current())->orderBy('name')->limit(20)->get() as $term) {
                foreach (['upcoming', 'past'] as $which) {
                    $options[] = ['id' => "{$which}-{$term->id}", 'name' => __("events.lists.{$which}").': '.$term->name];
                }
            }

            return $options;
        }

        $events = array_values($this->visible()->latest('updated_at')->limit(self::OFFERED)->get(['id', 'title'])->map(fn (Entry $entry): array => ['id' => $entry->id, 'name' => $entry->title])->all());

        return $this->kind === self::LIVE ? [['id' => self::NEXT, 'name' => (string) __('events.lists.next')], ...$events] : $events;
    }

    public function render(string $id): string
    {
        if ($this->kind === self::LIST) {
            [$which, $term] = [...explode('-', $id, 2), null];

            return in_array($which, ['upcoming', 'past', 'all'], true) ? $this->markup->list($this->occurrences->listed($which, $this->locales->current(), $term), $which) : '';
        }

        $entry = $id === self::NEXT
            ? $this->occurrences->listed('upcoming', $this->locales->current(), limit: 20)->first(fn (Occurrence $one): bool => ! $one->cancelled)?->entry
            : $this->visible()->find($id);

        return match (true) {
            $entry === null => '',
            $this->kind === self::LIVE => $this->markup->live($entry),
            default => $this->markup->program($entry),
        };
    }

    public function submit(string $id, Request $request): EmbedResult
    {
        return new EmbedResult(false, '', status: 404);
    }

    /** @return Builder<Entry> */
    private function visible(): Builder
    {
        return Entry::query()->where('type', Occurrences::TYPE)->where('locale', $this->locales->current())->where('status', EntryStatus::Published)->whereNull('password');
    }
}
