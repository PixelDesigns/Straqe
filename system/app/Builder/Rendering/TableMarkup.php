<?php

declare(strict_types=1);

namespace App\Builder\Rendering;

use App\Core\System\Value;
use Closure;

/**
 * Draws a table (D-183): its columns are not known to a template. The names
 * of the columns are repeated on the cells where a row turns into a card on a
 * narrow place, and the roles are written out, because a browser forgets them
 * when a table is no longer laid out as one. The same steps, byte for byte,
 * are in resources/js/builder/tableMarkup.ts.
 */
final class TableMarkup
{
    private const string YES = '<svg class="b-tb-yes" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>';

    private const string NO = '<svg class="b-tb-no" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 12h12"/></svg>';

    /**
     * @param  array<string, mixed>  $s  the prepared settings
     * @param  array<string, mixed>  $settings  as they are stored
     * @param  Closure(string, bool): string  $say  the HTML of a typed text: its marks and the data named in it; true: links too
     * @return array{root: string, body: string}
     */
    public static function draw(array $s, string $id, array $settings, RenderContext $context, Closure $say): array
    {
        $data = TableData::fromData($id, $settings, $context);
        $typed = $data === null ? TableData::clean($settings['table'] ?? null) : null;
        $columns = $data === null ? $typed['columns'] : $data['columns'];
        $count = count($columns);
        $rows = [];

        foreach ($typed['rows'] ?? [] as $row) {
            $rows[] = array_map(fn (string $cell): string => self::cell($cell, $s, $context->locale, $say), $row);
        }

        foreach ($data['rows'] ?? [] as $at => $row) {
            $rows[] = array_map(fn (array $value, int $place): string => self::value($value, $place === 0 && ($s['entry_link'] ?? null) === true ? ($data['links'][$at] ?? '') : '', $context), $row, array_keys($row));
        }

        // A row somebody has not filled in yet shows on the canvas only.
        if (! $context->editor) {
            $rows = array_values(array_filter($rows, fn (array $row): bool => implode('', $row) !== ''));
        }

        if ($count === 0 || $rows === []) {
            return ['root' => '', 'body' => ''];
        }

        $named = implode('', array_column($columns, 'label')) !== '';
        $head = $s['head'] === true && $named;
        $phone = $s['phone'] === 'auto' ? ($count > 3 && $head ? 'cards' : 'scroll') : $s['phone'];
        $does = trim(($s['search'] === true ? 'search ' : '').($s['sort'] === true && $head ? 'sort' : ''));
        $labels = array_map(fn (array $column): string => $say($column['label'], false), $columns);

        $root = ' data-look="'.Value::string($s['look']).'" data-phone="'.Value::string($phone).'"'
            .($s['fixed'] === true && $phone === 'scroll' && $count > 2 ? ' data-fixed' : '')
            .($count > 3 ? ' data-many' : '')
            .($count > 6 ? ' data-wide' : '')
            .($does === '' ? '' : ' data-cms-table="'.$does.'"'.($context->editor ? ' data-ready' : ''));

        $body = $s['title'] === '' ? '' : '<p class="b-tb-title">'.Value::string($s['title']).'</p>';

        if ($s['search'] === true) {
            // Shown by its script: without that it would find nothing.
            $body .= '<div class="b-tb-tools"'.($context->editor ? '' : ' hidden').'><input class="b-tb-search" type="search" placeholder="'.Value::string($s['search_label']).'" aria-label="'.Value::string($s['search_label']).'"></div>';
        }

        $body .= '<div class="b-tb-scroll" role="region" tabindex="0" aria-label="'.Value::string($s['title'] === '' ? $s['name_label'] : $s['title']).'"><table role="table">';

        if (implode('', array_column($columns, 'width')) !== '') {
            $body .= '<colgroup>'.implode('', array_map(fn (array $column): string => '<col'.($column['width'] === '' ? '' : ' data-w="'.$column['width'].'"').'>', $columns)).'</colgroup>';
        }

        if ($head) {
            $body .= '<thead role="rowgroup"><tr role="row">';

            foreach ($columns as $at => $column) {
                $body .= '<th role="columnheader" scope="col"'.self::align($column).'>'.$labels[$at].(str_ends_with($does, 'sort') && $column['label'] !== '' ? '<span class="b-tb-arrow" aria-hidden="true"></span>' : '').'</th>';
            }

            $body .= '</tr></thead>';
        }

        $body .= '<tbody role="rowgroup">';

        foreach ($rows as $row) {
            $body .= '<tr role="row">';

            foreach ($row as $at => $cell) {
                if ($at === 0 && $s['row_head'] === true) {
                    $body .= '<th role="rowheader" scope="row"'.self::align($columns[0]).'>'.$cell.'</th>';
                } elseif ($phone === 'cards') {
                    $label = $head ? Html::escape(InlineMarks::plain($columns[$at]['label'])) : '';
                    $body .= '<td role="cell"'.self::align($columns[$at]).($label === '' ? '' : ' data-label="'.$label.'"').($cell === '' ? ' data-none' : '').'><div class="b-tb-v">'.$cell.'</div></td>';
                } else {
                    $body .= '<td role="cell"'.self::align($columns[$at]).'>'.$cell.'</td>';
                }
            }

            $body .= '</tr>';
        }

        return ['root' => $root, 'body' => $body.'</tbody></table></div>'];
    }

    /** @param array{label: string, align: string, width: string, from: string} $column */
    private static function align(array $column): string
    {
        return $column['align'] === '' ? '' : ' data-align="'.$column['align'].'"';
    }

    /**
     * @param  array<string, mixed>  $s
     * @param  Closure(string, bool): string  $say
     */
    private static function cell(string $text, array $s, string $locale, Closure $say): string
    {
        return match ($text) {
            '+' => self::YES.'<span class="b-tb-sr">'.Value::string($s['yes_label']).'</span>',
            '-', '–' => self::NO.'<span class="b-tb-sr">'.Value::string($s['no_label']).'</span>',
            default => $say(self::whole($text, $locale), true),
        };
    }

    /** One number ("250 000 Ft", "15 nap") stays in one line. */
    private static function whole(string $text, string $locale): string
    {
        return mb_strlen($text) <= 24 && ! str_contains($text, "\n") && ChartData::read($text, $locale) !== '' ? str_replace(' ', "\u{a0}", $text) : $text;
    }

    /** @param array{kind: string, value: string} $value */
    private static function value(array $value, string $link, RenderContext $context): string
    {
        $text = $value['value'];

        if ($text === '') {
            return '';
        }

        if ($value['kind'] === 'url') {
            $url = Html::safeHref($text);
            $shown = (string) preg_replace('~^(?:https?://|mailto:|tel:)|/$~D', '', $text);

            return $url === null ? Html::escape($text) : '<a href="'.Html::escape($url).'">'.Html::escape($shown === '' ? $text : $shown).'</a>';
        }

        $html = match ($value['kind']) {
            'text' => str_replace("\n", '<br>', Html::escape(self::whole($text, $context->locale))),
            // Cleaned when it was saved; escaped by its module.
            'html', 'module' => $text,
            'media', 'gallery' => self::picture(explode(',', $text)[0], $context),
            default => '',
        };
        $url = in_array($value['kind'], ['text', 'media', 'gallery'], true) && $html !== '' ? Html::safeHref($link) : null;

        return $url === null ? $html : '<a href="'.Html::escape($url).'">'.$html.'</a>';
    }

    private static function picture(string $id, RenderContext $context): string
    {
        $image = $context->media[$id] ?? null;

        return $image === null ? '' : '<img class="b-tb-img" src="'.Html::escape($image['url']).'" alt="'.Html::escape($image['alt']).'" loading="lazy"'
            .($image['width'] === null || $image['height'] === null ? '' : ' width="'.$image['width'].'" height="'.$image['height'].'"').'>';
    }
}
