<?php

declare(strict_types=1);

namespace App\Forms;

use App\Core\Settings\Settings;
use App\Core\System\Value;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * A captcha of an outside service, when the built-in traps are not enough
 * (D-081): Cloudflare Turnstile, hCaptcha or Google reCAPTCHA v2/v3. The
 * widget is drawn in the form, the answer is checked here, server to server.
 */
final readonly class Captcha
{
    /** @var array<string, array{script: string, field: string, verify: string, widget: string}> */
    public const array PROVIDERS = [
        'turnstile' => [
            'script' => 'https://challenges.cloudflare.com/turnstile/v0/api.js',
            'field' => 'cf-turnstile-response',
            'verify' => 'https://challenges.cloudflare.com/turnstile/v0/siteverify',
            'widget' => 'cf-turnstile',
        ],
        'hcaptcha' => [
            'script' => 'https://js.hcaptcha.com/1/api.js',
            'field' => 'h-captcha-response',
            'verify' => 'https://api.hcaptcha.com/siteverify',
            'widget' => 'h-captcha',
        ],
        'recaptcha_v2' => [
            'script' => 'https://www.google.com/recaptcha/api.js',
            'field' => 'g-recaptcha-response',
            'verify' => 'https://www.google.com/recaptcha/api/siteverify',
            'widget' => 'g-recaptcha',
        ],
        'recaptcha_v3' => [
            'script' => 'https://www.google.com/recaptcha/api.js?render=',
            'field' => 'g-recaptcha-response',
            'verify' => 'https://www.google.com/recaptcha/api/siteverify',
            'widget' => '',
        ],
    ];

    public function __construct(private Settings $settings) {}

    public function provider(): string
    {
        $provider = $this->settings->string('captcha.provider');

        return isset(self::PROVIDERS[$provider]) && $this->siteKey() !== '' && $this->settings->string('captcha.secret') !== '' ? $provider : '';
    }

    public function siteKey(): string
    {
        return $this->settings->string('captcha.site_key');
    }

    /**
     * The widget, for a form that asks for it. The service's script is only
     * named here (data-cms-captcha): the form loads it when the visitor
     * first touches the form, so a page view alone sends nothing to the
     * service (ePrivacy 5(3), audit 2026-12).
     */
    public function markup(): string
    {
        $provider = $this->provider();

        if ($provider === '') {
            return '';
        }

        $key = htmlspecialchars($this->siteKey(), ENT_QUOTES, 'UTF-8');
        $script = self::PROVIDERS[$provider]['script'];

        // v3 has no widget: the send script asks for a token first.
        if ($provider === 'recaptcha_v3') {
            return '<input type="hidden" name="g-recaptcha-response" value="" data-recaptcha-v3="'.$key.'" data-cms-captcha="'.$script.$key.'">';
        }

        return '<div class="b-form-captcha '.self::PROVIDERS[$provider]['widget'].'" data-sitekey="'.$key.'" data-cms-captcha="'.$script.'"></div>';
    }

    /**
     * Whether the service says the sender is a person. When the service
     * cannot be reached the send goes through: the built-in traps still work,
     * and no customer is lost to someone else's outage.
     */
    public function passes(Request $request): bool
    {
        $provider = $this->provider();

        if ($provider === '') {
            return true;
        }

        $answer = $request->input(self::PROVIDERS[$provider]['field']);

        if (! is_string($answer) || $answer === '' || strlen($answer) > 4096) {
            return false;
        }

        try {
            $response = Http::asForm()->timeout(10)->post(self::PROVIDERS[$provider]['verify'], [
                'secret' => $this->settings->string('captcha.secret'),
                // The visitor's address is not needed for the check, so it is not sent (data minimisation).
                'response' => $answer,
            ]);
        } catch (ConnectionException) {
            report(new \RuntimeException('Captcha service unreachable: '.$provider));

            return true;
        }

        if ($response->json('success') !== true) {
            return false;
        }

        return $provider !== 'recaptcha_v3'
            || Value::float($response->json('score', 0)) >= max(0.1, min(0.9, Value::float($this->settings->get('captcha.score'))));
    }
}
