<?php

declare(strict_types=1);

namespace App\Forms\Logic;

use App\Core\System\Value;

/**
 * The formula of a calculated field (M13.4): numbers, {field} values, the
 * four operations, brackets and min, max, round, floor, ceil, abs. Read by a
 * small parser of its own, never run as code (spec 10); the public page's
 * resources/forms/logic.cjs reads it the same way (tests/fixtures/forms).
 */
final class Formula
{
    private const array FUNCTIONS = ['min', 'max', 'round', 'floor', 'ceil', 'abs'];

    /** @var list<array{n?: float, f?: string, fn?: string, op?: string}> */
    private array $tokens = [];

    private int $pos = 0;

    private int $depth = 0;

    /** @return array<string, mixed>|null the tree, null when it is not a formula */
    public static function parse(string $text): ?array
    {
        $parser = new self;
        $offset = 0;

        while ($offset < strlen($text)) {
            if (trim(substr($text, $offset)) === '') {
                break;
            }

            if (preg_match('#\G\s*(?:(\d+(?:\.\d+)?)|\{([a-z][a-z0-9_]{0,39})\}|([a-z]+)|([-+*/(),]))#', $text, $match, 0, $offset) !== 1) {
                return null;
            }

            /** @var array<int, string> $match */
            $parser->tokens[] = match (true) {
                ($match[1] ?? '') !== '' => ['n' => (float) $match[1]],
                ($match[2] ?? '') !== '' => ['f' => $match[2]],
                ($match[3] ?? '') !== '' => ['fn' => $match[3]],
                default => ['op' => $match[4] ?? ''],
            };
            $offset += strlen($match[0]);
        }

        $tree = $parser->tokens === [] ? null : $parser->expression();

        return $tree !== null && $parser->pos === count($parser->tokens) ? $tree : null;
    }

    /** @return list<string> the fields it reads */
    public static function references(string $text): array
    {
        preg_match_all('/\{([a-z][a-z0-9_]{0,39})\}/', $text, $found);

        return array_values(array_unique($found[1]));
    }

    /** @param  array<string, float>  $values  a field not given counts as 0 */
    public static function calculate(string $text, array $values): float
    {
        $tree = self::parse($text);
        $result = $tree === null ? 0.0 : self::evaluate($tree, $values);

        return is_finite($result) ? self::round($result, 6) : 0.0;
    }

    /**
     * @param  array<string, mixed>  $tree
     * @param  array<string, float>  $values
     */
    private static function evaluate(array $tree, array $values): float
    {
        if (isset($tree['n'])) {
            return Value::float($tree['n']);
        }

        if (isset($tree['f'])) {
            return (float) ($values[Value::string($tree['f'])] ?? 0);
        }

        if (isset($tree['fn'])) {
            /** @var list<array<string, mixed>> $arguments */
            $arguments = $tree['args'];
            $args = array_map(fn (array $argument): float => self::evaluate($argument, $values), $arguments);

            return match ($tree['fn']) {
                'min' => $args === [] ? 0.0 : min(...$args),
                'max' => $args === [] ? 0.0 : max(...$args),
                'round' => self::round($args[0], (int) max(0, min(6, floor($args[1] ?? 0)))),
                'floor' => floor($args[0]),
                'ceil' => ceil($args[0]),
                default => abs($args[0]),
            };
        }

        /** @var array<string, mixed> $left */
        $left = $tree['a'];
        $a = self::evaluate($left, $values);

        if ($tree['op'] === 'neg') {
            return -$a;
        }

        /** @var array<string, mixed> $right */
        $right = $tree['b'];
        $b = self::evaluate($right, $values);

        return match ($tree['op']) {
            '+' => $a + $b,
            '-' => $a - $b,
            '*' => $a * $b,
            default => $b == 0 ? 0.0 : $a / $b,
        };
    }

    /** Half away from zero, like the browser's script (with the same nudge against 2.675 → 2.67). */
    private static function round(float $value, int $digits): float
    {
        $scale = 10 ** $digits;

        return round(($value + ($value >= 0 ? 1e-9 : -1e-9)) * $scale) / $scale;
    }

    /** @return array<string, mixed>|null */
    private function expression(): ?array
    {
        $left = $this->term();

        while ($left !== null && ($this->peek('+') || $this->peek('-'))) {
            $op = $this->tokens[$this->pos++]['op'] ?? '';
            $right = $this->term();

            if ($right === null) {
                return null;
            }

            $left = ['op' => $op, 'a' => $left, 'b' => $right];
        }

        return $left;
    }

    /** @return array<string, mixed>|null */
    private function term(): ?array
    {
        $left = $this->factor();

        while ($left !== null && ($this->peek('*') || $this->peek('/'))) {
            $op = $this->tokens[$this->pos++]['op'] ?? '';
            $right = $this->factor();

            if ($right === null) {
                return null;
            }

            $left = ['op' => $op, 'a' => $left, 'b' => $right];
        }

        return $left;
    }

    /** @return array<string, mixed>|null */
    private function factor(): ?array
    {
        $token = $this->tokens[$this->pos] ?? null;

        if ($token === null || ++$this->depth > 50) {
            return null;
        }

        $this->pos++;

        if (isset($token['n'])) {
            return ['n' => $token['n']];
        }

        if (isset($token['f'])) {
            return ['f' => $token['f']];
        }

        if (($token['op'] ?? null) === '-') {
            $inner = $this->factor();

            return $inner === null ? null : ['op' => 'neg', 'a' => $inner];
        }

        if (($token['op'] ?? null) === '(') {
            $inner = $this->expression();

            if ($inner === null || ! $this->peek(')')) {
                return null;
            }

            $this->pos++;

            return $inner;
        }

        if (isset($token['fn']) && in_array($token['fn'], self::FUNCTIONS, true) && $this->peek('(')) {
            $this->pos++;
            $args = [];

            if (! $this->peek(')')) {
                do {
                    $argument = $this->expression();

                    if ($argument === null) {
                        return null;
                    }

                    $args[] = $argument;
                } while ($this->peek(',') && ++$this->pos);
            }

            $one = in_array($token['fn'], ['abs', 'floor', 'ceil'], true);

            if (! $this->peek(')') || $args === [] || ($one && count($args) !== 1) || ($token['fn'] === 'round' && count($args) > 2)) {
                return null;
            }

            $this->pos++;

            return ['fn' => $token['fn'], 'args' => $args];
        }

        return null;
    }

    private function peek(string $op): bool
    {
        return ($this->tokens[$this->pos]['op'] ?? null) === $op;
    }
}
