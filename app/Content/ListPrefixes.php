<?php

declare(strict_types=1);

namespace App\Content;

use App\Content\Schema\ContentType;
use App\Content\Schema\Taxonomy;
use App\Core\Settings\Settings;

/**
 * The address part of a list in each language (M13.3): the blog is
 * "/blog" in the default language as its file says, and may be "/news" in
 * English. Stored in "content.list_prefixes" as
 * { "type:post": { "en": "news" }, "taxonomy:category": { "en": "category" } }.
 */
final readonly class ListPrefixes
{
    public const string SETTING = 'content.list_prefixes';

    /** One or more parts of lower case letters, digits and hyphens. */
    public const string PATTERN = '#^[a-z0-9]+(?:-[a-z0-9]+)*(?:/[a-z0-9]+(?:-[a-z0-9]+)*)*$#';

    public function __construct(private Settings $settings, private Locales $locales) {}

    public static function key(ContentType|Taxonomy $item): string
    {
        return ($item instanceof ContentType ? 'type:' : 'taxonomy:').$item->key;
    }

    /** "/news" for the English blog; the file's own one in the default language or when not set. */
    public function for(ContentType|Taxonomy $item, ?string $locale = null): string
    {
        $locale ??= $this->locales->current();

        if ($item->urlPrefix === '' || $locale === $this->locales->default()) {
            return $item->urlPrefix;
        }

        $own = $this->all()[self::key($item)][$locale] ?? null;

        return is_string($own) && $own !== '' ? '/'.$own : $item->urlPrefix;
    }

    /** @return array<string, array<string, string>> */
    public function all(): array
    {
        $stored = $this->settings->get(self::SETTING);
        $clean = [];

        foreach (is_array($stored) ? $stored : [] as $key => $byLocale) {
            if (is_string($key) && is_array($byLocale)) {
                $clean[$key] = array_filter($byLocale, fn (mixed $value, mixed $locale): bool => is_string($value) && is_string($locale), ARRAY_FILTER_USE_BOTH);
            }
        }

        /** @var array<string, array<string, string>> */
        return $clean;
    }
}
