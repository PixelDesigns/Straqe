<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The pickup point an order goes to (M15.7): carrier, id, name and address, as the carrier had them. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shop_orders', fn (Blueprint $table) => $table->json('point')->nullable()->after('shipping'));
    }

    public function down(): void
    {
        Schema::table('shop_orders', fn (Blueprint $table) => $table->dropColumn('point'));
    }
};
