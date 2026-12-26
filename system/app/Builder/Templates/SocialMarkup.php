<?php

declare(strict_types=1);

namespace App\Builder\Templates;

use App\Builder\Rendering\Html;
use App\Core\Social\SocialNetworks;
use App\Core\Social\SocialProfiles;

/**
 * The list of the social icons element (ANALYTICS-GDPR.md 5.), drawn by the
 * server like the menus: the profiles of Settings → Social profiles, each
 * with its icon inline and its name (hidden or shown by the element).
 */
final readonly class SocialMarkup
{
    public function __construct(private SocialProfiles $profiles) {}

    public function render(): string
    {
        $profiles = $this->profiles->all();

        if ($profiles === []) {
            return '';
        }

        $html = '<ul class="b-social-list">';

        foreach ($profiles as $profile) {
            $network = $profile['network'];
            $html .= '<li class="b-social-item b-social-'.$network.'"><a class="b-social-link" href="'.Html::escape($profile['url']).'" target="_blank" rel="noopener me">'
                .SocialNetworks::icon($network)
                .'<span class="b-social-name">'.Html::escape(SocialNetworks::NETWORKS[$network]['label']).'</span></a></li>';
        }

        return $html.'</ul>';
    }
}
