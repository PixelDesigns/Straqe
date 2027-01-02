<?php

declare(strict_types=1);

namespace App\Content\Conditions;

use App\Core\Http\UserAgent;
use App\Core\System\Value;
use DateInterval;
use DateTimeImmutable;

/**
 * The display conditions of a page or an element (M12.3, D-166): a list in
 * which every one must hold; "or" starts another group, and one group that
 * holds is enough. "not" turns one around. The same rules as
 * resources/js/builder/conditions.ts, which decides only what the canvas can.
 *
 * What cannot be decided yet (the data of a list's entry before the list is
 * drawn) is left in the list, see reduce().
 */
final class Conditions
{
    /** These differ from visitor to visitor: a page with one is never stored. */
    public const array PERSONAL = ['browser', 'system', 'country', ...self::ACCOUNT, 'consent'];

    /** These keep something from others: the page is out of every list too (Entry::scopeOpen). */
    public const array ACCOUNT = ['signed_in', 'user', 'role', 'capability'];

    public const array KINDS = ['date', 'time', 'language', 'country', 'browser', 'system', 'signed_in', 'user', 'role', 'capability', 'published', 'status', 'title', 'field', 'consent'];

    public const int MAX = 30;

    private const string DATE = '/^\d{4}-(?:0[1-9]|1[0-2])-(?:0[1-9]|[12]\d|3[01])T(?:[01]\d|2[0-3]):[0-5]\d$/';

    private const string TIME = '/^(?:[01]\d|2[0-3]):[0-5]\d$/';

    /**
     * Keeps only well-formed conditions. One about accounts stays even with
     * nobody chosen (then it lets nobody in): dropping it would show what
     * was meant to be hidden.
     *
     * @return list<array<string, mixed>>
     */
    public static function clean(mixed $conditions): array
    {
        $clean = [];
        // The "or" of a dropped one goes on to the next: two groups must not become one.
        $starts = false;

        foreach (array_slice(is_array($conditions) ? array_values($conditions) : [], 0, self::MAX) as $condition) {
            if (! is_array($condition)) {
                continue;
            }

            $starts = $starts || ($condition['or'] ?? false) === true;
            $one = self::one($condition);

            if ($one === null) {
                continue;
            }

            $clean[] = [...$one, ...(($condition['not'] ?? false) === true ? ['not' => true] : []), ...($starts && $clean !== [] ? ['or' => true] : [])];
            $starts = false;
        }

        return $clean;
    }

    /** @return list<string> */
    public static function kinds(mixed $conditions): array
    {
        return array_values(array_unique(Value::strings(array_column(self::clean($conditions), 'kind'))));
    }

    /** @param list<string> $kinds */
    public static function has(mixed $conditions, array $kinds): bool
    {
        return array_intersect(self::kinds($conditions), $kinds) !== [];
    }

    /** Whether they hold; what is not known counts as not holding. */
    public static function hold(mixed $conditions, Facts $facts): bool
    {
        return self::reduce($conditions, $facts) === true;
    }

    /**
     * True or false where the facts decide it, or the conditions still open.
     *
     * @return bool|list<array<string, mixed>>
     */
    public static function reduce(mixed $conditions, Facts $facts): bool|array
    {
        $clean = self::clean($conditions);

        if ($clean === []) {
            return true;
        }

        $open = [];

        foreach (self::groups($clean) as $group) {
            $left = [];

            foreach ($group as $condition) {
                $holds = self::check($condition, $facts);

                if ($holds === null) {
                    unset($condition['or']);
                    $left[] = $condition;
                } elseif ($holds === (($condition['not'] ?? false) === true)) {
                    continue 2;
                }
            }

            if ($left === []) {
                return true;
            }

            if ($open !== []) {
                $left[0]['or'] = true;
            }

            array_push($open, ...$left);
        }

        return $open === [] ? false : $open;
    }

    /**
     * The next moment after now ("YYYY-MM-DDTHH:MM") when one of them may
     * turn, or null: the stored pages go then.
     */
    public static function nextChange(mixed $conditions, string $now): ?string
    {
        $moments = [];

        foreach (self::clean($conditions) as $condition) {
            $day = substr($now, 0, 10);
            $tomorrow = new DateTimeImmutable($day)->add(new DateInterval('P1D'))->format('Y-m-d');

            array_push($moments, ...match ($condition['kind']) {
                'date' => [Value::string($condition['from']), Value::string($condition['to'])],
                // Where it starts and ends today, and where a new day begins.
                'time' => ["{$day}T".Value::string($condition['from']), "{$day}T".Value::string($condition['to']), "{$tomorrow}T00:00"],
                'published' => in_array($condition['op'], ['newer', 'older'], true) ? ["{$tomorrow}T00:00"] : [],
                default => [],
            });
        }

        $moments = array_filter($moments, fn (string $moment): bool => preg_match(self::DATE, $moment) === 1 && strcmp($moment, $now) > 0);

        return $moments === [] ? null : min($moments);
    }

    /**
     * @param  list<array<string, mixed>>  $clean
     * @return list<non-empty-list<array<string, mixed>>>
     */
    private static function groups(array $clean): array
    {
        $groups = [];

        foreach ($clean as $condition) {
            if ($groups === [] || ($condition['or'] ?? false) === true) {
                $groups[] = [$condition];
            } else {
                $groups[count($groups) - 1][] = $condition;
            }
        }

        return $groups;
    }

    /**
     * @param  array<string, mixed>  $condition
     * @return bool|null null: cannot be known here
     */
    private static function check(array $condition, Facts $facts): ?bool
    {
        if (in_array($condition['kind'], self::PERSONAL, true)) {
            return $facts->visitor === null ? null : self::fits($condition, $facts->visitor);
        }

        return match ($condition['kind']) {
            'language' => $facts->locale === '' || in_array($facts->locale, (array) $condition['locales'], true),
            'date' => $facts->now === '' || self::between($facts->now, Value::string($condition['from']), Value::string($condition['to'])),
            'time' => $facts->now === '' || self::inHours($facts->now, Value::string($condition['from']), Value::string($condition['to']), (array) $condition['days']),
            'published' => $facts->page !== null && $facts->page['published'] !== '' && self::published($condition, $facts->page['published'], $facts->now),
            'status' => $facts->page !== null && (in_array($facts->page['status'], (array) $condition['statuses'], true) || ($facts->page['protected'] && in_array('protected', (array) $condition['statuses'], true))),
            // A list or a page of a module has a title too.
            'title' => self::compare(Value::string($condition['op']), $facts->page['title'] ?? $facts->data['title']['value'] ?? '', Value::string($condition['value'])),
            'field' => $facts->data === null ? null : self::compare(Value::string($condition['op']), $facts->data[Value::string($condition['key'])]['value'] ?? '', Value::string($condition['value'] ?? '')),
            default => false,
        };
    }

    /** @param array<string, mixed> $condition */
    private static function fits(array $condition, Visitor $visitor): bool
    {
        return match ($condition['kind']) {
            'browser' => in_array($visitor->agent()->browser, (array) $condition['browsers'], true) && match ($condition['op']) {
                'min' => $visitor->agent()->version >= $condition['version'],
                'max' => $visitor->agent()->version > 0 && $visitor->agent()->version <= $condition['version'],
                default => true,
            },
            'system' => in_array($visitor->agent()->system, (array) $condition['systems'], true),
            'country' => in_array($visitor->country(), (array) $condition['countries'], true),
            'signed_in' => $visitor->isSignedIn() === ($condition['value'] === 'in'),
            'user' => $visitor->user() !== null && in_array($visitor->user()->id, (array) $condition['users'], true),
            'role' => array_intersect([...($visitor->user() === null ? [] : [$visitor->user()->role->key]), ...$visitor->accounts()], Value::strings($condition['roles'])) !== [],
            'capability' => $visitor->user() !== null && array_any((array) $condition['capabilities'], fn (mixed $key): bool => is_string($key) && $visitor->user()->hasCapability($key)),
            'consent' => match ($condition['state']) {
                'given' => $visitor->consentedTo(Value::string($condition['category'])) === true,
                'refused' => $visitor->consentedTo(Value::string($condition['category'])) === false,
                default => $visitor->consentedTo(Value::string($condition['category'])) === null,
            },
            default => false,
        };
    }

    private static function between(string $now, string $from, string $to): bool
    {
        return ($from === '' || strcmp($now, $from) >= 0) && ($to === '' || strcmp($now, $to) < 0);
    }

    /**
     * Hours that end before they start go over midnight, and belong to the
     * day they started on.
     *
     * @param  array<mixed>  $days  1 (Monday) to 7, none for every day
     */
    private static function inHours(string $now, string $from, string $to, array $days): bool
    {
        $time = substr($now, 11, 5);
        $day = new DateTimeImmutable(substr($now, 0, 10));
        $isOn = fn (DateTimeImmutable $date): bool => $days === [] || in_array((int) $date->format('N'), $days, true);

        if (strcmp($from, $to) < 0) {
            return $isOn($day) && strcmp($time, $from) >= 0 && strcmp($time, $to) < 0;
        }

        // The same hour twice: the whole day.
        return $from === $to
            ? $isOn($day)
            : (strcmp($time, $from) >= 0 && $isOn($day)) || (strcmp($time, $to) < 0 && $isOn($day->sub(new DateInterval('P1D'))));
    }

    /** @param array<string, mixed> $condition */
    private static function published(array $condition, string $published, string $now): bool
    {
        $day = substr($published, 0, 10);

        if ($condition['op'] === 'before' || $condition['op'] === 'after') {
            return $condition['op'] === 'before' ? strcmp($day, Value::string($condition['date'])) < 0 : strcmp($day, Value::string($condition['date'])) >= 0;
        }

        $edge = new DateTimeImmutable($now === '' ? 'today' : substr($now, 0, 10))->sub(new DateInterval('P'.Value::int($condition['days']).'D'))->format('Y-m-d');

        return $condition['op'] === 'newer' ? strcmp($day, $edge) >= 0 : strcmp($day, $edge) < 0;
    }

    private static function compare(string $op, string $value, string $wanted): bool
    {
        $value = trim($value);
        [$a, $b] = [mb_strtolower($value), mb_strtolower(trim($wanted))];

        return match ($op) {
            'empty' => $value === '',
            'is' => $a === $b,
            'contains' => $b !== '' && str_contains($a, $b),
            'starts' => $b !== '' && str_starts_with($a, $b),
            'more', 'less' => self::number($value) !== null && self::number($wanted) !== null
                && ($op === 'more' ? self::number($value) > self::number($wanted) : self::number($value) < self::number($wanted)),
            default => $value !== '',
        };
    }

    /** "1 250,5" and "1250.5 Ft" are numbers to a reader. */
    private static function number(string $text): ?float
    {
        $text = (string) preg_replace('/[\s\x{00A0}\x{202F}]+/u', '', $text);

        return preg_match('/^[^\d,.-]*(-?\d+(?:[.,]\d+)?)[^\d]*$/u', $text, $match) === 1 ? (float) str_replace(',', '.', $match[1]) : null;
    }

    /**
     * @param  array<mixed>  $condition
     * @return array<string, mixed>|null
     */
    private static function one(array $condition): ?array
    {
        $kind = is_string($condition['kind'] ?? null) ? $condition['kind'] : '';
        $text = fn (string $key, string $pattern): string => is_string($condition[$key] ?? null) && preg_match($pattern, $condition[$key]) === 1 ? $condition[$key] : '';
        $choice = fn (string $key, string ...$options): string => array_find($options, fn (string $option): bool => $option === ($condition[$key] ?? null)) ?? $options[0];
        $texts = fn (string $key, string $pattern): array => array_values(array_unique(array_filter(is_array($condition[$key] ?? null) ? $condition[$key] : [], fn (mixed $one): bool => is_string($one) && preg_match($pattern, $one) === 1)));
        $among = fn (string $key, string ...$options): array => array_values(array_intersect($options, Value::strings($condition[$key] ?? null)));
        $value = is_string($condition['value'] ?? null) ? mb_substr(trim($condition['value']), 0, 200) : '';
        // Nothing chosen: no condition yet.
        $filled = fn (string $key, array $list): ?array => $list === [] ? null : ['kind' => $kind, $key => $list];

        switch ($kind) {
            case 'language':
                return $filled('locales', $texts('locales', '/^[a-z]{2}$/'));
            case 'country':
                return $filled('countries', $texts('countries', '/^[A-Z]{2}$/'));
            case 'system':
                return $filled('systems', $among('systems', ...UserAgent::SYSTEMS));
            case 'status':
                return $filled('statuses', $among('statuses', 'published', 'private', 'scheduled', 'draft', 'protected'));
            case 'date':
                $from = $text('from', self::DATE);
                $to = $text('to', self::DATE);

                return $from === '' && $to === '' ? null : ['kind' => $kind, 'from' => $from, 'to' => $to];
            case 'time':
                $from = $text('from', self::TIME);
                $to = $text('to', self::TIME);
                $days = array_values(array_intersect(range(1, 7), is_array($condition['days'] ?? null) ? array_filter($condition['days'], is_int(...)) : []));

                return $from === '' || $to === '' ? null : ['kind' => $kind, 'from' => $from, 'to' => $to, 'days' => $days];
            case 'browser':
                $browsers = $among('browsers', ...UserAgent::BROWSERS);
                $op = $choice('op', 'any', 'min', 'max');
                $version = is_int($condition['version'] ?? null) ? max(1, min(9999, $condition['version'])) : 0;

                return $browsers === [] || ($op !== 'any' && $version === 0) ? null : ['kind' => $kind, 'browsers' => $browsers, 'op' => $op, ...($op === 'any' ? [] : ['version' => $version])];
            case 'signed_in':
                return ['kind' => $kind, 'value' => $choice('value', 'in', 'out')];
            case 'user':
                return ['kind' => $kind, 'users' => array_values(array_unique(array_filter(is_array($condition['users'] ?? null) ? $condition['users'] : [], is_int(...))))];
            case 'role':
                return ['kind' => $kind, 'roles' => $texts('roles', '/^[a-z0-9_-]{1,60}$/')];
            case 'capability':
                return ['kind' => $kind, 'capabilities' => $texts('capabilities', '/^[a-z0-9_.*-]{1,100}$/')];
            case 'consent':
                return ['kind' => $kind, 'category' => $choice('category', 'statistics', 'marketing'), 'state' => $choice('state', 'given', 'refused', 'unset')];
            case 'published':
                $op = $choice('op', 'before', 'after', 'newer', 'older');

                if ($op === 'before' || $op === 'after') {
                    $date = $text('date', '/^\d{4}-(?:0[1-9]|1[0-2])-(?:0[1-9]|[12]\d|3[01])$/');

                    return $date === '' ? null : ['kind' => $kind, 'op' => $op, 'date' => $date];
                }

                return is_int($condition['days'] ?? null) && $condition['days'] > 0 ? ['kind' => $kind, 'op' => $op, 'days' => min(3650, $condition['days'])] : null;
            case 'title':
                return $value === '' ? null : ['kind' => $kind, 'op' => $choice('op', 'is', 'contains', 'starts'), 'value' => $value];
            case 'field':
                $key = $text('key', '/^[a-z][a-z0-9_.]{0,80}$/');
                $op = $choice('op', 'filled', 'empty', 'is', 'contains', 'more', 'less');
                $needs = ! in_array($op, ['filled', 'empty'], true);

                return $key === '' || ($needs && $value === '') ? null : ['kind' => $kind, 'key' => $key, 'op' => $op, ...($needs ? ['value' => $value] : [])];
            default:
                return null;
        }
    }
}
