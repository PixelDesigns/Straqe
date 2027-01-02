<?php

declare(strict_types=1);

namespace App\Core\Models;

use App\Core\Policies\RolePolicy;
use App\Core\System\Value;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $key
 * @property string $name
 * @property list<string> $capabilities
 * @property bool $is_system
 * @property bool $requires_two_factor
 * @property int|null $users_count
 */
#[UsePolicy(RolePolicy::class)]
#[Fillable(['name', 'capabilities', 'requires_two_factor'])]
class Role extends Model
{
    public const string DEVELOPER = 'developer';

    public const string ADMIN = 'admin';

    public const string EDITOR = 'editor';

    /** The names the migration gave them: until one is renamed, it is said in the reader's language. */
    private const array BUILT_IN = [self::DEVELOPER => 'Fejlesztő', self::ADMIN => 'Adminisztrátor', self::EDITOR => 'Szerkesztő'];

    /** @return Attribute<string, string> */
    protected function name(): Attribute
    {
        $first = fn (array $attributes): ?string => self::BUILT_IN[Value::string($attributes['key'] ?? '')] ?? null;
        $said = fn (array $attributes): string => (string) __('core.role_names.'.Value::string($attributes['key'] ?? ''));

        return Attribute::make(
            get: fn (mixed $value, array $attributes): string => $value === $first($attributes) ? $said($attributes) : Value::string($value),
            // Saved unchanged from a form in another language: still the first name.
            set: fn (string $value, array $attributes): string => $first($attributes) !== null && $value === $said($attributes) ? $first($attributes) : $value,
        );
    }

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function isDeveloper(): bool
    {
        return $this->key === self::DEVELOPER;
    }

    public function allows(string $capability): bool
    {
        return $this->isDeveloper() || self::has($this->capabilities, $capability);
    }

    /** @param  list<string>  $capabilities */
    public static function has(array $capabilities, string $capability): bool
    {
        return array_any(
            $capabilities,
            // "entries.*" also covers the content types that come later.
            fn (string $own): bool => $own === $capability || (str_ends_with($own, '.*') && str_starts_with($capability, substr($own, 0, -1))),
        );
    }

    /** Developers and administrators always need it (spec 7.3). */
    public function twoFactorIsFixed(): bool
    {
        return in_array($this->key, [self::DEVELOPER, self::ADMIN], true);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'capabilities' => 'array',
            'is_system' => 'boolean',
            'requires_two_factor' => 'boolean',
        ];
    }
}
