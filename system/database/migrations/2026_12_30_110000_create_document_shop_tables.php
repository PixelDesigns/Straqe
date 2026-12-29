<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The documents of the products (M18.3, docs/DOCUMENTS.md). */
return new class extends Migration
{
    public function up(): void
    {
        // To a product (by the group of its pages), one of its variants, or a product category (by its group) with everything under it.
        Schema::create('document_products', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('document_id')->constrained('documents')->cascadeOnDelete();
            $table->string('target', 10);
            $table->ulid('target_id');
            // A product that its category would give it to, but it is not about.
            $table->boolean('excluded')->default(false);

            $table->unique(['document_id', 'target', 'target_id']);
            $table->index(['target', 'target_id']);
        });

        // What belonged to an order when it was placed, and in which release.
        Schema::create('document_orders', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('order_id')->constrained('shop_orders')->cascadeOnDelete();
            $table->foreignUlid('document_id')->constrained('documents')->cascadeOnDelete();
            $table->foreignUlid('release_id')->nullable()->constrained('document_releases')->nullOnDelete();
            $table->dateTime('created_at');

            $table->unique(['order_id', 'document_id']);
        });

        // Customers who asked to hear of new releases of what they bought.
        Schema::create('document_consents', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('order_id')->unique()->constrained('shop_orders')->cascadeOnDelete();
            $table->string('email', 190)->index();
            $table->string('locale', 8);
            $table->dateTime('created_at');
        });

        // Nobody hears of the same release twice.
        Schema::create('document_notices', function (Blueprint $table): void {
            $table->foreignUlid('release_id')->constrained('document_releases')->cascadeOnDelete();
            $table->char('email_hash', 64);
            $table->dateTime('created_at');

            $table->primary(['release_id', 'email_hash']);
        });

        // Every product (of a category) needs a document of a type.
        Schema::create('document_requirements', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->ulid('type_id');
            $table->ulid('category_id')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['document_requirements', 'document_notices', 'document_consents', 'document_orders', 'document_products'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
