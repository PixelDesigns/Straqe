<?php

declare(strict_types=1);

namespace App\Forms\Mail;

use App\Forms\FormDefinition;
use App\Forms\Models\Submission;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** To the site's people: a form was sent. Answering it writes to the visitor. */
class SubmissionNotification extends Mailable implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public function __construct(public string $submissionId) {}

    public function envelope(): Envelope
    {
        $submission = $this->submission();
        $settings = FormDefinition::settings($submission->form->settings);
        $email = collect($submission->data)->firstWhere('type', 'email')['value'] ?? null;

        return new Envelope(
            subject: MailText::fill($settings['notify']['subject'], $submission),
            replyTo: is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? [new Address($email)] : [],
        );
    }

    public function content(): Content
    {
        $submission = $this->submission();
        $settings = FormDefinition::settings($submission->form->settings);

        return new Content(markdown: 'forms.mail', with: [
            'body' => MailText::fill($settings['notify']['body'], $submission),
            'files' => $submission->files->map(fn ($file): array => ['name' => $file->name, 'url' => route('forms.files.show', $file->id)])->all(),
            'link' => route('forms.submissions.show', $submission->id),
        ]);
    }

    private function submission(): Submission
    {
        return Submission::query()->with(['form', 'files'])->findOrFail($this->submissionId);
    }
}
