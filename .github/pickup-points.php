<?php

declare(strict_types=1);

/*
 * Makes the small lists of DPD's pickup points that the shops download (D-162).
 * It runs on GitHub every night, in the public repository
 * (.github/workflows/pickup-points.yml), so it stands alone: no Laravel.
 * DPD publishes 11 to 46 MB for a country, of which the shops need 1 to 3 MB.
 *
 *   php pickup-points.php <folder>                 every country
 *   php pickup-points.php <folder> PL answer.json  one, from a file (the tests)
 *
 * The entries are those of App\Shop\Shipping\DpdLists, which reads the result.
 */

const COUNTRIES = ['CZ' => 203, 'DE' => 276, 'ES' => 724, 'FR' => 250, 'IT' => 380, 'PL' => 616];

$folder = $argv[1] ?? exit("Which folder?\n");
$only = $argv[2] ?? null;
$failed = 0;

foreach ($only === null ? COUNTRIES : [$only => COUNTRIES[$only]] as $country => $number) {
    try {
        $answer = file_get_contents($argv[3] ?? "https://pickup.dpd.cz/api/get-all?country={$number}", context: stream_context_create(['http' => ['timeout' => 120, 'follow_location' => 0]]));
        $points = points((string) $answer);
        $file = "{$folder}/dpd-".strtolower($country).'.json';
        $before = is_file($file) ? count(json_decode((string) file_get_contents($file), true)['points'] ?? []) : 0;

        // More likely a fault of the answer than half of the points closing overnight.
        if (count($points) < $before / 2) {
            throw new RuntimeException(count($points)." points, yesterday {$before}");
        }

        file_put_contents($file, json_encode(['country' => $country, 'made' => gmdate(DATE_ATOM), 'count' => count($points), 'points' => $points], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        echo "{$country}: ".count($points)." points\n";
    } catch (Throwable $error) {
        // Yesterday's list stays.
        echo "::error::{$country}: {$error->getMessage()}\n";
        $failed++;
    }
}

exit($failed === 0 ? 0 : 1);

/** @return array<string, array{string, string, string, string, float|null, float|null}> name, zip, city, address, and where it is, by id */
function points(string $answer): array
{
    $data = json_decode($answer, true, flags: JSON_THROW_ON_ERROR);
    $items = $data['data']['items'] ?? [];

    if ($items === [] || count($items) !== ($data['count'] ?? null)) {
        throw new RuntimeException('not whole: '.count($items).' of '.($data['count'] ?? '?'));
    }

    $points = [];

    foreach ($items as $row) {
        if (is_string($row['id'] ?? null) && ($row['pickup_allowed'] ?? 0) === 1) {
            $points[$row['id']] = [
                text($row, 'company'), text($row, 'postcode'), calm(text($row, 'city')), trim(calm(text($row, 'street')).' '.text($row, 'house_number')),
                is_numeric($row['latitude'] ?? null) ? (float) $row['latitude'] : null, is_numeric($row['longitude'] ?? null) ? (float) $row['longitude'] : null,
            ];
        }
    }

    return $points;
}

/** @param array<mixed> $row */
function text(array $row, string $key): string
{
    return is_scalar($row[$key] ?? null) ? trim((string) $row[$key]) : '';
}

/** "WARSZAWA" is not shouted at the customer. */
function calm(string $text): string
{
    return $text === mb_strtoupper($text) ? mb_convert_case($text, MB_CASE_TITLE) : $text;
}
