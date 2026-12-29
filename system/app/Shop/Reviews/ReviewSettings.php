<?php

declare(strict_types=1);

namespace App\Shop\Reviews;

use App\Core\Settings\Settings;

final readonly class ReviewSettings
{
    public const string KEY = 'shop.reviews';

    public const array DEFAULTS = ['enabled' => false, 'everyone' => false, 'photos' => true, 'publish_verified' => false, 'invite' => false, 'invite_days' => 7];

    public function __construct(private Settings $settings) {}

    public static function define(Settings $settings): void
    {
        $settings->define(self::KEY, self::DEFAULTS);
    }

    /** @return array{enabled: bool, everyone: bool, photos: bool, publish_verified: bool, invite: bool, invite_days: int} */
    public function all(): array
    {
        /** @var array{enabled: bool, everyone: bool, photos: bool, publish_verified: bool, invite: bool, invite_days: int} written by ShopSettingsController only */
        return [...self::DEFAULTS, ...(array) $this->settings->get(self::KEY)];
    }

    public function isEnabled(): bool
    {
        return $this->all()['enabled'];
    }

    /** Also who did not buy it here; otherwise only the buyers. */
    public function everyone(): bool
    {
        return $this->all()['everyone'];
    }

    public function photos(): bool
    {
        return $this->all()['photos'];
    }

    /** A verified review is shown without approval. */
    public function publishesVerified(): bool
    {
        return $this->all()['publish_verified'];
    }

    /** The checkout offers a letter about it. */
    public function invites(): bool
    {
        return $this->isEnabled() && $this->all()['invite'];
    }

    public function inviteDays(): int
    {
        return $this->all()['invite_days'];
    }
}
