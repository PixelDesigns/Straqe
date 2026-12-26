<?php

declare(strict_types=1);

namespace App\Comments\Models;

use App\Content\Models\Entry;
use App\Core\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A visitor's (or the site's) comment on a blog post (M10.5).
 *
 * @property string $id
 * @property string $entry_id
 * @property string|null $parent_id the comment it answers; replies are one level deep
 * @property int|null $user_id set when someone of the site answered from the admin
 * @property string $name
 * @property string $email
 * @property string $body plain text
 * @property string $status pending, approved or spam
 * @property bool $notify the writer asked for an e-mail about replies
 * @property string|null $token for the "stop these e-mails" link
 * @property string|null $locale
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable|null $approved_at
 * @property-read Entry $entry
 * @property-read Comment|null $parent
 * @property-read User|null $user
 */
class Comment extends Model
{
    use HasUlids;

    public const string PENDING = 'pending';

    public const string APPROVED = 'approved';

    public const string SPAM = 'spam';

    public const null UPDATED_AT = null;

    protected $guarded = [];

    /** @return BelongsTo<Entry, $this> */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(Entry::class);
    }

    /** @return BelongsTo<Comment, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['notify' => 'boolean', 'created_at' => 'immutable_datetime', 'approved_at' => 'immutable_datetime'];
    }
}
