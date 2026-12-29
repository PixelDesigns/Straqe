<?php

declare(strict_types=1);

namespace App\Documents\Storefront;

use App\Content\Models\Entry;
use App\Content\Views\ModulePage;
use App\Core\Access\Person;
use App\Core\Access\SignedIn;
use App\Core\Http\ClientIp;
use App\Core\Http\SameOrigin;
use App\Core\Settings\SiteTime;
use App\Documents\CurrentFiles;
use App\Documents\DocumentAccess;
use App\Documents\Files\FileLanguages;
use App\Documents\Links;
use App\Documents\Models\Document;
use App\Documents\Models\DocumentFile;
use App\Documents\Models\Link;
use App\Documents\Readers;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/** The page behind a link of a partner, and the one where a reader confirms having read a document. */
final readonly class ReaderPages
{
    public function __construct(private Links $links, private Readers $readers, private DocumentAccess $access, private SignedIn $signedIn, private DocumentMarkup $markup, private SiteTime $time) {}

    /** The link of somebody: "" is its page, the rest is a language, with "/nezet" to look at it. */
    public function link(Request $request, string $token, string $rest, DocumentPages $pages): ModulePage|Response|null
    {
        $link = $this->links->find($token);

        if ($link === null) {
            return null;
        }

        $document = Document::query()->find($link->document_id);
        $entry = DocumentAccess::page($link->document_id, $link->locale);
        $files = $document === null ? null : CurrentFiles::of($document->releases()->with('files')->get(), $document->current_release_id);

        if ($document === null || $entry === null || $files->files === [] || ! $link->isOpen()) {
            return $this->page((string) __('documents_public.link.title'), '<p>'.self::e((string) __('documents_public.link.over')).'</p>', 410);
        }

        if ($rest !== '') {
            [$language, $view] = [...explode('/', $rest), ''];
            $file = $files->files[$language]['file'] ?? null;

            if ($file === null || ($view !== '' && ! $file->isViewable())) {
                return null;
            }

            $response = $pages->send($file, $request, $view !== '');
            $link->newQuery()->whereKey($link->id)->increment('uses');

            return $response;
        }

        $file = $files->best($link->locale);
        $reader = fn (string $name): Person => new Person('link', $link->id, $name, (string) $link->email);

        if ($document->acknowledge && $file !== null && $request->isMethod('POST')) {
            return $this->confirm($request, $file, $reader(mb_substr(trim($request->string('name')->toString()), 0, 120)), $this->links->path($link), fn (string $error): ModulePage => $this->linkPage($entry, $link, $files, true, $error));
        }

        return $this->linkPage($entry, $link, $files, $document->acknowledge, null);
    }

    /** For whoever is signed in and may open it. */
    public function confirmation(Request $request, string $id, string $locale): ModulePage|Response|null
    {
        $document = Document::query()->find($id);
        $entry = DocumentAccess::page($id, $locale);

        if ($document === null || $entry === null || ! $document->acknowledge) {
            return null;
        }

        $person = $this->signedIn->people($request)[0] ?? null;

        if ($person === null) {
            $door = $this->signedIn->door();

            // Whether there is such a closed one is not told; of an open one it is no secret.
            return $document->access !== DocumentAccess::ALL && ! $document->teaser ? null : $this->page($entry->title, '<p>'.self::e((string) __('documents_public.confirming.sign_in')).'</p>'
                .($door === null ? '' : '<p><a class="b-button" href="'.self::e($door).'">'.self::e((string) __('documents_public.sign_in')).'</a></p>'), 403);
        }

        if (! $this->access->admits($document, $request)) {
            return null;
        }

        $file = CurrentFiles::of($document->releases()->with('files')->get(), $document->current_release_id)->best($locale);

        if ($file === null) {
            return null;
        }

        $address = $this->markup->address(DocumentPages::CONFIRM.'/'.$id);
        $body = '<p>'.self::e((string) __('documents_public.confirming.open_first')).'</p><p class="b-doc-buttons">'
            .'<a class="b-doc-get b-button" href="'.self::e($this->markup->address("{$id}/{$file->language}")).'" download>'.self::e((string) __('documents_public.download').' ('.DocumentMarkup::kind($file).')').'</a>'
            .($file->isViewable() ? ' <a class="b-doc-view" target="_blank" href="'.self::e($this->markup->address("{$id}/{$file->language}/".DocumentPages::VIEW)).'" data-title="'.self::e($entry->title).'">'.self::e((string) __('documents_public.view')).'</a>' : '').'</p>';
        $page = fn (?string $error): ModulePage => $this->page($entry->title, $body.$this->form($file, $address, $person, $error));

        return $request->isMethod('POST') ? $this->confirm($request, $file, $person, $address, $page) : $page(null);
    }

    /** @param Closure(string): ModulePage $again what they see when it did not go through */
    private function confirm(Request $request, DocumentFile $file, Person $reader, string $address, Closure $again): Response|ModulePage
    {
        // They confirm the file they were shown: a newer one came out meanwhile, or no name was given.
        if (! SameOrigin::passes($request) || $request->input('file') !== $file->id || $reader->name === '' || ! RateLimiter::attempt('documents-read:'.ClientIp::key($request), 60, fn (): true => true, 3600)) {
            return new ModulePage($file->name, $again((string) __('documents_public.confirming.again'))->html, 422, private: true);
        }

        $this->readers->confirm($file, $reader);

        return new RedirectResponse($address, 303);
    }

    private function linkPage(Entry $entry, Link $link, CurrentFiles $files, bool $asks, ?string $error): ModulePage
    {
        $rows = '';

        foreach ($files->files as $language => $one) {
            $kind = FileLanguages::name($language).' ('.DocumentMarkup::kind($one['file']).')';
            $rows .= '<li><p><strong>'.self::e($kind).'</strong> <span>'.self::e($this->markup->version($one['release'])).'</span></p><p class="b-doc-buttons">'
                .'<a class="b-doc-get b-button" href="'.self::e($this->links->path($link, $language)).'" download>'.self::e((string) __('documents_public.download')).'<span class="b-doc-sr">: '.self::e($kind).'</span></a>'
                .($one['file']->isViewable() ? ' <a class="b-doc-view" target="_blank" href="'.self::e($this->links->path($link, $language.'/'.DocumentPages::VIEW)).'" data-title="'.self::e($entry->title).'">'.self::e((string) __('documents_public.view')).'<span class="b-doc-sr">: '.self::e($kind).'</span></a>' : '').'</p></li>';
        }

        $file = $files->best($link->locale);

        return $this->page($entry->title, '<p>'.self::e((string) __('documents_public.link.until', ['date' => DocumentMarkup::date($link->expires_at->setTimezone($this->time->zone()))])).'</p>'
            .'<div class="b-doc-history"><ol role="list">'.$rows.'</ol></div>'.($asks && $file !== null ? $this->form($file, $this->links->path($link), new Person('link', $link->id, '', ''), $error) : ''));
    }

    private function form(DocumentFile $file, string $address, Person $reader, ?string $error): string
    {
        $done = $this->readers->of($file, $reader->key());

        if ($done !== null) {
            return '<p class="b-doc-done" role="status">'.self::e((string) __('documents_public.confirming.done', ['name' => $done->name, 'date' => DocumentMarkup::date($done->created_at->setTimezone($this->time->zone()))])).'</p>';
        }

        return '<form class="b-doc-form" method="post" action="'.self::e($address).'"><input type="hidden" name="file" value="'.$file->id.'">'
            .($error === null ? '' : '<p id="b-doc-error" role="alert">'.self::e($error).'</p>')
            .($reader->name === ''
                ? '<label class="b-form-label" for="b-doc-name">'.self::e((string) __('documents_public.confirming.your_name')).'</label><input class="b-form-input" id="b-doc-name" name="name" autocomplete="name" maxlength="120" required'.($error === null ? '' : ' aria-invalid="true" aria-describedby="b-doc-error"').'>'
                : '<p>'.self::e((string) __('documents_public.confirming.as', ['name' => $reader->name])).'</p>')
            .'<p>'.self::e((string) __('documents_public.confirming.note')).'</p><button class="b-button" type="submit">'.self::e((string) __('documents_public.confirming.button')).'</button></form>';
    }

    private function page(string $title, string $body, int $status = 200): ModulePage
    {
        return new ModulePage($title, '<style>'.DocumentMarkup::css().'</style><div class="b-doc-page is-own" data-cms-documents><h1>'.self::e($title).'</h1>'.$body.'</div>', $status, private: true);
    }

    private static function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
