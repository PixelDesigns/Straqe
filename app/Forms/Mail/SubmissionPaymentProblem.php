<?php

declare(strict_types=1);

namespace App\Forms\Mail;

use App\Core\Mail\QueuedMail;
use App\Forms\Models\Submission;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** To the site's people: money came for a send, but a person has to look at it. */
class SubmissionPaymentProblem extends QueuedMail
{
    public function __construct(public string $submissionId, public string $problem) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: (string) __('forms.payment.problem_subject', ['name' => $this->submission()->form->name]));
    }

    public function content(): Content
    {
        $submission = $this->submission();

        return new Content(markdown: 'forms.mail', with: [
            'body' => (string) __("payments.problems.{$this->problem}"),
            'files' => [],
            'link' => route('forms.submissions.show', $submission->id),
        ]);
    }

    private function submission(): Submission
    {
        return Submission::query()->with('form')->findOrFail($this->submissionId);
    }
}
