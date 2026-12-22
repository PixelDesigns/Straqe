<?php

declare(strict_types=1);

namespace App\Forms\Mail;

use App\Forms\Models\Submission;

/**
 * Fills in the texts of the form e-mails: {nev} becomes the answer of the
 * "nev" field, {minden_mezo} every answer, {urlap} the form, {oldal} the page.
 */
final class MailText
{
    public static function fill(string $template, Submission $submission): string
    {
        $values = [
            'urlap' => $submission->form->name,
            'oldal' => (string) $submission->page,
            'minden_mezo' => self::all($submission),
        ];

        foreach ($submission->data as $answer) {
            $values[$answer['key']] = self::value($answer['value']);
        }

        return (string) preg_replace_callback('/\{([a-z][a-z0-9_]{0,39})\}/', fn (array $match): string => $values[$match[1]] ?? $match[0], $template);
    }

    /** Every answer, one per line: "Név: Kiss Anna". */
    public static function all(Submission $submission): string
    {
        return implode("\n", array_map(
            fn (array $answer): string => ($answer['label'] !== '' ? $answer['label'] : $answer['key']).': '.self::value($answer['value']),
            array_values(array_filter($submission->data, fn (array $answer): bool => $answer['type'] !== 'hidden' || $answer['value'] !== '')),
        ));
    }

    /** @param  string|list<string>  $value */
    private static function value(string|array $value): string
    {
        return is_array($value) ? implode(', ', $value) : $value;
    }
}
