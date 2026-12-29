<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Of a product in every language (by the group of its pages).
        Schema::create('shop_reviews', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->ulid('product_group');
            // The order it was bought with: a verified review.
            $table->foreignUlid('order_id')->nullable()->constrained('shop_orders')->nullOnDelete();
            $table->boolean('verified')->default(false);
            $table->string('name', 100);
            // Of the order; a visitor is not asked for one.
            $table->string('email', 254)->nullable()->index();
            $table->unsignedTinyInteger('rating');
            $table->text('body')->nullable();
            $table->text('reply')->nullable();
            $table->string('status', 16);
            $table->string('locale', 10);
            $table->dateTime('created_at');
            $table->dateTime('approved_at')->nullable();

            $table->unique(['order_id', 'product_group']);
            $table->index(['product_group', 'status']);
            $table->index(['status', 'created_at']);
        });

        Schema::create('shop_review_photos', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('review_id')->constrained('shop_reviews')->cascadeOnDelete();
            $table->string('extension', 4);
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
        });

        // Customers who asked for a letter about it at the checkout.
        Schema::create('shop_review_invitations', function (Blueprint $table): void {
            $table->foreignUlid('order_id')->primary()->constrained('shop_orders')->cascadeOnDelete();
            $table->dateTime('created_at');
            // Set when the order is completed.
            $table->dateTime('send_at')->nullable();
            $table->dateTime('sent_at')->nullable();

            $table->index(['sent_at', 'send_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_review_invitations');
        Schema::dropIfExists('shop_review_photos');
        Schema::dropIfExists('shop_reviews');
    }
};
