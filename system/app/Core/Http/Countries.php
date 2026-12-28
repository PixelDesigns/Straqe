<?php

declare(strict_types=1);

namespace App\Core\Http;

use Illuminate\Http\Request;

/**
 * The country an address belongs to (D-166), from the table that comes with
 * the program (scripts/build-countries.php): the address of a visitor is
 * told to nobody. '' where it is not known. Good enough to choose what to
 * show, never to let somebody in: a VPN is somewhere else.
 */
final readonly class Countries
{
    private const string MARK = 'SQGEO1';

    public function __construct(private ?string $file = null) {}

    public function ofRequest(Request $request): string
    {
        // Behind Cloudflare the address may be theirs; they say the country.
        $told = strtoupper((string) $request->headers->get('CF-IPCountry'));

        return preg_match('/^[A-Z]{2}$/', $told) === 1 && $told !== 'XX' ? $told : $this->of((string) $request->ip());
    }

    public function of(string $ip): string
    {
        $packed = @inet_pton($ip);

        if ($packed === false) {
            return '';
        }

        // An IPv4 address written as IPv6.
        if (strlen($packed) === 16 && str_starts_with($packed, str_repeat("\0", 10)."\xff\xff")) {
            $packed = substr($packed, 12);
        }

        $handle = @fopen($this->file ?? resource_path('geo/countries.bin'), 'rb');

        if ($handle === false) {
            return '';
        }

        try {
            $head = (string) fread($handle, 14);

            if (! str_starts_with($head, self::MARK) || strlen($head) !== 14) {
                return '';
            }

            /** @var array{first: int, second: int} $count */
            $count = unpack('Nfirst/Nsecond', $head, 6);
            $isShort = strlen($packed) === 4;
            $width = $isShort ? 4 : 8;

            return self::search($handle, 14 + ($isShort ? 0 : $count['first'] * 6), $isShort ? $count['first'] : $count['second'], $width, substr($packed, 0, $width));
        } finally {
            fclose($handle);
        }
    }

    /**
     * The last range that starts at or before the address; bytes compare like the numbers.
     *
     * @param  resource  $handle
     * @param  int<1, 16>  $width
     */
    private static function search($handle, int $offset, int $count, int $width, string $wanted): string
    {
        $low = 0;
        $high = $count - 1;
        $country = '';

        while ($low <= $high) {
            $middle = intdiv($low + $high, 2);
            fseek($handle, $offset + $middle * ($width + 2));
            $record = (string) fread($handle, $width + 2);

            if (strcmp(substr($record, 0, $width), $wanted) <= 0) {
                $country = substr($record, $width);
                $low = $middle + 1;
            } else {
                $high = $middle - 1;
            }
        }

        return $country === '--' ? '' : $country;
    }
}
