<?php

declare(strict_types=1);

namespace App\Shop\Storefront;

use App\Content\Locales;
use App\Content\PublicUrls;
use App\Content\Views\ModulePage;
use App\Core\Http\ClientIp;
use App\Core\Http\SameOrigin;
use App\Shop\Customers\Customer;
use App\Shop\Customers\CustomerAddress;
use App\Shop\Customers\CustomerService;
use App\Shop\Extensions\ShopExtensions;
use App\Shop\ShopSettings;
use App\Shop\Tax\Countries;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\HttpFoundation\Response;

/**
 * "/fiok": the customer's account (M15.8). Plain forms, never stored; every
 * POST must come from the site itself, and the login is limited like the
 * admin's (D-108).
 */
final readonly class AccountPages
{
    public const string PATH = 'fiok';

    /** The links sent by e-mail, by the kind of their token. */
    public const array LINKS = ['verify' => 'megerosites', 'reset' => 'uj-jelszo'];

    private const array PAGES = ['', 'belepes', 'regisztracio', 'jelszo', 'kilepes', 'adatok', 'cimek', 'torles'];

    public function __construct(
        private CustomerService $customers,
        private PublicUrls $urls,
        private Locales $locales,
        private ShopSettings $shop,
        private ShopExtensions $extensions,
    ) {}

    public function show(Request $request, string $rest): ModulePage|Response|null
    {
        [$page, $token] = [...explode('/', $rest, 2), ''];

        if (in_array($page, self::LINKS, true)) {
            return $this->link($request, $page, $token);
        }

        if ((! in_array($page, self::PAGES, true) && ! isset($this->extensions->accountPages()[$page])) || $token !== '') {
            return null;
        }

        if ($request->isMethod('POST') && ! SameOrigin::passes($request)) {
            return $this->to($page);
        }

        $customer = $this->customers->current($request);

        return match ($page) {
            'belepes' => $customer ? $this->to('') : $this->login($request),
            'regisztracio' => $customer ? $this->to('') : $this->register($request),
            'jelszo' => $this->forgot($request),
            'kilepes' => $this->logout($request),
            default => $customer === null ? $this->to('belepes') : $this->account($request, $page, $customer),
        };
    }

    private function login(Request $request): ModulePage|Response
    {
        $error = null;
        $email = (string) $request->string('email')->trim();

        if ($request->isMethod('POST')) {
            $keys = ['shop-login|'.ClientIp::key($request).'|'.hash('sha256', CustomerService::normalize($email)) => 5, 'shop-login-address|'.ClientIp::key($request) => 30, 'shop-login-account|'.hash('sha256', CustomerService::normalize($email)) => 50];

            if (array_filter($keys, fn (int $limit, string $key): bool => RateLimiter::tooManyAttempts($key, $limit), ARRAY_FILTER_USE_BOTH) !== []) {
                $error = (string) __('shop_public.account.too_many');
            } elseif (($cookie = $this->customers->attempt($email, (string) $request->input('password'))) !== null) {
                RateLimiter::clear(array_key_first($keys));

                return $this->to('')->withCookie($cookie);
            } else {
                foreach (array_keys($keys) as $index => $key) {
                    RateLimiter::hit($key, $index === 2 ? 3600 : 300);
                }

                $error = (string) __('shop_public.account.wrong');
            }
        }

        return $this->page('login', ['email' => $email, 'error' => $error, 'done' => $request->query('kesz')], $error === null ? 200 : 422);
    }

    private function register(Request $request): ModulePage|Response
    {
        $typed = ['email' => (string) $request->string('email')->trim(), 'name' => (string) $request->string('name')->trim()];
        $errors = [];

        if ($request->isMethod('POST')) {
            $validator = Validator::make([...$typed, 'password' => $request->input('password'), 'password_confirmation' => $request->input('password_confirmation'), 'accept' => $request->input('accept')], [
                'email' => ['required', 'email', 'max:254'],
                'name' => ['required', 'max:100'],
                'password' => ['required', 'string', 'confirmed', 'max:200', self::password()],
                'accept' => ['accepted'],
            ], attributes: array_map(strval(...), (array) trans('shop_public.fields')));
            $key = 'shop-register|'.ClientIp::key($request);

            if ($validator->fails()) {
                $errors = array_map(fn (array $messages): string => (string) $messages[0], $validator->errors()->toArray());
            } elseif (RateLimiter::tooManyAttempts($key, 5)) {
                $errors = ['email' => (string) __('shop_public.account.too_many')];
            } else {
                RateLimiter::hit($key, 3600);
                $this->customers->register([...$typed, 'password' => (string) $request->input('password')], $this->locales->current());

                return $this->to('belepes?kesz=regisztracio');
            }
        }

        return $this->page('register', ['typed' => $typed, 'errors' => $errors, 'privacy' => $this->privacy()], $errors === [] ? 200 : 422);
    }

    private function forgot(Request $request): ModulePage|Response
    {
        if ($request->isMethod('POST')) {
            $email = (string) $request->string('email')->trim();
            $keys = ['shop-reset|'.ClientIp::key($request) => 10, 'shop-reset-to|'.hash('sha256', CustomerService::normalize($email)) => 3];

            // Too many or not: the answer is the same, so it tells nothing.
            if (filter_var($email, FILTER_VALIDATE_EMAIL) !== false && array_filter($keys, fn (int $limit, string $key): bool => RateLimiter::tooManyAttempts($key, $limit), ARRAY_FILTER_USE_BOTH) === []) {
                foreach (array_keys($keys) as $key) {
                    RateLimiter::hit($key, 3600);
                }

                $this->customers->sendReset($email);
            }

            return $this->to('belepes?kesz=jelszo');
        }

        return $this->page('forgot', []);
    }

    /** The links of the letters: confirming the address, a new password. */
    private function link(Request $request, string $page, string $token): ModulePage|Response
    {
        if ($page === self::LINKS['verify']) {
            return $this->verify($request, $page, $token);
        }

        if (! $this->customers->isValid($token, 'reset')) {
            return $this->to('belepes?kesz=lejart');
        }

        $errors = [];

        if ($request->isMethod('POST') && SameOrigin::passes($request)) {
            $validator = Validator::make($request->only('password', 'password_confirmation'), ['password' => ['required', 'string', 'confirmed', 'max:200', self::password()]], attributes: array_map(strval(...), (array) trans('shop_public.fields')));

            if ($validator->passes() && ($cookie = $this->customers->reset($token, (string) $request->input('password'))) !== null) {
                return $this->to('?kesz=jelszo')->withCookie($cookie);
            }

            $errors = array_map(fn (array $messages): string => (string) $messages[0], $validator->errors()->toArray());
        }

        return $this->page('reset', ['action' => $this->address($page.'/'.$token), 'errors' => $errors], $errors === [] ? 200 : 422);
    }

    /** Opening the link changes nothing yet: mail scanners open it too. */
    private function verify(Request $request, string $page, string $token): ModulePage|Response
    {
        if (! $this->customers->isValid($token, 'verify')) {
            return $this->to('belepes?kesz=lejart');
        }

        $error = null;

        if ($request->isMethod('POST') && SameOrigin::passes($request)) {
            $key = 'shop-verify|'.ClientIp::key($request);
            $done = RateLimiter::tooManyAttempts($key, 10) ? null : $this->customers->verify($token, (string) $request->input('password'));

            if ($done !== null) {
                return $this->to('?kesz=megerositve')->withCookie($done[1]);
            }

            RateLimiter::hit($key, 600);
            $error = (string) __('shop_public.account.verify_wrong');
        }

        return $this->page('verify', ['action' => $this->address($page.'/'.$token), 'error' => $error], $error === null ? 200 : 422);
    }

    private function logout(Request $request): Response
    {
        // A link or a picture on another page must not do it.
        if (! $request->isMethod('POST')) {
            return $this->to('');
        }

        return $this->to('belepes')->withCookie($this->customers->logout($request));
    }

    private function account(Request $request, string $page, Customer $customer): ModulePage|Response
    {
        $errors = [];

        if ($request->isMethod('POST')) {
            $result = match ($page) {
                'adatok' => $this->saveDetails($request, $customer),
                'cimek' => $this->saveAddress($request, $customer),
                'torles' => $this->deleteAccount($request, $customer),
                default => null,
            };

            if ($result instanceof Response) {
                return $result;
            }

            $errors = $result ?? [];
        }

        return $this->page('account', [
            'page' => $page,
            'more' => $this->extensions->accountPages(),
            'content' => $this->extensions->accountPage($page, $customer),
            'customer' => $customer,
            'orders' => $page === '' ? $customer->orders()->get() : collect(),
            'addresses' => $customer->addresses()->get(),
            'countries' => array_intersect_key(Countries::names($this->locales->current()), array_flip($this->shop->countries())),
            'home' => $this->shop->country(),
            'errors' => $errors,
            'typed' => $request->isMethod('POST') ? $request->all() : [],
            'done' => $request->query('kesz'),
        ], $errors === [] ? 200 : 422);
    }

    /** @return array<string, string>|Response */
    private function saveDetails(Request $request, Customer $customer): array|Response
    {
        if ($request->input('action') === 'password') {
            $validator = Validator::make($request->only('current_password', 'password', 'password_confirmation'), [
                'current_password' => ['required', 'string', fn (string $attribute, mixed $value, \Closure $fail) => Hash::check((string) $value, $customer->password) ? null : $fail(__('shop_public.account.wrong_password'))],
                'password' => ['required', 'string', 'confirmed', 'max:200', self::password()],
            ], attributes: array_map(strval(...), (array) trans('shop_public.fields')));

            if ($validator->fails()) {
                return array_map(fn (array $messages): string => (string) $messages[0], $validator->errors()->toArray());
            }

            $this->customers->changePassword($customer, (string) $request->input('password'), $request);

            return $this->to('adatok?kesz=jelszo');
        }

        $validator = Validator::make($request->only('name', 'phone'), ['name' => ['required', 'string', 'max:100'], 'phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9+()\/\s.-]{6,40}$/']], ['phone.regex' => __('shop_public.checkout.bad_phone')], array_map(strval(...), (array) trans('shop_public.fields')));

        if ($validator->fails()) {
            return array_map(fn (array $messages): string => (string) $messages[0], $validator->errors()->toArray());
        }

        $customer->forceFill(['name' => trim((string) $request->input('name')), 'phone' => trim((string) $request->input('phone')) ?: null])->save();

        return $this->to('adatok?kesz=adatok');
    }

    /** @return array<string, string>|Response */
    private function saveAddress(Request $request, Customer $customer): array|Response
    {
        $address = is_string($request->input('id')) ? $customer->addresses()->find($request->input('id')) : null;

        if ($request->input('action') === 'delete') {
            $address?->delete();

            return $this->to('cimek');
        }

        $typed = [];

        foreach (CustomerAddress::FIELDS as $key) {
            $value = $request->input($key);
            $typed[$key] = is_string($value) ? trim((string) preg_replace('/\s+/u', ' ', $value)) : '';
        }

        $typed['country'] = $typed['country'] ?: $this->shop->country();
        $validator = Validator::make($typed, [
            'name' => ['required', 'max:100'], 'company' => ['max:150'], 'tax_number' => ['max:30', 'required_with:company'],
            'country' => ['required', 'in:'.implode(',', $this->shop->countries())], 'zip' => ['required', 'max:12'], 'city' => ['required', 'max:80'], 'address' => ['required', 'max:200'],
        ], attributes: array_map(strval(...), (array) trans('shop_public.fields')));

        if ($validator->fails()) {
            return array_map(fn (array $messages): string => (string) $messages[0], $validator->errors()->toArray());
        }

        if ($address === null && $customer->addresses()->count() >= 20) {
            return ['address' => (string) __('shop_public.account.too_many_addresses')];
        }

        ($address ?? (new CustomerAddress)->forceFill(['customer_id' => $customer->id]))->forceFill(array_map(fn (string $value): ?string => $value === '' ? null : $value, $typed))->save();

        return $this->to('cimek?kesz=cim');
    }

    /** @return array<string, string>|Response */
    private function deleteAccount(Request $request, Customer $customer): array|Response
    {
        if (! Hash::check((string) $request->input('password'), $customer->password)) {
            return ['password' => (string) __('shop_public.account.wrong_password')];
        }

        $this->customers->delete($customer);

        return $this->to('belepes?kesz=torolve')->withCookie($this->customers->forget());
    }

    /** At least 8 characters, and (live) not one that leaked somewhere. */
    private static function password(): Password
    {
        return app()->isProduction() ? Password::min(8)->uncompromised() : Password::min(8);
    }

    /** The privacy notice the registration accepts, in the language drawn. */
    private function privacy(): ?string
    {
        return $this->urls->page('shop.privacy_page');
    }

    /** The sign-in page, for the builder's canvas (ShopPageEmbed). */
    public function sample(): string
    {
        return $this->page('login', ['email' => '', 'error' => null, 'done' => null])->html;
    }

    /** @param array<string, mixed> $data */
    private function page(string $view, array $data, int $status = 200): ModulePage
    {
        /** @var view-string $template */
        $template = "shop.account-{$view}";

        return new ModulePage((string) __("shop_public.account.titles.{$view}"), view($template, [
            ...$data,
            'css' => trim((string) file_get_contents(resource_path('shop/checkout.css'))),
            'link' => fn (string $path): string => $this->address($path),
            'order' => fn (string $token): string => $this->urls->to('/'.ShopPages::ORDER.'/'.$token),
        ])->render(), $status, private: true, embed: ShopPageEmbed::key('account'));
    }

    /** "/fiok/cimek", "/fiok?kesz=…", with the language. */
    private function address(string $path): string
    {
        return $this->urls->to('/'.self::PATH.($path === '' || str_starts_with($path, '?') ? $path : '/'.$path));
    }

    private function to(string $path): RedirectResponse
    {
        return redirect($this->address($path), 303);
    }

    /** For the checkout: the customer, when there is one. */
    public function customer(Request $request): ?Customer
    {
        return $this->customers->current($request);
    }
}
