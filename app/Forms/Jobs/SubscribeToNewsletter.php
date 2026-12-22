<?php

declare(strict_types=1);

namespace App\Forms\Jobs;

use App\Forms\FormDefinition;
use App\Forms\Models\Submission;
use App\Forms\Newsletter\NewsletterException;
use App\Forms\Newsletter\Newsletters;
use App\Forms\Newsletter\Subscriber;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

/**
 * Signs the sender up with the form's newsletter service, from the queue:
 * the visitor does not wait for it. A refusal of the service is noted on
 * the send; a network trouble is tried again later.
 */
class SubscribeToNewsletter implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 600];

    public function __construct(public string $submissionId) {}

    public function handle(Newsletters $newsletters): void
    {
        $submission = Submission::query()->with('form')->find($this->submissionId);

        if ($submission === null) {
            return;
        }

        $settings = FormDefinition::settings($submission->form->settings)['newsletter'];
        $key = $newsletters->key($settings['provider']);
        $provider = $newsletters->provider($settings['provider']);
        $subscriber = self::subscriber($submission);

        try {
            match (true) {
                $provider === null || $key === '' => throw new NewsletterException((string) __('forms.newsletter.no_key')),
                $subscriber === null => throw new NewsletterException((string) __('forms.newsletter.no_email')),
                default => $provider->subscribe($key, $settings['list'], $subscriber, [
                    'double_optin' => $settings['double_optin'],
                    'tags' => $settings['tags'],
                    'template' => $settings['template'],
                    'redirect' => rtrim(config()->string('app.url'), '/').'/',
                ]),
            };
            $submission->forceFill(['newsletter' => 'ok'])->save();
        } catch (NewsletterException $error) {
            // The service said no (a wrong list, a bad address): trying again would not help.
            $submission->forceFill(['newsletter' => 'error|'.mb_substr($error->getMessage(), 0, 450)])->save();
        }
    }

    public function failed(Throwable $error): void
    {
        Submission::query()->whereKey($this->submissionId)->update(['newsletter' => 'error|'.mb_substr($error->getMessage(), 0, 450)]);
    }

    /** The first e-mail and name of the send. */
    private static function subscriber(Submission $submission): ?Subscriber
    {
        $email = null;
        $first = '';
        $last = '';

        foreach ($submission->data as $answer) {
            if ($answer['type'] === 'email' && $email === null && is_string($answer['value']) && filter_var($answer['value'], FILTER_VALIDATE_EMAIL) !== false) {
                $email = $answer['value'];
            }

            if ($answer['type'] === 'name' && $first === '' && $last === '') {
                $last = (string) ($answer['parts']['last'] ?? '');
                $first = (string) ($answer['parts']['first'] ?? '');
            }
        }

        return $email === null ? null : new Subscriber($email, $first, $last);
    }
}
