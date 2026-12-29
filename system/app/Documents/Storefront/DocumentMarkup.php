<?php

declare(strict_types=1);

namespace App\Documents\Storefront;

use App\Content\Fields\MediaLibrary;
use App\Content\Fields\ReferenceField;
use App\Content\Locales;
use App\Content\Models\Entry;
use App\Content\Models\Term;
use App\Content\PublicUrls;
use App\Core\Access\SignedIn;
use App\Core\Settings\SiteTime;
use App\Documents\DocumentAccess;
use App\Documents\Files\FileLanguages;
use App\Documents\Models\DocumentFile;
use App\Documents\Models\Release;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * The HTML of the documents. Whole without a script: the list can be read
 * and downloaded from. resources/builder/scripts/documents.js adds the
 * search, the filters, the preview and the ticking for a ZIP. The same HTML
 * is a list, cards or a table by the data-layout of what is around it.
 */
final readonly class DocumentMarkup
{
    public function __construct(private Shelf $shelf, private MediaLibrary $media, private PublicUrls $urls, private Locales $locales, private SiteTime $time, private SignedIn $signedIn) {}

    public function library(string $scope): string
    {
        $entries = $this->shelf->listed($scope);
        $locked = $this->shelf->teasers($scope);
        $all = [...$entries, ...$locked];
        usort($all, fn (Entry $a, Entry $b): int => [Str::ascii(mb_strtolower($a->title)), $a->id] <=> [Str::ascii(mb_strtolower($b->title)), $b->id]);
        $hasClosed = $this->shelf->hasClosed($scope);

        return '<div class="b-doc-library" data-zip="'.self::e($this->address(DocumentPages::ZIP)).'"'
            // Somebody signed in gets the rest from here: the page itself is stored, and the same for everybody.
            .($hasClosed ? ' data-more="'.self::e($this->address(DocumentPages::LIST.'/'.$scope)).'"' : '').'>'
            .$this->items($all, $this->shelf->notes($scope))
            .'<p class="b-doc-none"'.($all === [] ? '' : ' hidden').'>'.self::e((string) __('documents_public.none')).'</p></div>';
    }

    public function shelf(): Shelf
    {
        return $this->shelf;
    }

    /**
     * @param  list<Entry>  $entries
     * @param  array<string, string>  $notes  what to say of a document here, by its id
     */
    public function items(array $entries, array $notes = []): string
    {
        $this->shelf->prepare($entries);

        return '<ul class="b-doc-list" role="list">'.implode('', array_map(fn (Entry $entry): string => $this->item($entry, $notes), $entries)).'</ul>';
    }

    /**
     * Only the lines, for somebody who may open these.
     *
     * @param  array<string, string>  $notes
     */
    public function lines(array $notes, Entry ...$entries): string
    {
        return implode('', array_map(fn (Entry $entry): string => $this->item($entry, $notes, isOpen: true), array_values($entries)));
    }

    /** One document in a box: cover, summary, buttons. */
    public function single(Entry $entry): string
    {
        $shown = $this->shelf->of($entry);

        if ($shown->current->files === []) {
            return '';
        }

        return '<article class="b-doc-single">'.$this->cover($entry).'<div class="b-doc-body"><h3 class="b-doc-title"><a href="'.self::e((string) $this->urls->entry($entry)).'">'.self::e($entry->title).'</a></h3>'
            .$this->summary($entry).$this->facts($entry, $shown).$this->badges($shown).$this->actions($entry, $shown).'</div></article>';
    }

    /** The built-in top of a document's page. */
    public function page(Entry $entry): string
    {
        $shown = $this->shelf->of($entry);
        $publisher = self::field($entry, 'publisher');

        return '<style>'.self::css().'</style><div class="b-doc-page" data-cms-documents>'
            .'<h1>'.self::e($entry->title).'</h1>'
            .$this->summary($entry)
            .$this->box($entry)
            .($publisher === '' ? '' : '<p class="b-doc-facts">'.self::e((string) __('documents_public.publisher')).': '.self::e($publisher).'</p>')
            .$this->history($entry).'</div>';
    }

    /** The file to take: cover, facts, buttons, the other languages. */
    public function box(Entry $entry): string
    {
        $shown = $this->shelf->of($entry);

        if ($shown->current->files === []) {
            return '<p class="b-doc-none">'.self::e((string) __('documents_public.no_file')).'</p>';
        }

        $note = $shown->current->release->note ?? '';

        return '<div class="b-doc-box">'.$this->cover($entry).'<div class="b-doc-body">'.$this->facts($entry, $shown).$this->badges($shown).$this->actions($entry, $shown)
            .($note === '' ? '' : '<div class="b-doc-note"><strong>'.self::e((string) __('documents_public.changes')).'</strong><p>'.nl2br(self::e($note), false).'</p></div>').'</div></div>';
    }

    /** The releases before the current one, when the document lets them be seen. */
    public function history(Entry $entry): string
    {
        $shown = $this->shelf->of($entry);
        $current = $shown->current->release;
        $older = $current === null || ! $shown->document->history ? [] : array_filter($shown->releases, fn (Release $release): bool => $release->seq < $current->seq && $release->files->isNotEmpty());

        if ($older === []) {
            return '';
        }

        $rows = implode('', array_map(fn (Release $release): string => '<li><p><strong>'.self::e(self::version($release)).'</strong> <span>'.self::e($this->day($release->created_at)).'</span></p>'
            .(($release->note ?? '') === '' ? '' : '<p>'.nl2br(self::e((string) $release->note), false).'</p>')
            .'<p class="b-doc-old">'.implode(' ', $release->files->map(fn (DocumentFile $file): string => '<a href="'.self::e($this->address(DocumentPages::FILE.'/'.$file->id)).'" rel="nofollow">'
                .self::e(FileLanguages::name($file->language).' ('.self::kind($file).')').'</a>')->all()).'</p></li>', $older));

        return '<details class="b-doc-history"><summary>'.self::e((string) __('documents_public.history')).'</summary><ol role="list">'.$rows.'</ol></details>';
    }

    public static function css(): string
    {
        return trim((string) file_get_contents(resource_path('builder/elements/documents/style.css')));
    }

    public function version(Release $release): string
    {
        return (string) __('documents_public.version', ['version' => $release->version()]);
    }

    /** "PDF, 1,2 MB" */
    public static function kind(DocumentFile $file): string
    {
        return strtoupper($file->extension).', '.self::size($file->size);
    }

    public static function size(int $bytes): string
    {
        [$value, $unit] = match (true) {
            $bytes >= 1048576 => [$bytes / 1048576, 'MB'],
            default => [max(1, $bytes / 1024), 'KB'],
        };

        return number_format($value, $value < 10 && $unit === 'MB' ? 1 : 0, app()->getLocale() === 'en' ? '.' : ',', app()->getLocale() === 'en' ? ',' : ' ').' '.$unit;
    }

    public function day(CarbonInterface $moment): string
    {
        return self::date($moment->toImmutable()->setTimezone($this->time->zone()));
    }

    /** "2026. december 29." */
    public static function date(CarbonImmutable $day): string
    {
        return $day->settings(['locale' => app()->getLocale()])->isoFormat('LL');
    }

    /** The address under the module's own path, in the language drawn. */
    public function address(string $rest): string
    {
        return $this->urls->to('/'.DocumentPages::PATH.'/'.$rest);
    }

    /** @param array<string, string> $notes */
    private function item(Entry $entry, array $notes, bool $isOpen = false): string
    {
        $shown = $this->shelf->of($entry);

        // Only the title of a closed one, and how to get further.
        if (! $isOpen && $shown->document->access !== DocumentAccess::ALL) {
            $door = $shown->document->access === DocumentAccess::USERS ? null : $this->signedIn->door();

            return '<li class="b-doc is-locked" data-id="'.$shown->document->id.'" data-search="'.self::e(mb_strtolower($entry->title)).'"><span class="b-doc-icon" aria-hidden="true">'.self::LOCK.'</span><div class="b-doc-body"><h3 class="b-doc-title">'.self::e($entry->title).'</h3><p class="b-doc-facts">'.self::e((string) __('documents_public.locked')).'</p></div>'
                .($door === null ? '' : '<p class="b-doc-actions"><a class="b-button b-doc-get" href="'.self::e($door).'">'.self::e((string) __('documents_public.sign_in')).'<span class="b-doc-sr">: '.self::e($entry->title).'</span></a></p>').'</li>';
        }

        $file = $shown->current->best($this->locales->current());

        if ($file === null) {
            return '';
        }

        $terms = $entry->terms;
        $names = fn (string $taxonomy): string => implode('|', $terms->where('taxonomy', $taxonomy)->map(fn (Term $term): string => $term->name)->all());
        $released = $shown->current->release?->created_at->setTimezone($this->time->zone());

        return '<li class="b-doc" data-id="'.$shown->document->id.'" data-search="'.self::e(mb_strtolower(implode(' ', [$entry->title, self::field($entry, 'code'), self::field($entry, 'summary'), self::field($entry, 'publisher')]))).'"'
            .' data-category="'.self::e($names('document_category')).'" data-kind="'.self::e($names('document_type')).'" data-languages="'.self::e(implode('|', array_map(FileLanguages::name(...), array_keys($shown->current->files)))).'"'
            .' data-date="'.$released?->format('Y-m-d').'" data-size="'.$file->size.'">'
            .self::icon($file)
            .'<div class="b-doc-body"><h3 class="b-doc-title"><a href="'.self::e((string) $this->urls->entry($entry)).'">'.self::e($entry->title).'</a></h3>'.(isset($notes[$shown->document->id]) ? '<p class="b-doc-for">'.self::e($notes[$shown->document->id]).'</p>' : '').$this->summary($entry).$this->facts($entry, $shown).$this->badges($shown).'</div>'
            .$this->actions($entry, $shown).'</li>';
    }

    private function summary(Entry $entry): string
    {
        $summary = self::field($entry, 'summary');

        return $summary === '' ? '' : '<p class="b-doc-summary">'.self::e($summary).'</p>';
    }

    /** "A-12 · 2.1 verzió · 2026. december 30. · PDF, 1,2 MB" */
    private function facts(Entry $entry, Shown $shown): string
    {
        $file = $shown->current->best($this->locales->current());
        $release = $file === null ? null : array_find($shown->releases, fn (Release $one): bool => $one->id === $file->release_id);
        $facts = array_filter([
            'code' => self::field($entry, 'code'),
            'version' => $release === null ? '' : self::version($release),
            'date' => $release === null ? '' : $this->day($release->created_at),
            'file' => $file === null ? '' : self::kind($file),
        ]);

        return '<p class="b-doc-facts">'.implode(' ', array_map(fn (string $key, string $fact): string => '<span class="b-doc-'.$key.'">'.self::e($fact).'</span>', array_keys($facts), $facts)).'</p>';
    }

    /**
     * What depends on today ("new", "expired") is told by the script: a page
     * is stored for weeks. Without it the date itself stands there.
     */
    private function badges(Shown $shown): string
    {
        $until = $shown->document->valid_until;
        $released = $shown->current->release?->created_at->setTimezone($this->time->zone())->format('Y-m-d');

        return '<p class="b-doc-badges" data-released="'.$released.'"'.($until === null ? '' : ' data-until="'.$until->format('Y-m-d').'"').'>'
            .($until === null ? '' : '<span class="b-doc-until">'.self::e((string) __('documents_public.until', ['date' => self::date($until)])).'</span>').'</p>';
    }

    private function actions(Entry $entry, Shown $shown): string
    {
        $file = $shown->current->best($this->locales->current());

        if ($file === null) {
            return '';
        }

        $id = $shown->document->id;
        $about = fn (string $text): string => '<span class="b-doc-sr">: '.self::e($text).'</span>';
        $others = array_filter($shown->current->files, fn (string $language): bool => $language !== $file->language, ARRAY_FILTER_USE_KEY);
        $other = $file->language !== $this->locales->current() && $file->language !== FileLanguages::MANY;

        return '<div class="b-doc-actions"><p class="b-doc-buttons">'
            .'<a class="b-button b-doc-get" href="'.self::e($this->address("{$id}/{$file->language}")).'" rel="nofollow" download>'.self::e((string) __('documents_public.download')).$about($entry->title.' ('.self::kind($file).')').'</a>'
            .($file->isViewable() ? ' <a class="b-doc-view" href="'.self::e($this->address("{$id}/{$file->language}/".DocumentPages::VIEW)).'" target="_blank" rel="nofollow noopener" data-title="'.self::e($entry->title).'">'.self::e((string) __('documents_public.view')).$about($entry->title).'</a>' : '')
            .($shown->document->acknowledge ? ' <a class="b-doc-confirm" href="'.self::e($this->address(DocumentPages::CONFIRM.'/'.$id)).'" rel="nofollow">'.self::e((string) __('documents_public.confirm')).$about($entry->title).'</a>' : '').'</p>'
            // Never as something it is not: a file in another language says so.
            .($other || $others !== [] ? '<p class="b-doc-languages">'.($other ? '<span>'.self::e((string) __('documents_public.only_in', ['language' => FileLanguages::name($file->language)])).'</span> ' : '')
                .implode(' ', array_map(fn (string $language, array $one): string => '<a href="'.self::e($this->address("{$id}/{$language}")).'"'.($language === FileLanguages::MANY ? '' : ' hreflang="'.$language.'"').' rel="nofollow" download>'.self::e(FileLanguages::name($language)).'<span class="b-doc-sr">: '.self::e($entry->title.' ('.self::kind($one['file']).')').'</span></a>', array_keys($others), $others)).'</p>' : '').'</div>';
    }

    private function cover(Entry $entry): string
    {
        $picture = array_values($this->media->pictures(ReferenceField::ids($entry->fields['cover'] ?? null), $entry->locale))[0] ?? null;
        $file = $this->shelf->of($entry)->current->best($this->locales->current());

        return $picture === null ? ($file === null ? '' : self::icon($file))
            : '<img class="b-doc-cover" src="'.self::e($picture['url']).'" alt="'.self::e($picture['alt']).'"'.($picture['width'] === null ? '' : ' width="'.$picture['width'].'" height="'.$picture['height'].'"').' loading="lazy">';
    }

    private static function icon(DocumentFile $file): string
    {
        return '<span class="b-doc-icon" data-type="'.self::e($file->extension).'" aria-hidden="true">'.self::e(strtoupper($file->extension)).'</span>';
    }

    private static function field(Entry $entry, string $key): string
    {
        return is_string($entry->fields[$key] ?? null) ? trim($entry->fields[$key]) : '';
    }

    private static function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private const string LOCK = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>';
}
