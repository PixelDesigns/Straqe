<?php

declare(strict_types=1);

namespace App\Content\Http\Requests;

use App\Content\Entries\EntryInput;
use App\Content\Fields\FieldSet;
use App\Content\Fields\ReferenceField;
use App\Content\Models\Entry;
use App\Content\Models\EntryStatus;
use App\Content\Models\Term;
use App\Content\Schema\ContentType;
use App\Core\Settings\SiteTime;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/** What the editor sends, both for saving and for the autosave. */
class EntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && $user->can('update', $this->entry())
            && (! $this->status()->isReleased() || $user->can('publish', $this->entry()));
    }

    /** @return array<string, list<mixed>> */
    public function rules(FieldSet $fieldSet): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:200'],
            'parent_id' => ['nullable', 'ulid'],
            'status' => ['required', Rule::in(['draft', 'scheduled', 'published', 'private'])],
            'published_at' => ['nullable', 'date_format:'.SiteTime::INPUT_FORMAT],
            'author_id' => ['nullable', 'integer', Rule::exists('users', 'id')],
            'expires_at' => ['nullable', 'date_format:'.SiteTime::INPUT_FORMAT, function (string $attribute, mixed $value, Closure $fail): void {
                // A date already past would take the entry down at the next minute.
                if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $value) === 1 && app(SiteTime::class)->fromInput($value)->isPast()) {
                    $fail(__('content.expires_in_past'));
                }
            }],
            'expiry_redirect' => ['nullable', 'string', 'max:1000', 'regex:#^(/[^\s]*|https?://\S+)$#'],
            'password' => ['nullable', 'string', 'max:100'],
            'remove_password' => ['boolean'],
            'terms' => ['array'],
            'terms.*' => ['array'],
            'terms.*.*' => ['ulid'],
            'fields' => ['array'],
            'seo' => ['nullable', 'array'],
            'seo.title' => ['nullable', 'string', 'max:120'],
            'seo.description' => ['nullable', 'string', 'max:320'],
            'seo.image' => ['nullable', 'ulid'],
            'seo.noindex' => ['boolean'],
            'seo.canonical' => ['nullable', 'url:https,http', 'max:500'],
            ...$fieldSet->rules($this->type()->fields, $this->isDeveloper(), $this->isStrict())['rules'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        $labels = app(FieldSet::class)->rules($this->type()->fields, $this->isDeveloper(), false)['labels'];

        return ['title' => __('content.title'), 'slug' => __('content.slug'), 'published_at' => __('content.published_at'), 'expires_at' => __('content.expires_at'), 'expiry_redirect' => __('content.expiry_redirect'), ...$labels];
    }

    public function entryInput(FieldSet $fieldSet, SiteTime $time): EntryInput
    {
        $entry = $this->entry();
        $type = $this->type();
        $publishedAt = $this->string('published_at')->toString();
        $mayChangeAuthor = $type->supports('author') && $this->user()?->hasCapability($type->capability('edit_others')) === true;

        return new EntryInput(
            title: $this->string('title')->trim()->toString(),
            slug: $this->string('slug')->trim()->toString(),
            fields: $fieldSet->normalize($type->fields, $this->array('fields'), $entry->fields, $this->isDeveloper()),
            terms: $this->terms($type),
            parentId: $type->hierarchical && $this->filled('parent_id') ? $this->string('parent_id')->lower()->toString() : null,
            status: $this->status(),
            publishedAt: $publishedAt === '' ? null : $time->fromInput($publishedAt),
            authorId: $mayChangeAuthor && $this->filled('author_id') ? $this->integer('author_id') : null,
            password: match (true) {
                ! $type->supports('password') => null,
                $this->boolean('remove_password') => false,
                $this->filled('password') => $this->string('password')->toString(),
                default => null,
            },
            seo: $type->public && $this->has('seo') ? $this->seo($entry) : null,
            expiry: $this->has('expires_at') ? $this->expiry($type, $time) : null,
        );
    }

    /**
     * The expiry date (M13.1) and, on a public type, where the address leads
     * then.
     *
     * @return array{at: CarbonImmutable|null, redirect: string|null}
     */
    private function expiry(ContentType $type, SiteTime $time): array
    {
        $at = $this->string('expires_at')->toString();
        $redirect = $this->string('expiry_redirect')->trim()->toString();

        return [
            'at' => $at === '' ? null : $time->fromInput($at),
            'redirect' => $type->public && $redirect !== '' ? $redirect : null,
        ];
    }

    /**
     * The SEO panel (D-071): empty values are left out; the canonical address
     * is the developer's, a client keeps the one stored.
     *
     * @return array{title?: string, description?: string, image?: string, noindex?: bool, canonical?: string}
     */
    private function seo(Entry $entry): array
    {
        $canonical = $this->isDeveloper() ? $this->string('seo.canonical')->trim()->toString() : (string) ($entry->seo['canonical'] ?? '');

        return array_filter([
            'title' => $this->string('seo.title')->squish()->toString(),
            'description' => $this->string('seo.description')->squish()->toString(),
            'image' => $this->string('seo.image')->lower()->toString(),
            'noindex' => $this->boolean('seo.noindex'),
            'canonical' => $canonical,
        ], fn (string|bool $value): bool => $value !== '' && $value !== false);
    }

    public function entry(): Entry
    {
        $entry = $this->route('entry');

        return $entry instanceof Entry ? $entry : abort(404);
    }

    /** Unfinished drafts can be saved, required fields count when publishing. */
    protected function isStrict(): bool
    {
        return $this->status()->isReleased();
    }

    protected function status(): EntryStatus
    {
        return EntryStatus::tryFrom($this->string('status')->toString()) ?? EntryStatus::Draft;
    }

    private function type(): ContentType
    {
        $type = $this->route('contentType');

        return $type instanceof ContentType ? $type : abort(404);
    }

    private function isDeveloper(): bool
    {
        return $this->user()?->hasCapability('developer.fields') === true;
    }

    /** @return array<string, list<string>> */
    private function terms(ContentType $type): array
    {
        $input = $this->array('terms');
        $taxonomyOf = Term::query()->whereKey(ReferenceField::ids(Arr::flatten($input)))->pluck('taxonomy', 'id')->all();
        $terms = [];

        foreach ($type->taxonomies as $taxonomy) {
            $terms[$taxonomy] = array_values(array_unique(array_filter(
                ReferenceField::ids($input[$taxonomy] ?? []),
                fn (string $id): bool => ($taxonomyOf[$id] ?? null) === $taxonomy,
            )));
        }

        return $terms;
    }
}
