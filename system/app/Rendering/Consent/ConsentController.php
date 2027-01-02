<?php

declare(strict_types=1);

namespace App\Rendering\Consent;

use App\Content\Locales;
use App\Core\Http\ClientIp;
use App\Core\Http\SameOrigin;
use App\Core\System\Value;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\RateLimiter;

/** What the cookie banner asks for and tells: the list of the cookies, and what the visitor chose. No session, no cookie. */
final readonly class ConsentController
{
    public const string PATH = 'cms-sutik';

    public function __construct(private Locales $locales, private CookieList $list, private ConsentLog $log, private Tracking $tracking) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json($this->locales->during($this->language($request), fn (): array => $this->list->forBanner()))
            ->header('Cache-Control', 'no-cache, private')
            ->header('X-Robots-Tag', 'noindex');
    }

    public function store(Request $request): Response
    {
        abort_unless(SameOrigin::passes($request), 403);
        $key = 'consent|'.ClientIp::key($request);

        // Without the banner there is nothing to choose; a flood is not written down.
        if (RateLimiter::tooManyAttempts($key, 20)) {
            return response()->noContent();
        }

        RateLimiter::hit($key, 3600);
        $valid = $request->validate([
            'v' => ['required', 'integer'],
            's' => ['required', 'boolean'],
            'm' => ['required', 'boolean'],
            'i' => ['nullable', 'string', 'regex:/^[a-f0-9]{24}$/'],
            'o' => ['nullable', 'string', 'regex:/^[a-f0-9]{24}$/'],
            'g' => ['array', 'max:2'],
            'g.*' => ['string', 'in:'.implode(',', Tracking::CATEGORIES)],
        ]);

        // A page opened before the settings changed: its text is not the one known here.
        if (Value::int($valid['v']) === $this->tracking->version()) {
            $this->locales->during($this->language($request), fn () => $this->log->record(
                statistics: (bool) $valid['s'], marketing: (bool) $valid['m'], id: Value::text($valid['i'] ?? null), before: Value::text($valid['o'] ?? null), categories: Value::strings($valid['g'] ?? null),
            ));
        }

        return response()->noContent();
    }

    private function language(Request $request): string
    {
        $language = $request->string('l', '', true)->toString();

        return in_array($language, $this->locales->all(), true) ? $language : $this->locales->default();
    }
}
