<?php

declare(strict_types=1);

namespace App\Forms;

use App\Content\Events\PublicContentChanged;
use App\Content\Locales;
use App\Core\Activity\ActivityLogger;
use App\Core\Models\User;
use App\Forms\Models\Form;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** The only one that changes forms: checked whole (FormDefinition) and logged. */
final readonly class FormService
{
    public function __construct(private ActivityLogger $log, private SubmissionService $submissions, private Locales $locales) {}

    /** A new form with the usual contact fields, to start from. */
    public function create(string $name, User $user, ?string $locale = null): Form
    {
        $locale = $locale !== null && $this->locales->has($locale) ? $locale : $this->locales->default();
        $form = Form::query()->create([
            'name' => $name,
            'locale' => $locale,
            'translation_group' => strtolower((string) Str::ulid()),
            'fields' => FormDefinition::fields([
                ['key' => 'nev', 'type' => 'name', 'label' => __('forms.defaults.name', [], $locale), 'required' => true],
                ['key' => 'email', 'type' => 'email', 'label' => __('forms.defaults.email', [], $locale), 'required' => true],
                ['key' => 'uzenet', 'type' => 'textarea', 'label' => __('forms.defaults.message', [], $locale), 'required' => true],
            ]),
            'settings' => FormDefinition::settings([], $locale),
        ]);
        $this->log->log('form.created', $form, ['name' => $name], $user);

        return $form;
    }

    /**
     * @param  array<mixed>  $fields
     * @param  array<mixed>  $settings
     *
     * @throws ValidationException
     */
    public function update(Form $form, string $name, array $fields, array $settings, User $user): void
    {
        $fields = FormDefinition::fields($fields);
        $settings = FormDefinition::settings($settings, $form->locale);
        FormDefinition::checkPayment($fields, $settings);
        $form->update(['name' => $name, 'fields' => $fields, 'settings' => $settings]);
        $this->log->log('form.updated', $form, ['name' => $name], $user);
        event(new PublicContentChanged);
    }

    /**
     * The form in another language (D-092): the same fields and settings to
     * translate; the pages of that language show it. An existing one is returned.
     */
    public function translate(Form $source, string $locale, User $user): Form
    {
        $existing = Form::query()->where('translation_group', $source->translation_group)->where('locale', $locale)->first();

        if ($existing !== null) {
            return $existing;
        }

        $form = Form::query()->create([
            'name' => $source->name,
            'locale' => $locale,
            'translation_group' => $source->translation_group,
            'fields' => $source->fields,
            'settings' => $source->settings,
        ]);
        $this->log->log('form.translated', $form, ['name' => $form->name, 'locale' => $locale], $user);

        return $form;
    }

    public function delete(Form $form, User $user): void
    {
        // The sends go with the form (foreign key), their files with them.
        $this->submissions->deleteForm($form);
        $form->delete();
        $this->log->log('form.deleted', null, ['name' => $form->name], $user);
        event(new PublicContentChanged);
    }
}
