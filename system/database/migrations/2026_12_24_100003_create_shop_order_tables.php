<?php

declare(strict_types=1);

use App\Core\System\Value;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Carts and orders (M15.3). An order copies everything: a later change of a product does not touch it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_carts', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            // The visitor's cookie holds the token, here is only its hash.
            $table->char('token_hash', 64)->unique();
            $table->string('locale', 10);
            // What was typed at the checkout, encrypted; gone with the order.
            $table->text('checkout')->nullable();
            $table->ulid('order_id')->nullable();
            $table->timestamps();
            $table->index('updated_at');
        });

        Schema::create('shop_cart_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignUlid('cart_id')->constrained('shop_carts')->cascadeOnDelete();
            $table->foreignUlid('variant_id')->constrained('shop_variants')->cascadeOnDelete();
            $table->unsignedInteger('quantity');
            $table->unique(['cart_id', 'variant_id']);
        });

        Schema::create('shop_counters', function (Blueprint $table): void {
            $table->string('name', 40)->primary();
            $table->unsignedInteger('value')->default(0);
        });

        Schema::create('shop_orders', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('number', 20)->unique();
            // Of the customer's secret link.
            $table->char('token', 40)->unique();
            $table->string('status', 16)->default('new');
            $table->string('payment_status', 16)->default('pending');
            $table->string('locale', 10);
            $table->char('currency', 3);
            $table->string('email', 254)->index();
            $table->string('name', 100);
            $table->string('phone', 40)->nullable();
            $table->json('billing');
            $table->json('shipping')->nullable();
            $table->text('note')->nullable();
            $table->text('staff_note')->nullable();
            $table->string('tracking', 200)->nullable();
            $table->string('shipping_key', 20)->nullable();
            $table->string('shipping_name', 100)->nullable();
            $table->string('payment_key', 20);
            $table->string('payment_name', 100);
            // In ten-thousandths, like every price.
            $table->unsignedBigInteger('total_net');
            $table->unsignedBigInteger('total_gross');
            // False when a cancelled one gave its items back.
            $table->boolean('holds_stock')->default(true);
            $table->timestamps();
            $table->index(['status', 'created_at']);
            $table->index('created_at');
        });

        // The items, and the shipping and the payment fee as lines of their own.
        Schema::create('shop_order_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignUlid('order_id')->constrained('shop_orders')->cascadeOnDelete();
            $table->string('kind', 12);
            $table->foreignUlid('variant_id')->nullable()->constrained('shop_variants')->nullOnDelete();
            $table->string('name');
            $table->string('variant', 200)->default('');
            $table->string('sku', 64)->nullable();
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('unit_net');
            $table->unsignedBigInteger('unit_gross');
            $table->unsignedSmallInteger('vat_rate');
            $table->string('vat_name', 40);
            $table->unsignedBigInteger('line_net');
            $table->unsignedBigInteger('line_gross');
        });

        Schema::create('shop_order_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignUlid('order_id')->constrained('shop_orders')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 30);
            $table->string('value', 200)->default('');
            $table->timestamp('created_at');
        });

        foreach (DB::table('roles')->whereIn('key', ['admin', 'editor'])->get() as $role) {
            $capabilities = Value::strings(json_decode(Value::string($role->capabilities), true));
            DB::table('roles')->where('id', $role->id)->update(['capabilities' => json_encode(array_values(array_unique([...$capabilities, 'shop.orders'])))]);
        }
    }

    public function down(): void
    {
        foreach (['shop_order_events', 'shop_order_lines', 'shop_orders', 'shop_counters', 'shop_cart_items', 'shop_carts'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
