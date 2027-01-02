<?php

declare(strict_types=1);

namespace App\Shop\Customers;

use App\Core\Privacy\EmailMatch;
use App\Core\Privacy\PersonalDataSource;
use Carbon\CarbonInterface;

/** The customers' accounts in the privacy tools (M15.8). The orders are OrderData's. */
final readonly class CustomerData implements PersonalDataSource
{
    public function __construct(private CustomerService $customers) {}

    public function label(): string
    {
        return (string) __('shop.privacy_customers');
    }

    public function find(string $email): array
    {
        $customer = $email === '' ? null : EmailMatch::on(Customer::query()->with('addresses'), CustomerService::normalize($email))->first();

        return $customer === null ? [] : [[
            'id' => $customer->id,
            'title' => (string) __('shop.privacy_customer'),
            'date' => $customer->created_at->format('Y-m-d H:i'),
            'fields' => array_filter([
                (string) __('shop_public.fields.name') => $customer->name,
                (string) __('shop_public.fields.email') => $customer->email,
                (string) __('shop_public.fields.phone') => (string) $customer->phone,
                (string) __('shop.privacy_addresses') => $customer->addresses->map(fn (CustomerAddress $address): string => $address->line())->implode("\n"),
                (string) __('shop.privacy_choices') => implode("\n", array_map(fn (array $choice): string => $choice['text'].' ('.$choice['at'].')', $customer->choices ?? [])),
                (string) __('shop.privacy_last_login') => (string) $customer->last_login_at?->format('Y-m-d H:i'),
            ], fn (string $value): bool => $value !== ''),
            'files' => [],
        ]];
    }

    public function erase(string $email): int
    {
        $customer = EmailMatch::on(Customer::query(), CustomerService::normalize($email))->first();

        if ($customer === null) {
            return 0;
        }

        $this->customers->delete($customer);

        return 1;
    }

    /** An unused account goes after a letter and 30 more days; the unconfirmed ones much sooner (CustomerService::purge). */
    public function purge(CarbonInterface $before): int
    {
        return $this->customers->purgeUnused($before);
    }
}
