<?php

declare(strict_types=1);

namespace App\Forms\Mail;

use App\Forms\FormDefinition;
use App\Forms\Models\Submission;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** To the visitor: their send arrived. No links into the admin, no files. */
class SubmissionConfirmation extends Mailable implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public function __construct(public string $submissionId) {}

    public function envelope(): Envelope
    {
        $submission = $this->submission();

        return new Envelope(subject: MailText::fill(FormDefinition::settings($submission->form->settings)['confirm']['subject'], $submission));
    }

    public function content(): Content
    {
        $submission = $this->submission();

        return new Content(markdown: 'forms.mail', with: [
            'body' => MailText::fill(FormDefinition::settings($submission->form->settings)['confirm']['body'], $submission),
            'files' => [],
            'link' => null,
        ]);
    }

    private function submission(): Submission
    {
        return Submission::query()->with('form')->findOrFail($this->submissionId);
    }
}
