<?php

declare(strict_types=1);

namespace App\Content\Fields;

use App\Core\Models\User;

/** Until the media layer binds the real one. */
final class NoMediaLibrary implements MediaLibrary
{
    public function existing(array $ids, array $kinds = []): array
    {
        return [];
    }

    public function privateFile(string $id): ?array
    {
        return null;
    }

    public function import(string $path, string $name, User $user): ?string
    {
        return null;
    }

    public function summaries(array $ids): array
    {
        return [];
    }

    public function pictures(array $ids, string $locale): array
    {
        return [];
    }
}
