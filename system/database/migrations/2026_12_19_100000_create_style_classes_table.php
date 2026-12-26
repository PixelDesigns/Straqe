<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Global classes of the builder (docs/BUILDER.md 4.3). Stays when the module is off. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('style_classes', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('name', 60)->unique();
            $table->json('style');
            $table->text('css')->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('style_classes');
    }
};
