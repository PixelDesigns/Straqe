<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Core\Install\Installation;
use App\Core\Models\Role;
use App\Core\Models\User;
use Illuminate\Database\Seeder;

/** Local development: one account per role, all with the password "password". */
class DatabaseSeeder extends Seeder
{
    public function run(Installation $installation): void
    {
        User::factory()->role(Role::DEVELOPER)->create(['name' => 'Teszt Fejlesztő', 'email' => 'dev@example.com']);
        User::factory()->role(Role::ADMIN)->create(['name' => 'Teszt Adminisztrátor', 'email' => 'admin@example.com']);
        User::factory()->create(['name' => 'Teszt Szerkesztő', 'email' => 'editor@example.com']);

        $installation->markInstalled();
    }
}
