<?php

declare(strict_types=1);

namespace App\Shop\Storefront;

use App\Content\Locales;
use App\Content\PublicUrls;
use App\Content\Views\ModulePage;
use App\Core\Http\ClientIp;
use App\Core\Http\SameOrigin;
use App\Core\Privacy\PersonalData;
use App\Core\System\Value;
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
        private PersonalData $personal,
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
        $email = $request->string('email', '', true)->trim()->toString();

        if ($request->isMethod('POST')) {
            $keys = ['shop-login|'.ClientIp::key($request).'|'.hash('sha256', CustomerService::normalize($email)) => 5, 'shop-login-address|'.ClientIp::key($request) => 30, 'shop-login-account|'.hash('sha256', CustomerService::normalize($email)) => 50];

            if (array_filter($keys, fn (int $limit, string $key): bool => RateLimiter::tooManyAttempts($key, $limit), ARRAY_FILTER_USE_BOTH) !== []) {
                $error = (string) __('shop_public.account.too_many');
            } elseif (($cookie = $this->customers->attempt($email, $request->string('password', '', true)->toString())) !== null) {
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
        $typed = ['email' => $request->string('email', '', true)->trim()->toString(), 'name' => $request->string('name', '', true)->trim()->toString()];
        $choices = $this->extensions->registrationChoices();
        $ticked = array_filter($choices, fn (string $name): bool => $request->input("choice_{$name}") === '1', ARRAY_FILTER_USE_KEY);
        $errors = [];

        if ($request->isMethod('POST')) {
            $validator = Validator::make([...$typed, 'password' => $request->input('password'), 'password_confirmation' => $request->input('password_confirmation')], [
                // Plain letters only: with others an address can be made that looks like somebody else's.
                'email' => ['required', 'email:filter', 'max:254'],
                'name' => ['required', 'max:100'],
                'password' => ['required', 'string', 'confirmed', 'max:200', self::password()],
            ], attributes: Value::texts(trans('shop_public.fields')));
            $key = 'shop-register|'.ClientIp::key($request);

            if ($validator->fails()) {
                $errors = array_map(fn (array $messages): string => (string) $messages[0], $validator->errors()->toArray());
            } elseif (RateLimiter::tooManyAttempts($key, 5)) {
                $errors = ['email' => (string) __('shop_public.account.too_many')];
            } else {
                RateLimiter::hit($key, 3600);
                $this->customers->register([...$typed, 'password' => $request->string('password', '', true)->toString()], $this->locales->current(), $ticked);

                return $this->to('belepes?kesz=regisztracio');
            }
        }

        return $this->page('register', ['typed' => $typed, 'errors' => $errors, 'choices' => $choices, 'ticked' => $ticked, 'privacy' => $this->privacy()], $errors === [] ? 200 : 422);
    }

    private function forgot(Request $request): ModulePage|Response
    {
        if ($request->isMethod('POST')) {
            $email = $request->string('email', '', true)->trim()->toString();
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
            $validator = Validator::make($request->only('password', 'password_confirmation'), ['password' => ['required', 'string', 'confirmed', 'max:200', self::password()]], attributes: Value::texts(trans('shop_public.fields')));

            if ($validator->passes() && ($cookie = $this->customers->reset($token, $request->string('password', '', true)->toString())) !== null) {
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
            $done = RateLimiter::tooManyAttempts($key, 10) ? null : $this->customers->verify($token, $request->string('password', '', true)->toString());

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
                'current_password' => ['required', 'string', function (string $attribute, mixed $value, \Closure $fail) use ($customer): void {
                    $problem = self::refuses($customer, $value);
                    $problem === null || $fail($problem);
                }],
                'password' => ['required', 'string', 'confirmed', 'max:200', self::password()],
            ], attributes: Value::texts(trans('shop_public.fields')));

            if ($validator->fails()) {
                return array_map(fn (array $messages): string => (string) $messages[0], $validator->errors()->toArray());
            }

            $this->customers->changePassword($customer, $request->string('password', '', true)->toString(), $request);

            return $this->to('adatok?kesz=jelszo');
        }

        if ($request->input('action') === 'download') {
            return $this->download($request, $customer);
        }

        $validator = Validator::make($request->only('name', 'phone'), ['name' => ['required', 'string', 'max:100'], 'phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9+()\/\s.-]{6,40}$/']], ['phone.regex' => __('shop_public.checkout.bad_phone')], Value::texts(trans('shop_public.fields')));

        if ($validator->fails()) {
            return array_map(fn (array $messages): string => (string) $messages[0], $validator->errors()->toArray());
        }

        $customer->forceFill(['name' => trim($request->string('name', '', true)->toString()), 'phone' => trim($request->string('phone', '', true)->toString()) ?: null])->save();

        return $this->to('adatok?kesz=adatok');
    }

    /**
     * Everything the site has about the confirmed address (GDPR 15. and 20.),
     * with the password once more: an open browser is not enough for it.
     *
     * @return array<string, string>|Response
     */
    private function download(Request $request, Customer $customer): array|Response
    {
        $key = 'shop-download|'.$customer->id;

        if (RateLimiter::tooManyAttempts($key, 5)) {
            return ['download_password' => (string) __('shop_public.account.too_many')];
        }

        RateLimiter::hit($key, 3600);

        $problem = self::refuses($customer, $request->input('download_password'));

        return $problem === null
            ? response()->download($this->personal->export($customer->email), 'adataim-'.now()->format('Y-m-d').'.zip', ['Cache-Control' => 'no-store, private'])->deleteFileAfterSend()
            : ['download_password' => $problem];
    }

    /**
     * Asked again from somebody signed in: every place counts together, so the
     * password can not be guessed from a browser left open.
     *
     * @return string|null why not; null when it is good
     */
    private static function refuses(Customer $customer, mixed $password): ?string
    {
        $key = 'shop-password|'.$customer->id;

        if (RateLimiter::tooManyAttempts($key, 10)) {
            return (string) __('shop_public.account.too_many');
        }

        if (is_string($password) && Hash::check($password, $customer->password)) {
            return null;
        }

        RateLimiter::hit($key, 3600);

        return (string) __('shop_public.account.wrong_password');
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
        ], attributes: Value::texts(trans('shop_public.fields')));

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
        $problem = self::refuses($customer, $request->input('password'));

        if ($problem !== null) {
            return ['password' => $problem];
        }

        $this->customers->delete($customer);

        return $this->to('belepes?kesz=torolve')->withCookie($this->customers->forget());
    }

    /** At least 8 characters, and (live) not one that leaked somewhere. */
    private static function password(): Password
    {
        return app()->isProduction() ? Password::min(8)->uncompromised() : Password::min(8);
    }

    /** The privacy notice the registration points to, in the language drawn. */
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
