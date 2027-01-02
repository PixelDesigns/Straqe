<?php

declare(strict_types=1);

namespace App\Forms\Shop;

use App\Forms\Newsletter\NewsletterException;
use App\Forms\Newsletter\Newsletters;
use App\Forms\Newsletter\Subscriber;
use App\Shop\Customers\Customer;
use App\Shop\Customers\CustomerService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Signs a customer up who ticked it and confirmed the address; so no second confirming letter is needed. */
class SubscribeCustomer implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 600];

    public function __construct(public string $customerId) {}

    public function handle(Newsletters $newsletters, ShopNewsletter $newsletter, CustomerService $customers): void
    {
        $customer = Customer::query()->whereNotNull('email_verified_at')->find($this->customerId);
        $chosen = $newsletter->chosen();

        if ($customer === null || $chosen === null || ! isset($customer->choices[ShopNewsletter::CHOICE])) {
            return;
        }

        // In Hungarian the family name stands first.
        $words = preg_split('/\s+/u', trim($customer->name)) ?: [];
        $family = (string) ($customer->locale === 'hu' ? array_shift($words) : array_pop($words));
        [$first, $last] = $words === [] ? [$family, ''] : [implode(' ', $words), $family];

        try {
            $newsletters->provider($chosen['provider'])?->subscribe($newsletters->key($chosen['provider']), $chosen['list'], new Subscriber($customer->email, $first, $last), [
                'double_optin' => false, 'tags' => [], 'template' => '', 'redirect' => rtrim(config()->string('app.url'), '/').'/',
            ]);
            $customers->note($customer, ShopNewsletter::CHOICE, 'ok');
        } catch (NewsletterException $error) {
            // The service said no: trying again would not help.
            $customers->note($customer, ShopNewsletter::CHOICE, 'error|'.$error->getMessage());
        }
    }
}
