<?php

declare(strict_types=1);

namespace App\Content\Models;

use App\Content\Conditions\Conditions;
use App\Content\Conditions\Guards;
use App\Content\Policies\EntryPolicy;
use App\Core\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Every content type lives here. Change entries through EntryService, which
 * keeps the paths, the search tables and the revisions in step.
 *
 * @property string $id
 * @property string $type
 * @property string|null $parent_id
 * @property string $locale
 * @property string $translation_group
 * @property string $title
 * @property string $slug
 * @property string|null $path
 * @property EntryStatus $status
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable|null $expires_at
 * @property string|null $expiry_redirect
 * @property int|null $author_id
 * @property int|null $updated_by who changed it last
 * @property string|null $template
 * @property array<string, string|bool>|null $seo what it tells search engines, AI and shares (SeoData)
 * @property array<string, mixed>|null $page the settings of its page (PageSettings)
 * @property bool $noindex kept from seo.noindex, for the lists' filter
 * @property bool $gated kept from its conditions: only some of those signed in see it, so it is in no list
 * @property int $sort_order
 * @property string|null $collection_id its group in the lists of the admin (Collections)
 * @property bool $collection_auto a rule may put it into one (CollectionRules)
 * @property bool $is_new opened with "New" and never saved (EntryService::start)
 * @property array<string, mixed> $fields
 * @property list<mixed>|null $blocks
 * @property string|null $password
 * @property string $search_text
 * @property int|null $locked_by
 * @property CarbonImmutable|null $locked_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property CarbonImmutable|null $trashed_at
 * @property-read self|null $parent
 * @property-read User|null $author
 * @property-read User|null $editor
 * @property-read User|null $lockedBy
 */
#[UsePolicy(EntryPolicy::class)]
class Entry extends Model
{
    use HasUlids;

    /** Global scope: an entry that was never saved is in no list, picker or count. */
    public const string SAVED = 'saved';

    /** @var list<string> */
    protected $hidden = ['password'];

    /** @var array<string, mixed> */
    protected $attributes = ['fields' => '{}', 'search_text' => '', 'sort_order' => 0, 'collection_auto' => true];

    /** @return BelongsTo<self, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class);
    }

    /** @return HasMany<self, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order')->orderBy('title');
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    protected static function booted(): void
    {
        static::addGlobalScope(self::SAVED, fn (Builder $query) => $query->where($query->qualifyColumn('is_new'), false));

        // "noindex" lives in the SEO data; the column follows it, so the lists can filter on it.
        static::saving(function (Entry $entry): void {
            $entry->noindex = ($entry->seo['noindex'] ?? false) === true;
            // Read without them (a list's columns), they did not change.
            if (array_key_exists('page', $entry->getAttributes())) {
                $entry->gated = Conditions::has($entry->page['conditions'] ?? null, Conditions::ACCOUNT) || app(Guards::class)->closes($entry);
            }
        });
    }

    /**
     * What anybody may read: neither behind a password nor only for those
     * signed in. Every public list, feed and map of the site asks for this.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function open(Builder $query): void
    {
        $query->whereNull($query->qualifyColumn('password'))->where($query->qualifyColumn('gated'), false);
    }

    public function isOpen(): bool
    {
        return ($this->password ?? '') === '' && ! $this->gated;
    }

    /** @return BelongsTo<User, $this> */
    public function lockedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'locked_by');
    }

    /** @return BelongsToMany<Term, $this> */
    public function terms(): BelongsToMany
    {
        return $this->belongsToMany(Term::class)->orderByPivot('sort_order');
    }

    /** @return HasMany<EntryRevision, $this> */
    public function revisions(): HasMany
    {
        return $this->hasMany(EntryRevision::class)->orderByDesc('id');
    }

    /**
     * Entries this one points to, with the field in the pivot.
     *
     * @return BelongsToMany<self, $this>
     */
    public function relatedEntries(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'entry_relations', 'from_entry_id', 'to_entry_id')
            ->withPivot('field_key')
            ->orderByPivot('sort_order');
    }

    /**
     * Entries that point to this one, with the field in the pivot.
     *
     * @return BelongsToMany<self, $this>
     */
    public function referencingEntries(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'entry_relations', 'to_entry_id', 'from_entry_id')->withPivot('field_key');
    }

    public function isTrashed(): bool
    {
        return $this->status === EntryStatus::Trash;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => EntryStatus::class,
            'fields' => 'array',
            'blocks' => 'array',
            'seo' => 'array',
            'page' => 'array',
            'gated' => 'boolean',
            'noindex' => 'boolean',
            'collection_auto' => 'boolean',
            'is_new' => 'boolean',
            'published_at' => 'datetime',
            'expires_at' => 'datetime',
            'locked_at' => 'datetime',
            'trashed_at' => 'datetime',
            'sort_order' => 'integer',
        ];
    }
}
