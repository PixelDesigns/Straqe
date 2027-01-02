<?php

declare(strict_types=1);

namespace App\Booking;

use App\Core\Money\Price;
use App\Core\Payments\Gateways;
use App\Core\Settings\Settings;
use App\Core\System\Value;

/** What the site decided about the bookings. */
final readonly class BookingSettings
{
    /** The letters to the customer that can be switched off and written over. */
    public const array LETTERS = ['received', 'confirmed', 'cancelled', 'completed', 'reminder'];

    public function __construct(private Settings $settings, private Gateways $gateways) {}

    public static function define(Settings $settings): void
    {
        $weekday = [['09:00', '17:00']];
        $settings->define('booking.hours', ['mon' => $weekday, 'tue' => $weekday, 'wed' => $weekday, 'thu' => $weekday, 'fri' => $weekday]);
        $settings->define('booking.rules', []);
        $settings->define('booking.letters', []);
        $settings->define('booking.feed', '', encrypted: true, autoload: false);
    }

    /** @return array<string, list<array{string, string}>> */
    public function hours(): array
    {
        return Hours::clean($this->settings->get('booking.hours'));
    }

    /** @return array{currency: string, notify: string, cancel_hours: int, reminder_hours: int, choose_staff: bool, phone: string, wait: bool, gateways: list<string>, pay_minutes: int} */
    public function rules(): array
    {
        $rules = $this->settings->get('booking.rules');
        $rules = is_array($rules) ? $rules : [];
        $number = fn (string $key, int $default): int => is_int($rules[$key] ?? null) ? $rules[$key] : $default;

        $currency = Value::string($rules['currency'] ?? '');
        $phone = Value::string($rules['phone'] ?? '');

        return [
            'currency' => isset(Price::CURRENCIES[$currency]) ? $currency : 'HUF',
            'notify' => is_string($rules['notify'] ?? null) ? $rules['notify'] : '',
            // Until so many hours before it the customer can call it off or move it; 0: until it starts.
            'cancel_hours' => $number('cancel_hours', 24),
            // 0: no reminder.
            'reminder_hours' => $number('reminder_hours', 24),
            'choose_staff' => ($rules['choose_staff'] ?? true) === true,
            'phone' => in_array($phone, ['hidden', 'optional', 'required'], true) ? $phone : 'optional',
            'wait' => ($rules['wait'] ?? false) === true,
            'gateways' => array_values(array_filter(Value::strings($rules['gateways'] ?? null), fn (string $key): bool => isset(Gateways::ALL[$key]))),
            'pay_minutes' => $number('pay_minutes', 30),
        ];
    }

    public function currency(): string
    {
        return $this->rules()['currency'];
    }

    /** @return list<string> the providers that can be paid at */
    public function gateways(): array
    {
        $rules = $this->rules();
        $ready = $this->gateways->ready($rules['currency']);

        return $rules['gateways'] === [] ? $ready : array_values(array_intersect($ready, $rules['gateways']));
    }

    /** Who the site's own letters go to. */
    public function notify(): string
    {
        return $this->rules()['notify'] ?: $this->settings->string('mail.from_address');
    }

    /** @return array{enabled: bool, subject: string, body: string} what the site wrote; an empty text is the built-in one */
    public function letter(string $kind, string $locale): array
    {
        $letters = $this->settings->get('booking.letters');
        $letter = is_array($letters) && is_array($letters[$kind] ?? null) ? $letters[$kind] : [];
        $text = fn (string $key): string => Value::string(data_get($letter, [$key, $locale]));

        return ['enabled' => ($letter['enabled'] ?? $kind !== 'completed') === true, 'subject' => $text('subject'), 'body' => $text('body')];
    }

    public function zone(): string
    {
        return $this->settings->string('site.timezone');
    }
}
