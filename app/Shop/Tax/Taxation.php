<?php

declare(strict_types=1);

namespace App\Shop\Tax;

use App\Shop\ShopSettings;

/**
 * Which VAT a customer pays. Goods follow where they are sent; a service is
 * taxed at home for a private person, whoever buys it (Áfa tv. 37., 45. §).
 */
final readonly class Taxation
{
    /** The shop's own rates. */
    public const string HOME = 'home';

    /** The rates of the customer's EU country (one-stop shop). */
    public const string DESTINATION = 'destination';

    /** A company with a checked VAT number in another EU country: none. */
    public const string REVERSE = 'reverse';

    /** Goods leave the EU: none. */
    public const string EXPORT = 'export';

    /** The seller is exempt: none on anything. */
    public const string EXEMPT = 'exempt';

    /**
     * @param  string  $digital  of what is downloaded: where the customer lives (Áfa tv. 46. §)
     * @param  string  $billing  the customer's country, for the digital ones
     */
    public function __construct(private ShopSettings $shop, public string $country, public string $goods, public string $services, public string $digital = self::HOME, public string $billing = '') {}

    public function mode(string $kind): string
    {
        return match ($kind) {
            'physical' => $this->goods,
            'download' => $this->digital,
            default => $this->services,
        };
    }

    /** In hundredths of a percent. */
    public function rate(?string $vat, string $kind): int
    {
        return match ($this->mode($kind)) {
            self::HOME => $this->shop->rate($vat),
            self::DESTINATION => $this->shop->rateIn($this->where($kind), $vat),
            default => 0,
        };
    }

    /** For the order: "27%", "19% (DE)", "0% (EU)". */
    public function name(?string $vat, string $kind): string
    {
        return match ($this->mode($kind)) {
            self::HOME => $this->shop->rateName($vat),
            self::DESTINATION => rtrim(rtrim(number_format($this->rate($vat, $kind) / 100, 2, ',', ''), '0'), ',').'% ('.$this->where($kind).')',
            self::REVERSE => '0% (EU)',
            self::EXPORT => '0% (EX)',
            default => 'AAM',
        };
    }

    /** The country whose VAT it is. */
    private function where(string $kind): string
    {
        return $kind === 'download' && $this->billing !== '' ? $this->billing : $this->country;
    }
}
