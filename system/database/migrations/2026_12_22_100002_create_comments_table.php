<?php

declare(strict_types=1);

use App\Core\System\Value;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The comments of the blog posts (M10.5): replies one level deep, always moderated. */
    public function up(): void
    {
        Schema::create('comments', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('entry_id')->constrained('entries')->cascadeOnDelete();
            $table->ulid('parent_id')->nullable()->index();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 100);
            $table->string('email', 254)->index();
            $table->text('body');
            $table->string('status', 16)->default('pending');
            $table->boolean('notify')->default(false);
            $table->string('token', 40)->nullable()->unique();
            $table->string('locale', 10)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->index(['entry_id', 'status']);
            $table->index(['status', 'created_at']);
        });

        foreach (DB::table('roles')->whereIn('key', ['admin', 'editor'])->get() as $role) {
            $capabilities = Value::strings(json_decode(Value::string($role->capabilities), true));
            DB::table('roles')->where('id', $role->id)->update(['capabilities' => json_encode(array_values(array_unique([...$capabilities, 'comments.moderate'])))]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('comments');
    }
};
