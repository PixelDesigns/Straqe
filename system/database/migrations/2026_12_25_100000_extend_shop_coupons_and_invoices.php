<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shop_coupons', function (Blueprint $table): void {
            $table->boolean('not_on_sale')->default(false);
        });
        Schema::table('shop_invoices', function (Blueprint $table): void {
            // When the provider was told that it is paid.
            $table->timestamp('paid_at')->nullable();
        });
        // Until now only cash on delivery was invoiced before it was paid.
        DB::table('shop_invoices')->where('kind', 'invoice')->whereNotNull('number')
            ->whereIn('order_id', DB::table('shop_orders')->where('payment_key', '!=', 'cod')->select('id'))
            ->update(['paid_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        Schema::table('shop_coupons', fn (Blueprint $table) => $table->dropColumn('not_on_sale'));
        Schema::table('shop_invoices', fn (Blueprint $table) => $table->dropColumn('paid_at'));
    }
};
