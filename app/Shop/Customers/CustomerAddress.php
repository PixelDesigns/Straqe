<?php

declare(strict_types=1);

namespace App\Shop\Customers;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * A saved billing or shipping address.
 *
 * @property string $id
 * @property string $customer_id
 * @property string $name
 * @property string|null $company
 * @property string|null $tax_number
 * @property string $country
 * @property string $zip
 * @property string $city
 * @property string $address
 */
class CustomerAddress extends Model
{
    use HasUlids;

    public const array FIELDS = ['name', 'company', 'tax_number', 'country', 'zip', 'city', 'address'];

    protected $table = 'shop_customer_addresses';

    /** "Kiss Anna, 1111 Budapest, Fő u. 1." */
    public function line(): string
    {
        return implode(', ', array_filter([$this->company ?: $this->name, trim("{$this->zip} {$this->city}"), $this->address]));
    }
}
