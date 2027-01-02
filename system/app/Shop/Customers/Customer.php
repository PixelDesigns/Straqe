<?php

declare(strict_types=1);

namespace App\Shop\Customers;

use App\Shop\Orders\Order;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A customer's account. Not a user of the admin. Change it through CustomerService.
 *
 * @property string $id
 * @property string $email in lower case
 * @property string $name
 * @property string|null $phone
 * @property string $password
 * @property string $locale
 * @property CarbonImmutable|null $email_verified_at
 * @property CarbonImmutable|null $last_login_at
 * @property array<string, array{text: string, at: string, result?: string}>|null $choices what was ticked at the registration
 * @property CarbonImmutable|null $warned_at told that the unused account will go
 * @property CarbonImmutable $created_at
 */
class Customer extends Model
{
    use HasUlids;

    protected $table = 'shop_customers';

    /** @var list<string> */
    protected $hidden = ['password'];

    /** @return HasMany<CustomerAddress, $this> */
    public function addresses(): HasMany
    {
        return $this->hasMany(CustomerAddress::class)->orderBy('created_at');
    }

    /** @return HasMany<Order, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class)->orderByDesc('created_at');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['password' => 'hashed', 'email_verified_at' => 'datetime', 'last_login_at' => 'datetime', 'choices' => 'array', 'warned_at' => 'datetime'];
    }
}
