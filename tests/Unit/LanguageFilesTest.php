<?php

declare(strict_types=1);

use Illuminate\Support\Arr;

test('Hungarian has every framework message', function (string $file): void {
    $english = require base_path("vendor/laravel/framework/src/Illuminate/Translation/lang/en/{$file}.php");
    $hungarian = require lang_path("hu/{$file}.php");

    $missing = array_diff(
        array_keys(Arr::dot(Arr::except($english, ['custom', 'attributes']))),
        array_keys(Arr::dot($hungarian)),
    );

    expect($missing)->toBe([]);
})->with(['auth', 'pagination', 'passwords', 'validation']);
