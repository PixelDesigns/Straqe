<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const array GRANTED = ['builder.content'];

    /** Administrators and editors edit the content of builder pages (BUILDER.md 9.). */
    public function up(): void
    {
        $this->change(fn (array $capabilities): array => array_values(array_unique([...$capabilities, ...self::GRANTED])));
    }

    public function down(): void
    {
        $this->change(fn (array $capabilities): array => array_values(array_diff($capabilities, self::GRANTED)));
    }

    /** @param Closure(array<mixed>): array<mixed> $change */
    private function change(Closure $change): void
    {
        foreach (DB::table('roles')->whereIn('key', ['admin', 'editor'])->get() as $role) {
            DB::table('roles')->where('id', $role->id)->update([
                'capabilities' => json_encode($change((array) json_decode((string) $role->capabilities, true))),
            ]);
        }
    }
};
