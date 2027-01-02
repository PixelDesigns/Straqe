<?php

declare(strict_types=1);

namespace App\Rendering\Http\Controllers;

use App\Content\Conditions\Visitor;
use App\Content\Embeds\EmbedResult;
use App\Content\Embeds\Embeds;
use App\Content\Locales;
use App\Content\Models\Entry;
use App\Content\PublicUrls;
use App\Content\Schema\ContentType;
use App\Content\Views\ModulePages;
use App\Core\Http\ClientIp;
use App\Rendering\Cache\PageCache;
use App\Rendering\Pages\BaseCss;
use App\Rendering\Pages\EntryPassword;
use App\Rendering\Pages\ListPages;
use App\Rendering\Pages\PageAccess;
use App\Rendering\Pages\PageRenderer;
use App\Rendering\Pages\PageResolver;
use App\Rendering\Redirects\NotFoundLog;
use App\Rendering\Redirects\Redirector;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Every address that is not the admin's: the page of an entry, the
 * password form of a protected one, or "not found". No session, no
 * cookie of its own, so the answer can be stored (M5.2).
 */
final readonly class PageController
{
    private const string GENERATION = 'cms.page_generation';

    public function __construct(
        private PageResolver $pages,
        private ListPages $lists,
        private PageRenderer $renderer,
        private EntryPassword $passwords,
        private PageAccess $access,
        private PageCache $cache,
        private Redirector $redirects,
        private NotFoundLog $notFoundLog,
        private Embeds $embeds,
        private Locales $locales,
        private PublicUrls $urls,
        private ModulePages $modules,
    ) {}

    /**
     * The language of the address (D-090): from here on everything is drawn
     * in it, the visitor's texts too. Returns the address without the prefix.
     */
    private function language(Request $request): string
    {
        [$locale, $rest] = $this->urls->split($request->path());
        $this->locales->use($locale);
        app()->setLocale($locale);

        return $rest;
    }

    public function show(Request $request): SymfonyResponse
    {
        // Before anything is read: what changes from here on must not be stored as it was.
        $request->attributes->set(self::GENERATION, $this->cache->generation());
        $sent = $request->query('kuldve');

        // Back after a send that went through: the form says thank you (never stored, it has a query).
        if (is_string($sent) && str_contains($sent, ':')) {
            [$kind, $id] = explode(':', $sent, 2);
            $this->embeds->remember($kind, $id, new EmbedResult(true));
        }

        $rest = $this->language($request);
        $path = '/'.trim($request->path(), '/');
        $home = $rest === '/';

        if ($rest === ListPages::SEARCH) {
            return $this->search($request);
        }

        $module = $this->module($request, $rest);

        if ($module !== null) {
            return $module;
        }

        try {
            // A rule of Settings → Redirects wins even over a page that still exists.
            $redirect = $path === '/' ? null : $this->redirects->byRule($path, $request->getQueryString());

            if ($redirect !== null) {
                return $redirect;
            }

            $found = $this->pages->find($rest);
        } catch (QueryException $error) {
            // Before the installation the address of the site still answers.
            if ($path === '/') {
                return $this->welcome();
            }

            throw $error;
        }

        if ($found === null) {
            // "Coming soon" only in the site's own language: another one without a home is not there.
            return match (true) {
                $path === '/' => $this->welcome(),
                $home => $this->notFound(),
                default => $this->listOrNotFound($request, $path, $rest),
            };
        }

        [$entry, $type] = $found;

        if (! $home && $this->pages->isHome($entry)) {
            return redirect($this->urls->to('/'), 301);
        }

        $kept = $this->keptFrom($entry, $request);

        if ($kept !== null) {
            return $kept;
        }

        if ($this->passwords->isLocked($entry, $request)) {
            return $this->passwordForm($entry);
        }

        $response = $this->page($entry, $type);

        // The next visitor gets it as a file (FRONTEND.md 4.); a protected
        // page, or one asked for with a query, never.
        if ($request->isMethod('GET') && $request->getQueryString() === null && ! $this->isProtected($entry) && ! self::isPersonal($request)) {
            $this->cache->store('/'.trim($request->path(), '/'), (string) $response->getContent(), $request->attributes->getString(self::GENERATION));
        }

        return $response;
    }

    /**
     * A moved entry, an archive or the pages of a term ("/oldal/2" for the
     * next pages), or not found. $rest is the address without the language.
     */
    private function listOrNotFound(Request $request, string $path, string $rest): Response|RedirectResponse
    {
        $moved = $this->redirects->byHistory($rest, $request->getQueryString());

        if ($moved !== null) {
            return $moved;
        }

        [$base, $page] = ListPages::split($rest) ?? [$rest, 1];
        $list = $this->lists->find($base, $page, $request->query->all());

        if ($list === null) {
            // A page with a list on it has later pages too: "/rolunk/oldal/2".
            $numbered = $base !== $rest ? $this->numberedPage($request, $path, $base, $page) : null;

            if ($numbered !== null) {
                return $numbered;
            }

            $this->notFoundLog->record($path, $request->headers->get('referer'));

            return $this->notFound();
        }

        // "/oldal/1" is the list itself.
        if ($page === 1 && $base !== $rest) {
            return redirect($this->urls->to($base), 301);
        }

        $html = $this->renderer->renderList($list);

        if ($page > 1 && ! str_contains($html, 'aria-current="page">'.$page.'<')) {
            return $this->notFound();
        }

        if ($request->isMethod('GET') && $request->getQueryString() === null && ! self::isPersonal($request)) {
            $this->cache->store($path, $html, $request->attributes->getString(self::GENERATION));
        }

        return self::html($request, $html);
    }

    /**
     * A later page of the lists on an entry's page; null when the entry is
     * not there or none of its lists has that page.
     */
    private function numberedPage(Request $request, string $path, string $base, int $page): Response|RedirectResponse|null
    {
        $found = $this->pages->find($base);

        if ($found === null) {
            return null;
        }

        [$entry, $type] = $found;

        // "/oldal/1" is the page itself; a protected page has no numbered ones.
        if ($page === 1 || $this->isProtected($entry)) {
            return redirect((string) $this->urls->entry($entry), $page === 1 ? 301 : 302);
        }

        $kept = $this->keptFrom($entry, $request);

        if ($kept !== null) {
            return $kept;
        }

        $html = $this->renderer->render($entry, $type, number: $page);

        if (! str_contains($html, 'aria-current="page">'.$page.'<')) {
            return null;
        }

        if ($request->isMethod('GET') && $request->getQueryString() === null && ! self::isPersonal($request)) {
            $this->cache->store($path, $html, $request->attributes->getString(self::GENERATION));
        }

        return self::html($request, $html);
    }

    /** "/kereses?q=…": a page at that address with its lists, or the built-in results. Never stored. */
    private function search(Request $request): Response
    {
        $query = mb_substr(trim(is_string($asked = $request->query('q')) ? $asked : ''), 0, 100);
        // Where and how, as the search element sent it: "in=post,page", "any=1".
        $within = is_string($in = $request->query('in')) ? explode(',', mb_substr($in, 0, 500)) : [];
        $list = $this->lists->search($query, max(1, min(1000, $request->integer('oldal', 1))), $within, $request->query('any') === '1');
        $found = $this->pages->find(ListPages::SEARCH);
        $html = $found === null
            ? $this->renderer->renderList($list)
            : $this->renderer->render($found[0], $found[1], list: $list);

        return self::html($request, $html)->header('X-Robots-Tag', 'noindex');
    }

    /** A page of a module (the cart, the checkout): always drawn fresh, kept by nobody. */
    private function module(Request $request, string $address): ?SymfonyResponse
    {
        $found = $this->modules->find($address);

        if ($found === null) {
            return null;
        }

        $page = $found[0]($request, $found[1]);

        if ($page === null) {
            return $this->notFound();
        }

        if ($page instanceof SymfonyResponse) {
            $page->headers->set('Cache-Control', 'no-store, private');
            $page->headers->set('X-Robots-Tag', 'noindex');

            return $page;
        }

        $response = response($this->renderer->renderModule($page, '/'.ltrim($request->path(), '/')), $page->status)
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Cache-Control', 'no-store, private')
            ->header('X-Robots-Tag', 'noindex')
            // Its address may be a secret one (an order). Not "no-referrer": then its own forms would come from "null" (SameOrigin).
            ->header('Referrer-Policy', 'same-origin');

        foreach ($page->cookies as $cookie) {
            $response->withCookie($cookie);
        }

        return $response;
    }

    private function isProtected(Entry $entry): bool
    {
        return is_string($entry->password) && $entry->password !== '';
    }

    /**
     * A POST to a page: a form sent from it (D-085), or the password of a
     * protected one. A send that went through comes back as a GET, so a
     * reload sends nothing again; one with errors shows the page with them.
     */
    public function post(Request $request): SymfonyResponse
    {
        $embed = $request->input('_embed');
        $module = is_string($embed) ? null : $this->module($request, $this->language($request));

        if ($module !== null) {
            return $module;
        }

        if (! is_string($embed)) {
            return $this->unlock($request);
        }

        [$kind, $id] = [...explode(':', $embed, 2), ''];
        $source = $this->embeds->source($kind);

        if ($source === null || $id === '') {
            return $this->notFound();
        }

        // Kept and answered in the language of the page it was sent from.
        $this->language($request);
        $result = $source->submit($id, $request);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => $result->ok,
                'message' => $result->message,
                'redirect' => $result->redirect,
                'errors' => (object) $result->errors,
            ], $result->ok ? 200 : $result->status);
        }

        if ($result->ok) {
            return redirect($result->redirect ?? '/'.ltrim($request->path(), '/').'?kuldve='.rawurlencode($embed), 303);
        }

        $this->embeds->remember($kind, $id, $result);

        return $this->show($request)->setStatusCode($result->status);
    }

    /** The password of a protected entry: right opens it, wrong asks again. */
    public function unlock(Request $request): Response|RedirectResponse
    {
        $found = $this->pages->find($this->language($request));

        if ($found === null || ! is_string($found[0]->password) || $found[0]->password === '') {
            return $this->notFound();
        }

        [$entry] = $found;
        $kept = $this->keptFrom($entry, $request);

        if ($kept !== null) {
            return $kept;
        }

        $key = 'entry-password:'.$entry->id.'|'.ClientIp::key($request);

        if (RateLimiter::tooManyAttempts($key, 10)) {
            return $this->passwordForm($entry, __('public.password_too_many'), 429);
        }

        if (! Hash::check(is_string($given = $request->input('password')) ? $given : '', (string) $entry->password)) {
            RateLimiter::hit($key, 60);

            return $this->passwordForm($entry, __('public.password_wrong'), 422);
        }

        RateLimiter::clear($key);

        return redirect('/'.ltrim($request->path(), '/'), 303)->withCookie($this->passwords->cookie($entry));
    }

    /** No home page picked yet: a quiet "coming soon". */
    private function welcome(): Response
    {
        return response(view('public.home')->render());
    }

    private function page(Entry $entry, ContentType $type, int $status = 200): Response
    {
        return self::html(request(), $this->renderer->render($entry, $type), $status);
    }

    /**
     * The answer to somebody the page is not for (D-166): where its settings
     * send them, or as if there was no such page. Null when they may see it.
     */
    private function keptFrom(Entry $entry, Request $request): Response|RedirectResponse|null
    {
        if ($this->access->allows($entry, new Visitor($request))) {
            // Drawn for some only: the next visitor must not get it from the store.
            if ($entry->gated) {
                $request->attributes->set(PageRenderer::PERSONAL, true);
            }

            return null;
        }

        $target = $this->access->otherwise($entry);
        $answer = $target === null ? $this->notFound() : redirect($target, 302);
        // Another visitor, or the same one later, may get the page.
        $answer->headers->set('Cache-Control', 'no-store, private');

        return $answer;
    }

    /** Drawn for this visitor alone: conditions looked at who it is. */
    private static function isPersonal(Request $request): bool
    {
        return $request->attributes->getBoolean(PageRenderer::PERSONAL);
    }

    private static function html(Request $request, string $html, int $status = 200): Response
    {
        $response = response($html, $status)->header('Content-Type', 'text/html; charset=UTF-8');

        return self::isPersonal($request) ? $response->header('Cache-Control', 'no-store, private') : $response;
    }

    private function notFound(): Response
    {
        $picked = $this->pages->notFound();

        if ($picked !== null) {
            return $this->page($picked[0], $picked[1], 404);
        }

        return response(view('rendering.not-found', ['baseCss' => BaseCss::for('')])->render(), 404);
    }

    private function passwordForm(Entry $entry, ?string $error = null, int $status = 200): Response
    {
        return response(view('rendering.password', ['entry' => $entry, 'error' => $error, 'baseCss' => BaseCss::for('')])->render(), $status)
            ->header('X-Robots-Tag', 'noindex');
    }
}
