<?php

declare(strict_types=1);

namespace App\Shop\Tax;

use App\Core\System\Value;
use App\Shop\ShopSettings;

/** Finds the VAT of a customer from what was typed at the checkout (D-112). */
final readonly class Taxes
{
    public function __construct(private ShopSettings $shop, private Vies $vies) {}

    /** For the cart and the product pages: nobody has said yet where they live. */
    public function home(): Taxation
    {
        $mode = $this->shop->isExempt() ? Taxation::EXEMPT : Taxation::HOME;

        return new Taxation($this->shop, $this->shop->country(), $mode, $mode, $mode);
    }

    /** @param array<string, mixed> $typed the checkout's data */
    public function of(array $typed): Taxation
    {
        $home = $this->shop->country();

        if ($this->shop->isExempt()) {
            return $this->home();
        }

        $billing = $this->country($typed['country'] ?? null);
        $company = $this->isCheckedCompany($typed);
        $destination = $this->destination($typed);

        $goods = match (true) {
            $destination === $home => Taxation::HOME,
            ! Countries::isEu($destination) => Taxation::EXPORT,
            $company => Taxation::REVERSE,
            $this->shop->chargesDestinationVat() => Taxation::DESTINATION,
            default => Taxation::HOME,
        };

        // Downloaded by a private person of another EU country: that country's VAT, like the goods (one-stop shop).
        $digital = match (true) {
            $billing === $home => Taxation::HOME,
            ! Countries::isEu($billing) => Taxation::EXPORT,
            $company => Taxation::REVERSE,
            $this->shop->chargesDestinationVat() => Taxation::DESTINATION,
            default => Taxation::HOME,
        };

        return new Taxation($this->shop, $destination, $goods, $company && $billing !== $home ? Taxation::REVERSE : Taxation::HOME, $digital, $billing);
    }

    /**
     * Where the goods go: what is fetched in the shop stays at home.
     *
     * @param  array<string, mixed>  $typed
     */
    public function destination(array $typed): string
    {
        foreach ($this->shop->shipping() as $method) {
            if ($method['key'] === ($typed['shipping_method'] ?? null) && $method['kind'] === 'pickup') {
                return $this->shop->country();
            }
        }

        return $this->country(($typed['other_address'] ?? false) === true ? $typed['shipping_country'] ?? null : $typed['country'] ?? null);
    }

    /**
     * Asks the EU's register about a company's VAT number, and notes the
     * answer beside the data; an answer is good for a day.
     *
     * @param  array<string, mixed>  $typed
     * @return array<string, mixed>
     */
    public function check(array $typed): array
    {
        $number = $this->vatNumber($typed);

        if ($number === null) {
            return array_diff_key($typed, ['vat_check' => true]);
        }

        $known = is_array($typed['vat_check'] ?? null) ? $typed['vat_check'] : [];

        if (($known['number'] ?? null) === $number && ($known['status'] ?? null) !== Vies::UNAVAILABLE && Value::int($known['at'] ?? 0) > now()->subDay()->getTimestamp()) {
            return $typed;
        }

        return [...$typed, 'vat_check' => [...$this->vies->check($number), 'number' => $number, 'at' => now()->getTimestamp()]];
    }

    /**
     * A VAT number worth asking about: of a company, from another EU country.
     *
     * @param  array<string, mixed>  $typed
     */
    private function vatNumber(array $typed): ?string
    {
        $country = $this->country($typed['country'] ?? null);
        $number = strtoupper((string) preg_replace('/[^A-Za-z0-9+*]/', '', is_string($typed['tax_number'] ?? null) ? $typed['tax_number'] : ''));

        if ($this->shop->isExempt() || ! $this->shop->sellsWithoutVat() || ($typed['company'] ?? '') === '' || $number === '' || ! Countries::isEu($country) || $country === $this->shop->country()) {
            return null;
        }

        $prefix = Countries::vatPrefix($country);

        return str_starts_with($number, $prefix) ? $number : $prefix.$number;
    }

    /** @param array<string, mixed> $typed */
    private function isCheckedCompany(array $typed): bool
    {
        $check = $typed['vat_check'] ?? null;

        return is_array($check) && ($check['status'] ?? null) === Vies::VALID && ($check['number'] ?? null) === $this->vatNumber($typed)
            // A little longer than check() keeps it, so it does not turn over while the customer reads.
            && Value::int($check['at'] ?? 0) > now()->subHours(26)->getTimestamp();
    }

    private function country(mixed $code): string
    {
        return is_string($code) && in_array($code, $this->shop->countries(), true) ? $code : $this->shop->country();
    }
}
