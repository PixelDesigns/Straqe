<?php

declare(strict_types=1);

namespace App\Prices\Http\Controllers;

use App\Content\Locales;
use App\Core\Models\User;
use App\Core\Money\Price;
use App\Prices\Http\PriceListRequest;
use App\Prices\Models\PriceVersion;
use App\Prices\Places;
use App\Prices\PriceList;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final readonly class PriceController
{
    public function __construct(private PriceList $prices) {}

    public function index(Places $places, Locales $locales): Response
    {
        $draft = $this->prices->draft();
        $live = $this->prices->live();
        $shown = $draft ?? $live;

        return Inertia::render('prices/Index', [
            'groups' => $shown->items ?? [],
            'currency' => $this->prices->currency($shown),
            // With a shop its currency counts: nothing to choose.
            'currencies' => $this->prices->followsCurrency() ? [] : array_keys(Price::CURRENCIES),
            'locales' => $locales->all(),
            'isDraft' => $draft !== null,
            'changes' => $draft === null ? [] : $this->prices->changes($draft),
            'places' => (object) $places->all(),
            'versions' => PriceVersion::query()->with('user:id,name')->whereNotNull('published_at')->latest('published_at')->latest('id')->limit(50)->get()
                ->map(fn (PriceVersion $version): array => [
                    'id' => $version->id,
                    'published_at' => $version->published_at?->toIso8601String(),
                    'user' => $version->user?->name,
                    'count' => count(PriceList::byId($version->items)),
                    'live' => $version->id === $live?->id,
                ])->all(),
        ]);
    }

    public function update(PriceListRequest $request): RedirectResponse
    {
        $this->prices->save($request->groups(), $request->string('currency')->toString(), $this->user($request));

        return $this->done('saved');
    }

    public function publish(Request $request): RedirectResponse
    {
        return $this->prices->publish($this->user($request)) ? $this->done('published') : to_route('prices.index');
    }

    public function discard(): RedirectResponse
    {
        $this->prices->discard();

        return $this->done('discarded');
    }

    public function takeBack(Request $request, PriceVersion $version): RedirectResponse
    {
        abort_if($version->published_at === null, 404);
        $this->prices->takeBack($version, $this->user($request));

        return $this->done('taken_back');
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => (string) __("prices.{$message}")]);

        return to_route('prices.index');
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
