<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shop_order_lines', fn (Blueprint $table) => $table->boolean('stock_taken')->nullable()->after('no_withdrawal'));
    }

    public function down(): void
    {
        Schema::table('shop_order_lines', fn (Blueprint $table) => $table->dropColumn('stock_taken'));
    }
};
