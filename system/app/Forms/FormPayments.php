<?php

declare(strict_types=1);

namespace App\Forms;

use App\Content\Locales;
use App\Content\PublicUrls;
use App\Content\Views\ModulePage;
use App\Core\Activity\ActivityLogger;
use App\Core\Http\SameOrigin;
use App\Core\Http\SiteUrl;
use App\Core\Models\User;
use App\Core\Money\Price;
use App\Core\Payments\Bill;
use App\Core\Payments\Gateways;
use App\Core\Payments\Payment;
use App\Core\Payments\PaymentException;
use App\Core\Payments\Payments;
use App\Core\Payments\PaymentSubject;
use App\Forms\Mail\SubmissionPaymentProblem;
use App\Forms\Models\Form;
use App\Forms\Models\Submission;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\RedirectResponse;

/** Paying inside a form (D-148): the send is kept first, then the visitor pays it at the provider. */
final readonly class FormPayments implements PaymentSubject
{
    public const string TYPE = 'form';

    /** The visitor's page of a send: "/fizetes/{token}". */
    public const string PATH = 'fizetes';

    /** Where the provider sends the visitor back: "/fizetes/{token}/vissza". */
    private const string BACK = 'vissza';

    public function __construct(private Payments $payments, private Gateways $gateways, private SubmissionLetters $letters, private PublicUrls $urls, private Locales $locales, private ActivityLogger $log) {}

    /**
     * The ways this form can be paid.
     *
     * @param  array{enabled: bool, currency: string, gateways: list<string>, amount: string, field: string, title: string}  $payment
     * @return list<string>
     */
    public function gateways(array $payment): array
    {
        $ready = $this->gateways->ready($payment['currency']);

        return $payment['gateways'] === [] ? $ready : array_values(array_intersect($ready, $payment['gateways']));
    }

    /**
     * What this send costs: rounded to what the currency has.
     *
     * @param  array{enabled: bool, currency: string, gateways: list<string>, amount: string, field: string, title: string}  $payment
     * @param  array<string, float>  $numbers  the answers and the calculated fields
     */
    public static function amount(array $payment, array $numbers): int
    {
        $step = 10 ** (4 - Price::CURRENCIES[$payment['currency']]);
        $amount = $payment['field'] === '' ? Price::parse($payment['amount']) ?? 0 : (int) round(min(Price::MAX / Price::UNIT, max(0.0, $numbers[$payment['field']] ?? 0.0)) * Price::UNIT);

        return intdiv(2 * $amount + $step, 2 * $step) * $step;
    }

    public function owe(Submission $submission, string $gateway, int $amount, string $currency): void
    {
        $submission->forceFill(['pay_token' => Str::random(40), 'pay_gateway' => $gateway, 'pay_amount' => $amount, 'pay_currency' => $currency, 'pay_status' => 'pending'])->save();
    }

    /** The provider's page, or our own that tells what went wrong. */
    public function start(Submission $submission): string
    {
        try {
            return $this->payments->start(self::TYPE, $submission->id) ?? $this->page($submission).'?allapot=1';
        } catch (PaymentException) {
            return $this->page($submission).'?allapot=hiba';
        }
    }

    /** The visitor's page: /fizetes/{token}. */
    public function show(Request $request, string $rest): ModulePage|RedirectResponse|null
    {
        [$token, $what] = [...explode('/', $rest, 2), ''];
        $submission = preg_match('/^[A-Za-z0-9]{40}$/', $token) === 1 ? Submission::query()->with('form')->where('pay_token', $token)->first() : null;

        if ($submission === null || ! in_array($what, ['', self::BACK], true)) {
            return null;
        }

        if ($what === self::BACK) {
            $this->payments->back(self::TYPE, $submission->id, $request);

            return redirect($this->page($submission).'?allapot=1', 303);
        }

        if ($request->isMethod('POST')) {
            // Not from another site, and not without end: each one is a call to the provider.
            return redirect()->away(SameOrigin::passes($request) && RateLimiter::attempt("form-pay:{$submission->id}", 10, fn (): bool => true, 3600) ? $this->start($submission) : $this->page($submission), 303);
        }

        $settings = FormDefinition::settings($submission->form->settings, $submission->locale);
        $gateway = (string) $submission->pay_gateway;

        return new ModulePage((string) __('payments_public.title'), view('forms.payment', [
            'title' => $settings['payment']['title'] ?: $submission->form->name,
            'success' => $settings['success'],
            'next' => $settings['redirect'],
            'status' => $submission->pay_status,
            'payment' => $this->payments->last(self::TYPE, $submission->id),
            'canPay' => $this->payments->canPay(self::TYPE, $submission->id),
            'back' => $request->query('allapot'),
            'total' => Price::format((int) $submission->pay_amount, (string) $submission->pay_currency, $this->locales->current()),
            'method' => (string) __("payments_public.gateways.{$gateway}"),
            'isTest' => $this->gateways->get($gateway)?->isTest() === true,
            'statement' => $this->gateways->statement($gateway, (string) __("payments_public.data.{$gateway}")),
            'payUrl' => $this->page($submission),
            'measured' => $this->measured($submission),
        ])->render(), private: true);
    }

    public function capability(): string
    {
        return 'forms.submissions';
    }

    public function bill(string $id): ?Bill
    {
        $submission = Submission::query()->with('form')->find($id);

        if ($submission === null || $submission->pay_status !== 'pending') {
            return null;
        }

        $settings = FormDefinition::settings($submission->form->settings, $submission->locale);
        $answers = collect($submission->data);
        $of = fn (string $type): string => is_string($value = $answers->firstWhere('type', $type)['value'] ?? null) ? $value : '';

        return new Bill($this->number($submission), (string) $submission->pay_gateway, (int) $submission->pay_amount, (string) $submission->pay_currency,
            $settings['payment']['title'] ?: $submission->form->name, $of('email'), $of('name'), $submission->locale ?? $this->locales->default());
    }

    public function backUrl(string $id): string
    {
        return SiteUrl::to($this->page(Submission::query()->findOrFail($id)).'/'.self::BACK);
    }

    public function paid(Payment $payment): ?string
    {
        $submission = Submission::query()->with('form')->lockForUpdate()->findOrFail($payment->subject_id);

        if ($submission->pay_status !== 'pending') {
            return 'twice';
        }

        $submission->forceFill(['pay_status' => 'paid', 'paid_at' => now()])->save();
        // Until now nobody was told: an unpaid send is only a try.
        $this->letters->send($submission);

        return null;
    }

    public function problem(Payment $payment, string $problem): void
    {
        $submission = Submission::query()->with('form')->findOrFail($payment->subject_id);
        $recipients = FormDefinition::settings($submission->form->settings)['notify']['to'];

        if ($recipients !== []) {
            Mail::to($recipients)->queue(new SubmissionPaymentProblem($submission->id, $problem));
        }
    }

    public function refunded(Payment $payment, int $amount, bool $isAll, ?User $user): void
    {
        $submission = Submission::query()->with('form')->findOrFail($payment->subject_id);
        $this->log->log('form.refund', $submission->form, ['name' => $submission->form->name, 'amount' => Price::format($amount, $payment->currency)], $user);

        if ($isAll) {
            $submission->forceFill(['pay_status' => 'refunded'])->save();
        }
    }

    /** What the visitor and the site can refer to. */
    public function number(Submission $submission): string
    {
        return 'F-'.strtoupper(substr($submission->id, -8));
    }

    /** @return list<string> the providers the forms are paid with, for the privacy notice */
    public function used(): array
    {
        $used = [];

        foreach (Form::query()->get(['id', 'settings']) as $form) {
            $payment = FormDefinition::settings($form->settings)['payment'];
            $used = $payment['enabled'] ? [...$used, ...$this->gateways($payment)] : $used;
        }

        return array_values(array_unique($used));
    }

    private function page(Submission $submission): string
    {
        return $this->urls->to('/'.self::PATH."/{$submission->pay_token}", $submission->locale ?? $this->locales->default());
    }

    /**
     * For the measuring codes (D-146): nothing of the visitor.
     *
     * @return array<string, mixed>|null
     */
    private function measured(Submission $submission): ?array
    {
        if ($submission->pay_status !== 'paid' || CarbonImmutable::parse($submission->paid_at)->lt(now()->subHours(48))) {
            return null;
        }

        $value = round((float) Price::decimal((int) $submission->pay_amount), 2);

        return ['name' => 'purchase', 'id' => $this->number($submission), 'value' => $value, 'currency' => $submission->pay_currency, 'tax' => 0, 'shipping' => 0, 'coupon' => null,
            'items' => [['id' => $submission->form_id, 'name' => $submission->form->name, 'variant' => '', 'price' => $value, 'quantity' => 1]]];
    }
}
