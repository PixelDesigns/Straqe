<?php

declare(strict_types=1);

namespace App\Rendering\Pages;

/** The head of a page for search engines and shares (SeoHead). */
final readonly class PageHead
{
    /**
     * @param  list<string>  $robots  what it asks of machines: noindex, nofollow, noai … (SeoData)
     * @param  array{url: string, width: int|null, height: int|null, alt: string}|null  $image
     * @param  list<array<string, mixed>>  $schema  the schema.org graph
     * @param  list<array{hreflang: string, url: string}>  $alternates  the translations of the page, x-default first
     */
    public function __construct(
        public string $title,
        public string $description = '',
        public ?string $canonical = null,
        public array $robots = [],
        public string $type = 'website',
        public ?array $image = null,
        public array $schema = [],
        public ?string $feed = null,
        public string $locale = 'hu_HU',
        public string $siteName = '',
        public array $alternates = [],
        public string $socialTitle = '',
        public string $socialDescription = '',
        public bool $smallCard = false,
    ) {}

    /** The schema.org graph for a script tag: no "</" can end it early. */
    public function schemaJson(): string
    {
        return (string) json_encode(['@context' => 'https://schema.org', '@graph' => $this->schema], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
    }
}
