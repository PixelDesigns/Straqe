<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The invoices of the orders, made at Számlázz.hu or Billingo (M15.6): only their numbers are kept here. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_invoices', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('order_id')->constrained('shop_orders')->cascadeOnDelete();
            $table->string('provider', 20);
            $table->string('kind', 10);
            // Ours, sent along: an answer that got lost can be asked for with it.
            $table->string('ref', 40)->unique();
            $table->string('number', 100)->nullable();
            $table->string('provider_id', 100)->nullable();
            $table->string('status', 12);
            $table->string('error', 300)->nullable();
            $table->ulid('cancels_id')->nullable();
            $table->timestamps();
            $table->index(['order_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_invoices');
    }
};
