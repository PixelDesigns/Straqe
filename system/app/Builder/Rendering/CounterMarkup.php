<?php

declare(strict_types=1);

namespace App\Builder\Rendering;

/**
 * Draws a counter and a countdown in the look chosen for them (D-165), as they
 * stand when nothing moves: the scripts (counters.js, countdown.js) only move
 * what is here. Every character of a drawn number is a cell whose sign is in
 * data-d and is put on the page by the CSS, so the number itself is in the page
 * once, for screen readers and search engines. The same steps, byte for byte,
 * are in resources/js/builder/counter.ts.
 */
final class CounterMarkup
{
    /** Looks where the number is part of a drawing. */
    private const array GRAPHS = ['bar', 'ring', 'gauge', 'ruler', 'spark', 'delta'];

    private const int MAX_SIGNS = 40;

    private const int MAX_POINTS = 60;

    /** What a countdown shows on the canvas, and how full its rings are then. */
    private const array SAMPLE = ['days' => ['12', '40'], 'hours' => ['08', '33.3'], 'minutes' => ['45', '75'], 'seconds' => ['30', '50']];

    private const string RING = '<svg viewBox="0 0 100 100"><circle class="b-cn-track" cx="50" cy="50" r="46"/><circle class="b-cn-fill" cx="50" cy="50" r="46" pathLength="100"/></svg>';

    private const string GAUGE = '<svg viewBox="0 0 100 58"><path class="b-cn-track" d="M6 52A44 44 0 0 1 94 52"/><path class="b-cn-fill" d="M6 52A44 44 0 0 1 94 52" pathLength="100"/><path class="b-cn-ticks" d="M16 52A34 34 0 0 1 84 52" pathLength="101"/><path class="b-cn-needle" d="M50 52V22"/><circle class="b-cn-hub" cx="50" cy="52" r="4"/></svg>';

    private const string DIAL = '<svg viewBox="0 0 100 116"><path class="b-cn-knob" d="M50 14V4M42 4h16M84 25l6-6"/><circle class="b-cn-track" cx="50" cy="64" r="46"/><circle class="b-cn-fill" cx="50" cy="64" r="46" pathLength="100"/><circle class="b-cn-ticks" cx="50" cy="64" r="37" pathLength="120"/><path class="b-cn-needle" d="M50 64V34"/><circle class="b-cn-hub" cx="50" cy="64" r="4"/></svg>';

    /**
     * @param  array<string, mixed>  $s  the settings, as the template gets them
     * @param  array<string, string>  $t  the texts of the settings, not escaped yet
     * @return array{root: string, body: string}
     */
    public static function counter(array $s, array $t, string $locale): array
    {
        $look = self::choice($s, 'look');
        $from = self::whole($s, 'start_from');
        $for = self::whole($s, 'duration');
        $moves = ($from === 0 ? '' : " data-from=\"{$from}\"").($for === 1500 ? '' : " data-for=\"{$for}\"");
        [$prefix, $number, $suffix] = [$t['prefix'] ?? '', $t['number_text'] ?? '', $t['suffix'] ?? ''];

        // The plain look: the number is text, and the script counts in it.
        if ($look === 'count') {
            return ['root' => '', 'body' => '<span class="b-counter-number">'
                .($prefix === '' ? '' : '<span class="b-counter-prefix">'.Html::escape($prefix).'</span>')
                ."<span data-cms-count{$moves}>".Html::escape($number).'</span>'
                .($suffix === '' ? '' : '<span class="b-counter-suffix">'.Html::escape($suffix).'</span>').'</span>'];
        }

        $graph = in_array($look, self::GRAPHS, true);
        $drawn = '<span class="b-counter-number"'.($graph ? '' : ' aria-hidden="true"').' data-cms-count="'.$look.'"'.$moves.'>'
            .($prefix === '' ? '' : '<span class="b-counter-prefix" data-d="'.Html::escape($prefix).'"></span>')
            .'<span class="b-cn-run">'.self::cells($number).'</span>'
            .($suffix === '' ? '' : '<span class="b-counter-suffix" data-d="'.Html::escape($suffix).'"></span>').'</span>';
        $said = '<span class="b-counter-sr">'.Html::escape($prefix.$number.$suffix).'</span>';

        return [
            'root' => ' data-look="'.$look.'"'.self::colors($s),
            'body' => $said.($graph ? self::graph($look, $drawn, $s, $t, $locale) : $drawn),
        ];
    }

    /**
     * @param  array<string, mixed>  $s  the settings, as the template gets them
     * @return array{root: string, body: string}
     */
    public static function countdown(array $s, bool $editor): array
    {
        $look = self::choice($s, 'look');
        $hidden = $editor ? '' : ' hidden';
        // Without its script the date stays; the canvas shows the clock with a sample.
        $html = '<span class="b-countdown-date"'.($editor ? ' hidden' : '').'>'.self::choice($s, 'until').'</span>';

        if ($look === 'stopwatch') {
            $html .= '<span class="b-countdown-dial" aria-hidden="true" style="--p:50;--m:75"'.$hidden.'>'.self::DIAL.'</span>';
        }

        foreach (self::SAMPLE as $unit => [$sample, $full]) {
            if ($unit === 'seconds' && ($s['show_seconds'] ?? null) !== true) {
                continue;
            }

            // Hidden until the script fills it in: no made-up number on the page.
            $sample = $editor ? $sample : '00';
            $number = in_array($look, ['flip', 'segment'], true)
                ? '<span class="b-counter-sr">'.$sample.'</span><span class="b-cn-run" aria-hidden="true">'.self::cells($sample).'</span>'
                : $sample;
            $html .= '<span class="b-countdown-part" data-unit="'.$unit.'"'.($look === 'ring' ? ' style="--p:'.$full.'"' : '').$hidden.'>'
                .($look === 'ring' ? self::RING : '')
                .'<span class="b-countdown-number">'.$number.'</span><span class="b-countdown-unit">'.self::choice($s, "unit_{$unit}").'</span></span>';
        }

        return ['root' => ($look === 'plain' ? '' : ' data-look="'.$look.'"').self::colors($s), 'body' => $html];
    }

    /**
     * The number of a rating: the exact one when it is given, else its stars.
     *
     * @return array{text: string, style: string}
     */
    public static function rating(string $score, string $stars, string $locale): array
    {
        $value = ChartData::read($score, $locale);

        if ($value === '' || (float) $value < 0 || (float) $value > 5) {
            return ['text' => $locale === 'en' ? $stars : str_replace('.', ',', $stars), 'style' => ''];
        }

        return ['text' => Html::escape(trim($score)), 'style' => ' style="--r:'.self::tenth((float) $value * 20).'%"'];
    }

    /**
     * @param  array<string, mixed>  $s
     * @param  array<string, string>  $t
     */
    private static function graph(string $look, string $number, array $s, array $t, string $locale): string
    {
        $value = ChartData::read($t['number_text'] ?? '', $locale);
        $most = max(1, self::whole($s, 'scale_max'));
        $part = min(100.0, max(0.0, ($value === '' ? 0.0 : (float) $value) / $most * 100));
        $face = match ($look) {
            'bar' => $number.'<span class="b-cn-bar"></span>',
            'ring' => self::RING.$number,
            'gauge' => self::GAUGE.$number,
            'ruler' => $number.'<span class="b-cn-ruler"></span>',
            'spark' => self::spark($t['points'] ?? '').$number,
            default => $number,
        };
        $html = '<span class="b-cn-graph" aria-hidden="true" style="--p:'.self::tenth($part).'"><span class="b-cn-face">'.$face.'</span></span>';
        $change = trim($t['change'] ?? '');

        // The change is a text to read, beside the drawing; which way it went is in its sign.
        return $look !== 'delta' || $change === '' ? $html : $html.'<span class="b-cn-change"><span class="b-cn-badge" data-way="'
            .(str_starts_with($change, '-') || str_starts_with($change, "\u{2212}") ? 'down' : 'up').'">'.Html::escape($change).'</span></span>';
    }

    /** A small line of the numbers before this one ("12 18 15 22"). */
    private static function spark(string $points): string
    {
        $found = [];

        foreach (array_slice(explode(' ', $points), 0, self::MAX_POINTS) as $point) {
            $number = ChartData::decimal(str_replace(',', '.', $point));

            if ($number !== '') {
                $found[] = (float) $number;
            }
        }

        if (count($found) < 2) {
            return '';
        }

        [$least, $span] = [min($found), max($found) - min($found)];
        $line = '';
        $y = '';

        foreach ($found as $index => $number) {
            $y = self::tenth($span > 0 ? 36 - ($number - $least) / $span * 32 : 20.0);
            $line .= ($index === 0 ? 'M' : 'L').self::tenth($index * 100 / (count($found) - 1)).' '.$y;
        }

        return '<span class="b-cn-spark" style="--y:'.$y.'"><svg viewBox="0 0 100 40" preserveAspectRatio="none"><path class="b-cn-area" d="'.$line.'L100 40L0 40Z"/><path class="b-cn-line" d="'.$line.'"/></svg></span>';
    }

    private static function cells(string $text): string
    {
        $html = '';

        foreach (array_slice(mb_str_split($text), 0, self::MAX_SIGNS) as $sign) {
            $html .= '<span class="b-cn-'.(preg_match('/^[0-9]$/', $sign) === 1 ? 'd' : 'c').'" data-d="'.Html::escape($sign).'"></span>';
        }

        return $html;
    }

    /** @param  array<string, mixed>  $s */
    private static function colors(array $s): string
    {
        $set = [];

        foreach (['accent', 'card', 'digit'] as $name) {
            $color = self::choice($s, "color_{$name}");

            if ($color !== '') {
                $set[] = "--cn-{$name}:{$color}";
            }
        }

        return $set === [] ? '' : ' style="'.Html::escape(implode(';', $set)).'"';
    }

    /** With one decimal at most: "72.5". Never negative here. */
    private static function tenth(float $number): string
    {
        $scaled = (int) floor($number * 10 + 0.5);

        return intdiv($scaled, 10).($scaled % 10 === 0 ? '' : '.'.$scaled % 10);
    }

    /** @param  array<string, mixed>  $s */
    private static function choice(array $s, string $key): string
    {
        return is_string($s[$key] ?? null) ? $s[$key] : '';
    }

    /** @param  array<string, mixed>  $s */
    private static function whole(array $s, string $key): int
    {
        return is_int($s[$key] ?? null) ? $s[$key] : 0;
    }
}
