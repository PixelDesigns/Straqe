<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The parcels registered at a carrier from the admin (D-155). Their labels are files, kept for a month. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_parcels', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('order_id')->constrained('shop_orders')->cascadeOnDelete();
            $table->string('carrier', 20);
            $table->string('number', 60);
            // The carrier's own id, when it is not the number.
            $table->string('reference', 60)->nullable();
            $table->string('format', 5);
            // What the courier collects, as every price.
            $table->unsignedBigInteger('cod')->default(0);
            $table->unsignedInteger('weight');
            $table->boolean('is_test')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_parcels');
    }
};
