<?php

declare(strict_types=1);

namespace App\Forms;

use App\Core\Leads\LeadSources;
use App\Core\Money\Price;
use App\Core\Privacy\PersonalDataSource;
use App\Forms\Models\Submission;
use App\Forms\Models\SubmissionFile;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/** The form sends as personal data (M10.4): found by any answer equal to the e-mail address. */
final readonly class SubmissionData implements PersonalDataSource
{
    public function __construct(private FormFiles $files) {}

    public function label(): string
    {
        return (string) __('forms.privacy_label');
    }

    public function find(string $email): array
    {
        return array_values($this->matching($email)->map(fn (Submission $submission): array => [
            'id' => $submission->id,
            'title' => $submission->form->name,
            'date' => $submission->created_at->format('Y-m-d H:i'),
            'fields' => self::fields($submission),
            'files' => array_values($submission->files->map(fn (SubmissionFile $file): array => ['name' => $file->name, 'path' => Storage::disk('local')->path($file->path)])->all()),
        ])->all());
    }

    public function erase(string $email): int
    {
        $submissions = $this->matching($email);
        $submissions->each(function (Submission $submission): void {
            $this->files->forget($submission);
            $submission->delete();
        });

        return $submissions->count();
    }

    public function purge(CarbonInterface $before): int
    {
        $count = 0;

        Submission::query()->where('created_at', '<', $before)->eachById(function (Submission $submission) use (&$count): void {
            $this->files->forget($submission);
            $submission->delete();
            $count++;
        });

        return $count;
    }

    /** @return Collection<int, Submission> */
    private function matching(string $email)
    {
        if ($email === '' || ! str_contains($email, '@')) {
            return new Collection;
        }

        // The search text narrows it down; the answers decide (no partial matches).
        return Submission::query()->with(['form', 'files'])
            // Sends from before the search text (M6.3) have none: they are read too.
            ->where(fn ($query) => $query->where('search', 'like', '%'.addcslashes($email, '%_\\').'%')->orWhereNull('search'))
            ->latest('created_at')->get()
            ->filter(fn (Submission $submission): bool => collect($submission->data)->contains(
                fn (array $answer): bool => ! is_array($answer['value']) && mb_strtolower(trim($answer['value'])) === $email,
            ))->values();
    }

    /** @return array<string, string> */
    private static function fields(Submission $submission): array
    {
        $fields = [];

        foreach ($submission->data as $answer) {
            $label = $answer['label'] !== '' ? $answer['label'] : $answer['key'];
            $fields[isset($fields[$label]) ? "{$label} ({$answer['key']})" : $label] = is_array($answer['value']) ? implode(', ', $answer['value']) : $answer['value'];
        }

        if ($submission->pay_status !== null) {
            $fields[(string) __('payments.title')] = Price::format((int) $submission->pay_amount, (string) $submission->pay_currency).', '.__("payments.statuses.{$submission->pay_status}");
        }

        $source = app(LeadSources::class)->text('form', $submission->id);

        return $source === '' ? $fields : [...$fields, (string) __('forms.privacy_source') => $source];
    }
}
