<?php

declare(strict_types=1);

namespace App\Shop\Storefront;

use App\Content\Fields\MediaLibrary;
use App\Content\Locales;
use App\Content\PublicUrls;
use App\Content\Views\ModulePage;
use App\Core\Http\ClientIp;
use App\Core\Http\SameOrigin;
use App\Core\Leads\LeadSources;
use App\Core\Money\Price;
use App\Core\Payments\Gateways;
use App\Core\Payments\PaymentException;
use App\Core\Payments\Payments;
use App\Core\System\Value;
use App\Shop\Cart\Basket;
use App\Shop\Cart\Cart;
use App\Shop\Cart\CartService;
use App\Shop\Cart\Line;
use App\Shop\Cart\Reminders;
use App\Shop\Checkout\Method;
use App\Shop\Checkout\Methods;
use App\Shop\Checkout\Quote;
use App\Shop\Coupons\Coupon;
use App\Shop\Coupons\Coupons;
use App\Shop\Coupons\Discount;
use App\Shop\Custom\CustomData;
use App\Shop\Customers\CustomerAddress;
use App\Shop\Customers\CustomerService;
use App\Shop\Downloads\Downloads;
use App\Shop\Extensions\ShopExtensions;
use App\Shop\Invoicing\Invoice;
use App\Shop\Invoicing\InvoiceException;
use App\Shop\Invoicing\Invoices;
use App\Shop\Mail\OrderLinkMail;
use App\Shop\Models\Variant;
use App\Shop\Orders\Order;
use App\Shop\Orders\OrderAccess;
use App\Shop\Orders\OrderException;
use App\Shop\Orders\OrderLine;
use App\Shop\Orders\OrderPayments;
use App\Shop\Orders\OrderService;
use App\Shop\Orders\PurchaseEvent;
use App\Shop\Shipping\PickupPoint;
use App\Shop\Shipping\PickupPointException;
use App\Shop\Shipping\PickupPoints;
use App\Shop\Shipping\Tracking;
use App\Shop\ShopSettings;
use App\Shop\Tax\Countries;
use App\Shop\Tax\HungarianTaxNumber;
use App\Shop\Tax\Taxation;
use App\Shop\Tax\Taxes;
use App\Shop\Tax\Vies;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * "/kosar", "/penztar", "/penztar/osszegzes" and "/rendeles/{token}":
 * plain forms, so a purchase needs no script. The customer sees the whole
 * total before the button that orders.
 */
final readonly class ShopPages
{
    public const string CART = 'kosar';

    public const string CHECKOUT = 'penztar';

    public const string SUMMARY = 'osszegzes';

    /** Under the checkout: the search of the pickup points. */
    public const string POINTS = 'csomagpontok';

    public const string ORDER = 'rendeles';

    /** "/rendeles/{token}/fizetes": a POST goes to the provider's page, and the customer comes back here. */
    public const string PAY = 'fizetes';

    /** Asking for a key to an old order, under the order's address. */
    public const string OPEN = 'megnyitas';

    private const int LINKS_PER_HOUR = 3;

    /** "/letoltes/{token}": a bought file. */
    public const string DOWNLOAD = 'letoltes';

    /** "/rendeles/{token}/szamla/{id}": the PDF, from the invoicing service. */
    public const string INVOICE = 'szamla';

    /** Of an order, in an hour. */
    private const int PAYMENTS_PER_HOUR = 20;

    /** Searches of a visitor in ten minutes. */
    private const int SEARCHES = 60;

    /** Orders from one address, and to one e-mail address, in an hour. */
    private const int PER_HOUR = 15;

    private const int PER_EMAIL = 5;

    public function __construct(
        private CartService $carts,
        private Methods $methods,
        private OrderService $orders,
        private ShopSettings $shop,
        private Locales $locales,
        private PublicUrls $urls,
        private MediaLibrary $media,
        private Taxes $taxes,
        private WithdrawalPage $withdrawal,
        private Payments $payments,
        private Gateways $gateways,
        private Invoices $invoices,
        private PickupPoints $points,
        private CustomerService $customers,
        private CustomData $custom,
        private Coupons $coupons,
        private Reminders $reminders,
        private LeadSources $leads,
        private Downloads $downloads,
        private ShopExtensions $extensions,
        private OrderAccess $access,
    ) {}

    public function cart(Request $request, string $rest): ModulePage|RedirectResponse|null
    {
        // The links of a reminder (Reminders).
        if (preg_match('#^(vissza|leiratkozas)/([A-Za-z0-9]{40})$#', $rest, $match) === 1) {
            return $match[1] === 'vissza' ? $this->restore($match[2]) : $this->unsubscribe($match[2]);
        }

        if ($rest !== '') {
            return null;
        }

        $cart = $this->carts->find($request);

        return $request->isMethod('POST') ? $this->changeCart($request, $cart) : $this->cartPage($cart);
    }

    public function checkout(Request $request, string $rest): ModulePage|RedirectResponse|JsonResponse|null
    {
        if ($rest === self::POINTS && $request->isMethod('POST')) {
            return $this->searchPoints($request);
        }

        if (! in_array($rest, ['', self::SUMMARY], true)) {
            return null;
        }

        $cart = $this->carts->find($request);

        // The button pressed twice, or the back button after it: the order is there.
        if ($cart !== null && $cart->order_id !== null) {
            return $this->toOrder(Order::query()->findOrFail($cart->order_id));
        }

        if ($cart === null) {
            return $this->to(self::CART);
        }

        // The language the customer is served in from now on.
        if ($cart->locale !== $this->locales->current()) {
            $cart->forceFill(['locale' => $this->locales->current()])->save();
        }

        return $rest === '' ? $this->details($request, $cart) : $this->summary($request, $cart);
    }

    public function order(Request $request, string $rest): ModulePage|Response|null
    {
        [$token, $what] = [...explode('/', $rest, 2), ''];
        $order = preg_match('/^[A-Za-z0-9]{40}$/', $token) === 1 ? Order::query()->with('lines')->where('token', $token)->first() : null;

        // After a while the link alone shows the state only (OrderAccess): the rest for the account, or with a key sent by e-mail.
        $open = $order !== null && $this->access->isOpen($order, $request, $this->customers->current($request));
        $key = $order === null ? null : $this->access->carried($order, $request);
        $carry = $key === null ? '' : '?'.OrderAccess::PARAM.'='.$key;

        if ($order !== null && ! $open) {
            return $what === self::OPEN && $request->isMethod('POST') ? $this->sendLink($request, $order) : ($request->isMethod('GET') && $what === '' ? $this->locked($request, $order) : $this->to(self::ORDER."/{$order->token}"));
        }

        if ($order !== null && str_starts_with($what, self::INVOICE.'/') && $request->isMethod('GET')) {
            return $this->invoice($order, substr($what, strlen(self::INVOICE) + 1));
        }

        if ($order !== null && $what === self::PAY) {
            return $request->isMethod('POST') ? $this->pay($request, $order) : $this->paid($request, $order);
        }

        if ($order === null || $what !== '' || ! $request->isMethod('GET')) {
            return null;
        }

        $payment = $this->shop->payments()[$order->payment_key] ?? null;

        return new ModulePage(
            (string) __('shop_public.order.title', ['number' => $order->number]),
            $this->view('order', [
                'order' => $order,
                'measured' => PurchaseEvent::of($order),
                'parcels' => app(Tracking::class)->of($order),
                'isNew' => $request->query('uj') === '1',
                'withdrawal' => $this->withdrawal->link($order->token),
                'countries' => Countries::names($this->locales->current()),
                'instructions' => $order->payment_status === 'pending' && $order->status !== 'cancelled' ? $this->note($payment['notes'] ?? []) : '',
                'payment' => $this->payments->last(OrderPayments::TYPE, $order->id),
                'canPay' => $this->payments->canPay(OrderPayments::TYPE, $order->id),
                'back' => $request->query(self::PAY),
                'statement' => $this->statement($order->payment_key),
                'payUrl' => $this->urls->to('/'.self::ORDER."/{$order->token}/".self::PAY).$carry,
                'invoices' => Invoice::query()->where('order_id', $order->id)->whereIn('status', [Invoice::ISSUED, Invoice::CANCELLED])->orderBy('id')->get()
                    ->map(fn (Invoice $invoice): array => ['number' => (string) $invoice->number, 'storno' => $invoice->kind === Invoice::STORNO, 'url' => $this->urls->to('/'.self::ORDER."/{$order->token}/".self::INVOICE."/{$invoice->id}").$carry])->all(),
                'invoiceError' => $request->query(self::INVOICE) === 'hiba',
                'downloads' => $order->payment_status === 'paid' ? $this->downloads->links($order) : [],
                'more' => $this->extensions->orderSections($order, $carry),
            ]),
            private: true,
            embed: ShopPageEmbed::key('order'),
        );
    }

    /** An old order through its link alone: its number and state, and a way to ask for the rest. */
    private function locked(Request $request, Order $order): ModulePage
    {
        return new ModulePage(
            (string) __('shop_public.order.title', ['number' => $order->number]),
            $this->view('order-locked', [
                'order' => $order,
                'days' => OrderAccess::DAYS,
                'sent' => $request->query(self::OPEN) === '1',
                'openUrl' => $this->urls->to('/'.self::ORDER."/{$order->token}/".self::OPEN),
                'account' => $order->customer_id === null ? null : $this->urls->to('/'.AccountPages::PATH),
            ]),
            private: true,
        );
    }

    /** The key goes to the address of the order only: whoever asks learns nothing by asking. */
    private function sendLink(Request $request, Order $order): RedirectResponse
    {
        $limit = "shop-order-link:{$order->id}";

        if (SameOrigin::passes($request) && $order->email !== '' && ! RateLimiter::tooManyAttempts($limit, self::LINKS_PER_HOUR)) {
            RateLimiter::hit($limit, 3600);
            Mail::to($order->email)->locale($order->locale)->queue(new OrderLinkMail($order->id));
        }

        return redirect($this->urls->to('/'.self::ORDER."/{$order->token}").'?'.self::OPEN.'=1', 303);
    }

    /** A bought file; a link that is used up or old says so. */
    public function download(Request $request, string $rest): ModulePage|Response|null
    {
        if (! $request->isMethod('GET') || $rest === '') {
            return null;
        }

        return $this->downloads->serve($rest, $request)
            ?? new ModulePage((string) __('shop_public.download.title'), '<div class="shop shop-narrow"><h1>'.e(__('shop_public.download.title')).'</h1><p>'.e(__('shop_public.download.gone')).'</p></div>', 410, private: true);
    }

    /** Asked from the service each time: nothing of it is kept here. */
    private function invoice(Order $order, string $id): Response
    {
        $invoice = Invoice::query()->where('order_id', $order->id)->find($id);

        if ($invoice === null || ! $invoice->isMade()) {
            return $this->to(self::ORDER."/{$order->token}");
        }

        try {
            if (! RateLimiter::attempt("shop-invoice-pdf:{$order->id}", 20, fn (): bool => true, 600)) {
                throw new InvoiceException('too many');
            }

            $pdf = $this->invoices->pdf($invoice);
        } catch (InvoiceException) {
            return $this->to(self::ORDER."/{$order->token}?".self::INVOICE.'=hiba');
        }

        $name = preg_replace('/[^A-Za-z0-9-]+/', '-', (string) $invoice->number);

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "inline; filename=\"{$name}.pdf\"", 'Referrer-Policy' => 'same-origin']);
    }

    private function pay(Request $request, Order $order): RedirectResponse
    {
        $key = "shop-pay:{$order->id}";

        if (! SameOrigin::passes($request) || RateLimiter::tooManyAttempts($key, self::PAYMENTS_PER_HOUR)) {
            return $this->to(self::ORDER."/{$order->token}");
        }

        RateLimiter::hit($key, 3600);

        return $this->toPayment($order);
    }

    private function paid(Request $request, Order $order): RedirectResponse
    {
        $this->payments->back(OrderPayments::TYPE, $order->id, $request);

        return $this->to(self::ORDER."/{$order->token}?".self::PAY.'=1');
    }

    /** To the page of the provider; when there is none, back to the order, which tells why. */
    private function toPayment(Order $order): RedirectResponse
    {
        try {
            $url = $this->payments->start(OrderPayments::TYPE, $order->id);
        } catch (PaymentException) {
            return $this->to(self::ORDER."/{$order->token}?".self::PAY.'=hiba');
        }

        return $url === null ? $this->to(self::ORDER."/{$order->token}?".self::PAY.'=1') : redirect()->away($url, 303);
    }

    private function restore(string $token): RedirectResponse
    {
        $cookies = $this->reminders->restore($token);

        return $cookies === null ? $this->to(self::CART) : $this->withCookies($this->to(self::CART), $cookies);
    }

    private function unsubscribe(string $token): ModulePage
    {
        $done = $this->reminders->unsubscribe($token);
        $text = (string) __($done ? 'shop_public.reminder.unsubscribed' : 'shop_public.reminder.unknown');

        return new ModulePage((string) __('shop_public.reminder.unsubscribe'), '<div class="shop"><h1>'.e(__('shop_public.reminder.unsubscribe')).'</h1><p>'.e($text).'</p></div>', private: true);
    }

    private function changeCart(Request $request, ?Cart $cart): ModulePage|RedirectResponse
    {
        $key = 'shop-cart:'.ClientIp::key($request);

        if (! SameOrigin::passes($request) || RateLimiter::tooManyAttempts($key, 120)) {
            return $this->to(self::CART);
        }

        RateLimiter::hit($key, 60);
        $cookies = [];
        $variant = $request->input('variant');

        // An ordered cart is closed: the next thing goes into a new one.
        if ($cart !== null && $cart->order_id !== null) {
            $cart = null;
        }

        if (is_string($variant)) {
            $quantity = $request->input('quantity', '1');

            $product = Variant::query()->with('product')->find($variant)?->product;

            // Nothing is stored for something that is not there.
            if ($product === null) {
                return $this->cartPage($cart, [(string) __('shop_public.cart.not_added')], [], 422);
            }

            if ($cart === null) {
                [$cart, $cookies] = $this->carts->start();
            }

            [$custom, $problems] = $this->custom->read($product, $request);
            /** @var list<string> $problems */
            if ($problems !== []) {
                return $this->cartPage($cart, $problems, $cookies, 422);
            }

            $added = $this->carts->add($cart, $variant, is_string($quantity) && ctype_digit($quantity) ? (int) $quantity : 1, $custom);

            if (! $added) {
                return $this->cartPage($cart, [(string) __('shop_public.cart.not_added')], $cookies, 422);
            }
        } elseif ($cart !== null) {
            $quantities = array_filter((array) $request->input('quantities', []), fn (mixed $quantity): bool => is_string($quantity) && preg_match('/^\d{1,6}$/', $quantity) === 1);
            $removed = $request->input('remove');
            // Not a spread: the keys are numbers (the lines of the cart), they have to stay.
            $this->carts->change($cart, array_replace(array_map(intval(...), $quantities), is_string($removed) ? [$removed => 0] : []));
            $code = $request->input('coupon');

            if ($request->has('remove_coupon')) {
                $this->carts->setCoupon($cart, null);
            } elseif ($request->has('apply_coupon') && is_string($code) && trim($code) !== '') {
                $coupon = $this->coupons->check($request, mb_substr($code, 0, 40), $this->carts->basket($cart));

                if (is_string($coupon)) {
                    return $this->cartPage($cart, [], [], 422, $coupon);
                }

                $this->carts->setCoupon($cart, $coupon->code);
            }

            if ($request->has('checkout')) {
                $basket = $this->carts->basket($cart);

                // Something is gone meanwhile: that has to be read first.
                return $basket->notes === [] ? $this->withCookies($this->to(self::CHECKOUT), [$this->carts->count($basket->count())]) : $this->cartPage($cart, $basket->notes);
            }
        }

        return $this->withCookies($this->to(self::CART), $cookies);
    }

    /**
     * @param  list<string>  $notes
     * @param  list<Cookie>  $cookies
     */
    private function cartPage(?Cart $cart, array $notes = [], array $cookies = [], int $status = 200, ?string $couponError = null): ModulePage
    {
        $basket = $cart === null || $cart->order_id !== null ? new Basket([], [], false) : $this->carts->basket($cart);
        $discount = $basket->lines === [] ? null : $this->coupons->forCart($cart?->coupon_code, $basket, null);

        return new ModulePage((string) __('shop_public.cart.title'), $this->view('cart', [
            'basket' => $basket,
            'notes' => [...$notes, ...$basket->notes, ...(is_string($discount) ? [$discount] : [])],
            'discount' => $discount instanceof Discount ? $discount : null,
            'coupon' => $cart?->coupon_code,
            // Only where the shop has coupons.
            'coupons' => $basket->lines !== [] && Coupon::query()->where('enabled', true)->exists(),
            'couponError' => $couponError,
            'pictures' => $this->media->pictures(array_values(array_unique(array_filter(array_map(fn (Line $line): ?string => $line->media, $basket->lines)))), $this->locales->current()),
            'continue' => $this->urls->to('/termekek'),
            'withdrawal' => $this->withdrawal->link(),
        ]), $status, [...$cookies, $this->carts->count($basket->count())], private: true, embed: ShopPageEmbed::key('cart'));
    }

    private function details(Request $request, Cart $cart): ModulePage|RedirectResponse
    {
        $customer = $this->customers->current($request);
        $typed = $cart->checkout ?? [];

        // Logged in: the details of the account, and an address it has saved.
        if ($customer !== null && $request->isMethod('GET')) {
            $chosen = $request->query('cim');
            $saved = (is_string($chosen) ? $customer->addresses()->find($chosen) : null) ?? ($typed === [] ? $customer->addresses()->first() : null);
            $typed = [...$typed, ...($typed === [] ? ['email' => $customer->email, 'name' => $customer->name, 'phone' => (string) $customer->phone] : []),
                ...($saved === null ? [] : array_map(fn (?string $value): string => (string) $value, $saved->only(CustomerAddress::FIELDS)))];
        }
        $tax = $this->taxes->of($typed);
        $basket = $this->carts->basket($cart, $tax);

        if ($basket->lines === []) {
            return $this->to(self::CART);
        }

        $countries = $this->shop->countries();
        $discount = $this->coupons->forCart($cart->coupon_code, $basket, null);
        $discount = $discount instanceof Discount ? $discount : null;
        $shipping = $this->methods->shipping($basket, $tax, null, $discount);
        $payments = $this->methods->payments($basket, $tax);
        $errors = [];
        // There are methods, only not for a parcel this heavy.
        $heavy = $basket->needsShipping && $shipping === [] && array_any($this->shop->shipping(), fn (array $method): bool => $method['enabled'] && ($method['max_weight'] ?? null) !== null);

        if ($request->isMethod('POST')) {
            if (! SameOrigin::passes($request)) {
                return $this->to(self::CHECKOUT);
            }

            $typed = $this->typed($request);
            $kind = ($shipping[$typed['shipping_method']] ?? null)?->kind;
            $delivery = $kind === 'delivery';
            // Another address is only for the courier.
            $typed['other_address'] = $delivery && $typed['other_address'];
            // Of the methods only those that go to the country just typed.
            $goes = array_keys($this->methods->shipping($basket, $tax, $this->taxes->destination($typed), $discount));
            $validator = Validator::make($typed, [
                'email' => ['required', 'email', 'max:254'],
                'name' => ['required', 'max:100'],
                // A carrier asks for it; for a download or a service it is the customer's choice (data minimisation).
                'phone' => [$basket->needsShipping ? 'required' : 'nullable', 'max:40', 'regex:/^[0-9+()\/\s.-]{6,40}$/'],
                'company' => ['max:150'],
                'tax_number' => ['max:30', 'required_with:company', function (string $attribute, mixed $value, \Closure $fail) use ($typed): void {
                    if ($typed['country'] === 'HU' && is_string($value) && $value !== '' && ! HungarianTaxNumber::isValid($value)) {
                        $fail((string) __('shop_public.checkout.bad_tax_number'));
                    }
                }],
                'country' => ['required', 'in:'.implode(',', $countries)],
                'zip' => ['required', 'max:12'],
                'city' => ['required', 'max:80'],
                'address' => ['required', 'max:200'],
                ...($delivery && $typed['other_address'] ? ['shipping_name' => ['required', 'max:100'], 'shipping_country' => ['required', 'in:'.implode(',', $countries)], 'shipping_zip' => ['required', 'max:12'], 'shipping_city' => ['required', 'max:80'], 'shipping_address' => ['required', 'max:200']] : []),
                'shipping_method' => $basket->needsShipping ? ['required', 'in:'.implode(',', $goes)] : [],
                'payment_method' => ['required', 'in:'.implode(',', array_keys($payments))],
                'note' => ['max:1000'],
            ], ['phone.regex' => __('shop_public.checkout.bad_phone'), 'shipping_method.in' => __('shop_public.checkout.not_there')], Value::texts(trans('shop_public.fields')));

            if ($typed['payment_method'] === 'cod' && in_array($kind, PickupPoints::WITHOUT_COD, true)) {
                $validator->errors()->add('payment_method', (string) __('shop_public.point.no_cod'));
            }

            if ($validator->errors()->isEmpty() && in_array($kind, PickupPoints::CARRIERS, true)) {
                $typed['point'] = $this->point($request, (string) $kind, $this->taxes->destination($typed), $validator);
            }

            if ($validator->errors()->isEmpty()) {
                $cart->forceFill(['checkout' => $this->checkVat($request, [...$typed, 'vat_check' => $cart->checkout['vat_check'] ?? null])])->save();
                $this->reminders->ask($cart, $typed['remind'] === true, is_string($typed['email']) ? $typed['email'] : '');

                return $this->to(self::CHECKOUT.'/'.self::SUMMARY);
            }

            $errors = array_map(fn (array $messages): string => (string) $messages[0], $validator->errors()->toArray());
        }

        return new ModulePage((string) __('shop_public.checkout.title'), $this->view('checkout', [
            'basket' => $basket,
            'shipping' => $shipping,
            'payments' => $payments,
            'countries' => array_intersect_key(Countries::names($this->locales->current()), array_flip($countries)),
            'home' => $this->shop->country(),
            'typed' => $typed,
            'errors' => $errors,
            'privacy' => $this->pageUrl('shop.privacy_page'),
            'notes' => $basket->notes,
            'simplepay' => isset($payments['simplepay']) ? Gateways::simplePayLogo($this->locales->current()) : '',
            'packeta' => $this->points->packeta()['key'],
            'customer' => $customer,
            'addresses' => $customer?->addresses()->get() ?? collect(),
            'account' => $this->urls->to('/'.AccountPages::PATH.'/belepes'),
            'ready' => $payments !== [] && ($shipping !== [] || ! $basket->needsShipping),
            'heavy' => $heavy,
            'discount' => $discount,
            'reminds' => $this->shop->reminds(),
        ]), $errors === [] ? 200 : 422, [$this->carts->count($basket->count())], private: true, embed: ShopPageEmbed::key('checkout'));
    }

    private function summary(Request $request, Cart $cart): ModulePage|RedirectResponse
    {
        $error = null;

        // The answer about a company's number does not last for ever.
        if ($cart->checkout !== null && ($checked = $this->checkVat($request, $cart->checkout)) !== $cart->checkout) {
            $cart->forceFill(['checkout' => $checked])->save();
        }

        if ($request->isMethod('POST')) {
            $result = $this->send($request, $cart);

            if ($result instanceof RedirectResponse) {
                return $result;
            }

            $error = $result;
        }

        $quote = $this->orders->quote($cart);
        $notes = [];

        // A coupon that cannot be used any more (used up, or once to this address) goes, and it is said.
        if ($quote?->couponProblem !== null) {
            $notes[] = (string) __('shop_public.coupon.dropped', ['code' => $cart->coupon_code, 'reason' => $quote->couponProblem]);
            $this->carts->setCoupon($cart, null);
            $quote = $this->orders->quote($cart);
        }

        // Something to choose or fill in again.
        if ($quote === null || $cart->checkout === null) {
            return $this->to(self::CHECKOUT);
        }

        return new ModulePage((string) __('shop_public.summary.title'), $this->view('summary', [
            'quote' => $quote,
            'consents' => $this->extensions->consents(array_values(array_filter(array_map(fn (Line $line): ?string => $line->variantId, $quote->basket->lines)))),
            'typed' => $cart->checkout,
            'notes' => [...$notes, ...$quote->basket->notes],
            'error' => $error,
            'vat' => $this->vat($quote),
            'about' => $this->aboutVat($quote, $cart->checkout),
            'countries' => Countries::names($this->locales->current()),
            'foreign' => count($this->shop->countries()) > 1,
            'withdrawal' => $this->withdrawal->link(),
            'statement' => $this->statement($quote->payment->key),
            'terms' => $this->pageUrl('shop.terms_page'),
            'privacy' => $this->pageUrl('shop.privacy_page'),
        ]), $error === null ? 200 : 422, private: true, embed: ShopPageEmbed::key('summary'));
    }

    /**
     * @param  array<string, mixed>  $typed
     * @return array<string, mixed>
     */
    private function checkVat(Request $request, array $typed): array
    {
        $key = 'shop-vat:'.ClientIp::key($request);

        // The register of the EU is asked in the shop's name: nobody may use it up.
        if (RateLimiter::tooManyAttempts($key, 20)) {
            return array_diff_key($typed, ['vat_check' => true]);
        }

        $checked = $this->taxes->check($typed);

        if (data_get($checked, 'vat_check.at') !== data_get($typed, 'vat_check.at')) {
            RateLimiter::hit($key, 600);
        }

        return $checked;
    }

    /**
     * Why it is another VAT than the prices of the pages had, or why not.
     *
     * @param  array<string, mixed>  $typed
     * @return list<string>
     */
    private function aboutVat(Quote $quote, array $typed): array
    {
        $about = [];
        $mode = $quote->taxMode();
        $check = is_array($typed['vat_check'] ?? null) ? $typed['vat_check'] : null;

        if (in_array($mode, [Taxation::DESTINATION, Taxation::REVERSE, Taxation::EXPORT], true)) {
            $about[] = (string) __("shop_public.tax.{$mode}", ['country' => Countries::name($quote->tax->country, $this->locales->current())]);
        }

        if ($check !== null && $check['status'] !== Vies::VALID) {
            $about[] = (string) __('shop_public.tax.'.Value::string($check['status']), ['number' => Value::string($check['number'])]);
        }

        return $about;
    }

    /** The order, or why there is none. */
    private function send(Request $request, Cart $cart): RedirectResponse|string
    {
        if (! SameOrigin::passes($request)) {
            return (string) __('shop_public.checkout.changed');
        }

        if ($request->input('accept') !== '1') {
            return (string) __('shop_public.summary.accept_needed');
        }

        // Something to download: at once, and the customer says so (45/2014. Korm. r. 29. § m).
        if ($request->input('waiver') !== '1' && $this->orders->quote($cart)?->basket->hasDownloads() === true) {
            return (string) __('shop_public.summary.waiver_needed');
        }

        $seen = $request->input('total');
        $visitor = 'shop-order:'.ClientIp::key($request);
        $address = 'shop-order-to:'.hash('sha256', mb_strtolower(Value::string($cart->checkout['email'] ?? '')));

        if (RateLimiter::tooManyAttempts($visitor, self::PER_HOUR) || RateLimiter::tooManyAttempts($address, self::PER_EMAIL)) {
            return (string) __('shop_public.checkout.too_many');
        }

        try {
            $customer = $this->customers->current($request);
            $order = $this->orders->place($cart, is_string($seen) && preg_match('/^\d{1,17}$/', $seen) === 1 ? (int) $seen : -1, $customer?->id);

            if ($order->wasRecentlyCreated) {
                $this->extensions->agreed(array_values(array_filter($request->array('agree'), is_string(...))), $order);
            }

            if ($customer !== null && $order->wasRecentlyCreated) {
                $this->customers->remember($customer, $order->billing);
            }

            // Where the customer came from, if they let the browser keep it (D-123).
            if ($order->wasRecentlyCreated) {
                $this->leads->record($request, 'order', $order->id, $order->total_gross, $order->currency);
            }

            // A coupon took it all: there is nothing to ask a provider for.
            if ($order->wasRecentlyCreated && $order->total_gross === 0) {
                $this->orders->paid($order);
            }
        } catch (OrderException $exception) {
            return $exception->getMessage();
        }

        RateLimiter::hit($visitor, 3600);
        RateLimiter::hit($address, 3600);

        return $this->withCookies(Methods::isOnline($order->payment_key) && $order->total_gross > 0 ? $this->toPayment($order) : $this->toOrder($order, isNew: true), [$this->carts->count(0)]);
    }

    /** For those with a cart only, who can choose the carrier: it is not a public directory of its points. */
    private function searchPoints(Request $request): JsonResponse
    {
        $carrier = $request->string('carrier')->toString();
        $visitor = 'shop-points|'.ClientIp::key($request);

        if (! SameOrigin::passes($request) || $this->carts->find($request) === null
            || ! array_any($this->shop->shipping(), fn (array $method): bool => $method['enabled'] && $method['kind'] === $carrier)) {
            return new JsonResponse(['message' => (string) __('shop_public.point.unavailable')], 403);
        }

        if (RateLimiter::tooManyAttempts($visitor, self::SEARCHES)) {
            return new JsonResponse(['message' => (string) __('shop_public.point.slow')], 429);
        }

        RateLimiter::hit($visitor, 600);

        try {
            $points = $this->points->search($carrier, strtoupper($request->string('country')->limit(2, '')->toString()), $request->string('q')->limit(60, '')->toString());
        } catch (PickupPointException $error) {
            report($error);

            return new JsonResponse(['message' => (string) __('shop_public.point.unavailable')], 502);
        }

        return new JsonResponse(['points' => array_map(fn (PickupPoint $point): array => ['id' => $point->id, 'name' => $point->name, 'zip' => $point->zip, 'city' => $point->city, 'address' => $point->address], $points)]);
    }

    /**
     * The pickup point chosen on the carrier's map, as the carrier has it.
     *
     * @return array<string, string>|null
     */
    private function point(Request $request, string $carrier, string $country, ValidatorContract $validator): ?array
    {
        [$from, $id] = [...explode(':', (string) $request->string('point'), 2), ''];

        if ($from !== $carrier || $id === '') {
            $validator->errors()->add('point', (string) __('shop_public.point.choose'));

            return null;
        }

        try {
            $point = $this->points->find($carrier, $id, $country);
        } catch (PickupPointException) {
            $validator->errors()->add('point', (string) __('shop_public.point.unavailable'));

            return null;
        }

        if ($point === null) {
            $validator->errors()->add('point', (string) __('shop_public.point.invalid'));
        }

        return $point?->toArray();
    }

    /** @return array<string, string|bool> */
    private function typed(Request $request): array
    {
        $typed = [];

        foreach (['email', 'name', 'phone', 'company', 'tax_number', 'country', 'zip', 'city', 'address', 'shipping_name', 'shipping_country', 'shipping_zip', 'shipping_city', 'shipping_address', 'shipping_method', 'payment_method'] as $key) {
            $value = $request->input($key);
            $typed[$key] = is_string($value) ? trim((string) preg_replace('/\s+/u', ' ', $value)) : '';
        }

        // A shop that sells at home only does not ask for the country.
        foreach (['country', 'shipping_country'] as $key) {
            $typed[$key] = $typed[$key] !== '' ? $typed[$key] : $this->shop->country();
        }

        $note = $request->input('note');

        return [...$typed, 'note' => is_string($note) ? trim(str_replace("\r\n", "\n", $note)) : '', 'other_address' => $request->input('other_address') === '1', 'remind' => $request->input('remind') === '1'];
    }

    /** @return array<string, int> how much VAT is in the total, by the name of the rate */
    private function vat(Quote $quote): array
    {
        $vat = [];

        foreach ($quote->lines() as $line) {
            $vat[$line->vat] = ($vat[$line->vat] ?? 0) + $line->sign() * ($line->gross - $line->net);
        }

        return array_filter($vat);
    }

    /**
     * A page with made-up data, for the builder's canvas (ShopPageEmbed).
     * Nothing is read from or written to the database.
     */
    public function sample(string $page): string
    {
        $tax = $this->taxes->home();
        $currency = $this->shop->currency();
        $line = function (string $name, string $variant, int $quantity, int $gross, string $key) use ($tax, $currency): Line {
            $rate = $tax->rate('normal', 'physical');
            $net = Price::net($gross, $rate);

            return new Line('item', $name, $quantity, $net, Price::gross($net, $rate, $currency), $rate, $tax->name('normal', 'physical'), $variant, 'minta-'.$key, url: '#', key: $key);
        };
        $basket = new Basket([
            $line((string) __('shop_public.sample.product'), '', 2, 49_900_000, '1'),
            $line((string) __('shop_public.sample.other'), (string) __('shop_public.sample.variant'), 1, 129_900_000, '2'),
        ], [], true);
        $methodLine = fn (string $kind, string $name, int $gross): Line => new Line($kind, $name, 1, Price::net($gross, 2700), $gross, 2700, '27%');
        $shipping = new Method('minta', 'delivery', (string) __('shop_public.sample.shipping'), '', $methodLine('shipping', (string) __('shop_public.sample.shipping'), 19_900_000));
        $payment = new Method('transfer', 'transfer', (string) __('shop_public.payments.transfer'), '', $methodLine('payment', (string) __('shop_public.payments.transfer'), 0));
        // Every field of the checkout (typed()), filled like a customer would.
        $typed = [
            ...array_fill_keys(['company', 'tax_number', 'shipping_name', 'shipping_country', 'shipping_zip', 'shipping_city', 'shipping_address', 'note'], ''),
            'email' => 'vevo@example.com', 'name' => (string) __('shop_public.sample.name'), 'phone' => '+36 30 123 4567', 'country' => $this->shop->country(), 'zip' => '1111',
            'city' => 'Budapest', 'address' => (string) __('shop_public.sample.address'), 'shipping_method' => 'minta', 'payment_method' => 'transfer', 'other_address' => false, 'remind' => false,
        ];
        $countries = Countries::names($this->locales->current());

        return match ($page) {
            'cart' => $this->view('cart', ['basket' => $basket, 'notes' => [], 'discount' => null, 'coupon' => null, 'coupons' => true, 'couponError' => null, 'pictures' => [], 'continue' => '#', 'withdrawal' => $this->withdrawal->link()]),
            'checkout' => $this->view('checkout', [
                'basket' => $basket, 'shipping' => ['minta' => $shipping], 'payments' => ['transfer' => $payment], 'countries' => array_intersect_key($countries, array_flip($this->shop->countries())),
                'home' => $this->shop->country(), 'typed' => $typed, 'errors' => [], 'privacy' => null, 'notes' => [], 'simplepay' => '', 'packeta' => '', 'customer' => null,
                'addresses' => collect(), 'account' => '#', 'ready' => true, 'discount' => null, 'reminds' => $this->shop->reminds(),
            ]),
            'summary' => $this->view('summary', [
                'quote' => $quote = new Quote($basket, $shipping, $payment, $tax), 'typed' => $typed, 'notes' => [], 'error' => null, 'vat' => $this->vat($quote), 'about' => [],
                'consents' => [], 'countries' => $countries, 'foreign' => false, 'withdrawal' => $this->withdrawal->link(), 'statement' => '', 'terms' => null, 'privacy' => null,
            ]),
            'order' => $this->view('order', [
                'order' => $this->sampleOrder($basket, $shipping, $payment, $typed), 'measured' => null, 'parcels' => [], 'isNew' => true, 'withdrawal' => $this->withdrawal->link(), 'countries' => $countries,
                'instructions' => (string) __('shop_public.sample.instructions'), 'payment' => null, 'canPay' => false, 'back' => null, 'statement' => '', 'payUrl' => '#',
                'invoices' => [], 'invoiceError' => false, 'downloads' => [], 'more' => '',
            ]),
            default => '',
        };
    }

    /**
     * An order that is never saved, with its lines.
     *
     * @param  array<string, mixed>  $typed
     */
    private function sampleOrder(Basket $basket, Method $shipping, Method $payment, array $typed): Order
    {
        $quote = new Quote($basket, $shipping, $payment, $this->taxes->home());
        $order = (new Order)->forceFill([
            'number' => '2026-00001', 'token' => 'minta', 'locale' => $this->locales->current(), 'currency' => $this->shop->currency(), 'email' => $typed['email'], 'name' => $typed['name'],
            'billing' => [], 'shipping' => null, 'point' => null, 'shipping_name' => $shipping->name, 'payment_key' => 'transfer', 'payment_name' => $payment->name,
            'total_net' => $quote->net(), 'total_gross' => $quote->gross(), 'status' => 'new', 'payment_status' => 'pending', 'tracking' => null,
        ]);
        $order->setRelation('lines', collect(array_map(fn (Line $line): OrderLine => (new OrderLine)->forceFill([
            'kind' => $line->kind, 'name' => $line->name, 'variant' => $line->variant, 'quantity' => $line->quantity, 'unit_net' => $line->unitNet, 'unit_gross' => $line->unitGross,
            'vat_rate' => $line->rate, 'vat_name' => $line->vat, 'line_net' => $line->net, 'line_gross' => $line->gross, 'custom' => null,
        ]), $quote->lines())));

        return $order;
    }

    /** @param array<string, mixed> $data */
    private function view(string $name, array $data): string
    {
        /** @var view-string $view */
        $view = "shop.{$name}";

        return view($view, [
            ...$data,
            'css' => trim((string) file_get_contents(resource_path('shop/checkout.css'))),
            'price' => fn (int $amount): string => Price::format($amount, $this->shop->currency(), $this->locales->current()),
            'link' => fn (string $path): string => $this->urls->to("/{$path}"),
        ])->render();
    }

    /** What the customer has to know about the provider before paying; the texts are the ones the providers ask for. */
    private function statement(string $payment): string
    {
        return Methods::isOnline($payment) ? $this->gateways->statement($payment, (string) __("shop_public.pay.data.{$payment}")) : '';
    }

    /** @param array<string, string> $notes */
    private function note(array $notes): string
    {
        return $notes[$this->locales->current()] ?? $notes[$this->locales->default()] ?? '';
    }

    /** The terms or the privacy notice, in the language drawn if it is translated. */
    private function pageUrl(string $setting): ?string
    {
        return $this->urls->page($setting);
    }

    private function toOrder(Order $order, bool $isNew = false): RedirectResponse
    {
        return $this->to(self::ORDER.'/'.$order->token.($isNew ? '?uj=1' : ''));
    }

    private function to(string $path): RedirectResponse
    {
        return redirect($this->urls->to("/{$path}"), 303);
    }

    /** @param list<Cookie> $cookies */
    private function withCookies(RedirectResponse $response, array $cookies): RedirectResponse
    {
        foreach ($cookies as $cookie) {
            $response->withCookie($cookie);
        }

        return $response;
    }
}
