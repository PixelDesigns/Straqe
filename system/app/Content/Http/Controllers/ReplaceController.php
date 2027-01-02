<?php

declare(strict_types=1);

namespace App\Content\Http\Controllers;

use App\Content\Locales;
use App\Content\Replace\ContentReplace;
use App\Content\Replace\ReplaceTargets;
use App\Content\Replace\TextSearch;
use App\Content\Schema\ContentType;
use App\Content\Schema\SchemaRepository;
use App\Core\Models\User;
use App\Core\System\Value;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Search and replace over all content (M13.2): the page, the preview and the replacement. */
final class ReplaceController
{
    public function __construct(
        private readonly SchemaRepository $schema,
        private readonly Locales $locales,
        private readonly ReplaceTargets $targets,
        private readonly ContentReplace $replace,
    ) {}

    public function index(Request $request): Response
    {
        return Inertia::render('content/Replace', [
            'types' => array_map(fn (ContentType $type): array => ['key' => $type->key, 'label' => $type->plural], $this->types($request)),
            'languages' => $this->locales->isMultilingual() ? $this->locales->options() : [],
            'parts' => $this->targets->parts(),
        ]);
    }

    public function search(Request $request): JsonResponse
    {
        $input = $this->input($request);

        return response()->json($this->replace->find($input['search'], $input['types'], $input['locale'], $input['parts']));
    }

    public function replace(Request $request): RedirectResponse
    {
        $input = $this->input($request);
        $request->validate(['ids' => ['required', 'array', 'max:'.ContentReplace::MAX_ENTRIES], 'ids.*' => ['ulid']]);
        $ids = array_map(strtolower(...), Value::strings($request->input('ids')));
        /** @var User $user */
        $user = $request->user();
        $result = $this->replace->replace($input['search'], $input['types'], $input['locale'], $input['parts'], $ids, $user);

        Inertia::flash('toast', [
            'type' => $result['locked'] === [] ? 'success' : 'info',
            'message' => __('content.replaced', ['count' => $result['changed']]).($result['locked'] === [] ? '' : ' '.__('content.replace_locked', ['titles' => implode(', ', $result['locked'])])),
        ]);

        return back();
    }

    /**
     * What the user may edit anyway: an administrator does not reach the
     * developer's headers and templates this way.
     *
     * @return list<ContentType>
     */
    private function types(Request $request): array
    {
        /** @var User $user */
        $user = $request->user();

        return array_values(array_filter($this->schema->get()->types, fn (ContentType $type): bool => $user->hasCapability($type->capability('edit')) && $user->hasCapability($type->capability('edit_others')) && $user->hasCapability($type->capability('publish'))));
    }

    /** @return array{search: TextSearch, types: list<string>, locale: string|null, parts: list<string>} */
    private function input(Request $request): array
    {
        $types = array_column($this->types($request), 'key');
        /** @var array{search: string, replace?: string|null, case_sensitive?: bool, types: array<string>, locale?: string|null, parts: array<string>} $data */
        $data = $request->validate([
            'search' => ['required', 'string', 'min:2', 'max:200'],
            'replace' => ['nullable', 'string', 'max:2000'],
            'case_sensitive' => ['boolean'],
            'types' => ['required', 'array', 'min:1'],
            'types.*' => ['string', Rule::in($types)],
            'locale' => ['nullable', 'string', Rule::in($this->locales->all())],
            'parts' => ['required', 'array', 'min:1'],
            'parts.*' => ['string', Rule::in($this->targets->parts())],
        ], attributes: ['search' => __('content.replace_search'), 'replace' => __('content.replace_with')]);

        return [
            'search' => new TextSearch($data['search'], $data['replace'] ?? '', (bool) ($data['case_sensitive'] ?? false)),
            'types' => array_values($data['types']),
            'locale' => isset($data['locale']) && $data['locale'] !== '' ? $data['locale'] : null,
            'parts' => array_values($data['parts']),
        ];
    }
}
