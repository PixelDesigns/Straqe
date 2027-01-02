<?php

declare(strict_types=1);

namespace App\Shop\Extensions;

use App\Shop\Customers\Customer;
use App\Shop\Orders\Order;
use Closure;
use Illuminate\Container\Attributes\Singleton;

/**
 * Where another module adds to the shop's own pages, without the shop
 * knowing it (the documents of the products, D-178). What a closure gives
 * is HTML, escaped already; '' adds nothing.
 *
 * The attribute, not the provider makes it one: a module that is loaded
 * before the shop joins in as well.
 */
#[Singleton]
final class ShopExtensions
{
    /** @var list<Closure(Order, string): string> */
    private array $order = [];

    /** @var array<string, array{label: Closure(): string, page: Closure(Customer): string}> */
    private array $account = [];

    /** @var array<string, array{label: Closure(list<string>): ?string, given: Closure(Order): void}> */
    private array $consents = [];

    /** @var array<string, array{label: Closure(): ?string, given: Closure(Customer): void}> */
    private array $registration = [];

    /** @var (Closure(): list<array{key: string, name: string, gross: string, shown: string}>)|null */
    private ?Closure $priceChoices = null;

    /** @var (Closure(string): ?int)|null */
    private ?Closure $priceOf = null;

    /** @param Closure(Order, string): string $section the string goes after the addresses of the order ("?kulcs=…") */
    public function addOrderSection(Closure $section): void
    {
        $this->order[] = $section;
    }

    public function orderSections(Order $order, string $carry): string
    {
        return implode('', array_map(fn (Closure $section): string => $section($order, $carry), $this->order));
    }

    /**
     * A page of the customer's account.
     *
     * @param  Closure(): string  $label
     * @param  Closure(Customer): string  $page
     */
    public function addAccountPage(string $path, Closure $label, Closure $page): void
    {
        $this->account[$path] = ['label' => $label, 'page' => $page];
    }

    /** @return array<string, string> the names by path */
    public function accountPages(): array
    {
        return array_map(fn (array $page): string => $page['label'](), $this->account);
    }

    public function accountPage(string $path, Customer $customer): string
    {
        return isset($this->account[$path]) ? $this->account[$path]['page']($customer) : '';
    }

    /**
     * A list of prices a variant can follow (App\Prices, D-180).
     *
     * @param  Closure(): list<array{key: string, name: string, gross: string, shown: string}>  $choices
     * @param  Closure(string): ?int  $gross  what the customer pays, by the key; null: no such price
     */
    public function takePricesFrom(Closure $choices, Closure $gross): void
    {
        $this->priceChoices = $choices;
        $this->priceOf = $gross;
    }

    /** @return list<array{key: string, name: string, gross: string, shown: string}> */
    public function priceChoices(): array
    {
        return $this->priceChoices === null ? [] : ($this->priceChoices)();
    }

    public function hasPrices(): bool
    {
        return $this->priceOf !== null;
    }

    public function priceOf(string $key): ?int
    {
        return $this->priceOf === null ? null : ($this->priceOf)($key);
    }

    /**
     * Something the customer can agree to with the order: never ticked for them, never needed.
     *
     * @param  Closure(list<string>): ?string  $label  by the variants in the cart; null: not asked
     * @param  Closure(Order): void  $given
     */
    public function addConsent(string $name, Closure $label, Closure $given): void
    {
        $this->consents[$name] = ['label' => $label, 'given' => $given];
    }

    /**
     * Something who registers can ask for: never ticked for them, never
     * needed. It is done when the address is confirmed, not before: anybody
     * can type the address of somebody else.
     *
     * @param  Closure(): ?string  $label  null: not asked
     * @param  Closure(Customer): void  $given
     */
    public function addRegistrationChoice(string $name, Closure $label, Closure $given): void
    {
        $this->registration[$name] = ['label' => $label, 'given' => $given];
    }

    /** @return array<string, string> */
    public function registrationChoices(): array
    {
        return array_filter(array_map(fn (array $choice): ?string => $choice['label'](), $this->registration), fn (?string $label): bool => $label !== null);
    }

    public function registered(Customer $customer): void
    {
        foreach (array_intersect_key($this->registration, $customer->choices ?? []) as $choice) {
            $choice['given']($customer);
        }
    }

    /**
     * @param  list<string>  $variantIds
     * @return array<string, string>
     */
    public function consents(array $variantIds): array
    {
        return array_filter(array_map(fn (array $consent): ?string => $consent['label']($variantIds), $this->consents), fn (?string $label): bool => $label !== null);
    }

    /** @param list<string> $names ticked by the customer */
    public function agreed(array $names, Order $order): void
    {
        foreach (array_intersect_key($this->consents, array_flip($names)) as $consent) {
            $consent['given']($order);
        }
    }
}
