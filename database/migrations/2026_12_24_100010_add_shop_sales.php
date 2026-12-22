<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sale prices, coupons, product imports and reminders of carts left (M15.10). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shop_variants', function (Blueprint $table): void {
            $table->unsignedBigInteger('sale_price')->nullable()->after('net_price');
            // The lowest gross price of the 30 days before the sale began, shown beside it (Fgytv. 2/A. §).
            $table->unsignedBigInteger('sale_reference')->nullable()->after('sale_price');
        });
        Schema::table('shop_products', function (Blueprint $table): void {
            $table->timestamp('sale_from')->nullable();
            $table->timestamp('sale_until')->nullable();
            // When the sale began; null while there is none.
            $table->timestamp('sale_started_at')->nullable()->index();
        });

        Schema::create('shop_coupons', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('code', 40)->unique();
            // percent, fixed or shipping
            $table->string('kind', 10);
            $table->unsignedTinyInteger('percent')->nullable();
            // Gross, in ten-thousandths of the shop's currency.
            $table->unsignedBigInteger('amount')->nullable();
            $table->unsignedBigInteger('min_total')->nullable();
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('used')->default(0);
            $table->boolean('once_per_email')->default(false);
            // Ids of product categories; none: every product. Read, never filtered on.
            $table->json('categories')->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('enabled')->default(true);
            $table->string('note', 200)->nullable();
            $table->timestamps();
        });
        Schema::table('shop_orders', function (Blueprint $table): void {
            $table->ulid('coupon_id')->nullable()->index();
            $table->string('coupon_code', 40)->nullable();
        });
        Schema::table('shop_carts', function (Blueprint $table): void {
            $table->string('coupon_code', 40)->nullable();
            // The customer asked for a reminder: when, and to which address (its hash, for erasing it).
            $table->timestamp('remind_from')->nullable()->index();
            $table->char('email_hash', 64)->nullable()->index();
            $table->char('remind_token_hash', 64)->nullable()->unique();
            $table->timestamp('reminded_at')->nullable();
        });

        Schema::create('shop_imports', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 255);
            $table->string('path', 255);
            $table->boolean('gross')->default(true);
            // waiting, running, done or failed
            $table->string('status', 10)->default('waiting');
            $table->unsignedInteger('total')->default(0);
            $table->unsignedInteger('done')->default(0);
            $table->unsignedInteger('created')->default(0);
            $table->unsignedInteger('updated')->default(0);
            $table->unsignedInteger('images')->default(0);
            $table->json('problems')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_imports');
        Schema::table('shop_carts', fn (Blueprint $table) => $table->dropColumn(['coupon_code', 'remind_from', 'email_hash', 'remind_token_hash', 'reminded_at']));
        Schema::table('shop_orders', fn (Blueprint $table) => $table->dropColumn(['coupon_id', 'coupon_code']));
        Schema::dropIfExists('shop_coupons');
        Schema::table('shop_products', fn (Blueprint $table) => $table->dropColumn(['sale_from', 'sale_until', 'sale_started_at']));
        Schema::table('shop_variants', fn (Blueprint $table) => $table->dropColumn(['sale_price', 'sale_reference']));
    }
};
