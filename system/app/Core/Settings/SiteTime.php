<?php

declare(strict_types=1);

namespace App\Core\Settings;

use Carbon\CarbonImmutable;

/** Converts between UTC and the inputs of the admin, which show local time. */
final readonly class SiteTime
{
    /** The format of <input type="datetime-local">. */
    public const string INPUT_FORMAT = 'Y-m-d\TH:i';

    public function __construct(private Settings $settings) {}

    public function zone(): string
    {
        return $this->settings->string('site.timezone');
    }

    public function fromInput(string $value): CarbonImmutable
    {
        return CarbonImmutable::parse($value, $this->settings->string('site.timezone'))->utc();
    }

    public function toInput(string|\DateTimeInterface $value): string
    {
        return CarbonImmutable::parse($value, 'UTC')
            ->setTimezone($this->settings->string('site.timezone'))
            ->format(self::INPUT_FORMAT);
    }
}
