<?php

declare(strict_types=1);

namespace App\Builder\Rendering;

use App\Core\Language\LocalizedText;
use App\Core\Money\Price;

/**
 * Draws a chart as plain HTML and a little SVG (D-151): bars, rings, meters
 * and the like need no library and no script. What the drawing shows is also
 * in a real table, for screen readers, search engines and assistants. The
 * same steps, byte for byte, are in resources/js/builder/chart.ts.
 *
 * @phpstan-type Point array{label: string, value: string, to: string, text: string, color: string, color2: string, ink: string, image: string}
 * @phpstan-type Table array{head: list<string>, rows: list<list<string>>, note: string}
 * @phpstan-type Scale array{min: float, max: float, step: float}
 */
final class ChartMarkup
{
    /** Kinds drawn as rows on one axis. */
    private const array ROWS = ['bars', 'compare', 'timeline', 'bullet'];

    /** Colours of the parts of a whole; the rest are gray, never the first ones again. */
    private const int COLORS = 8;

    private const int MAX_TICKS = 24;

    private const int MAX_BANDS = 4;

    private const int MAX_STARS = 10;

    /** The whole entrance ends within five seconds (WCAG 2.2.2), counting up included. */
    private const int MAX_MOTION = 5000;

    private const string STAR = 'M12 2.5l2.9 6.1 6.6.8-4.9 4.6 1.3 6.6L12 17.3l-5.9 3.3 1.3-6.6-4.9-4.6 6.6-.8z';

    /** @var array<string, array<string, string>>|null */
    private static ?array $words = null;

    private readonly string $kind;

    private readonly bool $tips;

    /**
     * @param  array<string, mixed>  $s  the settings, as the template gets them
     * @param  array<string, string>  $t  the texts of the settings, not escaped yet
     * @param  list<Point>  $points
     * @param  array<string, array{url: string, alt: string, width: int|null, height: int|null, srcset: string}>  $media
     */
    private function __construct(private readonly array $s, private readonly array $t, private readonly array $points, private readonly string $locale, private readonly array $media)
    {
        $this->kind = $this->choice('kind');
        $this->tips = $this->on('tips');
    }

    /**
     * The attributes of the figure and what is inside it.
     *
     * @param  array<string, mixed>  $s
     * @param  array<string, string>  $t
     * @param  list<Point>  $points
     * @param  array<string, array{url: string, alt: string, width: int|null, height: int|null, srcset: string}>  $media
     * @return array{root: string, body: string}
     */
    public static function draw(array $s, array $t, array $points, string $locale, array $media): array
    {
        $chart = new self($s, $t, $points, $locale, $media);

        return ['root' => $chart->root(), 'body' => $points === [] ? '' : $chart->body()];
    }

    private function root(): string
    {
        $rows = in_array($this->kind, self::ROWS, true);
        $html = ' data-cms-chart="'.$this->kind.'"';

        if ($rows) {
            $html .= ' data-rows data-way="'.($this->kind === 'bars' ? $this->choice('way') : 'horizontal').'" data-labels="'.$this->labels().'"';
        }

        $html .= ($this->on('dim') ? ' data-dim' : '').($this->on('patterns') ? ' data-patterns' : '').($this->tips ? ' data-tips' : '');

        if ($this->on('animate')) {
            $html .= ' data-motion="'.$this->choice('effect').'" data-ease="'.$this->choice('easing').'"'.($this->on('replay') ? ' data-replay' : '').($this->on('count_up') ? ' data-count' : '');
        }

        $duration = $this->whole('duration');
        $style = self::style([
            '--ch-1' => $this->choice('color_a'),
            '--ch-2' => $this->choice('color_b'),
            '--ch-track' => $this->choice('color_track'),
            '--bar' => $this->whole('thickness') > 0 ? $this->whole('thickness').'px' : '',
            '--tall' => $this->whole('height') > 0 ? $this->whole('height').'px' : '',
            '--round' => $this->whole('radius') === 4 ? '' : $this->whole('radius').'px',
            '--dur' => $this->on('animate') && $duration !== 1100 ? "{$duration}ms" : '',
            '--lag' => $this->on('animate') ? $this->lag($duration) : '',
        ]);
        $html .= $style;

        // Shown above the drawing it needs no other name.
        return $html.($this->t['title'] !== '' && ! $this->on('caption') ? ' aria-label="'.Html::escape($this->t['title']).'"' : '');
    }

    /** The wait between two rows, shorter where many of them would take too long. */
    private function lag(int $duration): string
    {
        $lag = $this->whole('stagger');
        $gaps = count($this->points) - 1;

        if ($gaps > 0) {
            $lag = max(0, min($lag, (int) floor((self::MAX_MOTION * 5 - $duration * 7) / 5 / $gaps)));
        }

        return $lag === 140 ? '' : "{$lag}ms";
    }

    private function body(): string
    {
        $table = $this->table();
        $tips = $this->sentences($table);
        $html = '';

        if ($this->on('caption') && ($this->t['title'] !== '' || $this->t['note'] !== '')) {
            $html .= '<figcaption class="b-ch-caption">'
                .($this->t['title'] === '' ? '' : '<span class="b-ch-title">'.Html::escape($this->t['title']).'</span>')
                .($this->t['note'] === '' ? '' : '<span class="b-ch-note">'.Html::escape($this->t['note']).'</span>')
                .'</figcaption>';
        }

        $html .= match ($this->kind) {
            'mirror' => $this->mirror($tips),
            'ring' => $this->rings($tips),
            'radial' => $this->radial($tips),
            'meter' => $this->meters($tips),
            'stacked' => $this->stacked($tips),
            'rating' => $this->rating($tips),
            default => $this->rows($tips),
        };

        if ($this->on('save')) {
            // Only with scripts: they draw the file (chart.js).
            $html .= '<div class="b-ch-save" hidden>';

            foreach (['png', 'svg'] as $format) {
                $html .= '<button type="button" data-chart-save="'.$format.'" aria-label="'.Html::escape($this->word($format)).'">'.strtoupper($format).'</button>';
            }

            $html .= '</div>';
        }

        return $html.$this->tableMarkup($table);
    }

    // The kinds ------------------------------------------------------------

    /** @param list<string> $tips */
    private function rows(array $tips): string
    {
        $scale = $this->scale();
        $axis = $this->on('axis');
        $unit = $this->t['unit'];
        $html = '';

        // Columns name the unit above the axis, not at its last number.
        if ($axis && $unit !== '' && $this->kind === 'bars' && $this->choice('way') !== 'horizontal') {
            $html .= '<div class="b-ch-unit" aria-hidden="true">'.Html::escape($unit).'</div>';
        }

        if ($this->kind === 'compare') {
            $html .= $this->legend('');
        }

        // Columns have to know how many they are, and how long the numbers beside them.
        $columns = $this->kind === 'bars' && $this->choice('way') !== 'horizontal';
        $html .= '<div class="b-ch-grid"'.($columns ? self::style(['--cols' => (string) count($this->points), '--an' => $axis ? (string) max(0, ...array_map(fn (float $tick): int => mb_strlen($this->number($tick)), $this->ticks($scale))) : '']) : '').$this->list().'>';

        foreach ($this->points as $index => $point) {
            $from = $this->percent($scale, (float) $point['value']);
            $html .= $this->open('b-ch-row', [
                '--i' => (string) $index,
                '--c' => $point['color'],
                '--d' => $point['color2'],
                '--k' => $point['ink'],
                '--e' => $columns ? self::share(max($from, $point['to'] === '' ? 0.0 : $this->percent($scale, (float) $point['to']))) : '',
                // Written into a bar of a timeline: it starts where the bar does.
                '--in' => $this->kind === 'timeline' && $this->labels() === 'inside' ? self::share($from) : '',
            ])
                .$this->label($point)
                .'<span class="b-ch-track" aria-hidden="true">'.$this->marks($scale, $point, $from).'</span>'
                .($this->on('values') ? $this->rowValue($point) : '')
                .$this->close($tips[$index]);
        }

        return $html.($axis ? $this->axis($scale) : '').'</div>';
    }

    /**
     * @param  Scale  $scale
     * @param  Point  $point
     */
    private function marks(array $scale, array $point, float $from): string
    {
        $to = $point['to'] === '' ? null : $this->percent($scale, (float) $point['to']);

        switch ($this->kind) {
            case 'compare':
                return self::segment('a', 0.0, $from).($to === null ? '' : self::segment('b', 0.0, $to));

            case 'timeline':
                return $to === null || $to < $from ? '<span class="b-ch-seg b-ch-stone" style="--p:'.self::share($from).'"></span>' : self::segment('a', $from, $to - $from);

            case 'bullet':
                $html = '';
                $start = 0.0;
                $bands = $this->bands();

                foreach ($bands as $index => $band) {
                    $end = $this->percent($scale, $band);
                    $html .= '<span class="b-ch-band" style="--s:'.self::share($start).';--w:'.self::share(max(0.0, $end - $start)).';--n:'.(count($bands) - $index).'"></span>';
                    $start = $end;
                }

                return $html.self::segment('a', 0.0, $from).($to === null ? '' : '<span class="b-ch-target" style="--p:'.self::share($to).'"></span>');
        }

        return self::segment('a', 0.0, $from).($to === null || $to <= $from ? '' : self::segment('b', $from, $to - $from));
    }

    /** @param Point $point */
    private function rowValue(array $point): string
    {
        if ($this->kind === 'compare' && $point['text'] === '') {
            return '<span class="b-ch-value b-ch-pair"'.$this->hidden().'><span class="b-ch-n">'.Html::escape($this->amount((float) $point['value'])).'</span>'
                .($point['to'] === '' ? '' : '<span class="b-ch-n">'.Html::escape($this->amount((float) $point['to'])).'</span>').'</span>';
        }

        return $this->value($point);
    }

    /** @param Scale $scale */
    private function axis(array $scale): string
    {
        $ticks = $this->ticks($scale);
        $where = $this->choice('unit_at');
        $html = '';
        // A long last label (its number and unit) needs the place of the one before it, on an axis of about 300 px.
        $last = $ticks === [] ? '' : $this->number($ticks[count($ticks) - 1]).($where === 'none' || $this->t['unit'] === '' ? '' : " {$this->t['unit']}");
        $near = count($ticks) > 2 && mb_strlen($last) * 7 * (count($ticks) - 1) > 260 ? count($ticks) - 2 : -1;

        foreach ($ticks as $index => $tick) {
            $at = $this->percent($scale, $tick);
            $named = $this->t['unit'] !== '' && ($where === 'all' || ($where === 'last' && $index === count($ticks) - 1));
            $html .= '<span class="b-ch-tick"'.($at <= 0 ? ' data-edge="start"' : ($at >= 100 ? ' data-edge="end"' : '')).($index === $near ? ' data-near' : '').' style="--p:'.self::share($at).'">'.Html::escape($this->number($tick)).($named ? '<span class="b-ch-tick-unit"> '.Html::escape($this->t['unit']).'</span>' : '').'</span>';
        }

        return '<div class="b-ch-axis-row" aria-hidden="true"><span class="b-ch-gap"></span><div class="b-ch-axis">'.$html.'</div><span class="b-ch-gap"></span></div>';
    }

    /** @param list<string> $tips */
    private function mirror(array $tips): string
    {
        $most = self::decimal($this->t['scale_max']) ?? 0.0;

        if ($most <= 0) {
            foreach ($this->points as $point) {
                $most = max($most, (float) $point['value'], (float) $point['to']);
            }
        }

        $rows = '';
        $room = ['a' => 0, 'b' => 0];

        foreach ($this->points as $index => $point) {
            $texts = [
                'a' => $point['text'] !== '' ? $point['text'] : $this->amount((float) $point['value']),
                'b' => $point['to'] === '' ? '' : $this->amount((float) $point['to']),
            ];
            $rows .= $this->open('b-ch-row', ['--i' => (string) $index, '--c' => $point['color'], '--d' => $point['color2']]).$this->label($point);

            foreach (['a' => $point['value'], 'b' => $point['to']] as $side => $value) {
                $room[$side] = max($room[$side], mb_strlen($texts[$side]));
                $rows .= '<span class="b-ch-half" data-side="'.$side.'" aria-hidden="true"><span class="b-ch-half-area" style="--w:'.self::share(self::part((float) $value, $most)).'"><span class="b-ch-seg" data-part="'.$side.'"></span>'
                    .($this->on('values') && $texts[$side] !== '' ? '<span class="b-ch-value b-ch-n">'.Html::escape($texts[$side]).'</span>' : '').'</span></span>';
            }

            $rows .= $this->close($tips[$index]);
        }

        // Room for the longest value past the end of the bars, in characters.
        $style = $this->on('values') ? ' style="--room-a:'.($room['a'] + 1).'ch;--room-b:'.($room['b'] + 1).'ch"' : '';

        return '<div class="b-ch-mirror"'.$style.'>'.$this->legend(' b-ch-legend-mirror').'<div class="b-ch-mirror-rows"'.$this->list().'>'.$rows.'</div></div>';
    }

    /** @param list<string> $tips */
    private function rings(array $tips): string
    {
        $html = '<div class="b-ch-rings"'.$this->list().'>';

        foreach ($this->points as $index => $point) {
            $part = self::part((float) $point['value'], $this->goal($point));
            $html .= $this->open('b-ch-ring', ['--i' => (string) $index, '--p' => self::plain($part), '--c' => $point['color']])
                .'<span class="b-ch-ring-figure"'.$this->hidden().'><svg viewBox="0 0 36 36" aria-hidden="true" focusable="false"><circle class="b-ch-ring-track" cx="18" cy="18" r="15.5"></circle>'
                .($part > 0 ? '<circle class="b-ch-ring-bar" cx="18" cy="18" r="15.5" pathLength="100"></circle>' : '').'</svg>'
                .($this->on('values') ? '<span class="b-ch-value b-ch-n">'.Html::escape($this->text($point)).'</span>' : '').'</span>'
                .$this->label($point)
                .$this->close($tips[$index]);
        }

        return $html.'</div>';
    }

    /** @param list<string> $tips */
    private function radial(array $tips): string
    {
        $count = count($this->points);
        $band = min(11.0, 33 / $count);
        $rings = '';
        $legend = '';

        foreach ($this->points as $index => $point) {
            $goal = $this->goal($point);
            $part = self::part((float) $point['value'], $goal);
            $color = $point['color'] !== '' ? $point['color'] : self::slot($index);
            // The first one innermost, so the last is the longest ring.
            $circle = 'cx="50" cy="50" r="'.self::plain(47 - $band * ($count - 1 - $index) - $band / 2).'"';
            $width = self::plain($band * 0.62);
            $rings .= '<circle class="b-ch-ring-track" '.$circle.self::style(['--t' => $width]).'></circle>'
                .($part > 0 ? '<circle class="b-ch-ring-bar" '.$circle.' pathLength="100"'.self::style(['--i' => (string) $index, '--p' => self::plain($part), '--c' => $color, '--t' => $width]).'></circle>' : '');
            $legend .= $this->open('b-ch-radial-item', ['--i' => (string) $index, '--c' => $color])
                .($this->on('values') ? '<span class="b-ch-value"'.$this->hidden().'><span class="b-ch-n">'.Html::escape($this->text($point)).'</span><span class="b-ch-goal">/'.Html::escape($this->amount($goal)).'</span></span>' : '')
                .'<span class="b-ch-name"'.$this->hidden().'><span class="b-ch-swatch"></span><span class="b-ch-label">'.Html::escape($point['label']).'</span></span>'
                .$this->close($tips[$index]);
        }

        return '<div class="b-ch-radial"><div class="b-ch-radial-legend"'.$this->list().'>'.$legend.'</div><div class="b-ch-radial-figure" aria-hidden="true"><svg viewBox="0 0 100 100" aria-hidden="true" focusable="false">'.$rings.'</svg></div></div>';
    }

    /** @param list<string> $tips */
    private function meters(array $tips): string
    {
        $cells = $this->whole('cells');
        $html = '<div class="b-ch-meters"'.$this->list().'>';

        foreach ($this->points as $index => $point) {
            $filled = (int) floor(self::part((float) $point['value'], $this->goal($point)) * $cells / 100 + 0.5);
            $image = $this->media[$point['image']] ?? null;
            $html .= $this->open('b-ch-meter', ['--i' => (string) $index, '--n' => (string) $cells, '--c' => $point['color']])
                .($image === null ? '' : '<img class="b-ch-picture" src="'.Html::escape($image['url']).'" alt="" loading="lazy">')
                .$this->label($point)
                .($this->on('values') ? $this->value($point) : '')
                .'<span class="b-ch-cells" aria-hidden="true">';

            for ($cell = 0; $cell < $cells; $cell++) {
                $html .= $cell < $filled ? '<span data-on style="--j:'.$cell.'"></span>' : '<span></span>';
            }

            $html .= '</span>'.$this->close($tips[$index]);
        }

        return $html.'</div>';
    }

    /** @param list<string> $tips */
    private function stacked(array $tips): string
    {
        $total = $this->total();
        $bar = '';
        $legend = '';

        foreach ($this->points as $index => $point) {
            $amount = max(0.0, (float) $point['value']);
            $size = self::part($amount, $total);
            $look = ['--i' => (string) $index, '--c' => $point['color'] !== '' ? $point['color'] : self::slot($index)];
            $pattern = ' data-p="'.($index % 6).'"';
            // As flexible as large: the gaps between them take from all of them alike.
            $bar .= $size > 0 ? '<span class="b-ch-seg"'.$pattern.self::style([...$look, '--w' => self::plain($size)]).'></span>' : '';
            $legend .= $this->open('b-ch-legend-item', $look)
                .'<span class="b-ch-swatch"'.$pattern.' aria-hidden="true"></span>'
                .$this->label($point);

            if ($this->on('values')) {
                $text = $this->text($point);
                $share = $this->rate($amount, $total);
                // What already is a percentage needs no second one.
                $legend .= '<span class="b-ch-value"'.$this->hidden().'><span class="b-ch-n">'.Html::escape($text).'</span>'.($share === $text ? '' : ' <span class="b-ch-rate b-ch-n">'.Html::escape($share).'</span>').'</span>';
            }

            $legend .= $this->close($tips[$index]);
        }

        return '<div class="b-ch-stack" aria-hidden="true">'.$bar.'</div><div class="b-ch-legend b-ch-legend-stack"'.$this->list().'>'.$legend.'</div>';
    }

    /** @param list<string> $tips */
    private function rating(array $tips): string
    {
        ['average' => $average, 'total' => $total, 'stars' => $stars] = $this->ratings();
        $drawn = str_repeat('<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="'.self::STAR.'"></path></svg>', $stars);
        $html = '<div class="b-ch-rating"><div class="b-ch-summary"'.($this->tips ? '' : ' aria-hidden="true"').'>'
            .'<span class="b-ch-average b-ch-n"'.$this->hidden().'>'.Html::escape($this->number(self::tenth($average))).'</span>'
            .'<span class="b-ch-stars" aria-hidden="true" style="--w:'.self::share(self::part($average, $stars)).'"><span>'.$drawn.'</span><span class="b-ch-stars-on">'.$drawn.'</span></span>'
            .'<span class="b-ch-total"'.$this->hidden().'>'.Html::escape($this->withUnit($this->number($total))).'</span>'
            .($this->tips ? '<span class="b-ch-sr">'.Html::escape($this->averageNote()).'</span>' : '')
            .'</div><div class="b-ch-grid"'.$this->list().'>';

        foreach ($this->points as $index => $point) {
            $amount = max(0.0, (float) $point['value']);
            $html .= $this->open('b-ch-row', ['--i' => (string) $index, '--c' => $point['color']])
                .$this->label($point)
                .'<span class="b-ch-track" aria-hidden="true">'.self::segment('a', 0.0, self::part($amount, $total)).'</span>'
                .($this->on('values') ? '<span class="b-ch-value b-ch-n"'.$this->hidden().'>'.Html::escape($point['text'] !== '' ? $point['text'] : $this->rate($amount, $total)).'</span>' : '')
                .$this->close($tips[$index]);
        }

        return $html.'</div></div>';
    }

    // The table --------------------------------------------------------------

    /** @return Table */
    private function table(): array
    {
        $rows = [];
        $note = '';

        switch ($this->kind) {
            case 'ring':
            case 'radial':
            case 'meter':
                $head = ['item', 'value', 'goal', 'progress'];

                foreach ($this->points as $point) {
                    $goal = $this->goal($point);
                    $rows[] = [$point['label'], $this->said($point), $this->withUnit($this->amount($goal)), $this->rate((float) $point['value'], $goal)];
                }

                break;

            case 'stacked':
                $head = ['item', 'value', 'share'];
                $total = $this->total();

                foreach ($this->points as $point) {
                    $rows[] = [$point['label'], $this->said($point), $this->rate(max(0.0, (float) $point['value']), $total)];
                }

                break;

            case 'rating':
                $head = ['rating', 'count', 'share'];
                $total = $this->total();
                $note = $this->averageNote();

                foreach ($this->points as $point) {
                    $amount = max(0.0, (float) $point['value']);
                    $rows[] = [$point['label'], $this->number($amount), $this->rate($amount, $total)];
                }

                break;

            case 'bars':
                $head = ['item', 'value'];

                foreach ($this->points as $point) {
                    $rows[] = [$point['label'], $this->said($point)];
                }

                break;

            default:
                $head = match ($this->kind) {
                    'timeline' => ['item', 'start', 'finish'],
                    'bullet' => ['item', 'value', 'target'],
                    default => ['item', '', ''],
                };

                foreach ($this->points as $point) {
                    $rows[] = [
                        $point['label'],
                        $this->kind !== 'timeline' && $point['text'] !== '' ? $point['text'] : $this->withUnit($this->amount((float) $point['value'])),
                        $point['to'] === '' ? '–' : $this->withUnit($this->amount((float) $point['to'])),
                    ];
                }
        }

        $names = array_map(fn (string $word): string => $word === '' ? '' : $this->word($word), $head);

        if (in_array($this->kind, ['compare', 'mirror'], true)) {
            $names = [$names[0], $this->series('a'), $this->series('b')];
        }

        return ['head' => $names, 'rows' => $rows, 'note' => $note];
    }

    /** @param Table $table */
    private function tableMarkup(array $table): string
    {
        $title = ($this->t['title'] !== '' ? $this->t['title'] : $this->word('data')).($table['note'] === '' ? '' : ' – '.$table['note']);
        $html = '<table><caption>'.Html::escape($title).'</caption><thead><tr>';

        foreach ($table['head'] as $name) {
            $html .= '<th scope="col">'.Html::escape($name).'</th>';
        }

        $html .= '</tr></thead><tbody>';

        foreach ($table['rows'] as $row) {
            foreach ($row as $index => $cell) {
                $html .= $index === 0 ? '<tr><th scope="row">'.Html::escape($cell).'</th>' : '<td>'.Html::escape($cell).'</td>';
            }

            $html .= '</tr>';
        }

        $html .= '</tbody></table>';

        return $this->on('table')
            ? '<details class="b-ch-data"><summary>'.Html::escape($this->word('show')).'</summary>'.$html.'</details>'
            // Hidden with its box: a hidden table alone can still widen the page.
            : '<div class="b-ch-sr">'.$html.'</div>';
    }

    /**
     * Each row as a sentence, for the tips: "Workshop: 210".
     *
     * @param  Table  $table
     * @return list<string>
     */
    private function sentences(array $table): array
    {
        $names = array_slice($table['head'], 1);

        return array_map(function (array $row) use ($names): string {
            $cells = [];

            foreach (array_slice($row, 1) as $index => $cell) {
                $cells[] = count($names) > 1 ? "{$names[$index]}: {$cell}" : $cell;
            }

            return $row[0].' – '.implode(', ', $cells);
        }, $table['rows']);
    }

    // The parts ---------------------------------------------------------------

    /** With tips every row speaks for itself; without them the table does and the drawing is silent. */
    private function list(): string
    {
        return $this->tips ? ' role="list"' : ' aria-hidden="true"';
    }

    private function hidden(): string
    {
        return $this->tips ? ' aria-hidden="true"' : '';
    }

    /** @param array<string, string> $look */
    private function open(string $class, array $look): string
    {
        return '<div class="b-ch-mark '.$class.'"'.self::style($look).($this->tips ? ' role="listitem" tabindex="0"' : '').'>';
    }

    private function close(string $tip): string
    {
        return ($this->tips ? '<span class="b-ch-sr">'.Html::escape($tip).'</span><span class="b-ch-tip" aria-hidden="true">'.Html::escape($tip).'</span>' : '').'</div>';
    }

    /** @param Point $point */
    private function label(array $point): string
    {
        return '<span class="b-ch-label"'.$this->hidden().'>'.Html::escape($point['label']).'</span>';
    }

    /** @param Point $point */
    private function value(array $point): string
    {
        return '<span class="b-ch-value b-ch-n"'.$this->hidden().'>'.Html::escape($this->text($point)).'</span>';
    }

    private function legend(string $class): string
    {
        return '<div class="b-ch-legend'.$class.'" aria-hidden="true"><span class="b-ch-legend-item"><span class="b-ch-swatch" data-part="a"></span>'.Html::escape($this->series('a')).'</span><span class="b-ch-legend-item"><span class="b-ch-swatch" data-part="b"></span>'.Html::escape($this->series('b')).'</span></div>';
    }

    private function series(string $side): string
    {
        return $this->t["series_{$side}"] !== '' ? $this->t["series_{$side}"] : str_replace('{n}', $side === 'a' ? '1' : '2', $this->word('series'));
    }

    private static function segment(string $part, float $start, float $size): string
    {
        return '<span class="b-ch-seg" data-part="'.$part.'" style="--s:'.self::share($start).';--w:'.self::share($size).'"></span>';
    }

    /** @param array<string, string> $look */
    private static function style(array $look): string
    {
        $set = array_filter($look, fn (string $value): bool => $value !== '');

        return $set === [] ? '' : ' style="'.Html::escape(implode(';', array_map(fn (string $name, string $value): string => "{$name}:{$value}", array_keys($set), $set))).'"';
    }

    private static function slot(int $index): string
    {
        return $index < self::COLORS ? 'var(--ch-'.($index + 1).')' : 'var(--ch-rest)';
    }

    // The numbers --------------------------------------------------------------

    /**
     * What the chart says of a point: its own text, or the number (with the
     * end of the range).
     *
     * @param  Point  $point
     */
    private function text(array $point): string
    {
        if ($point['text'] !== '') {
            return $point['text'];
        }

        $text = $this->number((float) $point['value']);

        if ($point['to'] !== '' && in_array($this->kind, ['bars', 'timeline'], true) && (float) $point['to'] > (float) $point['value']) {
            $text .= '–'.$this->number((float) $point['to']);
        }

        return $this->t['prefix'].$text.$this->t['suffix'];
    }

    private function amount(float $number): string
    {
        return $this->t['prefix'].$this->number($number).$this->t['suffix'];
    }

    private function withUnit(string $text): string
    {
        return $this->t['unit'] === '' ? $text : "{$text} {$this->t['unit']}";
    }

    /**
     * For the table: its own words say it all, a number has its unit.
     *
     * @param  Point  $point
     */
    private function said(array $point): string
    {
        return $point['text'] !== '' ? $point['text'] : $this->withUnit($this->text($point));
    }

    private function rate(float $part, float $total): string
    {
        return $this->number($total > 0 ? self::tenth($part / $total * 100) : 0.0).'%';
    }

    /** In the way of the page's language, at most three decimals. */
    private function number(float $number): string
    {
        [$thousands, $point] = Price::separators($this->locale);
        $scaled = floor(abs($number) * 1000 + 0.5);
        $whole = floor($scaled / 1000);
        $rest = rtrim(sprintf('%03d', (int) ($scaled - $whole * 1000)), '0');
        // The years of a timeline stand in one.
        $text = $this->kind === 'timeline' && $whole < 10000 ? (string) (int) $whole : number_format((int) $whole, 0, '', $thousands);

        return ($number < 0 && $scaled > 0 ? '-' : '').$text.($rest === '' ? '' : $point.$rest);
    }

    /** A number for CSS and SVG: "33.333". */
    private static function plain(float $number): string
    {
        $scaled = floor($number * 1000 + 0.5);
        $whole = floor($scaled / 1000);
        $rest = rtrim(sprintf('%03d', (int) ($scaled - $whole * 1000)), '0');

        return (int) $whole.($rest === '' ? '' : ".{$rest}");
    }

    private static function share(float $percent): string
    {
        return self::plain($percent).'%';
    }

    private static function tenth(float $number): float
    {
        return floor($number * 10 + 0.5) / 10;
    }

    /** How much of the whole, in percent, between 0 and 100. */
    private static function part(float $value, float $whole): float
    {
        return $whole > 0 ? min(100.0, max(0.0, $value / $whole * 100)) : 0.0;
    }

    /** @param Scale $scale */
    private function percent(array $scale, float $value): float
    {
        return self::part($value - $scale['min'], $scale['max'] - $scale['min']);
    }

    private static function decimal(string $text): ?float
    {
        $text = str_replace(',', '.', trim($text));

        return ChartData::decimal($text) === '' ? null : (float) $text;
    }

    /** @param Point $point */
    private function goal(array $point): float
    {
        return $point['to'] !== '' ? (float) $point['to'] : (self::decimal($this->t['scale_max']) ?? 100.0);
    }

    private function total(): float
    {
        $total = 0.0;

        foreach ($this->points as $point) {
            $total += max(0.0, (float) $point['value']);
        }

        return $total;
    }

    /** @return list<float> where the bands of a bullet chart end */
    private function bands(): array
    {
        $bands = [];

        foreach ($this->kind === 'bullet' ? (preg_split('/[ ;|]+/', trim($this->t['bands'])) ?: []) : [] as $text) {
            $band = self::decimal(rtrim($text, ','));

            if ($band !== null && ! in_array($band, $bands, true)) {
                $bands[] = $band;
            }
        }

        sort($bands);

        return array_slice($bands, 0, self::MAX_BANDS);
    }

    /** @return Scale */
    private function scale(): array
    {
        $min = self::decimal($this->t['scale_min']) ?? 0.0;
        $max = self::decimal($this->t['scale_max']);
        $step = self::decimal($this->t['step']) ?? 0.0;
        $set = $max !== null && $max > $min;

        if (! $set) {
            $max = $min;

            foreach ($this->points as $point) {
                $max = max($max, (float) $point['value'], $point['to'] === '' ? $min : (float) $point['to']);
            }

            foreach ($this->bands() as $band) {
                $max = max($max, $band);
            }

            $max = $max > $min ? $max : $min + 1;
        }

        $step = $step > 0 ? $step : self::nice($max - $min);

        return ['min' => $min, 'max' => $set ? $max : $min + ceil(($max - $min) / $step - 0.000000001) * $step, 'step' => $step];
    }

    /** A step people count in: three to six of them on the axis. */
    private static function nice(float $span): float
    {
        $unit = 1.0;

        while ($span / $unit > 10) {
            $unit *= 10;
        }

        while ($span / $unit <= 1 && $unit > 0.001) {
            $unit /= 10;
        }

        $size = $span / $unit;

        return $unit * ($size <= 2.5 ? 0.5 : ($size <= 5 ? 1 : 2));
    }

    /**
     * @param  Scale  $scale
     * @return list<float>
     */
    private function ticks(array $scale): array
    {
        if (($scale['max'] - $scale['min']) / $scale['step'] > self::MAX_TICKS) {
            return [$scale['min'], $scale['max']];
        }

        $ticks = [];

        for ($index = 0; $scale['min'] + $index * $scale['step'] <= $scale['max'] + $scale['step'] / 1000; $index++) {
            $ticks[] = $scale['min'] + $index * $scale['step'];
        }

        return $ticks;
    }

    /** @return array{average: float, total: float, stars: int} */
    private function ratings(): array
    {
        $count = count($this->points);
        $total = 0.0;
        $sum = 0.0;
        $best = 1.0;

        foreach ($this->points as $index => $point) {
            // "5", "4 ★"; anything else counts down to one.
            $read = ChartData::read($point['label'], $this->locale);
            $level = $read === '' ? (float) ($count - $index) : (float) $read;
            $amount = max(0.0, (float) $point['value']);
            $total += $amount;
            $sum += $level * $amount;
            $best = max($best, $level);
        }

        return ['average' => $total > 0 ? $sum / $total : 0.0, 'total' => $total, 'stars' => (int) min(self::MAX_STARS, ceil($best))];
    }

    private function averageNote(): string
    {
        $found = $this->ratings();

        return str_replace(['{a}', '{b}'], [$this->number(self::tenth($found['average'])), (string) $found['stars']], $this->word('average'));
    }

    // The settings ---------------------------------------------------------------

    /** Two bars or the bands of a target leave no room for a name inside. */
    private function labels(): string
    {
        $labels = $this->choice('labels');

        return $labels === 'inside' && in_array($this->kind, ['compare', 'bullet'], true) ? 'stacked' : $labels;
    }

    private function choice(string $key): string
    {
        $value = $this->s[$key] ?? '';

        return is_string($value) ? $value : '';
    }

    private function on(string $key): bool
    {
        return ($this->s[$key] ?? false) === true;
    }

    private function whole(string $key): int
    {
        $value = $this->s[$key] ?? 0;

        return is_int($value) ? $value : 0;
    }

    private function word(string $key): string
    {
        /** @var array<string, array<string, string>> $read */
        $read = self::$words ?? json_decode((string) file_get_contents(resource_path('builder/chart-words.json')), true, flags: JSON_THROW_ON_ERROR);
        self::$words = $read;

        return LocalizedText::of(self::$words[$key] ?? '', $this->locale) ?? '';
    }
}
