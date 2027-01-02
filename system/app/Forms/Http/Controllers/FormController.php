<?php

declare(strict_types=1);

namespace App\Forms\Http\Controllers;

use App\Content\Locales;
use App\Core\Models\User;
use App\Core\Money\Price;
use App\Core\Payments\Gateways;
use App\Core\System\Value;
use App\Forms\Captcha;
use App\Forms\FormDefinition;
use App\Forms\FormMarkup;
use App\Forms\FormService;
use App\Forms\Models\Form;
use App\Forms\Newsletter\Newsletters;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Content → Forms. Access: the "can" middleware of the routes. */
final readonly class FormController
{
    public function __construct(private FormService $forms) {}

    public function index(Request $request, Locales $locales): Response
    {
        $all = Form::query()->withCount(['submissions', 'submissions as unread_count' => fn (Builder $query) => $query->whereNull('read_at')])->orderBy('name')->get();
        $rows = [];

        // One row for a form and its translations: the site's own language leads, the sends count together.
        foreach ($all->groupBy('translation_group') as $group) {
            $lead = $group->first(fn (Form $form): bool => $form->locale === $locales->default()) ?? $group->firstOrFail();
            $rows[] = [
                'id' => $lead->id,
                'name' => $lead->name,
                'locale' => $lead->locale,
                'fields' => count($lead->fields),
                'submissions' => (int) $group->sum(fn (Form $form): int => Value::int($form->getAttribute('submissions_count'))),
                'unread' => (int) $group->sum(fn (Form $form): int => Value::int($form->getAttribute('unread_count'))),
                'updated_at' => ($group->sortByDesc('updated_at')->first() ?? $lead)->updated_at->toIso8601String(),
                'translations' => (object) $group->where('id', '!=', $lead->id)->mapWithKeys(fn (Form $form): array => [$form->locale => $form->id])->all(),
            ];
        }

        usort($rows, fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

        return Inertia::render('forms/Index', [
            'canManage' => $this->user($request)->hasCapability('forms.manage'),
            'forms' => $rows,
            'languages' => $locales->isMultilingual() ? $locales->options() : [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['name' => ['required', 'string', 'max:100']]);
        $form = $this->forms->create($request->string('name')->trim()->toString(), $this->user($request), $request->string('locale')->toString() ?: null);

        return to_route('forms.edit', $form->id);
    }

    /** "Fordítás készítése": the form in another language, or the one there is. */
    public function translate(Request $request, Form $form, Locales $locales): RedirectResponse
    {
        $request->validate(['locale' => ['required', 'string', 'in:'.implode(',', array_diff($locales->all(), [$form->locale]))]]);

        return to_route('forms.edit', $this->forms->translate($form, $request->string('locale')->toString(), $this->user($request))->id);
    }

    public function edit(Form $form, Locales $locales): Response
    {
        return Inertia::render('forms/Edit', [
            'languages' => $locales->isMultilingual() ? $locales->options() : [],
            'form' => [
                'id' => $form->id,
                'name' => $form->name,
                'locale' => $form->locale,
                'translations' => (object) Form::query()->where('translation_group', $form->translation_group)->whereKeyNot($form->id)->pluck('id', 'locale')->all(),
                'fields' => $form->fields,
                'settings' => FormDefinition::settings($form->settings, $form->locale),
                'submissions' => $form->submissions()->count(),
            ],
            'types' => FormDefinition::TYPES,
            'fileTypes' => FormDefinition::FILE_TYPES,
            // Only the services with a key can be picked (Settings → Integrations).
            'newsletterProviders' => app(Newsletters::class)->configured(),
            'captchaProvider' => app(Captcha::class)->provider(),
            // The providers that can be paid with, by currency (Integrációk → Online fizetés).
            'gateways' => array_map(app(Gateways::class)->ready(...), array_combine(array_keys(Price::CURRENCIES), array_keys(Price::CURRENCIES))),
            // The host's own limit: a field cannot take more.
            'uploadLimit' => FormMarkup::maxMegabytes(['max_mb' => FormDefinition::FILE_MAX_MB]),
        ]);
    }

    public function update(Request $request, Form $form): RedirectResponse
    {
        $request->validate(['name' => ['required', 'string', 'max:100'], 'fields' => ['array'], 'settings' => ['array']]);
        $this->forms->update($form, $request->string('name')->trim()->toString(), (array) $request->input('fields', []), (array) $request->input('settings', []), $this->user($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('forms.saved')]);

        return back();
    }

    public function destroy(Request $request, Form $form): RedirectResponse
    {
        $this->forms->delete($form, $this->user($request));

        return to_route('forms.index');
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
