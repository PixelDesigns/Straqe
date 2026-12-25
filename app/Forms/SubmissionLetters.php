<?php

declare(strict_types=1);

namespace App\Forms;

use App\Content\Locales;
use App\Core\Language\AdminLanguage;
use App\Core\Settings\Settings;
use App\Forms\Mail\SubmissionConfirmation;
use App\Forms\Mail\SubmissionNotification;
use App\Forms\Models\Submission;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The letters about a send: when it arrives, or when it is paid (D-148).
 * They go through the queue (the cron sends them), so the visitor does not
 * wait for the mail server.
 */
final readonly class SubmissionLetters
{
    /** Thank-you letters to one address in an hour, from all the forms together. */
    public const int CONFIRMS_PER_HOUR = 3;

    public function __construct(private Settings $settings, private Locales $locales) {}

    public function send(Submission $submission): void
    {
        $settings = FormDefinition::settings($submission->form->settings);
        $recipients = $settings['notify']['to'] ?: array_filter([$this->settings->string('mail.from_address')]);

        if ($settings['notify']['enabled'] && $recipients !== []) {
            Mail::to($recipients)->locale(app(AdminLanguage::class)->ofAddress($recipients[0]))->queue(new SubmissionNotification($submission->id));
        }

        $address = collect($submission->data)->firstWhere('key', $settings['confirm']['field'])['value'] ?? null;

        // Whose address it is, nobody knows: the site must not write to a stranger again and again.
        if ($settings['confirm']['enabled'] && is_string($address) && filter_var($address, FILTER_VALIDATE_EMAIL) !== false
            && RateLimiter::attempt('form-confirm:'.sha1(mb_strtolower($address)), self::CONFIRMS_PER_HOUR, fn (): bool => true, 3600)) {
            // In the language the visitor wrote in.
            Mail::to($address)->locale($submission->locale ?? $this->locales->default())->queue(new SubmissionConfirmation($submission->id));
        }
    }
}
