<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The online payments of the orders (M15.5): one row for every time a customer was sent to pay. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_payments', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('order_id')->constrained('shop_orders')->cascadeOnDelete();
            $table->string('gateway', 20);
            // Ours, sent to the provider; and theirs.
            $table->string('ref', 40)->unique();
            $table->string('provider_id', 190)->nullable();
            $table->string('transaction_id', 190)->nullable();
            $table->text('url')->nullable();
            $table->boolean('is_test');
            $table->string('status', 16)->default('started');
            $table->unsignedBigInteger('amount');
            $table->char('currency', 3);
            $table->unsignedBigInteger('refunded')->default(0);
            $table->string('error', 200)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();
            $table->index(['gateway', 'provider_id']);
            $table->index(['status', 'checked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_payments');
    }
};
