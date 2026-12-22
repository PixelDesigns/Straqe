<?php

declare(strict_types=1);

namespace App\Forms;

use App\Content\Embeds\EmbedResult;
use App\Content\Embeds\Embeds;
use App\Content\Embeds\EmbedSource;
use App\Content\Locales;
use App\Forms\Models\Form;
use Illuminate\Http\Request;

/** The forms, as the builder's Form element shows them (D-085). */
final readonly class FormEmbed implements EmbedSource
{
    public const string KIND = 'form';

    public function __construct(private Embeds $embeds, private FormMarkup $markup, private FormSubmitter $submitter, private Locales $locales) {}

    public function options(): array
    {
        return array_values(Form::query()->orderBy('name')->get(['id', 'name'])
            ->map(fn (Form $form): array => ['id' => $form->id, 'name' => $form->name])->all());
    }

    public function render(string $id): string
    {
        $form = Form::query()->find($id);

        if ($form === null) {
            return '';
        }

        // The form in the language drawn, if it is translated (D-092); it is sent as itself.
        if ($form->locale !== $this->locales->current()) {
            $form = Form::query()->where('translation_group', $form->translation_group)->where('locale', $this->locales->current())->first() ?? $form;
        }

        return $this->markup->render($form, $this->embeds->state(self::KIND, $form->id), $this->embeds->page());
    }

    public function submit(string $id, Request $request): EmbedResult
    {
        $form = Form::query()->find($id);

        return $form === null ? new EmbedResult(false, status: 404) : $this->submitter->submit($form, $request);
    }
}
