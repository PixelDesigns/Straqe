<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M15.9: products to download (their files are protected media), and what
 * a customer types or uploads for a product made to order.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shop_products', function (Blueprint $table): void {
            // [{media}], [{id, type, required, label: {locale}}]
            $table->json('downloads')->nullable();
            $table->unsignedSmallInteger('download_days')->nullable();
            $table->unsignedSmallInteger('download_count')->nullable();
            $table->json('fields')->nullable();
        });

        // The same variant twice, with another text: two lines.
        Schema::table('shop_cart_items', function (Blueprint $table): void {
            $table->json('custom')->nullable();
            $table->char('custom_hash', 40)->default('');
            $table->unique(['cart_id', 'variant_id', 'custom_hash']);
        });
        Schema::table('shop_cart_items', fn (Blueprint $table) => $table->dropUnique(['cart_id', 'variant_id']));

        Schema::table('shop_order_lines', function (Blueprint $table): void {
            $table->string('product_kind', 10)->default('physical');
            $table->json('custom')->nullable();
        });

        Schema::table('shop_orders', fn (Blueprint $table) => $table->timestamp('waiver_at')->nullable());

        // What customers uploaded; kept here until the order goes.
        Schema::create('shop_uploads', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('order_id')->nullable()->constrained('shop_orders')->nullOnDelete();
            $table->string('path', 100);
            $table->string('name', 200);
            $table->string('mime', 60);
            $table->unsignedInteger('size');
            $table->timestamp('created_at');
            $table->index(['order_id', 'created_at']);
        });

        Schema::create('shop_downloads', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('order_id')->constrained('shop_orders')->cascadeOnDelete();
            $table->ulid('media_id');
            $table->string('name', 200);
            $table->char('token', 40)->unique();
            $table->unsignedSmallInteger('count')->default(0);
            $table->unsignedSmallInteger('max_count');
            $table->timestamp('expires_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_downloads');
        Schema::dropIfExists('shop_uploads');
        Schema::table('shop_orders', fn (Blueprint $table) => $table->dropColumn('waiver_at'));
        Schema::table('shop_order_lines', fn (Blueprint $table) => $table->dropColumn(['product_kind', 'custom']));
        Schema::table('shop_cart_items', function (Blueprint $table): void {
            $table->unique(['cart_id', 'variant_id']);
        });
        Schema::table('shop_cart_items', function (Blueprint $table): void {
            $table->dropUnique(['cart_id', 'variant_id', 'custom_hash']);
            $table->dropColumn(['custom', 'custom_hash']);
        });
        Schema::table('shop_products', fn (Blueprint $table) => $table->dropColumn(['downloads', 'download_days', 'download_count', 'fields']));
    }
};
