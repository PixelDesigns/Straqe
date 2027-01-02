<?php

declare(strict_types=1);

use App\Core\System\Value;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Menus (MENUS-FORMS.md 3.): a tree of items per menu. */
    public function up(): void
    {
        Schema::create('menus', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('name', 100);
            $table->timestamps();
        });

        Schema::create('menu_items', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('menu_id')->constrained('menus')->cascadeOnDelete();
            $table->foreignUlid('parent_id')->nullable()->constrained('menu_items')->cascadeOnDelete();
            $table->unsignedInteger('sort_order')->default(0);
            // entry, archive (a type's list), term, url, label (no link, a group of a submenu).
            $table->string('kind', 16);
            $table->foreignUlid('entry_id')->nullable()->constrained('entries')->nullOnDelete();
            $table->foreignUlid('term_id')->nullable()->constrained('terms')->nullOnDelete();
            $table->string('type_key', 64)->nullable();
            $table->string('url', 1000)->nullable();
            $table->string('label', 200)->nullable();
            $table->boolean('new_tab')->default(false);
            $table->string('css_class', 100)->nullable();

            $table->index(['menu_id', 'parent_id', 'sort_order']);
        });

        foreach (DB::table('roles')->where('key', 'admin')->get() as $role) {
            $capabilities = Value::strings(json_decode(Value::string($role->capabilities), true));
            DB::table('roles')->where('id', $role->id)->update(['capabilities' => json_encode(array_values(array_unique([...$capabilities, 'menus.manage'])))]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_items');
        Schema::dropIfExists('menus');

        foreach (DB::table('roles')->where('key', 'admin')->get() as $role) {
            $capabilities = Value::strings(json_decode(Value::string($role->capabilities), true));
            DB::table('roles')->where('id', $role->id)->update(['capabilities' => json_encode(array_values(array_diff($capabilities, ['menus.manage'])))]);
        }
    }
};
