<?php

declare(strict_types=1);

namespace App\Core\Privacy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Whose data it is, by an e-mail address (D-204). The database takes "á" and
 * "a" for the same letter, so "x@gmaíl.com" would find what belongs to
 * "x@gmail.com". Here the two differ; only the case does not matter.
 */
final class EmailMatch
{
    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function on(Builder $query, string $email): Builder
    {
        // The first is for the index, the second for the letters.
        return $query->where('email', $email)->whereRaw('lower(email) = ? collate utf8mb4_bin', [mb_strtolower($email)]);
    }
}
