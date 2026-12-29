<?php

declare(strict_types=1);

namespace App\Core\Access;

/** Somebody signed in on the public pages: a user of the admin, or an account of a module (a customer). */
final readonly class Person
{
    public function __construct(public string $kind, public string $id, public string $name, public string $email) {}

    /** The same person again, wherever it is written down: "customer:01j…". */
    public function key(): string
    {
        return "{$this->kind}:{$this->id}";
    }
}
