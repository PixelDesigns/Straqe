<?php

declare(strict_types=1);

namespace App\Builder\Dark;

use App\Builder\Design\DesignSystem;
use App\Builder\Elements\ElementRegistry;
use App\Builder\Rendering\BlockRenderer;
use App\Builder\Rendering\RenderContext;
use App\Core\Modules\Modules;
use App\Core\System\Value;

/**
 * The dark look of a page (D-174): what goes into its head, and its styles
 * with their dark twins. The stored page is the same for everybody: a small
 * script in the head puts the class on <html> before anything is drawn.
 */
final readonly class DarkMode
{
    public const string MODULE = 'dark-mode';

    /** What a page may ask for itself, whatever the visitor chose. */
    public const array PAGE = ['light', 'dark'];

    /** The page behind everything where the design gives none: what white and black become. */
    private const string PAGE_CSS = ':where(.cms-dark){color-scheme:dark}:where(.cms-dark) body{background-color:#161616;color:#ebebeb}';

    private const string FADE = '@media (prefers-reduced-motion:no-preference){.cms-fade,.cms-fade *{transition:background-color .25s,border-color .25s,color .25s,fill .25s!important}}';

    private const string FLOAT = '.cms-theme-float{position:fixed;z-index:90;right:1rem;bottom:1rem;border-radius:999px;background:#fff;color:#1f1f1f;box-shadow:0 2px 12px rgba(0,0,0,.25)}.cms-theme-float[data-side=left]{right:auto;left:1rem}';

    public function __construct(private Modules $modules, private DesignSystem $design, private ElementRegistry $elements, private BlockRenderer $renderer) {}

    public function isOn(): bool
    {
        return $this->modules->isEnabled(self::MODULE);
    }

    /**
     * What the layout puts into the page, or null for one that is always light.
     *
     * @param  string  $own  what the page asks for itself: "light", "dark" or ""
     * @return array{class: string, first: string, last: string, script: string, start: string, from: int, to: int, switch: string}|null
     */
    public function page(string $own, string $locale): ?array
    {
        if ($own === 'light' || ! $this->isOn()) {
            return null;
        }

        $settings = self::settings($this->design->get()['dark']);
        $isFixed = $own === 'dark';
        $switch = $isFixed || $settings['corner'] === '' ? '' : $this->floating($settings['corner'], $locale);
        $dim = (int) $settings['dim'];

        return [
            'class' => $isFixed || $settings['start'] === 'dark' ? 'cms-dark' : '',
            'first' => self::PAGE_CSS.self::FADE.($dim === 0 ? '' : ':where(.cms-dark) :where(img,video):not(.b-logo-img){filter:brightness('.(100 - $dim).'%)}')
                .($switch === '' ? '' : self::FLOAT.($this->elements->find('theme-switch')->css ?? '')),
            // After the design: what is chosen here is the last word.
            'last' => implode('', array_map(
                fn (string $name, string $property): string => $settings[$name] === '' ? '' : ":where(.cms-dark) body{{$property}:{$settings[$name]}}",
                ['background', 'text'], ['background-color', 'color'],
            )),
            'script' => $isFixed ? '' : trim((string) file_get_contents(resource_path('builder/scripts/theme.js'))),
            'start' => $settings['start'],
            'from' => $settings['from'],
            'to' => $settings['to'],
            'switch' => $switch,
        ];
    }

    /** The styles in a page's HTML with their dark twins; scripts are left as they are. */
    public function styles(string $html): string
    {
        $css = $this->converter();

        $html = (string) preg_replace_callback('#<script\b.*?</script>|(<style\b[^>]*>)(.*?)</style>#s', fn (array $match): string => isset($match[2]) ? $match[1].$css->apply($match[2]).'</style>' : $match[0], $html);

        return $css->inline($html);
    }

    public function css(string $css): string
    {
        return $this->converter()->apply($css);
    }

    /**
     * What is set on the Design page, with what a new site starts with.
     *
     * @param  array<mixed>  $dark
     * @return array{start: string, from: int, to: int, dim: string, corner: string, background: string, text: string}
     */
    public static function settings(array $dark): array
    {
        $choice = fn (string $key, string ...$options): string => array_find($options, fn (string $option): bool => $option === ($dark[$key] ?? null)) ?? $options[0];
        $hour = fn (string $key, int $default): int => is_int($dark[$key] ?? null) && $dark[$key] >= 0 && $dark[$key] <= 23 ? $dark[$key] : $default;
        $color = fn (string $key): string => is_string($dark[$key] ?? null) && DarkColor::plain($dark[$key]) !== null ? trim($dark[$key]) : '';

        return [
            // The visitor's device decides, or it is one of the two, or dark by the visitor's clock.
            'start' => $choice('start', 'system', 'light', 'dark', 'evening'),
            'from' => $hour('from', 20),
            'to' => $hour('to', 7),
            'dim' => $choice('dim', '0', '10', '20', '30'),
            'corner' => $choice('corner', '', 'right', 'left'),
            'background' => $color('background'),
            'text' => $color('text'),
        ];
    }

    private function floating(string $corner, string $locale): string
    {
        return '<div class="cms-theme-float" data-side="'.$corner.'">'.$this->renderer->render([['id' => 'cmstheme', 'type' => 'theme-switch', 'settings' => []]], new RenderContext([], locale: $locale)).'</div>';
    }

    private function converter(): DarkCss
    {
        $colors = $own = [];

        foreach ($this->design->get()['colors'] as $color) {
            $key = Value::string($color['key'] ?? '');
            $colors[$key] = Value::string($color['value'] ?? '');

            if (is_string($color['dark'] ?? null) && $color['dark'] !== '') {
                $own[$key] = $color['dark'];
            }
        }

        return new DarkCss($colors, $own);
    }
}
