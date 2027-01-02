<?php

declare(strict_types=1);

namespace App\Forms;

use App\Core\Activity\ActivityLogger;
use App\Core\Leads\LeadSources;
use App\Core\Models\User;
use App\Core\Payments\Payments;
use App\Core\System\Value;
use App\Forms\Models\Form;
use App\Forms\Models\Submission;

/** Deleting sends: their files go with them, and it is logged (personal data). */
final readonly class SubmissionService
{
    public function __construct(private FormFiles $files, private ActivityLogger $log) {}

    /** @param  list<string>  $ids */
    public function delete(Form $form, array $ids, User $user): int
    {
        $submissions = Submission::query()->whereIn('form_id', Form::query()->where('translation_group', $form->translation_group)->pluck('id'))->whereKey($ids)->get();

        foreach ($submissions as $submission) {
            $this->files->forget($submission);
            $submission->delete();
        }

        if ($submissions->isNotEmpty()) {
            $this->log->log('form.submissions_deleted', $form, ['name' => $form->name, 'count' => $submissions->count()], $user);
        }

        return $submissions->count();
    }

    /** A whole form with its sends and their files. */
    public function deleteForm(Form $form): void
    {
        Submission::query()->where('form_id', $form->id)->each(fn (Submission $submission) => $this->files->forget($submission));
        $ids = array_values(Submission::query()->where('form_id', $form->id)->pluck('id')->map(fn (mixed $id): string => Value::string($id))->all());
        app(LeadSources::class)->forget('form', $ids);
        app(Payments::class)->forget(FormPayments::TYPE, $ids);
    }
}
