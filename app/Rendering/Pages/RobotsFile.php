<?php

declare(strict_types=1);

namespace App\Rendering\Pages;

use App\Core\Settings\Settings;
use Illuminate\Support\Facades\File;

/**
 * public/robots.txt (FRONTEND.md 6.) as a file the web server hands out:
 * the sitemap's address, or "everything is off limits" while the site is
 * hidden. Written when the setting changes and after every update.
 */
final readonly class RobotsFile
{
    /**
     * Robots that collect for training AI models. Those of the AI search
     * engines (OAI-SearchBot, Claude-SearchBot, PerplexityBot) and of a user's
     * question (ChatGPT-User, Claude-User) stay allowed: the site can still be
     * found and cited there.
     */
    public const array TRAINING = ['GPTBot', 'ClaudeBot', 'Google-Extended', 'Applebot-Extended', 'CCBot', 'Meta-ExternalAgent'];

    public function __construct(private string $file, private SeoHead $seo, private Settings $settings) {}

    public function write(): void
    {
        if ($this->seo->hidden()) {
            $text = "User-agent: *\nDisallow: /\n";
        } else {
            $text = "User-agent: *\nDisallow:\n";

            if ($this->settings->get('seo.ai_training') === false) {
                $text .= "\n# AI-modellek tanítása tiltva (Beállítások → SEO)\n";

                foreach (self::TRAINING as $agent) {
                    $text .= "User-agent: {$agent}\nDisallow: /\n";
                }
            }

            $text .= "\nSitemap: ".$this->seo->absolute('/sitemap.xml')."\n";
        }

        if (! is_file($this->file) || File::get($this->file) !== $text) {
            File::put($this->file, $text);
        }
    }
}
