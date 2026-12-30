<?php

declare(strict_types=1);

namespace App\Surprises\Http;

use App\Content\Models\EntryStatus;
use App\Surprises\Surprises;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SurprisesRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'source.on' => ['boolean'],
            'source.text' => ['nullable', 'string', 'max:5000'],
            'tab.on' => ['boolean'],
            'tab.when' => ['required', 'in:always,cart'],
            'tab.texts' => ['array'],
            'tab.texts.*.away' => ['nullable', 'string', 'max:80'],
            'tab.texts.*.cart' => ['nullable', 'string', 'max:80'],
            'secret.on' => ['boolean'],
            'secret.by' => ['required', 'in:word,arrows'],
            // One word: a space would turn the page while typing. Not too short, or it comes by chance.
            'secret.word' => ['nullable', 'string', 'regex:/^[\pL\pN]{4,30}$/u', Rule::requiredIf(fn (): bool => $this->boolean('secret.on') && $this->input('secret.by') === 'word')],
            'secret.confetti' => ['boolean', Rule::when($this->boolean('secret.on') && ! $this->filled('secret.popup'), ['accepted'])],
            'secret.popup' => ['nullable', 'ulid', Rule::exists('entries', 'id')->where('type', Surprises::POPUP)->whereNot('status', EntryStatus::Trash->value)],
            'secret.texts' => ['array'],
            'secret.texts.*' => ['nullable', 'string', 'max:120'],
            'done' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'secret.word.required' => (string) __('core.surprises.word'),
            'secret.word.regex' => (string) __('core.surprises.word'),
            'secret.confetti.accepted' => (string) __('core.surprises.nothing'),
        ];
    }
}
