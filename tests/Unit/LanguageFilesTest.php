<?php

declare(strict_types=1);

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;

test('Hungarian has every framework message', function (string $file): void {
    $english = require base_path("vendor/laravel/framework/src/Illuminate/Translation/lang/en/{$file}.php");
    $hungarian = require lang_path("hu/{$file}.php");

    $missing = array_diff(
        array_keys(Arr::dot(Arr::except($english, ['custom', 'attributes']))),
        array_keys(Arr::dot($hungarian)),
    );

    expect($missing)->toBe([]);
})->with(['auth', 'pagination', 'passwords', 'validation']);

/** @return array<string, string> key => text */
function languageTexts(string $locale, string $file): array
{
    $path = lang_path("{$locale}/{$file}");

    return Arr::dot(str_ends_with($file, '.json') ? json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR) : require $path);
}

test('the English and the Hungarian texts have the same keys and places to fill', function (string $file): void {
    $hungarian = languageTexts('hu', $file);
    $english = languageTexts('en', $file);
    expect(array_values(array_diff(array_keys($hungarian), array_keys($english))))->toBe([])
        ->and(array_values(array_diff(array_keys($english), array_keys($hungarian))))->toBe([]);

    $places = function (string $text) use ($file): array {
        preg_match_all(str_ends_with($file, '.json') ? '/\{\w+\}/' : '/(?<![a-z]):[a-z_]+|\{\w+\}/', $text, $match);

        return collect($match[0])->unique()->sort()->values()->all();
    };

    // The framework's own validation messages are free to say it otherwise.
    foreach ($file === 'validation.php' ? [] : $hungarian as $key => $text) {
        expect($places($english[$key]))->toBe($places($text), "{$file}: {$key}")
            ->and(trim($english[$key]) === '')->toBe(trim($text) === '', "{$file}: {$key}");
    }
})->with(fn (): array => array_map(basename(...), glob(__DIR__.'/../../resources/lang/hu/*') ?: []));

test('every action and section of the activity log has a name', function (): void {
    $names = languageTexts('hu', 'activity.php');
    $missing = [];

    foreach (File::allFiles(app_path()) as $file) {
        if ($file->getExtension() !== 'php' || ! str_contains($text = $file->getContents(), 'ActivityLogger')) {
            continue;
        }

        preg_match_all("/->log\\((?:[^;']*\\? ?)?'([a-z_]+\\.[a-z_]+)'(?: : '([a-z_]+\\.[a-z_]+)')?/", $text, $actions);
        preg_match_all("/'section' => '([a-z_]+)'/", $text, $sections);
        $keys = [
            ...array_map(fn (string $key): string => "actions.{$key}", array_filter([...$actions[1], ...$actions[2]])),
            ...array_map(fn (string $key): string => "sections.{$key}", $sections[1]),
        ];
        array_push($missing, ...array_diff($keys, array_keys($names)));
    }

    expect($missing)->toBe([]);
});
