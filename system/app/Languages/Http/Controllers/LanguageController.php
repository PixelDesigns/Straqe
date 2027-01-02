<?php

declare(strict_types=1);

namespace App\Languages\Http\Controllers;

use App\Content\ListPrefixEditor;
use App\Content\ListPrefixes;
use App\Content\Locales;
use App\Content\Models\Entry;
use App\Content\Schema\ContentType;
use App\Content\Schema\Taxonomy;
use App\Core\Activity\ActivityLogger;
use App\Core\Models\User;
use App\Core\Settings\Settings;
use App\Core\System\Value;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Settings → Languages: the further languages of the site and their order. */
final readonly class LanguageController
{
    public function __construct(private Locales $locales, private Settings $settings, private ListPrefixEditor $editor, private ListPrefixes $lists) {}

    public function edit(): Response
    {
        $known = (array) trans('locales');
        $counts = DB::table('entries')->where('is_new', false)->whereNot('status', 'trash')->groupBy('locale')->selectRaw('locale, count(*) as total')->pluck('total', 'locale');

        return Inertia::render('languages/Edit', [
            'default' => ['code' => $this->locales->default(), 'name' => $this->locales->name($this->locales->default())],
            'selected' => array_slice($this->locales->all(), 1),
            'available' => array_map(fn (string $code): array => ['code' => $code, 'name' => Value::string($known[$code]), 'entries' => Value::int($counts[$code] ?? 0)],
                array_values(array_diff(array_keys($known), [$this->locales->default()]))),
            // The address part of each list in the further languages (M13.3).
            'lists' => array_map(fn (ContentType|Taxonomy $item): array => [
                'key' => ListPrefixes::key($item),
                'label' => $item->plural,
                'prefix' => $item->urlPrefix,
            ], $this->editor->listed()),
            'prefixes' => (object) $this->lists->all(),
        ]);
    }

    /**
     * The address parts of the lists (M13.3): lower case words, and in one
     * language no two lists, nor a list and a top level page, at the same
     * address.
     */
    public function prefixes(Request $request): RedirectResponse
    {
        $items = $this->editor->listed();
        $keys = array_map(ListPrefixes::key(...), $items);
        $others = array_slice($this->locales->all(), 1);
        $request->validate([
            'prefixes' => ['array'],
            'prefixes.*' => ['array'],
            'prefixes.*.*' => ['nullable', 'string', 'max:100', 'regex:'.ListPrefixes::PATTERN],
        ], attributes: ['prefixes.*.*' => __('core.list_prefix')]);

        $prefixes = [];
        $errors = [];

        foreach ($keys as $key) {
            foreach ($others as $locale) {
                $prefixes[$key][$locale] = trim(Value::string($request->input("prefixes.{$key}.{$locale}", '')), '/');
            }
        }

        foreach ($others as $locale) {
            $seen = [];

            foreach ($items as $item) {
                $key = ListPrefixes::key($item);
                $own = $prefixes[$key][$locale];
                $address = $own === '' ? $item->urlPrefix : '/'.$own;

                if (isset($seen[$address])) {
                    $errors["prefixes.{$key}.{$locale}"] = __('core.list_prefix_taken');
                } elseif ($own !== '' && Entry::query()->where('locale', $locale)->whereNull('parent_id')->where('path', $address)->whereNot('status', 'trash')->exists()) {
                    $errors["prefixes.{$key}.{$locale}"] = __('core.list_prefix_page');
                }

                $seen[$address] = true;
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        /** @var User $user */
        $user = $request->user();
        $this->editor->save($prefixes, $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('core.settings_saved')]);

        return back();
    }

    public function update(Request $request, ActivityLogger $log): RedirectResponse
    {
        $known = array_diff(array_keys((array) trans('locales')), [$this->locales->default()]);
        $request->validate(['others' => ['array', 'max:20'], 'others.*' => ['string', 'in:'.implode(',', $known)]]);
        $others = array_values(array_unique(Value::strings($request->input('others'))));

        $this->settings->set(['languages.others' => $others]);
        $log->log('settings.updated', meta: ['section' => 'languages']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('core.settings_saved')]);

        return back();
    }
}
