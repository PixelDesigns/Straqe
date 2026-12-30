<?php

declare(strict_types=1);

namespace App\Rendering\Pages;

use App\Content\Conditions\Conditions;
use App\Rendering\Consent\CustomCode;

/**
 * What the page settings (PageSettings, D-166) add around the content, and
 * what the frame has to know of the conditions on the page.
 */
final readonly class PageExtras
{
    /**
     * @param  string  $css  the background and the page's own CSS, after every other style
     * @param  list<array<string, string>>  $code  the scripts of the template and of the page: head, body, end, run
     * @param  string  $nav  the dots that lead through the sections (OnePageNav)
     * @param  bool  $isPersonal  drawn for one visitor: never stored
     * @param  bool  $asksTablet  a condition looks at the system: an iPad has to say it is one
     * @param  bool  $asksConsent  a condition looks at the cookie choice: drawn again after it
     */
    public function __construct(
        public string $css = '',
        public array $code = [],
        public string $nav = '',
        public bool $isPersonal = false,
        public bool $asksTablet = false,
        public bool $asksConsent = false,
        /** "light" or "dark": the page is always so (DarkMode). */
        public string $theme = '',
    ) {}

    /**
     * @param  array<string, mixed>  $template  the settings of the template it is drawn with
     * @param  array<string, mixed>  $page  its own
     * @param  list<string>  $kinds  of the conditions on the page
     * @param  list<array<string, string>>  $scripts  of the Code elements (ElementCode), after what the page loads for them
     */
    public static function of(array $template, array $page, string $nav = '', array $kinds = [], array $scripts = []): self
    {
        $css = '';
        $code = [];
        $background = $page['background'] ?? $template['background'] ?? null;

        if (is_string($background)) {
            $css .= "body{background-color:{$background}}";
        }

        foreach ([$template, $page] as $settings) {
            /** @var array<string, string> $own */
            $own = is_array($settings['code'] ?? null) ? $settings['code'] : [];
            $css .= isset($own['css']) ? ($css === '' ? '' : "\n").$own['css'] : '';

            if (array_diff_key($own, ['css' => true, 'run' => true]) !== []) {
                $code[] = $own;
            }
        }

        return new self($css, [...$code, ...$scripts], $nav, array_intersect($kinds, Conditions::PERSONAL) !== [], in_array('system', $kinds, true), in_array('consent', $kinds, true), is_string($theme = $page['theme'] ?? $template['theme'] ?? null) ? $theme : '');
    }

    /**
     * @param  string  $html  of the whole page: a YouTube video behind a box starts by itself only after consent
     * @return list<string> what its scripts wait for: the cookie banner has to ask for these too
     */
    public function waitsFor(string $html = ''): array
    {
        // A condition on the choice needs the choice to be offered.
        $waits = $this->asksConsent ? ['statistics', 'marketing'] : array_column($this->code, 'run');

        if (str_contains($html, 'data-cms-bgtube')) {
            $waits[] = 'marketing';
        }

        return array_values(array_unique(array_filter($waits, fn (string $run): bool => $run !== 'necessary')));
    }

    /** The address of a module's page may be a secret (an order): no code of others runs there (D-146). */
    public function withoutScripts(): self
    {
        return new self($this->css, [], $this->nav, $this->isPersonal, $this->asksTablet, $this->asksConsent, $this->theme);
    }

    public static function navCss(): string
    {
        return trim((string) file_get_contents(resource_path('builder/one-page.css')));
    }

    /** @param 'head'|'body'|'end' $place the code of a place, its scripts held back until consent (CustomCode) */
    public function codeAt(string $place): string
    {
        $html = '';

        foreach ($this->code as $own) {
            $text = $own[$place] ?? '';
            $run = $own['run'] ?? 'marketing';
            $html .= $text === '' ? '' : ($run === 'necessary' ? $text : CustomCode::gated(['code' => $text, 'category' => $run]))."\n";
        }

        return $html;
    }
}
