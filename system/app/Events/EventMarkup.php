<?php

declare(strict_types=1);

namespace App\Events;

use App\Content\Fields\MediaLibrary;
use App\Content\Fields\ReferenceField;
use App\Content\Locales;
use App\Content\Models\Entry;
use App\Content\PublicUrls;
use App\Core\Calendar\Calendar;
use App\Core\Calendar\CalendarItem;
use App\Core\Calendar\Moments;
use App\Core\Http\SiteUrl;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The HTML of the events, whole without a script (resources/builder/scripts/
 * events.js adds what moves with the time: what is over, what is on). How it
 * is laid out is the element's: the same program is a list, a grid of tracks
 * or a carousel by its data-layout.
 */
final readonly class EventMarkup
{
    /** More dates of a recurring event than this are not listed on its page. */
    private const int DATES = 8;

    public function __construct(private Occurrences $occurrences, private Program $program, private MediaLibrary $media, private PublicUrls $urls, private Locales $locales) {}

    /** "2026. szeptember 15., kedd 18:00–20:00" of the next time it is held. */
    public function when(Entry $entry): string
    {
        $shown = $this->occurrences->current($entry);

        return $shown === null ? '' : $this->range($entry, $shown);
    }

    public function place(Entry $entry): string
    {
        return implode(', ', array_filter([self::field($entry, 'place'), self::field($entry, 'address')]));
    }

    /** When, where, the button and the calendar: the facts of one event. */
    public function info(Entry $entry): string
    {
        $shown = $this->occurrences->current($entry);
        $state = self::field($entry, 'state');
        $state = $state === 'scheduled' && $shown?->cancelled === true ? 'cancelled' : $state;
        $html = in_array($state, ['postponed', 'cancelled'], true) ? '<p class="b-ev-state" data-state="'.$state.'">'.self::e((string) __("events_public.states.{$state}")).'</p>' : '';

        if ($shown !== null) {
            $html .= '<p class="b-ev-when"'.$this->span($shown).'>'.$this->timed($shown, $this->range($entry, $shown)).'</p>'.$this->dates($entry, $shown);
        }

        $place = self::field($entry, 'place');
        $address = self::field($entry, 'address');

        if ($place.$address !== '') {
            $html .= '<p class="b-ev-place">'.($place === '' ? '' : '<strong>'.self::e($place).'</strong>').($place !== '' && $address !== '' ? '<br>' : '').self::e($address).'</p>';
        }

        $link = $entry->fields['link'] ?? null;
        $buttons = (is_array($link) && is_string($link['url'] ?? null) && $link['url'] !== '' && $state !== 'cancelled'
            ? '<a class="b-button" href="'.self::e($link['url']).'"'.(($link['new_tab'] ?? false) === true ? ' target="_blank" rel="noopener"' : '').'>'.self::e(is_string($link['label'] ?? null) && $link['label'] !== '' ? $link['label'] : (string) __('events_public.more')).'</a>' : '')
            .$this->join(self::field($entry, 'online'), $entry->title)
            .($shown !== null && ! $shown->cancelled && $state !== 'postponed' ? $this->calendar($this->item($entry, $shown), $this->file($entry->id)) : '');

        return $html === '' && $buttons === '' ? '' : '<div class="b-ev-info">'.$html.($buttons === '' ? '' : '<div class="b-ev-buttons">'.$buttons.'</div>').'</div>';
    }

    /** The program, day by day. */
    public function program(Entry $entry): string
    {
        $slots = $this->program->of($entry);

        if ($slots === []) {
            return '';
        }

        $isProcess = Program::isProcess($entry);
        $tracks = array_values(array_unique(array_filter(array_map(fn (Slot $slot): string => $slot->track, $slots))));
        $days = [];
        $people = [];

        foreach ($slots as $slot) {
            $days[$slot->day?->format('Y-m-d') ?? ''][] = $slot;

            foreach ($slot->speakers as $speaker) {
                $people[$speaker->id] = $speaker;
            }
        }

        $moderator = self::field($entry, 'moderator');
        $html = $moderator === '' ? '' : '<p class="b-ev-moderator">'.self::e((string) __('events_public.moderator')).': <strong>'.self::e($moderator).'</strong></p>';
        $html .= '<div class="b-ev-days">';

        foreach ($days as $day => $items) {
            $name = $items[0]->day === null ? '' : Moments::day($items[0]->day);
            $html .= '<section class="b-ev-day" data-day="'.$day.'"'.($name === '' ? '' : ' data-name="'.self::e($name).'"').' style="--tracks:'.max(1, count($tracks)).'">'
                .($name === '' || count($days) < 2 ? '' : '<h3 class="b-ev-day-name">'.self::e($name).'</h3>')
                .($tracks === [] ? '' : '<div class="b-ev-tracks" aria-hidden="true">'.implode('', array_map(fn (string $track): string => '<span>'.self::e($track).'</span>', $tracks)).'</div>')
                .'<ol class="b-ev-slots" role="list">'.$this->slots($entry, $items, $tracks, $isProcess).'</ol></section>';
        }

        $html .= '</div>';

        if (! $isProcess && $slots[0]->day !== null) {
            $html .= '<p class="b-ev-export"><a href="'.self::e($this->file($entry->id, 'program')).'" rel="nofollow">'.self::e((string) __('events_public.program_file')).'</a></p>';
        }

        foreach ($people as $speaker) {
            $html .= $this->profile($entry, $speaker);
        }

        return '<div class="b-ev-program" data-over="'.self::e((string) __('events_public.over')).'" data-live="'.self::e((string) __('events_public.live')).'" data-all="'.self::e((string) __('events_public.all'))
            .'" data-more="'.self::e((string) __('events_public.load_more')).'" data-prev="'.self::e((string) __('events_public.prev')).'" data-next="'.self::e((string) __('events_public.next')).'" data-filter="'.self::e((string) __('events_public.filter')).'" data-days="'.self::e((string) __('events_public.days')).'">'.$html.'</div>';
    }

    /**
     * A list of occurrences; the element lays it out as rows, cards or a month.
     *
     * @param  Collection<int, Occurrence>  $occurrences
     */
    public function list(Collection $occurrences, string $which = 'upcoming'): string
    {
        $occurrences = $occurrences->filter(fn (Occurrence $one): bool => $one->entry !== null)->values();
        $empty = '<p class="b-ev-empty"'.($occurrences->isEmpty() ? '' : ' hidden').'>'.self::e((string) __($which === 'past' ? 'events_public.none_past' : 'events_public.none')).'</p>';

        if ($occurrences->isEmpty()) {
            return $empty;
        }

        $pictures = $this->media->pictures(array_values($occurrences->flatMap(fn (Occurrence $one): array => ReferenceField::ids($one->entry?->fields['image'] ?? null))->unique()->all()), $this->locales->current());
        $html = '';

        foreach ($occurrences as $one) {
            /** @var Entry $entry */
            $entry = $one->entry;
            $start = $this->local($one->starts_at);
            $last = $this->last($one);
            $url = self::e((string) $this->urls->entry($entry));
            $picture = $pictures[ReferenceField::ids($entry->fields['image'] ?? null)[0] ?? ''] ?? null;
            $state = $one->cancelled ? 'cancelled' : self::field($entry, 'state');
            $place = $this->place($entry) ?: (self::field($entry, 'online') === '' ? '' : (string) __('events_public.online'));
            $summary = self::field($entry, 'summary');

            $html .= '<li class="b-ev-item"'.$this->span($one).' data-from="'.$start->format('Y-m-d').'" data-to="'.$last->format('Y-m-d').'" data-time="'.($one->all_day ? '' : Moments::time($start)).'"'.($one->cancelled ? ' data-off' : '').'>'
                .($picture === null ? '' : '<img class="b-ev-picture" src="'.self::e($picture['url']).'" alt="" loading="lazy"'.($picture['width'] === null ? '' : ' width="'.$picture['width'].'" height="'.$picture['height'].'"').'>')
                .'<p class="b-ev-date" aria-hidden="true"><b>'.$start->day.'</b><span>'.self::e(Moments::month($start)).'</span></p>'
                .'<div class="b-ev-body"><h3 class="b-ev-title"><a href="'.$url.'">'.self::e($entry->title).'</a></h3>'
                .'<p class="b-ev-at">'.$this->timed($one, $this->range($entry, $one)).'</p>'
                .(in_array($state, ['postponed', 'cancelled'], true) ? '<p class="b-ev-state" data-state="'.$state.'">'.self::e((string) __("events_public.states.{$state}")).'</p>' : '')
                .($place === '' ? '' : '<p class="b-ev-where">'.self::e($place).'</p>')
                .($summary === '' ? '' : '<p class="b-ev-summary">'.self::e($summary).'</p>')
                .'</div></li>';
        }

        return '<ul class="b-ev-list" role="list" data-which="'.self::e($which).'" data-prev="'.self::e((string) __('events_public.prev_month')).'" data-next="'.self::e((string) __('events_public.next_month')).'" data-more="'.self::e((string) __('events_public.load_more')).'">'.$html.'</ul>'.$empty;
    }

    /** What is on now and what comes next: the script counts, without it the next one shows. */
    public function live(Entry $entry): string
    {
        $sessions = [];

        foreach ($this->program->of($entry) as $slot) {
            if ($slot->start !== null) {
                $sessions[] = ['from' => $slot->start->getTimestamp(), 'to' => $slot->until()?->getTimestamp(), 'title' => $slot->title, 'when' => Moments::day($slot->start).' '.Moments::time($slot->start), 'who' => implode(', ', array_map(fn (Speaker $speaker): string => $speaker->name, $slot->speakers))];
            }
        }

        if ($sessions === []) {
            $sessions = array_values($this->occurrences->of($entry)->filter(fn (Occurrence $one): bool => ! $one->cancelled && $one->ends_at->isFuture())->take(5)
                ->map(fn (Occurrence $one): array => ['from' => $one->starts_at->getTimestamp(), 'to' => $one->ends_at->getTimestamp(), 'title' => $entry->title, 'when' => $this->range($entry, $one), 'who' => ''])->all());
        }

        usort($sessions, fn (array $a, array $b): int => $a['from'] <=> $b['from']);
        $next = array_find($sessions, fn (array $session): bool => $session['to'] > now()->getTimestamp());

        if ($next === null) {
            return '';
        }

        $texts = [...array_map(strval(...), array_filter((array) __('events_public.live_box'), is_string(...)))];

        return '<div class="b-ev-live"><p class="b-ev-live-now" hidden></p><p class="b-ev-live-next">'.self::e($texts['next'] ?? '').': <a href="'.self::e((string) $this->urls->entry($entry)).'">'.self::e($next['title']).'</a>, '.self::e($next['when']).'</p><p class="b-ev-live-left" hidden></p>'
            .'<script type="application/json">'.json_encode(['sessions' => $sessions, 'texts' => $texts, 'url' => (string) $this->urls->entry($entry)], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP).'</script></div>';
    }

    /** The built-in look of an event without a template. */
    public function page(Entry $entry): string
    {
        $picture = $this->media->pictures(ReferenceField::ids($entry->fields['image'] ?? null), $entry->locale);
        $picture = $picture === [] ? null : array_values($picture)[0];
        $summary = self::field($entry, 'summary');
        $description = $entry->fields['description'] ?? null;
        $program = $this->program($entry);

        return '<style>'.self::css().'</style><h1>'.self::e($entry->title).'</h1>'
            .($summary === '' ? '' : '<p class="b-ev-lead">'.self::e($summary).'</p>')
            .'<div class="b-event-info">'.$this->info($entry).'</div>'
            .($picture === null ? '' : '<img class="b-ev-hero" src="'.self::e($picture['url']).'" alt="'.self::e($picture['alt']).'"'.($picture['width'] === null ? '' : ' width="'.$picture['width'].'" height="'.$picture['height'].'"').'>')
            // Cleaned when it was saved, like every rich text.
            .(is_string($description) ? $description : '')
            .($program === '' ? '' : '<h2>'.self::e((string) __(Program::isProcess($entry) ? 'events_public.steps' : 'events_public.program')).'</h2><div class="b-event-program" data-cms-events data-layout="vertical" data-dim data-cards>'.$program.'</div>');
    }

    /** @param list<Entry> $entries */
    public function cards(array $entries): string
    {
        $this->occurrences->prepare($entries);
        $shown = [];
        $rest = '';

        foreach ($entries as $entry) {
            $one = $this->occurrences->current($entry);

            if ($one === null) {
                $rest .= '<li class="b-ev-item"><div class="b-ev-body"><h3 class="b-ev-title"><a href="'.self::e((string) $this->urls->entry($entry)).'">'.self::e($entry->title).'</a></h3><p class="b-ev-summary">'.self::e(self::field($entry, 'summary')).'</p></div></li>';
            } else {
                $shown[] = $one->setRelation('entry', $entry);
            }
        }

        return '<style>'.self::css().'</style><div class="b-event-list" data-layout="rows">'.($shown === [] ? '' : $this->list(collect($shown), 'archive')).($rest === '' ? '' : '<ul class="b-ev-list" role="list">'.$rest.'</ul>').'</div>';
    }

    public static function css(): string
    {
        return implode('', array_map(fn (string $element): string => trim((string) file_get_contents(resource_path("builder/elements/{$element}/style.css"))), ['event-info', 'event-program', 'event-list']));
    }

    /** One occurrence for a calendar. */
    public function item(Entry $entry, Occurrence $one): CalendarItem
    {
        return new CalendarItem("event-{$entry->id}-{$one->starts_at->format('YmdHi')}@".(parse_url(SiteUrl::to('/'), PHP_URL_HOST) ?: 'site'), $entry->title, $this->local($one->starts_at), $this->local($one->ends_at), $one->all_day,
            $this->place($entry) ?: self::field($entry, 'online'), self::field($entry, 'summary'), url((string) $this->urls->entry($entry)), $one->cancelled);
    }

    public function slotItem(Entry $entry, Slot $slot): ?CalendarItem
    {
        if ($slot->day === null) {
            return null;
        }

        $who = implode(', ', array_map(fn (Speaker $speaker): string => $speaker->name, $slot->speakers));

        return new CalendarItem("event-{$entry->id}-slot-{$slot->number}@".(parse_url(SiteUrl::to('/'), PHP_URL_HOST) ?: 'site'), $slot->title.' – '.$entry->title, $slot->start ?? $slot->day, $slot->until() ?? $slot->day->addDay(), $slot->start === null,
            implode(', ', array_filter([$slot->place, $this->place($entry)])) ?: $slot->online, trim(implode("\n\n", array_filter([$who, $slot->text, $slot->online]))), url((string) $this->urls->entry($entry)));
    }

    private static function field(Entry $entry, string $key): string
    {
        return is_string($entry->fields[$key] ?? null) ? trim($entry->fields[$key]) : '';
    }

    /**
     * @param  list<Slot>  $slots  of one day
     * @param  list<string>  $tracks
     */
    private function slots(Entry $entry, array $slots, array $tracks, bool $isProcess): string
    {
        // The rows of the grid are the moments something starts or ends at.
        $moments = [];

        foreach ($slots as $slot) {
            if ($slot->start !== null) {
                $moments[] = $slot->start->getTimestamp();
                $moments[] = (int) $slot->until()?->getTimestamp();
            }
        }

        $moments = array_values(array_unique($moments));
        sort($moments);
        $html = '';

        foreach ($slots as $slot) {
            $style = preg_match('/^#[0-9a-f]{3,8}$/i', $slot->color) === 1 ? "--slot:{$slot->color};" : '';
            $track = array_search($slot->track, $tracks, true);

            if ($slot->start !== null) {
                $style .= '--from:'.((int) array_search($slot->start->getTimestamp(), $moments, true) + 1).';--to:'.((int) array_search((int) $slot->until()?->getTimestamp(), $moments, true) + 1).';';
            }

            $style .= $track === false ? '' : '--track:'.($track + 1).';';
            $times = $slot->start === null ? '' : Moments::time($slot->start).($slot->end === null ? '' : '–'.Moments::time($slot->end));
            $item = $isProcess ? null : $this->slotItem($entry, $slot);

            $html .= '<li class="b-ev-slot"'.($slot->start === null ? '' : ' data-start="'.$slot->start->getTimestamp().'" data-end="'.$slot->until()?->getTimestamp().'"').($slot->track === '' ? '' : ' data-track="'.self::e($slot->track).'"').($slot->badge === '' ? '' : ' data-badge="'.self::e($slot->badge).'"').($style === '' ? '' : ' style="'.$style.'"').'>'
                .($times === '' && $slot->day === null ? '' : '<p class="b-ev-time">'.($slot->day === null ? '' : '<span class="b-ev-slot-day">'.self::e(Moments::day($slot->day)).'</span> ').($slot->start === null ? '' : '<time datetime="'.$slot->start->toIso8601String().'">'.self::e($times).'</time>').'</p>')
                .'<div class="b-ev-card">'
                .($slot->badge === '' && $slot->track === '' ? '' : '<p class="b-ev-tags">'.($slot->badge === '' ? '' : '<span class="b-ev-badge">'.self::e($slot->badge).'</span>').($slot->track === '' ? '' : '<span class="b-ev-track">'.self::e($slot->track).'</span>').'</p>')
                .'<h4 class="b-ev-name">'.self::e($slot->title).'</h4>'
                .($slot->text === '' ? '' : '<p class="b-ev-text">'.nl2br(self::e($slot->text), false).'</p>')
                .($slot->speakers === [] ? '' : '<ul class="b-ev-people" role="list">'.implode('', array_map(fn (Speaker $speaker): string => '<li>'.$this->person($entry, $speaker).'</li>', $slot->speakers)).'</ul>')
                .($slot->place === '' ? '' : '<p class="b-ev-room">'.self::e($slot->place).'</p>')
                .($slot->note === '' ? '' : '<p class="b-ev-note">'.self::e($slot->note).'</p>')
                .($slot->online === '' && $item === null ? '' : '<div class="b-ev-links">'.$this->join($slot->online, $slot->title).($item === null ? '' : $this->calendar($item, $this->file($entry->id, (string) $slot->number))).'</div>')
                .'</div></li>';
        }

        return $html;
    }

    private function person(Entry $entry, Speaker $speaker): string
    {
        $face = $speaker->photo === null
            ? '<span class="b-ev-face" aria-hidden="true">'.self::e($speaker->initials()).'</span>'
            : '<img class="b-ev-face" src="'.self::e($speaker->photo['url']).'" alt="" loading="lazy" width="44" height="44">';
        $about = implode(', ', array_filter([$speaker->role, $speaker->company]));
        $text = $face.'<span><b>'.self::e($speaker->name).'</b>'.($about === '' ? '' : '<small>'.self::e($about).'</small>').'</span>';

        // The browser opens and closes it by itself (popover).
        return $speaker->about.$speaker->website === '' ? '<span class="b-ev-person">'.$text.'</span>' : '<button type="button" class="b-ev-person" popovertarget="'.$this->profileId($entry, $speaker).'">'.$text.'</button>';
    }

    private function profile(Entry $entry, Speaker $speaker): string
    {
        if ($speaker->about.$speaker->website === '') {
            return '';
        }

        $id = $this->profileId($entry, $speaker);
        $about = implode(', ', array_filter([$speaker->role, $speaker->company]));

        return '<div class="b-ev-profile" id="'.$id.'" popover role="dialog" aria-labelledby="'.$id.'-name">'
            .'<button type="button" class="b-ev-close" popovertarget="'.$id.'" popovertargetaction="hide" aria-label="'.self::e((string) __('events_public.close')).'">×</button>'
            .($speaker->photo === null ? '' : '<img src="'.self::e($speaker->photo['url']).'" alt="'.self::e($speaker->photo['alt'] ?: $speaker->name).'" loading="lazy" width="120" height="120">')
            .'<p class="b-ev-profile-name" id="'.$id.'-name">'.self::e($speaker->name).'</p>'.($about === '' ? '' : '<p>'.self::e($about).'</p>')
            .($speaker->about === '' ? '' : '<p>'.nl2br(self::e($speaker->about), false).'</p>')
            .($speaker->website === '' ? '' : '<p><a href="'.self::e($speaker->website).'" target="_blank" rel="noopener">'.self::e((string) __('events_public.website')).'</a></p>').'</div>';
    }

    private function profileId(Entry $entry, Speaker $speaker): string
    {
        return 'ev-'.substr($entry->id, -8).'-'.$speaker->id;
    }

    /** Further times of a recurring event. */
    private function dates(Entry $entry, Occurrence $shown): string
    {
        $later = $this->occurrences->of($entry)->filter(fn (Occurrence $one): bool => $one->starts_at->gt($shown->starts_at))->take(self::DATES);

        return $later->isEmpty() ? '' : '<details class="b-ev-dates"><summary>'.self::e((string) __('events_public.dates')).'</summary><ul>'
            .$later->map(fn (Occurrence $one): string => '<li>'.($one->cancelled ? '<s>'.self::e($this->range($entry, $one)).'</s> '.self::e((string) __('events_public.states.cancelled')) : self::e($this->range($entry, $one))).'</li>')->implode('').'</ul></details>';
    }

    private function join(string $address, string $title): string
    {
        return $address === '' ? '' : '<a class="b-ev-join" href="'.self::e($address).'" target="_blank" rel="noopener" aria-label="'.self::e((string) __('events_public.join_label', ['title' => $title])).'">'.self::e((string) __('events_public.join')).'</a>';
    }

    private function calendar(CalendarItem $item, string $file): string
    {
        return '<details class="b-ev-calendar"><summary aria-label="'.self::e((string) __('events_public.calendar_label', ['title' => $item->title])).'">'.self::e((string) __('events_public.calendar')).'</summary><ul>'
            .'<li><a href="'.self::e(Calendar::googleUrl($item)).'" target="_blank" rel="noopener nofollow">Google</a></li>'
            .'<li><a href="'.self::e($file).'" rel="nofollow">'.self::e((string) __('events_public.calendar_file')).'</a></li></ul></details>';
    }

    /** The address of a calendar file (EventFiles). */
    private function file(string $id, string $what = ''): string
    {
        return $this->urls->to('/'.EventFiles::PATH."/{$id}".($what === '' ? '' : "/{$what}").'.ics');
    }

    private function range(Entry $entry, Occurrence $one): string
    {
        return Moments::range($this->local($one->starts_at), $one->all_day ? $this->last($one) : (is_string($entry->fields['end'] ?? null) ? $this->local($one->ends_at) : null), $one->all_day);
    }

    private function timed(Occurrence $one, string $text): string
    {
        $start = $this->local($one->starts_at);

        return '<time datetime="'.($one->all_day ? $start->format('Y-m-d') : $start->toIso8601String()).'">'.self::e($text).'</time>';
    }

    /** For the script: when it is on. */
    private function span(Occurrence $one): string
    {
        return ' data-start="'.$one->starts_at->getTimestamp().'" data-end="'.$one->ends_at->getTimestamp().'"';
    }

    /** The last day it is on. */
    private function last(Occurrence $one): CarbonImmutable
    {
        return $this->local($one->ends_at)->subSecond();
    }

    private function local(CarbonImmutable $time): CarbonImmutable
    {
        return $time->setTimezone($this->occurrences->zone());
    }

    private static function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
