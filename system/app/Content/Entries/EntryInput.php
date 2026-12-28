<?php

declare(strict_types=1);

namespace App\Content\Entries;

use App\Content\Models\EntryStatus;
use Carbon\CarbonImmutable;

/** A checked and normalized version of what the editor sends. */
final readonly class EntryInput
{
    /**
     * @param  array<string, mixed>  $fields
     * @param  array<string, list<string>>  $terms  by taxonomy
     * @param  string|false|null  $password  new one, false to remove, null to keep
     * @param  array<string, string|bool>|null  $seo  the SEO panel (SeoData); null to keep
     * @param  array{conditions: list<array<string, mixed>>, otherwise: string}|null  $access  who sees its page (PageSettings); null to keep
     * @param  array{at: CarbonImmutable|null, redirect: string|null}|null  $expiry  the expiry date and where its address leads then (M13.1); null to keep
     */
    public function __construct(
        public string $title,
        public string $slug,
        public array $fields,
        public array $terms,
        public ?string $parentId = null,
        public EntryStatus $status = EntryStatus::Draft,
        public ?CarbonImmutable $publishedAt = null,
        public ?int $authorId = null,
        public string|false|null $password = null,
        public ?array $seo = null,
        public ?array $expiry = null,
        public ?array $access = null,
    ) {}
}
