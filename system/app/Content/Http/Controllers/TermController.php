<?php

declare(strict_types=1);

namespace App\Content\Http\Controllers;

use App\Content\ContentException;
use App\Content\Entries\EntryForm;
use App\Content\Fields\FieldSet;
use App\Content\Fields\FieldTypes;
use App\Content\Http\Requests\TermRequest;
use App\Content\Locales;
use App\Content\Models\Term;
use App\Content\Schema\FieldDefinition;
use App\Content\Schema\Taxonomy;
use App\Content\Terms\TermService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TermController
{
    public function __construct(private readonly TermService $terms, private readonly FieldSet $fieldSet, private readonly Locales $locales) {}

    public function index(Request $request, Taxonomy $taxonomy, EntryForm $form): Response
    {
        Gate::authorize("terms.{$taxonomy->key}.manage");
        $asDeveloper = $request->user()?->hasCapability('developer.fields') === true;

        $wanted = $request->string('locale')->toString();
        $locale = $this->locales->has($wanted) ? $wanted : $this->locales->default();
        $tree = EntryForm::termTree($taxonomy->key, $locale);
        $multilingual = $this->locales->isMultilingual();
        $translations = [];

        if ($multilingual) {
            foreach (Term::query()->whereIn('translation_group', array_map(fn (array $row): string => $row['term']->translation_group, $tree))->get(['id', 'locale', 'translation_group']) as $other) {
                $translations[$other->translation_group][$other->locale] = $other->id;
            }
        }

        return Inertia::render('content/Terms', [
            'locale' => $locale,
            'languages' => $multilingual ? $this->locales->options() : [],
            'media' => (object) $form->linkedMedia(array_map(fn (array $row): array => ['fields' => $row['term']->fields], $tree)),
            'taxonomy' => [
                'key' => $taxonomy->key,
                'singular' => $taxonomy->singular,
                'plural' => $taxonomy->plural,
                'hierarchical' => $taxonomy->hierarchical,
                'fields' => array_map(
                    fn (FieldDefinition $field): array => $field->toArray($asDeveloper, fn (FieldDefinition $one): array => $this->fieldTypes()->of($one)->clientOptions($one)),
                    array_values(array_filter($taxonomy->fields, fn (FieldDefinition $field): bool => $asDeveloper || $field->clientEditable)),
                ),
            ],
            'defaults' => (object) $this->fieldSet->toForm($taxonomy->fields, $this->fieldSet->defaults($taxonomy->fields), $asDeveloper),
            'terms' => array_map(fn (array $row): array => [
                'id' => $row['term']->id,
                'name' => $row['term']->name,
                'slug' => $row['term']->slug,
                'parent_id' => $row['term']->parent_id,
                'description' => $row['term']->description,
                'fields' => (object) $this->fieldSet->toForm($taxonomy->fields, $row['term']->fields, $asDeveloper),
                'entries_count' => (int) $row['term']->entries_count,
                'depth' => $row['depth'],
                'translations' => (object) array_diff_key($translations[$row['term']->translation_group] ?? [], [$locale => true]),
            ], $tree),
        ]);
    }

    public function store(TermRequest $request, Taxonomy $taxonomy): RedirectResponse|JsonResponse
    {
        Gate::authorize("terms.{$taxonomy->key}.manage");
        $term = $this->save($request, $taxonomy, null);

        return $request->expectsJson()
            ? response()->json(['id' => $term->id, 'name' => $term->name, 'depth' => 0])
            : $this->done('content.term_saved');
    }

    public function update(TermRequest $request, Taxonomy $taxonomy, Term $term): RedirectResponse
    {
        Gate::authorize("terms.{$taxonomy->key}.manage");
        $this->save($request, $taxonomy, $term);

        return $this->done('content.term_saved');
    }

    /** A copy in another language, or the one there is (D-090). */
    public function translate(Request $request, Taxonomy $taxonomy, Term $term): RedirectResponse
    {
        Gate::authorize("terms.{$taxonomy->key}.manage");
        $request->validate(['locale' => ['required', 'string', 'in:'.implode(',', array_diff($this->locales->all(), [$term->locale]))]]);
        $this->terms->translate($term, $request->string('locale')->toString());

        return redirect()->route('terms.index', [$taxonomy->key, 'locale' => $request->string('locale')->toString()]);
    }

    public function destroy(Taxonomy $taxonomy, Term $term): RedirectResponse
    {
        Gate::authorize("terms.{$taxonomy->key}.manage");
        $this->terms->delete($term, $taxonomy);

        return $this->done('content.term_deleted');
    }

    private function save(TermRequest $request, Taxonomy $taxonomy, ?Term $term): Term
    {
        try {
            return $this->terms->save(
                $term,
                $taxonomy,
                $request->string('name')->trim()->toString(),
                $request->string('slug')->trim()->toString(),
                $request->filled('parent_id') ? $request->string('parent_id')->lower()->toString() : null,
                $request->filled('description') ? $request->string('description')->trim()->toString() : null,
                $request->normalizedFields($this->fieldSet),
                // A new term in the language of the list it was made in.
                $this->locales->has($request->string('locale')->toString()) ? $request->string('locale')->toString() : null,
            );
        } catch (ContentException $exception) {
            throw ValidationException::withMessages(['parent_id' => $exception->getMessage()]);
        }
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => __($message)]);

        return back();
    }

    private function fieldTypes(): FieldTypes
    {
        return app(FieldTypes::class);
    }
}
