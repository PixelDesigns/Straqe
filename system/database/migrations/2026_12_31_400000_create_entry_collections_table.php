<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Groups of the lists in the admin (D-191); visitors never see them. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('entry_collections', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('type_key', 64)->index();
            $table->string('name', 40);
            $table->string('color', 16);
            $table->timestamps();
        });

        Schema::table('entries', function (Blueprint $table): void {
            $table->foreignUlid('collection_id')->nullable()->after('sort_order')->constrained('entry_collections')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('entries', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('collection_id');
        });
        Schema::dropIfExists('entry_collections');
    }
};
