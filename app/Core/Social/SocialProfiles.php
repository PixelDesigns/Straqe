<?php

declare(strict_types=1);

namespace App\Core\Social;

use App\Core\Settings\Settings;

/** The site's social profiles (Settings → Social profiles), in their order. */
final readonly class SocialProfiles
{
    public function __construct(private Settings $settings) {}

    /** @return list<array{network: string, url: string}> */
    public function all(): array
    {
        $profiles = [];

        foreach ((array) $this->settings->get('social.profiles') as $profile) {
            $network = is_array($profile) ? ($profile['network'] ?? null) : null;
            $url = is_array($profile) ? ($profile['url'] ?? null) : null;

            if (is_string($network) && isset(SocialNetworks::NETWORKS[$network]) && is_string($url) && str_starts_with($url, 'https://')) {
                $profiles[] = ['network' => $network, 'url' => $url];
            }
        }

        return $profiles;
    }

    /** @return list<string> for schema.org "sameAs" */
    public function urls(): array
    {
        return array_column($this->all(), 'url');
    }
}
