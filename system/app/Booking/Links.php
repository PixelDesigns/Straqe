<?php

declare(strict_types=1);

namespace App\Booking;

use App\Booking\Models\Booking;
use App\Content\Locales;
use App\Content\PublicUrls;
use App\Core\Http\SiteUrl;

/** The secret addresses of a booking: signed, so nothing has to be kept of them. */
final readonly class Links
{
    public const string PATH = 'foglalas';

    public const string DECIDE = 'dontes';

    public function __construct(private PublicUrls $urls, private Locales $locales) {}

    /** The customer's page of it, absolute. */
    public function of(Booking $booking, string $rest = ''): string
    {
        return SiteUrl::to($this->path($booking, $rest));
    }

    public function path(Booking $booking, string $rest = ''): string
    {
        return $this->urls->to('/'.self::PATH.'/'.self::token($booking->id, 'customer').($rest === '' ? '' : '/'.$rest), $booking->locale);
    }

    /** Where the site accepts or declines it, from the letter. */
    public function decide(Booking $booking): string
    {
        return SiteUrl::to($this->urls->to('/'.self::PATH.'/'.self::DECIDE.'/'.self::token($booking->id, 'decide'), $this->locales->default()));
    }

    public function find(string $token, string $for = 'customer'): ?Booking
    {
        if (preg_match('/^([0-9a-z]{26})-[0-9a-f]{32}$/', $token, $match) !== 1 || ! hash_equals(self::token($match[1], $for), $token)) {
            return null;
        }

        return Booking::query()->with(['service', 'staff', 'location'])->find($match[1]);
    }

    private static function token(string $id, string $for): string
    {
        return strtolower($id).'-'.substr(hash_hmac('sha256', "booking:{$for}:".strtolower($id), config()->string('app.key')), 0, 32);
    }
}
