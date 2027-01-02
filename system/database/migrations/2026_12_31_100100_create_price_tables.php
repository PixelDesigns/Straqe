<?php

declare(strict_types=1);

use App\Core\System\Value;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The price list as a whole, a row each time it changed: at most one is a draft, the newest published one is live.
        Schema::create('price_versions', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->char('currency', 3);
            $table->json('items');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('published_at')->nullable()->index();
            $table->timestamps();
        });

        // A variant whose price comes from there.
        Schema::table('shop_variants', function (Blueprint $table): void {
            $table->string('price_key', 40)->nullable()->after('net_price')->index();
        });

        foreach (DB::table('roles')->where('key', 'admin')->get(['id', 'capabilities']) as $role) {
            $capabilities = Value::strings(json_decode(Value::string($role->capabilities), true));
            DB::table('roles')->where('id', $role->id)->update(['capabilities' => json_encode(array_values(array_unique([...$capabilities, 'prices.manage'])))]);
        }
    }

    public function down(): void
    {
        Schema::table('shop_variants', fn (Blueprint $table) => $table->dropColumn('price_key'));
        Schema::dropIfExists('price_versions');

        foreach (DB::table('roles')->get(['id', 'capabilities']) as $role) {
            DB::table('roles')->where('id', $role->id)->update(['capabilities' => json_encode(array_values(array_diff(Value::strings(json_decode(Value::string($role->capabilities), true)), ['prices.manage'])))]);
        }
    }
};
