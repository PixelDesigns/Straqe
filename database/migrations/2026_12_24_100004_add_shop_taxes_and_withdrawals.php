<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** VAT abroad, the statements of withdrawal, and what the privacy tools need (M15.4). */
return new class extends Migration
{
    public function up(): void
    {
        // Made to order, hygiene products: there is no right to withdraw.
        Schema::table('shop_products', fn (Blueprint $table) => $table->boolean('no_withdrawal')->default(false));
        Schema::table('shop_order_lines', fn (Blueprint $table) => $table->boolean('no_withdrawal')->default(false));

        Schema::table('shop_orders', function (Blueprint $table): void {
            // Why this VAT was charged (Taxation), for the invoice and the tax office.
            $table->json('tax')->nullable()->after('total_gross');
            $table->timestamp('anonymized_at')->nullable();
        });

        Schema::create('shop_withdrawals', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            // Only when the number and the e-mail address belong together; the statement counts without it too.
            $table->foreignUlid('order_id')->nullable()->constrained('shop_orders')->nullOnDelete();
            $table->string('order_number', 40);
            $table->string('name', 100);
            $table->string('email', 254)->index();
            $table->text('what')->nullable();
            $table->string('status', 16)->default('new');
            $table->text('staff_note')->nullable();
            $table->string('locale', 10);
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_withdrawals');
        Schema::table('shop_orders', fn (Blueprint $table) => $table->dropColumn(['tax', 'anonymized_at']));
        Schema::table('shop_order_lines', fn (Blueprint $table) => $table->dropColumn('no_withdrawal'));
        Schema::table('shop_products', fn (Blueprint $table) => $table->dropColumn('no_withdrawal'));
    }
};
