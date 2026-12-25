<?php

declare(strict_types=1);

namespace App\Events;

use App\Content\Entries\EntryService;
use App\Content\Fields\ReferenceField;
use App\Content\Models\Entry;
use App\Core\Models\User;
use App\Core\System\CentralEuropeanText;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** The program of an event as a table: written out for Excel, and read back from it. */
final readonly class ProgramFile
{
    public const array COLUMNS = ['title', 'date', 'start', 'end', 'text', 'place', 'online', 'speakers', 'track', 'badge', 'color', 'note'];

    private const int ROWS = 200;

    private const array LENGTHS = ['title' => 200, 'text' => 2000, 'place' => 160, 'track' => 60, 'badge' => 40, 'note' => 300];

    public function __construct(private EntryService $entries) {}

    /** @param resource $out */
    public function write(Entry $entry, $out): void
    {
        fwrite($out, "\u{feff}");
        fputcsv($out, array_map(fn (string $key): string => (string) __("events.columns.{$key}"), self::COLUMNS), ';', '"', '');
        $rows = self::rows($entry);
        $names = Entry::query()->where('type', Program::SPEAKER)->whereKey(array_merge([], ...array_map(fn (array $row): array => ReferenceField::ids($row['speakers'] ?? null), $rows)))->pluck('title', 'id');

        foreach ($rows as $row) {
            fputcsv($out, array_map(function (string $key) use ($row, $names): string {
                $value = $key === 'speakers' ? implode(', ', array_filter(array_map(fn (string $id): ?string => $names[$id] ?? null, ReferenceField::ids($row[$key] ?? null)))) : (is_string($row[$key] ?? null) ? $row[$key] : '');

                // Nothing a spreadsheet would run as a formula.
                return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
            }, self::COLUMNS), ';', '"', '');
        }
    }

    /**
     * @param  bool  $replace  the program so far goes; otherwise the rows come after it
     * @return array{count: int, unknown: list<string>} the speakers nobody is called so
     *
     * @throws ValidationException
     */
    public function read(Entry $entry, string $text, bool $replace, User $user): array
    {
        $table = self::table(CentralEuropeanText::toUtf8($text));
        $columns = self::columns(array_shift($table) ?? []);

        if (! in_array('title', $columns, true)) {
            throw ValidationException::withMessages(['file' => __('events.errors.no_title')]);
        }

        $people = Entry::query()->where('type', Program::SPEAKER)->where('locale', $entry->locale)->pluck('id', 'title')->mapWithKeys(fn (string $id, string $name): array => [mb_strtolower(trim($name)) => $id])->all();
        $unknown = [];
        $rows = [];

        foreach ($table as $index => $cells) {
            $row = [];
            $speakers = [];

            foreach ($columns as $at => $key) {
                $value = trim((string) ($cells[$at] ?? ''));
                $value = preg_match("/^'[=+\\-@]/", $value) === 1 ? substr($value, 1) : $value;

                if ($key === null || $value === '') {
                    continue;
                }

                if ($key === 'speakers') {
                    foreach (preg_split('/\s*[,;\n]\s*/', $value, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $name) {
                        $id = $people[mb_strtolower($name)] ?? null;
                        $id === null ? $unknown[] = $name : $speakers[] = $id;
                    }

                    continue;
                }

                $row[$key] = self::clean($key, $value) ?? throw ValidationException::withMessages(['file' => __('events.errors.cell', ['row' => $index + 2, 'column' => __("events.columns.{$key}"), 'value' => Str::limit($value, 40)])]);
            }

            if (isset($row['title'])) {
                $rows[] = [...$row, ...($speakers === [] ? [] : ['speakers' => $speakers])];
            } elseif ($row !== []) {
                throw ValidationException::withMessages(['file' => __('events.errors.row_title', ['row' => $index + 2])]);
            }
        }

        $all = $replace ? $rows : [...self::rows($entry), ...$rows];

        if ($rows === [] || count($all) > self::ROWS) {
            throw ValidationException::withMessages(['file' => __($rows === [] ? 'events.errors.empty' : 'events.errors.too_many', ['max' => self::ROWS])]);
        }

        $this->entries->replaceText($entry, function (Entry $entry) use ($all): void {
            $entry->fields = [...$entry->fields, 'program' => $all];
        }, $user);

        return ['count' => count($rows), 'unknown' => array_values(array_unique($unknown))];
    }

    /** @return list<array<string, mixed>> */
    private static function rows(Entry $entry): array
    {
        return array_values(array_filter(is_array($entry->fields['program'] ?? null) ? $entry->fields['program'] : [], is_array(...)));
    }

    private static function clean(string $key, string $value): ?string
    {
        return match ($key) {
            'date' => preg_match('/^(\d{4})\D{1,2}(\d{1,2})\D{1,2}(\d{1,2})\D?$/', $value, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]) : null,
            'start', 'end' => preg_match('/^(\d{1,2})[:.](\d{2})(?::\d{2})?$/', $value, $m) === 1 && (int) $m[1] < 24 && (int) $m[2] < 60 ? sprintf('%02d:%02d', $m[1], $m[2]) : null,
            'online' => filter_var($value, FILTER_VALIDATE_URL) !== false && preg_match('~^https?://~i', $value) === 1 ? $value : null,
            'color' => preg_match('/^#[0-9a-f]{6}$/i', $value) === 1 ? strtolower($value) : null,
            default => mb_strlen($value) <= (self::LENGTHS[$key] ?? 200) ? $value : null,
        };
    }

    /**
     * The columns by either language's names, or by the keys.
     *
     * @param  list<string|null>  $names
     * @return array<int, string|null>
     */
    private static function columns(array $names): array
    {
        $known = [];

        foreach (self::COLUMNS as $key) {
            foreach ([$key, (string) __("events.columns.{$key}", [], 'hu'), (string) __("events.columns.{$key}", [], 'en')] as $name) {
                $known[mb_strtolower($name)] = $key;
            }
        }

        return array_map(fn (?string $name): ?string => $known[mb_strtolower(trim((string) $name, " \t\u{feff}"))] ?? null, $names);
    }

    /** @return list<list<string|null>> */
    private static function table(string $text): array
    {
        $text = str_starts_with($text, "\u{feff}") ? substr($text, 3) : $text;
        $first = strtok($text, "\n") ?: '';
        $separator = array_reduce([';', ',', "\t"], fn (string $best, string $sign): string => substr_count($first, $sign) > substr_count($first, $best) ? $sign : $best, ';');
        $file = fopen('php://temp', 'r+');

        if ($file === false) {
            return [];
        }

        fwrite($file, $text);
        rewind($file);
        $rows = [];

        while (($row = fgetcsv($file, null, $separator, '"', '')) !== false && count($rows) <= self::ROWS + 1) {
            if ($row !== [null]) {
                $rows[] = array_map(fn (?string $cell): ?string => $cell, $row);
            }
        }

        fclose($file);

        return $rows;
    }
}
