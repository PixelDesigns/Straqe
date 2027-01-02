<?php

declare(strict_types=1);

use App\Core\System\Value;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The shop's side of the products (M15.1). The texts are entries; what is
 * here belongs to the product in every language, and is in no revision: an
 * old text must not bring back an old price or stock.
 *
 * Money is kept in whole ten-thousandths (Price::UNIT), never as a float.
 */
return new class extends Migration
{
    private const array GRANTS = ['admin' => ['shop.products', 'shop.settings'], 'editor' => ['shop.products']];

    public function up(): void
    {
        Schema::create('shop_products', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            // Of the entries: every language version is the same product.
            $table->char('translation_group', 26)->unique();
            $table->string('kind', 16)->default('physical');
            $table->string('vat', 20)->nullable();
            $table->boolean('track_stock')->default(false);
            $table->json('options')->nullable();
            $table->timestamps();
        });

        // Everything that can be bought is a variant; a simple product has one.
        Schema::create('shop_variants', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('product_id')->constrained('shop_products')->cascadeOnDelete();
            // The chosen option values, in the order of the options ("" for a simple product).
            $table->string('choice', 60)->default('');
            $table->string('sku', 64)->nullable()->unique();
            $table->unsignedBigInteger('net_price')->nullable()->index();
            $table->integer('stock')->default(0);
            $table->unsignedInteger('weight')->nullable();
            $table->foreignUlid('media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->boolean('enabled')->default(true);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
            $table->unique(['product_id', 'choice']);
        });

        // For the lowest price of the last 30 days beside a sale price (M15.10).
        Schema::create('shop_price_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignUlid('variant_id')->constrained('shop_variants')->cascadeOnDelete();
            $table->unsignedBigInteger('net_price');
            $table->unsignedBigInteger('gross_price');
            $table->char('currency', 3);
            $table->timestamp('created_at')->index();
        });

        foreach (self::GRANTS as $key => $granted) {
            foreach (DB::table('roles')->where('key', $key)->get() as $role) {
                $capabilities = Value::strings(json_decode(Value::string($role->capabilities), true));
                DB::table('roles')->where('id', $role->id)->update(['capabilities' => json_encode(array_values(array_unique([...$capabilities, ...$granted])))]);
            }
        }
    }

    public function down(): void
    {
        foreach (['shop_price_history', 'shop_variants', 'shop_products'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
