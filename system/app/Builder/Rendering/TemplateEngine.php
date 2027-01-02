<?php

declare(strict_types=1);

namespace App\Builder\Rendering;

use App\Core\System\Value;
use RuntimeException;

/**
 * The template language of the elements (D-134): the small part of Liquid
 * the templates use, written here so that no outside library stands between
 * a page and its HTML. The same engine is in builder/template.ts; both run
 * the cases of tests/fixtures/builder-templates and the builder fixtures.
 *
 * What it knows:
 *   {{ path }}  {{ "text" }}  {{ path | default: "text" }}
 *   {% if a %} … {% elsif b %} … {% else %} … {% endif %}
 *   {% unless a %} … {% else %} … {% endunless %}
 *   {% for item in list %} … {% endfor %}   (forloop.index, index0, first, last, length)
 *   {% assign name = value %}   {% comment %} … {% endcomment %}
 *   conditions: a value alone (everything but nil and false is true, an
 *   empty text too), ==, !=, and between numbers <, >, <=, >=; "and" and
 *   "or" are read from the right like Liquid does: a or b and c is
 *   a or (b and c)
 *   values: a.b.c, "text", 'text', 12, true, false, nil; of a list also
 *   .size, .first and .last
 *   {%- and -%}, {{- and -}} take the white space beside them away
 *
 * Nothing else: no other tag or filter, no include. The values arrive
 * escaped (BlockRenderer), the engine prints them as they are.
 */
final class TemplateEngine implements TemplateRenderer
{
    /** A template may not run away with memory or time (spec 3.3). */
    private const int MAX_OUTPUT = 5_000_000;

    private const int MAX_TURNS = 100_000;

    private const string TOKEN = '~(\{\{-?.*?-?\}\}|\{%-?.*?-?%\})~s';

    private const string PART = '/\G[ \t\r\n]*(?:("[^"]*"|\'[^\']*\')|(-?[0-9]+(?:\.[0-9]+)?)(?![A-Za-z0-9_.])|(==|!=|<=|>=|<|>|\||:|=)|([A-Za-z_][A-Za-z0-9_]*(?:\.[A-Za-z0-9_]+)*))/';

    /** White space is the same few signs in both languages (PHP's and JavaScript's \s differ). */
    private const string SPACE = " \t\r\n";

    /** Words of Liquid this engine does not know: better told than silently read as a missing value. */
    private const array UNKNOWN_WORDS = ['contains', 'empty', 'blank'];

    /** @var array<string, list<array<string, mixed>>> parsed templates by their text */
    private array $parsed = [];

    private int $turns = 0;

    private int $length = 0;

    public function render(string $template, array $data): string
    {
        $nodes = $this->parsed[$template] ??= $this->parse($template);
        $this->turns = 0;
        $this->length = 0;

        return $this->draw($nodes, $data);
    }

    public function problem(string $template): ?string
    {
        try {
            $this->parsed[$template] ??= $this->parse($template);

            return null;
        } catch (RuntimeException $error) {
            return $error->getMessage();
        }
    }

    // --- Reading a template ---------------------------------------------------

    /** @return list<array<string, mixed>> */
    private function parse(string $template): array
    {
        /** @var list<string> $pieces */
        $pieces = preg_split(self::TOKEN, $template, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        $at = 0;
        $nodes = $this->block($pieces, $at, []);

        if ($at < count($pieces)) {
            throw new RuntimeException('A tag is closed that was not opened: '.trim($pieces[$at]));
        }

        return $nodes;
    }

    /**
     * The nodes up to one of the closing tags (left for the caller to read).
     *
     * @param  list<string>  $pieces  text at the even places, a tag or an output at the odd ones
     * @param  list<string>  $until
     * @return list<array<string, mixed>>
     */
    private function block(array $pieces, int &$at, array $until): array
    {
        $nodes = [];

        while ($at < count($pieces)) {
            $piece = $pieces[$at];

            if ($at % 2 === 0) {
                $text = $piece;

                // The dashes of the neighbours take the white space on their side.
                if ($at > 0 && preg_match('/-[%}]\}$/', $pieces[$at - 1]) === 1) {
                    $text = ltrim($text, self::SPACE);
                }

                if ($at + 1 < count($pieces) && preg_match('/^\{[{%]-/', $pieces[$at + 1]) === 1) {
                    $text = rtrim($text, self::SPACE);
                }

                if (str_contains($text, '{{') || str_contains($text, '{%')) {
                    throw new RuntimeException('A tag is not closed.');
                }

                if ($text !== '') {
                    $nodes[] = ['is' => 'text', 'text' => $text];
                }

                $at++;

                continue;
            }

            if (str_starts_with($piece, '{{')) {
                $nodes[] = ['is' => 'print', 'value' => $this->value(self::inner($piece))];
                $at++;

                continue;
            }

            [$tag, $rest] = self::tag($piece);

            if (in_array($tag, $until, true)) {
                return $nodes;
            }

            $at++;
            $nodes[] = match ($tag) {
                'if', 'unless' => $this->branches($pieces, $at, $tag, $rest),
                'for' => $this->loop($pieces, $at, $rest),
                'assign' => $this->assignment($rest),
                'comment' => $this->comment($pieces, $at),
                default => throw new RuntimeException(in_array($tag, ['else', 'elsif', 'endif', 'endunless', 'endfor', 'endcomment'], true)
                    ? "A tag is closed that was not opened: {$tag}"
                    : "The tag \"{$tag}\" is not supported."),
            };
        }

        if ($until !== []) {
            throw new RuntimeException('A tag is not closed: '.implode(' or ', $until).' is missing.');
        }

        return $nodes;
    }

    /** What stands between the braces. */
    private static function inner(string $piece): string
    {
        return trim((string) preg_replace('/^\{[{%]-?|-?[%}]\}$/', '', $piece), self::SPACE);
    }

    /**
     * The name of a tag and what follows it.
     *
     * @return array{0: string, 1: string}
     */
    private static function tag(string $piece): array
    {
        $inner = self::inner($piece);

        if (preg_match('/^([a-z]+)(?:[ \t\r\n]+(.*))?$/s', $inner, $match) !== 1) {
            throw new RuntimeException('A tag cannot be read: '.$inner);
        }

        $rest = $match[2] ?? '';

        if ($rest !== '' && in_array($match[1], ['else', 'endif', 'endunless', 'endfor', 'comment', 'endcomment'], true)) {
            throw new RuntimeException("Nothing may follow \"{$match[1]}\": {$rest}");
        }

        return [$match[1], $rest];
    }

    /**
     * @param  list<string>  $pieces
     * @return array<string, mixed>
     */
    private function branches(array $pieces, int &$at, string $tag, string $rest): array
    {
        $end = "end{$tag}";
        $condition = $this->condition($rest);
        $branches = [];
        $current = $tag === 'unless' ? ['not', $condition] : $condition;

        while (true) {
            $body = $this->block($pieces, $at, $tag === 'if' ? ['elsif', 'else', $end] : ['else', $end]);
            $branches[] = ['when' => $current, 'body' => $body];
            [$closing, $rest] = self::tag($pieces[$at]);
            $at++;

            if ($closing === $end) {
                return ['is' => 'if', 'branches' => $branches];
            }

            // After "else" nothing but the end may come.
            if ($current === null) {
                throw new RuntimeException("After \"else\" only {$end} may come.");
            }

            $current = $closing === 'elsif' ? $this->condition($rest) : null;
        }
    }

    /**
     * @param  list<string>  $pieces
     * @return array<string, mixed>
     */
    private function loop(array $pieces, int &$at, string $rest): array
    {
        $parts = $this->parts($rest);

        if (count($parts) !== 3 || $parts[0][0] !== 'word' || str_contains(Value::string($parts[0][1]), '.') || $parts[1] !== ['word', 'in'] || $parts[2][0] !== 'word') {
            throw new RuntimeException("A loop is written as \"for item in list\": {$rest}");
        }

        $body = $this->block($pieces, $at, ['endfor']);
        $at++;

        return ['is' => 'for', 'name' => Value::string($parts[0][1]), 'list' => $this->operand($parts[2]), 'body' => $body];
    }

    /** @return array<string, mixed> */
    private function assignment(string $rest): array
    {
        if (preg_match('/^([A-Za-z_][A-Za-z0-9_]*)[ \t\r\n]*=(?!=)[ \t\r\n]*(.+)$/s', $rest, $match) !== 1) {
            throw new RuntimeException("A value is set as \"assign name = value\": {$rest}");
        }

        return ['is' => 'assign', 'name' => $match[1], 'value' => $this->value($match[2])];
    }

    /**
     * @param  list<string>  $pieces
     * @return array<string, mixed>
     */
    private function comment(array $pieces, int &$at): array
    {
        // Nothing inside is read: it may hold half-written tags.
        for (; $at < count($pieces); $at++) {
            if ($at % 2 === 1 && preg_match('/^\{%-?[ \t\r\n]*endcomment[ \t\r\n]*-?%\}$/', $pieces[$at]) === 1) {
                $at++;

                return ['is' => 'text', 'text' => ''];
            }
        }

        throw new RuntimeException('A tag is not closed: endcomment is missing.');
    }

    /**
     * A condition: comparisons joined by "and" / "or", grouped from the right.
     *
     * @return list<mixed>
     */
    private function condition(string $text): array
    {
        $parts = $this->parts($text);
        $at = 0;
        $condition = $this->joined($parts, $at, $text);

        if ($at < count($parts)) {
            throw new RuntimeException("A condition cannot be read: {$text}");
        }

        return $condition;
    }

    /**
     * @param  list<array{0: string, 1: mixed}>  $parts
     * @return list<mixed>
     */
    private function joined(array $parts, int &$at, string $text): array
    {
        if (! isset($parts[$at])) {
            throw new RuntimeException("A condition is missing: {$text}");
        }

        $left = $this->operand($parts[$at++]);
        $comparison = ['true', $left];

        if (isset($parts[$at]) && $parts[$at][0] === 'sign' && in_array($parts[$at][1], ['==', '!=', '<', '>', '<=', '>='], true)) {
            $sign = Value::string($parts[$at++][1]);

            if (! isset($parts[$at])) {
                throw new RuntimeException("A condition cannot be read: {$text}");
            }

            $comparison = [$sign, $left, $this->operand($parts[$at++])];
        }

        if (isset($parts[$at]) && $parts[$at][0] === 'word' && in_array($parts[$at][1], ['and', 'or'], true)) {
            $word = Value::string($parts[$at++][1]);

            return [$word, $comparison, $this->joined($parts, $at, $text)];
        }

        return $comparison;
    }

    /**
     * A value to print or to set: an operand, and "default" after it if asked.
     *
     * @return array{operand: list<mixed>, default: list<mixed>|null}
     */
    private function value(string $text): array
    {
        $parts = $this->parts($text);

        if ($parts === []) {
            throw new RuntimeException('An output is empty.');
        }

        $value = ['operand' => $this->operand($parts[0]), 'default' => null];

        if (count($parts) === 1) {
            return $value;
        }

        if (count($parts) !== 5 || $parts[1] !== ['sign', '|'] || $parts[2][0] !== 'word' || ! is_string($parts[2][1]) || $parts[3] !== ['sign', ':']) {
            throw new RuntimeException("A value cannot be read: {$text}");
        }

        if ($parts[2][1] !== 'default') {
            throw new RuntimeException("The filter \"{$parts[2][1]}\" is not supported.");
        }

        return [...$value, 'default' => $this->operand($parts[4])];
    }

    /**
     * @param  array{0: string, 1: mixed}  $part
     * @return list<mixed>
     */
    private function operand(array $part): array
    {
        return match (true) {
            $part[0] === 'text', $part[0] === 'number' => ['fixed', $part[1]],
            $part[0] !== 'word' => throw new RuntimeException('A value is expected, not "'.Value::string($part[1]).'".'),
            $part[1] === 'true' => ['fixed', true],
            $part[1] === 'false' => ['fixed', false],
            in_array($part[1], ['nil', 'null'], true) => ['fixed', null],
            in_array($part[1], [...self::UNKNOWN_WORDS, 'and', 'or', 'in'], true) => throw new RuntimeException("\"{$part[1]}\" is not supported here."),
            default => ['path', explode('.', Value::string($part[1]))],
        };
    }

    /**
     * The words of a tag: texts in quotes, numbers, signs and names.
     *
     * @return list<array{0: string, 1: mixed}>
     */
    private function parts(string $text): array
    {
        $parts = [];
        $at = 0;
        $text = rtrim($text, self::SPACE);

        while ($at < strlen($text)) {
            // Every group is there, null where it did not take part.
            if (preg_match(self::PART, $text, $match, PREG_UNMATCHED_AS_NULL, $at) !== 1) {
                throw new RuntimeException('This cannot be read: '.ltrim(substr($text, $at), self::SPACE));
            }

            $at += strlen($match[0]);
            $parts[] = match (true) {
                $match[1] !== null => ['text', substr($match[1], 1, -1)],
                $match[2] !== null => ['number', str_contains($match[2], '.') ? (float) $match[2] : (int) $match[2]],
                $match[3] !== null => ['sign', $match[3]],
                default => ['word', $match[4] ?? ''],
            };
        }

        return $parts;
    }

    // --- Drawing ----------------------------------------------------------------

    /**
     * @param  list<array<string, mixed>>  $nodes
     * @param  array<string, mixed>  $names  every value by its name; a loop and "assign" write into it
     */
    private function draw(array $nodes, array &$names): string
    {
        $html = '';

        /** @var array{is: string, text: string, name: string, value: array{operand: list<mixed>, default: list<mixed>|null}, list: list<mixed>, body: list<array<string, mixed>>, branches: list<array{when: list<mixed>|null, body: list<array<string, mixed>>}>} $node what its kind needs of these (parse) */
        foreach ($nodes as $node) {
            $piece = match ($node['is']) {
                'text' => $node['text'],
                'print' => self::text($this->valueOf($node['value'], $names)),
                'if' => $this->chosen($node['branches'], $names),
                'for' => $this->repeated($node, $names),
                default => $this->set($node, $names),
            };

            $this->length += strlen($piece);

            if ($this->length > self::MAX_OUTPUT) {
                throw new RuntimeException('The template writes too much.');
            }

            $html .= $piece;
        }

        return $html;
    }

    /**
     * @param  list<array{when: list<mixed>|null, body: list<array<string, mixed>>}>  $branches
     * @param  array<string, mixed>  $names
     */
    private function chosen(array $branches, array &$names): string
    {
        foreach ($branches as $branch) {
            if ($branch['when'] === null || $this->holds($branch['when'], $names)) {
                // What it wrote is counted by the caller, once.
                $before = $this->length;
                $html = $this->draw($branch['body'], $names);
                $this->length = $before;

                return $html;
            }
        }

        return '';
    }

    /**
     * @param  array{name: string, list: list<mixed>, body: list<array<string, mixed>>, ...}  $node
     * @param  array<string, mixed>  $names
     */
    private function repeated(array $node, array &$names): string
    {
        $list = $this->read($node['list'], $names);

        if (! is_array($list) || ! array_is_list($list) || $list === []) {
            return '';
        }

        $name = $node['name'];
        // The loop's own names are there only inside it; what "assign" sets stays.
        $kept = [array_key_exists($name, $names), $names[$name] ?? null, array_key_exists('forloop', $names), $names['forloop'] ?? null];
        $count = count($list);
        $before = $this->length;
        $html = '';

        foreach ($list as $index => $item) {
            if (++$this->turns > self::MAX_TURNS) {
                throw new RuntimeException('The template repeats too many times.');
            }

            $names[$name] = $item;
            $names['forloop'] = ['index' => $index + 1, 'index0' => $index, 'first' => $index === 0, 'last' => $index === $count - 1, 'length' => $count];
            $html .= $this->draw($node['body'], $names);
        }

        $this->length = $before;

        foreach ([[$name, $kept[0], $kept[1]], ['forloop', $kept[2], $kept[3]]] as [$key, $was, $value]) {
            if ($was) {
                $names[$key] = $value;
            } else {
                unset($names[$key]);
            }
        }

        return $html;
    }

    /**
     * @param  array{name: string, value: array{operand: list<mixed>, default: list<mixed>|null}, ...}  $node
     * @param  array<string, mixed>  $names
     */
    private function set(array $node, array &$names): string
    {
        $names[$node['name']] = $this->valueOf($node['value'], $names);

        return '';
    }

    /**
     * @param  list<mixed>  $condition
     * @param  array<string, mixed>  $names
     */
    private function holds(array $condition, array $names): bool
    {
        /** @var array{string, list<mixed>, list<mixed>} $condition its parts are conditions or values again */
        return match ($condition[0]) {
            'true' => self::isTrue($this->read($condition[1], $names)),
            '==' => self::same($this->read($condition[1], $names), $this->read($condition[2], $names)),
            '!=' => ! self::same($this->read($condition[1], $names), $this->read($condition[2], $names)),
            '<', '>', '<=', '>=' => self::ordered($condition[0], $this->read($condition[1], $names), $this->read($condition[2], $names)),
            'and' => $this->holds($condition[1], $names) && $this->holds($condition[2], $names),
            'or' => $this->holds($condition[1], $names) || $this->holds($condition[2], $names),
            'not' => ! $this->holds($condition[1], $names),
            default => false,
        };
    }

    /**
     * @param  array{operand: list<mixed>, default: list<mixed>|null}  $value
     * @param  array<string, mixed>  $names
     */
    private function valueOf(array $value, array $names): mixed
    {
        $found = $this->read($value['operand'], $names);

        // Like Liquid's "default": for nil, false, an empty text and an empty list.
        return $value['default'] !== null && ($found === null || $found === false || $found === '' || $found === [])
            ? $this->read($value['default'], $names)
            : $found;
    }

    /**
     * @param  list<mixed>  $operand
     * @param  array<string, mixed>  $names
     */
    private function read(array $operand, array $names): mixed
    {
        if ($operand[0] === 'fixed') {
            return $operand[1];
        }

        $found = $names;

        /** @var list<string> $path */
        $path = $operand[1];

        foreach ($path as $depth => $key) {
            if (is_array($found) && ! array_is_list($found)) {
                $found = $found[$key] ?? null;
            } elseif ($depth > 0 && is_array($found)) {
                // What a list can tell of itself.
                $found = match ($key) {
                    'size' => count($found),
                    'first' => $found[0] ?? null,
                    'last' => $found === [] ? null : $found[count($found) - 1],
                    default => null,
                };
            } else {
                return null;
            }

            if ($found === null) {
                return null;
            }
        }

        return $found;
    }

    private static function isTrue(mixed $value): bool
    {
        return $value !== null && $value !== false;
    }

    /** Only the same kind can be the same: 3 is not "3", nil is not "". */
    private static function same(mixed $left, mixed $right): bool
    {
        return match (true) {
            $left === null || $right === null => $left === $right,
            is_bool($left) || is_bool($right) => $left === $right,
            (is_int($left) || is_float($left)) && (is_int($right) || is_float($right)) => $left == $right,
            is_string($left) && is_string($right) => $left === $right,
            default => false,
        };
    }

    /** Smaller and greater are for numbers; anything else is neither. */
    private static function ordered(string $sign, mixed $left, mixed $right): bool
    {
        if (! (is_int($left) || is_float($left)) || ! (is_int($right) || is_float($right))) {
            return false;
        }

        return match ($sign) {
            '<' => $left < $right,
            '>' => $left > $right,
            '<=' => $left <= $right,
            default => $left >= $right,
        };
    }

    private static function text(mixed $value): string
    {
        return match (true) {
            is_string($value) => $value,
            $value === null => '',
            is_bool($value) => $value ? 'true' : 'false',
            is_int($value) => (string) $value,
            // The way JavaScript writes a number: 2 for 2.0, the shortest form otherwise.
            is_float($value) => match (true) {
                ! is_finite($value) => '',
                floor($value) === $value && abs($value) < 1e15 => (string) (int) $value,
                default => (string) json_encode($value),
            },
            is_array($value) && array_is_list($value) => implode('', array_map(self::text(...), $value)),
            default => '',
        };
    }
}
