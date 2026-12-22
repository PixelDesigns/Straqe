<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 64)->unique();
            $table->string('name');
            $table->json('capabilities');
            $table->boolean('is_system')->default(false);
            $table->boolean('requires_two_factor')->default(false);
            $table->timestamps();
        });

        // The developer role needs no list: it implicitly has every capability.
        $roles = [
            ['developer', 'Fejlesztő', [], true],
            ['admin', 'Adminisztrátor', ['users.view', 'users.invite', 'users.edit', 'users.delete', 'settings.general', 'settings.mail'], true],
            ['editor', 'Szerkesztő', [], false],
        ];

        foreach ($roles as [$key, $name, $capabilities, $requiresTwoFactor]) {
            DB::table('roles')->insert([
                'key' => $key,
                'name' => $name,
                'capabilities' => json_encode($capabilities),
                'is_system' => true,
                'requires_two_factor' => $requiresTwoFactor,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->foreignId('role_id')->after('password')->constrained()->restrictOnDelete();
            $table->string('locale', 10)->default('hu')->after('role_id');
            $table->string('status', 16)->default('active')->after('locale');
            $table->timestamp('last_login_at')->nullable()->after('two_factor_confirmed_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('role_id');
            $table->dropColumn(['locale', 'status', 'last_login_at']);
        });

        Schema::dropIfExists('roles');
    }
};
