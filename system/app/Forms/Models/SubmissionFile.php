<?php

declare(strict_types=1);

namespace App\Forms\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A file a visitor sent with a form, kept outside the public folder and
 * given out only to someone signed in (D-083).
 *
 * @property string $id
 * @property string $submission_id
 * @property string $field
 * @property string $name
 * @property string $path relative to the "local" disk
 * @property string $mime
 * @property int $size
 * @property-read Submission $submission
 */
class SubmissionFile extends Model
{
    use HasUlids;

    public $timestamps = false;

    protected $table = 'form_submission_files';

    protected $guarded = [];

    /** @return BelongsTo<Submission, $this> */
    public function submission(): BelongsTo
    {
        return $this->belongsTo(Submission::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['size' => 'integer'];
    }
}
