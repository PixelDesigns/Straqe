<?php

declare(strict_types=1);

namespace App\Core\Mail;

use App\Core\Settings\Settings;
use App\Core\System\Value;

/**
 * The look every outgoing mail shares (MENUS-FORMS.md 6.): the logo, the
 * colour of the buttons and the footer, from Settings → E-mail.
 */
final readonly class MailBrand
{
    public const string DEFAULT_COLOR = '#2f2f2f';

    public function __construct(private Settings $settings) {}

    public function name(): string
    {
        return $this->settings->string('site.name') ?: Value::string(config('app.name'));
    }

    public function color(): string
    {
        $color = $this->settings->string('mail.brand_color');

        return preg_match('/^#[0-9a-f]{6}$/i', $color) === 1 ? $color : self::DEFAULT_COLOR;
    }

    /** White or near black on the brand colour, whichever reads better. */
    public function textColor(): string
    {
        [$red, $green, $blue] = array_map(fn (string $part): int => (int) hexdec($part), str_split(substr($this->color(), 1), 2));

        return (0.299 * $red + 0.587 * $green + 0.114 * $blue) > 160 ? '#1a1a1a' : '#ffffff';
    }

    /** An absolute address: mail clients have no "current site". */
    public function logo(): string
    {
        $logo = $this->settings->string('mail.logo');

        return match (true) {
            str_starts_with($logo, 'https://') || str_starts_with($logo, 'http://') => $logo,
            str_starts_with($logo, '/') => rtrim(Value::string(config('app.url')), '/').$logo,
            default => '',
        };
    }

    public function footer(): string
    {
        return $this->settings->string('mail.footer') ?: '© '.date('Y').' '.$this->name();
    }

    public function url(): string
    {
        return rtrim(Value::string(config('app.url')), '/').'/';
    }
}
