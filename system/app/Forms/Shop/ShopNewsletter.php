<?php

declare(strict_types=1);

namespace App\Forms\Shop;

use App\Core\Settings\Settings;
use App\Forms\Newsletter\Newsletters;
use App\Shop\Customers\Customer;
use App\Shop\Extensions\ShopExtensions;

/** The newsletter at the registration of the shop (D-202): a tick of its own, which is not needed. Loaded only while both modules are on. */
final readonly class ShopNewsletter
{
    /** @var string {provider, list}; no provider: not asked */
    public const string SETTING = 'newsletter.customers';

    public const string CHOICE = 'newsletter';

    public function __construct(private ShopExtensions $shop, private Settings $settings, private Newsletters $newsletters) {}

    public function boot(): void
    {
        $this->shop->addRegistrationChoice(self::CHOICE, fn (): ?string => $this->chosen() === null ? null : (string) __('shop_public.account.newsletter'),
            function (Customer $customer): void {
                if (! isset($customer->choices[self::CHOICE]['result'])) {
                    SubscribeCustomer::dispatch($customer->id);
                }
            });
    }

    /** @return array{provider: string, list: string}|null */
    public function chosen(): ?array
    {
        $saved = (array) $this->settings->get(self::SETTING);
        $provider = is_string($saved['provider'] ?? null) ? $saved['provider'] : '';

        return in_array($provider, $this->newsletters->configured(), true) ? ['provider' => $provider, 'list' => is_string($saved['list'] ?? null) ? $saved['list'] : ''] : null;
    }
}
