<?php

declare(strict_types=1);

namespace App\Content\Http\Requests;

use App\Content\Fields\FieldSet;
use App\Content\Models\Term;
use App\Content\Schema\Taxonomy;
use Illuminate\Foundation\Http\FormRequest;

class TermRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(FieldSet $fieldSet): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:200'],
            'parent_id' => ['nullable', 'ulid'],
            'description' => ['nullable', 'string', 'max:5000'],
            'fields' => ['array'],
            // The quick form of the editor only sends a name.
            ...$fieldSet->rules($this->taxonomy()->fields, $this->isDeveloper(), strict: ! $this->expectsJson())['rules'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return app(FieldSet::class)->rules($this->taxonomy()->fields, $this->isDeveloper(), false)['labels'];
    }

    /** @return array<string, mixed> */
    public function normalizedFields(FieldSet $fieldSet): array
    {
        $term = $this->route('term');
        $stored = $term instanceof Term ? $term->fields : $fieldSet->defaults($this->taxonomy()->fields);

        return $fieldSet->normalize($this->taxonomy()->fields, $this->array('fields'), $stored, $this->isDeveloper());
    }

    public function taxonomy(): Taxonomy
    {
        $taxonomy = $this->route('taxonomy');

        return $taxonomy instanceof Taxonomy ? $taxonomy : abort(404);
    }

    private function isDeveloper(): bool
    {
        return $this->user()?->hasCapability('developer.fields') === true;
    }
}
