<?php

declare(strict_types=1);

namespace App\Documents\Shop\Http;

use App\Content\Locales;
use App\Content\Models\Term;
use App\Documents\Shop\Gaps;
use App\Documents\Shop\Models\Requirement;
use App\Documents\Shop\ProductLinks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** What every product needs, and which has it not. */
final readonly class GapController
{
    /** Rows on the page; the whole list is in the file. */
    private const int SHOWN = 200;

    public function __construct(private Gaps $gaps, private ProductLinks $links, private Locales $locales) {}

    public function show(): Response
    {
        $gaps = $this->gaps->list();
        $types = $this->types();
        $categories = $this->links->categories();
        $names = array_column([...$types, ...$categories], 'name', 'id');

        return Inertia::render('documents/Gaps', [
            'gaps' => array_slice($gaps, 0, self::SHOWN),
            'total' => count($gaps),
            'requirements' => array_values(Requirement::query()->orderBy('id')->get()->filter(fn (Requirement $one): bool => isset($names[$one->type_id]) && ($one->category_id === null || isset($names[$one->category_id])))
                ->map(fn (Requirement $one): array => ['id' => $one->id, 'type' => $names[$one->type_id], 'category' => $one->category_id === null ? null : $names[$one->category_id]])->all()),
            'types' => $types,
            'categories' => $categories,
            'mayEdit' => Gate::allows('entries.document.publish'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $input = $request->validate([
            'type' => ['required', Rule::in(array_column($this->types(), 'id'))],
            'category' => ['nullable', Rule::in(array_column($this->links->categories(), 'id'))],
        ]);
        $rule = ['type_id' => $input['type'], 'category_id' => $input['category'] ?? null];

        if (! Requirement::query()->where($rule)->exists()) {
            new Requirement()->forceFill($rule)->save();
        }

        return back();
    }

    public function destroy(Requirement $requirement): RedirectResponse
    {
        $requirement->delete();

        return back();
    }

    public function export(): StreamedResponse
    {
        $gaps = $this->gaps->list(50000);

        return response()->streamDownload(function () use ($gaps): void {
            $out = fopen('php://output', 'w');

            if ($out === false) {
                return;
            }

            fwrite($out, "\u{feff}");
            fputcsv($out, [__('documents.gaps.product'), __('documents.gaps.type'), __('documents.gaps.reason')], ';', '"', '');

            foreach ($gaps as $gap) {
                fputcsv($out, array_map(fn (string $value): string => preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value, [$gap['title'], $gap['type'], (string) __("documents.gaps.{$gap['reason']}")]), ';', '"', '');
            }

            fclose($out);
        }, 'missing-documents.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return list<array{id: string, name: string}> */
    private function types(): array
    {
        return array_values(Term::query()->where('taxonomy', 'document_type')->where('locale', $this->locales->default())->orderBy('name')->get()->map(fn (Term $term): array => ['id' => $term->translation_group, 'name' => $term->name])->all());
    }
}
