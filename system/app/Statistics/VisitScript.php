<?php

declare(strict_types=1);

namespace App\Statistics;

/** The scripts of resources/statistics, without their comments and indents. */
final readonly class VisitScript
{
    public function __construct(private Visits $visits) {}

    /** What a page gets at its end: the count, and where the visitor can switch it off, the switch. */
    public function markup(string $page, bool $isMeasured): string
    {
        $attributes = $this->visits->waitsForConsent() ? ' type="text/plain" data-cms-consent="statistics"' : '';

        return ($isMeasured ? "<script{$attributes}>".self::code('visit').'</script>' : '')
            .(str_contains($page, 'data-cms-stat-off') ? '<script>'.self::code('switch').'</script>' : '');
    }

    private static function code(string $name): string
    {
        $lines = array_map(trim(...), explode("\n", (string) file_get_contents(resource_path("statistics/{$name}.js"))));

        return implode("\n", array_filter($lines, fn (string $line): bool => $line !== '' && ! str_starts_with($line, '//')));
    }
}
