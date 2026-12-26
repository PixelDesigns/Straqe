<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What the public lists filter and sort by (M15.2); kept by ProductService. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shop_variants', function (Blueprint $table): void {
            // What the customer pays, in ten-thousandths.
            $table->unsignedBigInteger('gross_price')->nullable()->after('net_price')->index();
        });

        // "Méret: S" of each variant in each language; the options of the product are JSON.
        Schema::create('shop_variant_choices', function (Blueprint $table): void {
            $table->foreignUlid('variant_id')->constrained('shop_variants')->cascadeOnDelete();
            $table->string('locale', 10);
            $table->string('option_slug', 60);
            $table->string('option_name', 60);
            $table->string('value_slug', 60);
            $table->string('value_name', 60);
            $table->unsignedSmallInteger('position');
            $table->primary(['variant_id', 'locale', 'option_slug']);
            $table->index(['locale', 'option_slug', 'value_slug']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_variant_choices');
        Schema::table('shop_variants', fn (Blueprint $table) => $table->dropColumn('gross_price'));
    }
};
