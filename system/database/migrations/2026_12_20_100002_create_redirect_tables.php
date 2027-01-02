<?php

declare(strict_types=1);

use App\Core\System\Value;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Redirects and the 404 log (FRONTEND.md 7., D-072). */
    public function up(): void
    {
        Schema::create('redirects', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('source', 512)->unique();
            // A prefix rule: "/regi-blog/*" leads everything below it to the target's folder.
            $table->boolean('prefix')->default(false)->index();
            $table->string('target', 1000);
            $table->unsignedSmallInteger('status')->default(301);
            $table->unsignedInteger('hits')->default(0);
            $table->dateTime('last_hit_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('not_found_log', function (Blueprint $table): void {
            $table->id();
            $table->string('path', 512)->unique();
            $table->unsignedInteger('hits')->default(1);
            $table->string('referer', 512)->nullable();
            $table->dateTime('first_seen_at');
            $table->dateTime('last_seen_at')->index();
        });

        // Administrators manage the redirects (like the editors cannot).
        foreach (DB::table('roles')->where('key', 'admin')->get() as $role) {
            $capabilities = Value::strings(json_decode(Value::string($role->capabilities), true));
            DB::table('roles')->where('id', $role->id)->update(['capabilities' => json_encode(array_values(array_unique([...$capabilities, 'redirects.manage'])))]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('not_found_log');
        Schema::dropIfExists('redirects');

        foreach (DB::table('roles')->where('key', 'admin')->get() as $role) {
            $capabilities = Value::strings(json_decode(Value::string($role->capabilities), true));
            DB::table('roles')->where('id', $role->id)->update(['capabilities' => json_encode(array_values(array_diff($capabilities, ['redirects.manage'])))]);
        }
    }
};
