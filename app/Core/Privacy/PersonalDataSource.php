<?php

declare(strict_types=1);

namespace App\Core\Privacy;

use Carbon\CarbonInterface;

/**
 * A place where a module keeps what visitors gave (form sends, comments).
 * The privacy tools find, export and erase a person's data through it.
 */
interface PersonalDataSource
{
    /** What it is, for the admin: "Űrlap-beküldések". */
    public function label(): string;

    /**
     * Everything kept about the e-mail address, newest first.
     *
     * @return list<array{id: string, title: string, date: string, fields: array<string, string>, files: list<array{name: string, path: string}>}> files: absolute paths
     */
    public function find(string $email): array;

    /** Deletes everything kept about the e-mail address; how many items went. */
    public function erase(string $email): int;

    /** The automatic deletion: what is older than the date goes; how many items went. */
    public function purge(CarbonInterface $before): int;
}
