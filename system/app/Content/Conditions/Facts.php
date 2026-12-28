<?php

declare(strict_types=1);

namespace App\Content\Conditions;

use App\Content\Models\Entry;
use App\Core\Settings\SiteTime;

/** What a set of conditions is held against: the visitor, the moment, the page and its data. */
final readonly class Facts
{
    /**
     * @param  Visitor|null  $visitor  null: not known here, such a condition is left undecided
     * @param  string  $locale  the language drawn, '' holds any
     * @param  string  $now  the site time "YYYY-MM-DDTHH:MM", '' holds any
     * @param  array<string, array{kind: string, value: string}>|null  $data  the values of the entry; null: not known here (inside a list)
     * @param  array{title: string, status: string, protected: bool, published: string}|null  $page
     */
    public function __construct(
        public ?Visitor $visitor = null,
        public string $locale = '',
        public string $now = '',
        public ?array $data = null,
        public ?array $page = null,
    ) {}

    /** @return array{title: string, status: string, protected: bool, published: string} */
    public static function page(Entry $entry): array
    {
        return [
            'title' => $entry->title,
            'status' => $entry->status->value,
            'protected' => ($entry->password ?? '') !== '',
            'published' => $entry->published_at === null ? '' : app(SiteTime::class)->toInput($entry->published_at),
        ];
    }

    /** @param array<string, array{kind: string, value: string}>|null $data */
    public function withData(?array $data): self
    {
        return new self($this->visitor, $this->locale, $this->now, $data, $this->page);
    }
}
