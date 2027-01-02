<?php

declare(strict_types=1);

namespace App\Shop\Storefront;

use App\Content\PublicUrls;
use App\Content\Views\ModulePage;
use App\Core\Http\ClientIp;
use App\Core\Http\SameOrigin;
use App\Core\System\Value;
use App\Shop\Orders\Order;
use App\Shop\Withdrawals\WithdrawalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;

/**
 * "/elallas", and "/elallas/{token}" from an order, already filled in. It is
 * open to anybody at any time, without an account; the law gives the words
 * of the link and of the button.
 */
final readonly class WithdrawalPage
{
    public const string PATH = 'elallas';

    private const int PER_HOUR = 10;

    private const int PER_EMAIL = 5;

    public function __construct(private WithdrawalService $withdrawals, private PublicUrls $urls) {}

    public function show(Request $request, string $rest): ModulePage|RedirectResponse|null
    {
        $order = preg_match('/^[A-Za-z0-9]{40}$/', $rest) === 1 ? Order::query()->with('lines')->where('token', $rest)->whereNull('anonymized_at')->first() : null;

        if ($rest !== '' && $order === null) {
            return null;
        }

        $typed = $order === null ? [] : ['name' => $order->name, 'email' => $order->email, 'order_number' => $order->number];
        $errors = [];
        $failed = null;

        if ($request->isMethod('POST')) {
            foreach (['name', 'email', 'order_number'] as $key) {
                $value = $request->input($key);
                $typed[$key] = is_string($value) ? trim((string) preg_replace('/\s+/u', ' ', $value)) : '';
            }

            $what = $request->input('what');
            $typed['what'] = is_string($what) ? trim(str_replace("\r\n", "\n", $what)) : '';
            $validator = Validator::make($typed, [
                'name' => ['required', 'max:100'],
                'email' => ['required', 'email', 'max:254'],
                'order_number' => ['required', 'max:40'],
                'what' => ['max:2000'],
            ], attributes: Value::texts(trans('shop_public.fields')));
            $visitor = 'shop-withdrawal:'.ClientIp::key($request);
            $address = 'shop-withdrawal-to:'.hash('sha256', mb_strtolower($typed['email']));

            if ($validator->fails()) {
                $errors = array_map(fn (array $messages): string => (string) $messages[0], $validator->errors()->toArray());
            } elseif (! SameOrigin::passes($request)) {
                $failed = (string) __('shop_public.withdrawal.again');
            } elseif (RateLimiter::tooManyAttempts($visitor, self::PER_HOUR) || RateLimiter::tooManyAttempts($address, self::PER_EMAIL)) {
                $failed = (string) __('shop_public.withdrawal.too_many');
            } else {
                RateLimiter::hit($visitor, 3600);
                RateLimiter::hit($address, 3600);
                $this->withdrawals->receive(['name' => $typed['name'], 'email' => $typed['email'], 'order_number' => $typed['order_number'], 'what' => $typed['what']]);

                // A reload must not send it again.
                return redirect($this->urls->to('/'.self::PATH).'?kesz=1', 303);
            }
        }

        return new ModulePage((string) __('shop_public.withdrawal.title'), $this->form([
            'action' => $this->urls->to('/'.self::PATH.($rest === '' ? '' : "/{$rest}")),
            'done' => $request->isMethod('GET') && $request->query('kesz') === '1',
            'typed' => $typed,
            'errors' => $errors,
            'failed' => $failed,
            'excluded' => $order === null ? [] : $order->lines->where('no_withdrawal', true)->map(fn ($line): string => trim("{$line->name} {$line->variant}"))->values()->all(),
        ]), $errors === [] && $failed === null ? 200 : 422, private: true, embed: 'shop-page:withdrawal');
    }

    /** The empty form, for the builder's canvas (ShopPageEmbed). */
    public function sample(): string
    {
        return $this->form(['action' => '#', 'done' => false, 'typed' => [], 'errors' => [], 'failed' => null, 'excluded' => []]);
    }

    /** @param array<string, mixed> $data */
    private function form(array $data): string
    {
        return view('shop.withdrawal', [...$data, 'css' => trim((string) file_get_contents(resource_path('shop/checkout.css')))])->render();
    }

    /** The link every page of the shop shows. */
    public function link(?string $token = null): string
    {
        return '<a href="'.e($this->urls->to('/'.self::PATH.($token === null ? '' : "/{$token}"))).'">'.e(__('shop_public.withdrawal.link')).'</a>';
    }
}
