<?php

declare(strict_types=1);

namespace App\Builder\Dark;

/**
 * Puts the dark twin of every rule right after it (D-174): the colors of the
 * design, of the elements, of the modules and of the custom CSS alike. The
 * twin counts only while <html> has the class "cms-dark" and is exactly as
 * strong as its rule, so whatever comes later still wins, in both modes. The
 * same as resources/js/builder/darkCss.ts.
 */
final readonly class DarkCss
{
    public const string DARK = '.cms-dark';

    private const string TOKEN = '/(?<![\w-])(?:#[0-9a-f]{3,8}(?![\w-])|rgba?\([^()]*\)|(?:white|black)(?![\w-])|var\(--color-[a-z0-9-]+\))/i';

    /** Rules inside these have a dark twin too; any other at-rule is left as it is. */
    private const string GROUPS = '/^@(?:media|supports|container|layer|starting-style)\b/i';

    /** Classes that stand on <html>, like the one of the dark mode. */
    private const string ON_ROOT = '/^(?::where\(\.cms-(?:scrolled|anim|theme)[^)]*\)|\.cms-(?:scrolled|anim|theme)(?![\w-])|:root|html(?![\w-]))/';

    /** Of a style attribute: what is written or drawn, not what lies behind it. */
    private const string INLINE = '/((?:^|;)(?:color|--b-hl(?:-b)?|--b-line|--b-audio-accent|--cn-accent|--doc-accent|--ev-accent|--ch-[12]):)(#[0-9a-f]{3,8}|rgba?\([^()]*\)|black)(?=;|$)/i';

    /**
     * @param  array<string, string>  $colors  of the design, by key
     * @param  array<string, string>  $own  their dark ones where somebody gave one
     */
    public function __construct(private array $colors = [], private array $own = []) {}

    public function apply(string $css): string
    {
        $out = '';
        $at = 0;
        $length = strlen($css);

        while ($at < $length) {
            $open = self::next($css, $at, '{;}');

            // The rest: a comment, a space, an end without a beginning.
            if ($open === null) {
                break;
            }

            if ($css[$open] !== '{') {
                $out .= substr($css, $at, $open + 1 - $at);
                $at = $open + 1;

                continue;
            }

            $close = self::closing($css, $open);

            if ($close === null) {
                break;
            }

            $head = substr($css, $at, $open - $at);
            $body = substr($css, $open + 1, $close - $open - 1);
            $name = trim((string) preg_replace('#/\*.*?\*/#s', '', $head));

            if (str_starts_with($name, '@')) {
                $isGroup = preg_match(self::GROUPS, $name) === 1 && preg_match('/\bprint\b|forced-colors|prefers-color-scheme/i', $name) !== 1;
                $out .= $head.'{'.($isGroup ? $this->apply($body) : $body).'}';
            } else {
                $out .= $head.'{'.$body.'}'.$this->twin($name, $body);
            }

            $at = $close + 1;
        }

        return $out.substr($css, $at);
    }

    /**
     * The letters and lines an element colors by its own setting stand in
     * its style attribute, where no second rule fits: light-dark() gives both.
     */
    public function inline(string $html): string
    {
        return (string) preg_replace_callback('/(<[a-z][^<>]*? style=")([^"]*)"/', function (array $match): string {
            $style = preg_match('/background|-bg:/', $match[2]) === 1 ? $match[2] : (string) preg_replace_callback(self::INLINE, function (array $found): string {
                $dark = DarkColor::text($found[2]);

                return $dark === null || $dark === DarkColor::plain($found[2]) ? $found[0] : "{$found[1]}light-dark({$found[2]},{$dark})";
            }, $match[2]);

            return $match[1].$style.'"';
        }, $html);
    }

    /** The dark twin of a color of the design: the given one, or made from it. */
    public function colorOf(string $key): ?string
    {
        return $this->own[$key] ?? (isset($this->colors[$key]) ? DarkColor::general($this->colors[$key]) : null);
    }

    private function twin(string $selectors, string $body): string
    {
        // Rules inside a rule are left alone, and so is what is about the dark mode already.
        if (str_contains($body, '{') || str_contains($selectors, self::DARK) || str_contains($selectors, '::view-transition')) {
            return '';
        }

        $declarations = [];

        foreach (self::split($body, ';') as $declaration) {
            $colon = strpos($declaration, ':');

            if ($colon !== false) {
                $name = trim((string) preg_replace('#/\*.*?\*/#s', '', substr($declaration, 0, $colon)));
                $declarations[] = [str_starts_with($name, '--') ? $name : strtolower($name), trim(substr($declaration, $colon + 1))];
            }
        }

        $onOwn = $this->standsOnItsOwn($declarations);
        $changed = [];

        foreach ($declarations as [$name, $value]) {
            [$to, $dark] = $this->declaration($name, $value, $onOwn);

            if ($to === null) {
                continue;
            }

            if ($dark === null) {
                unset($changed[$to]);
            } else {
                $changed[$to] = $dark;
            }
        }

        if ($changed === []) {
            return '';
        }

        $css = implode(';', array_map(fn (string $name, string $value): string => "{$name}:{$value}", array_keys($changed), $changed));

        return implode(',', array_map(self::inDark(...), self::split($selectors, ','))).'{'.$css.'}';
    }

    private static function inDark(string $selector): string
    {
        $selector = trim($selector);

        // The class is on <html> itself: beside the others there, not above them.
        return preg_match(self::ON_ROOT, $selector, $match) === 1
            ? $match[0].':where('.self::DARK.')'.substr($selector, strlen($match[0]))
            : ':where('.self::DARK.') '.$selector;
    }

    /** @param  list<array{0: string, 1: string}>  $declarations */
    private function standsOnItsOwn(array $declarations): bool
    {
        $own = false;

        foreach ($declarations as [$name, $value]) {
            if ($name === 'background-image' || $name === 'background') {
                if (preg_match('/url\(|gradient\(/i', $value) === 1) {
                    return true;
                }
            }

            if ($name === 'background-color' || $name === 'background') {
                $own = preg_match(self::TOKEN, $value, $match) === 1 && DarkColor::isOwnSurface($this->light($match[0]));
            }
        }

        return $own;
    }

    /** @return array{0: string|null, 1: string|null} the property its dark one goes to, and the value where it differs */
    private function declaration(string $name, string $value, bool $onOwn): array
    {
        if (str_starts_with($name, '--')) {
            // The design's own colors: each by its key.
            if (str_starts_with($name, '--color-') && isset($this->own[substr($name, 8)])) {
                return [$name, $this->own[substr($name, 8)]];
            }

            $dark = preg_match(self::TOKEN, $value, $match) === 1 && $match[0] === $value && ! str_starts_with($value, 'var(') ? DarkColor::general($value) : null;

            return [$name, $dark === null || $dark === DarkColor::plain($value) ? null : $dark];
        }

        [$to, $use] = match (true) {
            in_array($name, ['color', 'fill', 'stroke', 'caret-color', '-webkit-text-fill-color', 'text-decoration-color'], true) => [$name, 'text'],
            $name === 'text-decoration' => ['text-decoration-color', 'text'],
            $name === 'background-color' => [$name, 'surface'],
            $name === 'background' || $name === 'background-image' => [preg_match('/gradient\(/i', $value) === 1 ? 'background-image' : 'background-color', 'surface'],
            preg_match('/^(?:border(?:-(?:top|right|bottom|left|block|inline)(?:-(?:start|end))?)?|outline|column-rule)(?:-color)?$/', $name) === 1 => [str_ends_with($name, '-color') ? $name : $name.'-color', 'line'],
            default => [null, ''],
        };

        // A picture is what it is, and so is the shade over it.
        if ($to === null || stripos($value, 'url(') !== false) {
            return [$to === 'background-image' ? null : $to, null];
        }

        $isChanged = false;
        $important = preg_match('/!\s*important\s*$/i', $value) === 1 ? '!important' : '';
        $value = $important === '' ? $value : (string) preg_replace('/\s*!\s*important\s*$/i', '', $value);
        $dark = (string) preg_replace_callback(self::TOKEN, function (array $match) use ($use, $onOwn, &$isChanged): string {
            $token = $match[0];
            $light = $this->light($token);
            $plain = DarkColor::plain($light);
            $target = match (true) {
                $use === 'text' => $onOwn ? $plain : DarkColor::text($light),
                $use === 'surface' => DarkColor::surface($light),
                default => DarkColor::general($light),
            };

            if (str_starts_with($token, 'var(')) {
                $key = substr($token, 12, -1);
                // What somebody chose is meant for everything; otherwise only where the variable would be wrong.
                $target = isset($this->own[$key]) || $target === null || $target === $this->colorOf($key) ? $token : $target;
            } elseif ($target === null || $target === $plain) {
                $target = $token;
            }

            $isChanged = $isChanged || $target !== $token;

            return $target;
        }, $value);

        if (! $isChanged) {
            return [$to, null];
        }

        // Of a shorthand only its color: a "border-top:0" after it in the same rule still counts.
        return [$to, ($to === $name || $to === 'background-image' ? $dark : self::colorPart($dark)).$important];
    }

    /** The color of a shorthand where it is more than one word: "1px solid var(--x,#eee)". */
    private static function colorPart(string $value): string
    {
        $words = array_values(array_filter(self::split($value, ' '), fn (string $word): bool => preg_match('/^(?:#|rgba?\(|white|black|var\(|color-mix\()/i', $word) === 1));

        return $words[array_key_last($words) ?? 0] ?? $value;
    }

    /** A color of the design by its value in the light mode. */
    private function light(string $token): string
    {
        return str_starts_with($token, 'var(') ? ($this->colors[substr($token, 12, -1)] ?? $token) : $token;
    }

    /** @return list<string> the parts between a sign, not looking into brackets and quotes */
    private static function split(string $text, string $sign): array
    {
        $parts = [];
        $at = 0;

        while (($next = self::next($text, $at, $sign)) !== null) {
            $parts[] = substr($text, $at, $next - $at);
            $at = $next + 1;
        }

        $parts[] = substr($text, $at);

        return array_values(array_filter($parts, fn (string $part): bool => trim($part) !== ''));
    }

    private static function closing(string $css, int $open): ?int
    {
        $depth = 0;
        $at = $open;

        while (($next = self::next($css, $at, '{}')) !== null) {
            $depth += $css[$next] === '{' ? 1 : -1;

            if ($depth === 0) {
                return $next;
            }

            $at = $next + 1;
        }

        return null;
    }

    /** Where one of the signs is next, outside of comments, quotes and round brackets. */
    private static function next(string $text, int $at, string $signs): ?int
    {
        $length = strlen($text);

        while (($at += strcspn($text, $signs.'"\'(/\\', $at)) < $length) {
            $char = $text[$at];

            if (str_contains($signs, $char)) {
                return $at;
            }

            $end = match (true) {
                $char === '\\' => $at + 2,
                $char === '/' => ($text[$at + 1] ?? '') === '*' ? self::after($text, '*/', $at + 2) : $at + 1,
                $char === '(' => self::bracket($text, $at),
                default => self::quote($text, $at),
            };

            if ($end >= $length) {
                return null;
            }

            $at = $end;
        }

        return null;
    }

    private static function bracket(string $text, int $at): int
    {
        // An address without quotes may hold anything.
        if ($at >= 3 && strtolower(substr($text, $at - 3, 3)) === 'url' && ! in_array($text[$at + 1] ?? '', ['"', "'"], true)) {
            return self::after($text, ')', $at);
        }

        $end = self::next($text, $at + 1, ')');

        return $end === null ? strlen($text) : $end + 1;
    }

    private static function quote(string $text, int $at): int
    {
        $sign = $text[$at];

        for ($end = $at + 1, $length = strlen($text); $end < $length; $end++) {
            if ($text[$end] === '\\') {
                $end++;
            } elseif ($text[$end] === $sign) {
                return $end + 1;
            }
        }

        return $length;
    }

    private static function after(string $text, string $sign, int $at): int
    {
        $end = strpos($text, $sign, $at);

        return $end === false ? strlen($text) : $end + strlen($sign);
    }
}
