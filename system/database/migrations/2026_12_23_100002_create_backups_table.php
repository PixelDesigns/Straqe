<?php

declare(strict_types=1);

use App\Core\System\Value;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The backups of the site (M14) and the right to make them. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backups', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            // manual, scheduled, safety (before a restore)
            $table->string('kind', 20);
            // pending, running, done, failed
            $table->string('status', 20)->index();
            $table->string('file', 200)->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->json('state')->nullable();
            $table->string('error', 1000)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        foreach (DB::table('roles')->where('key', 'admin')->get() as $role) {
            $capabilities = Value::strings(json_decode(Value::string($role->capabilities), true));
            DB::table('roles')->where('id', $role->id)->update(['capabilities' => json_encode(array_values(array_unique([...$capabilities, 'backups.manage'])))]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('backups');
    }
};
