<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Core\Models\Role;
use App\Core\Models\User;
use App\Core\Models\UserStatus;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => static::$password ??= Hash::make('password'),
            'role_id' => fn (): int => Role::query()->where('key', Role::EDITOR)->firstOrFail()->id,
            'status' => UserStatus::Active,
            'remember_token' => Str::random(10),
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ];
    }

    /**
     * Indicate that the model has two-factor authentication configured.
     */
    public function withTwoFactor(): static
    {
        return $this->state(fn (array $attributes) => [
            'two_factor_secret' => encrypt('secret'),
            'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code-1'])),
            'two_factor_confirmed_at' => now(),
        ]);
    }

    public function role(string $key): static
    {
        return $this->state(fn (): array => [
            'role_id' => Role::query()->where('key', $key)->firstOrFail()->id,
        ]);
    }

    /** Ready to use the admin: the role's two-factor requirement is met. */
    public function developer(): static
    {
        return $this->role(Role::DEVELOPER)->withTwoFactor();
    }

    public function admin(): static
    {
        return $this->role(Role::ADMIN)->withTwoFactor();
    }

    public function invited(): static
    {
        return $this->state(['status' => UserStatus::Invited]);
    }

    public function disabled(): static
    {
        return $this->state(['status' => UserStatus::Disabled]);
    }
}
