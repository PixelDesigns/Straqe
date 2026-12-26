<?php

declare(strict_types=1);

namespace App\Shop\Customers;

use App\Content\PublicUrls;
use App\Shop\Mail\CustomerMail;
use App\Shop\Orders\Order;
use App\Shop\Storefront\AccountPages;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * The customers' accounts (M15.8, D-117). The public pages have no session:
 * a logged in customer is a random token in a cookie of its own, only its
 * hash is kept. Nothing here can touch the admin.
 */
final readonly class CustomerService
{
    public const string COOKIE = 'cms_customer';

    private const int SESSION_DAYS = 30;

    private const array TOKEN_HOURS = ['verify' => 48, 'reset' => 1];

    /** Not confirmed by then: the address was not the person's. */
    private const int UNVERIFIED_DAYS = 7;

    public function __construct(private PublicUrls $urls) {}

    public static function normalize(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    public function current(Request $request): ?Customer
    {
        $token = $request->cookies->get(self::COOKIE);

        if (! is_string($token) || preg_match('/^[A-Za-z0-9]{40}$/', $token) !== 1) {
            return null;
        }

        $session = DB::table('shop_customer_sessions')->where('id', hash('sha256', $token))->where('expires_at', '>', now())->first();

        return $session === null ? null : Customer::query()->whereNotNull('email_verified_at')->find((string) $session->customer_id);
    }

    /**
     * Makes the account, or tells the owner of the address that there is one
     * already: the page says the same either way, so nobody learns who has one.
     *
     * @param  array{email: string, name: string, password: string}  $data
     */
    public function register(array $data, string $locale): void
    {
        $email = self::normalize($data['email']);
        $customer = Customer::query()->where('email', $email)->first();

        if ($customer?->email_verified_at !== null) {
            Mail::to($email)->locale($customer->locale)->queue(new CustomerMail($customer->id, 'exists'));

            return;
        }

        $customer ??= new Customer;
        $customer->forceFill(['email' => $email, 'name' => $data['name'], 'password' => $data['password'], 'locale' => $locale])->save();
        $this->send($customer, 'verify');
    }

    /**
     * The link of the letter and the password given at the registration
     * together: somebody else may have registered this address, and only had
     * its owner click.
     *
     * @return array{Customer, Cookie}|null logged in, when both are good
     */
    public function verify(string $token, string $password): ?array
    {
        $id = DB::table('shop_customer_tokens')->where('id', hash('sha256', $token))->where('kind', 'verify')->value('customer_id');
        $known = is_string($id) ? Customer::query()->find($id) : null;

        if ($known === null || ! Hash::check($password, $known->password) || ($customer = $this->redeem($token, 'verify')) === null) {
            return null;
        }

        $customer->forceFill(['email_verified_at' => $customer->email_verified_at ?? now()])->save();
        $this->adopt($customer);

        return [$customer, $this->login($customer)];
    }

    /** @return Cookie|null the session; null for a wrong address or password, or a not confirmed account */
    public function attempt(string $email, string $password): ?Cookie
    {
        $customer = Customer::query()->where('email', self::normalize($email))->whereNotNull('email_verified_at')->first();

        // A hash is counted for a missing account too: the time tells nothing.
        if (! Hash::check($password, $customer->password ?? '$2y$12$'.str_repeat('a', 53)) || $customer === null) {
            return null;
        }

        // Ordered as a guest meanwhile, with the same address.
        $this->adopt($customer);

        return $this->login($customer);
    }

    public function logout(Request $request): Cookie
    {
        $token = $request->cookies->get(self::COOKIE);

        if (is_string($token)) {
            DB::table('shop_customer_sessions')->where('id', hash('sha256', $token))->delete();
        }

        return $this->forget();
    }

    /** Only to a confirmed account; the page says the same anyway. */
    public function sendReset(string $email): void
    {
        $customer = Customer::query()->where('email', self::normalize($email))->whereNotNull('email_verified_at')->first();

        if ($customer !== null) {
            $this->send($customer, 'reset');
        }
    }

    /** @return Cookie|null logged in, with every other session ended */
    public function reset(string $token, string $password): ?Cookie
    {
        $customer = $this->redeem($token, 'reset');

        if ($customer === null) {
            return null;
        }

        $customer->forceFill(['password' => $password])->save();
        DB::table('shop_customer_sessions')->where('customer_id', $customer->id)->delete();

        return $this->login($customer);
    }

    /** Is the reset link still good? (Its form is only shown then.) */
    public function isValid(string $token, string $kind): bool
    {
        return DB::table('shop_customer_tokens')->where('id', hash('sha256', $token))->where('kind', $kind)->where('expires_at', '>', now())->exists();
    }

    public function changePassword(Customer $customer, string $password, Request $request): void
    {
        $customer->forceFill(['password' => $password])->save();
        $token = $request->cookies->get(self::COOKIE);
        // Everywhere else it ends.
        DB::table('shop_customer_sessions')->where('customer_id', $customer->id)->where('id', '!=', hash('sha256', is_string($token) ? $token : ''))->delete();
    }

    /**
     * The billing address of an order, unless it is saved already.
     *
     * @param  array<string, mixed>  $billing
     */
    public function remember(Customer $customer, array $billing): void
    {
        $values = array_map(fn (mixed $value): ?string => is_string($value) && $value !== '' ? $value : null, array_intersect_key($billing, array_flip(CustomerAddress::FIELDS)));

        if ($values['name'] === null || $values['address'] === null || $customer->addresses()->count() >= 20) {
            return;
        }

        $known = $customer->addresses()->get()->contains(fn (CustomerAddress $address): bool => array_map(fn (mixed $value): ?string => $value, $address->only(array_keys($values))) == $values);

        if (! $known) {
            (new CustomerAddress)->forceFill(['customer_id' => $customer->id, ...$values])->save();
        }
    }

    /** The orders made with the address before there was an account. */
    public function adopt(Customer $customer): int
    {
        return Order::query()->whereNull('customer_id')->where('email', $customer->email)->update(['customer_id' => $customer->id]);
    }

    /** The orders stay (the invoice needs them), without the account. */
    public function delete(Customer $customer): void
    {
        $customer->delete();
    }

    /** Every night: links and sessions that ran out, accounts nobody confirmed. */
    public function purge(): void
    {
        DB::table('shop_customer_sessions')->where('expires_at', '<', now())->delete();
        DB::table('shop_customer_tokens')->where('expires_at', '<', now())->delete();
        Customer::query()->whereNull('email_verified_at')->where('created_at', '<', now()->subDays(self::UNVERIFIED_DAYS))->delete();
    }

    public function forget(): Cookie
    {
        return Cookie::create(self::COOKIE, null, 1, '/');
    }

    private function login(Customer $customer): Cookie
    {
        $token = Str::random(40);
        $expires = now()->addDays(self::SESSION_DAYS);
        DB::table('shop_customer_sessions')->insert(['id' => hash('sha256', $token), 'customer_id' => $customer->id, 'expires_at' => $expires, 'created_at' => now()]);
        $customer->forceFill(['last_login_at' => now()])->save();

        return Cookie::create(self::COOKIE, $token, $expires, '/', null, str_starts_with(config()->string('app.url'), 'https://'), true, false, Cookie::SAMESITE_LAX);
    }

    private function send(Customer $customer, string $kind): void
    {
        $token = Str::random(40);
        // One link of a kind at a time: an older one stops working.
        DB::table('shop_customer_tokens')->where('customer_id', $customer->id)->where('kind', $kind)->delete();
        DB::table('shop_customer_tokens')->insert(['id' => hash('sha256', $token), 'customer_id' => $customer->id, 'kind' => $kind, 'expires_at' => now()->addHours(self::TOKEN_HOURS[$kind])]);
        Mail::to($customer->email)->locale($customer->locale)->queue(new CustomerMail($customer->id, $kind, url($this->urls->to('/'.AccountPages::PATH.'/'.AccountPages::LINKS[$kind].'/'.$token, $customer->locale))));
    }

    private function redeem(string $token, string $kind): ?Customer
    {
        if (preg_match('/^[A-Za-z0-9]{40}$/', $token) !== 1) {
            return null;
        }

        return DB::transaction(function () use ($token, $kind): ?Customer {
            $row = DB::table('shop_customer_tokens')->where('id', hash('sha256', $token))->where('kind', $kind)->where('expires_at', '>', now())->lockForUpdate()->first();

            if ($row === null) {
                return null;
            }

            DB::table('shop_customer_tokens')->where('id', $row->id)->delete();

            return Customer::query()->find((string) $row->customer_id);
        });
    }
}
