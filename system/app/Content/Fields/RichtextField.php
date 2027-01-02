<?php

declare(strict_types=1);

namespace App\Content\Fields;

use App\Content\Schema\FieldDefinition;
use Closure;
use Illuminate\Translation\PotentiallyTranslatedString;

class RichtextField extends FieldType
{
    private const int MAX_BYTES = 1_000_000;

    /** The cleaner writes attributes with double quotes, so this is enough. */
    private const string IMAGE = '/<img\b[^>]*\bdata-media-id="([0-9a-hjkmnp-tv-z]{26})"[^>]*>/i';

    public function __construct(private readonly HtmlCleaner $cleaner, private readonly MediaLibrary $library, private readonly TextElements $elements) {}

    /** Without letters it may still hold an image, a line or an element. */
    private static function isEmpty(string $html): bool
    {
        return HtmlCleaner::toText($html) === '' && preg_match('/<(hr|img)\b/i', $html) !== 1 && ! TextElements::has($html);
    }

    /** @return list<string> files of the library that the text shows */
    public static function mediaIds(string $html): array
    {
        preg_match_all(self::IMAGE, $html, $matches);

        return array_values(array_unique([...array_map(strtolower(...), $matches[1]), ...app(TextElements::class)->mediaIds($html)]));
    }

    public function name(): string
    {
        return 'richtext';
    }

    public function rules(FieldDefinition $field, string $path, bool $strict): array
    {
        return [$path => [
            $field->required && $strict ? 'required' : 'nullable',
            'string',
            'max:'.self::MAX_BYTES,
            function (string $attribute, mixed $value, Closure $fail) use ($field, $strict): void {
                // An empty editor still sends "<p></p>".
                if ($field->required && $strict && is_string($value) && self::isEmpty($value)) {
                    /** @var PotentiallyTranslatedString $problem */
                    $problem = $fail('validation.required');
                    $problem->translate();
                }

                foreach (is_string($value) ? $this->elements->problems($value) : [] as $problem) {
                    $fail($problem);
                }
            },
        ]];
    }

    public function normalize(mixed $value, FieldDefinition $field): ?string
    {
        $html = is_string($value) ? $this->elements->clean($this->cleaner->clean($value, withElements: true)) : '';

        return self::isEmpty($html) ? null : $html;
    }

    /**
     * Images point to the current file: it may have been replaced since, and
     * a deleted one disappears instead of showing as broken.
     */
    public function toForm(mixed $value, FieldDefinition $field): mixed
    {
        if (! is_string($value) || ! str_contains($value, 'data-media-id')) {
            return $value;
        }

        $summaries = $this->library->summaries(self::mediaIds($value));

        return preg_replace_callback(self::IMAGE, function (array $match) use ($summaries): string {
            $summary = $summaries[strtolower($match[1])] ?? null;

            if ($summary === null) {
                return '';
            }

            $src = 'src="'.htmlspecialchars($summary['url'], ENT_QUOTES).'"';

            return preg_match('/\ssrc="[^"]*"/', $match[0]) === 1
                ? (string) preg_replace('/\ssrc="[^"]*"/', ' '.$src, $match[0], 1)
                : str_replace('<img', '<img '.$src, $match[0]);
        }, $value);
    }

    public function searchText(mixed $value, FieldDefinition $field): string
    {
        return is_string($value) ? trim(HtmlCleaner::toText($value).' '.$this->elements->words($value)) : '';
    }

    public function display(mixed $value, FieldDefinition $field): string
    {
        return is_string($value) ? trim(HtmlCleaner::toText($value, keepLines: true)."\n".$this->elements->words($value)) : '';
    }
}
