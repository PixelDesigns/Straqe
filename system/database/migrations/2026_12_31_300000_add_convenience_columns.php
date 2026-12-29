<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Where a menu item shows, the kept filters of the lists, and the earlier files of the media (D-182). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('menu_items', function (Blueprint $table): void {
            $table->string('shown_on', 16)->default('all')->after('css_class');
        });

        Schema::create('saved_filters', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            // Nobody's: everybody sees it.
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('type_key', 64);
            $table->string('name', 60);
            $table->json('filters');
            $table->timestamps();
            $table->index(['type_key', 'user_id']);
        });

        Schema::create('media_versions', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('media_id')->constrained('media')->cascadeOnDelete();
            // Under storage/app/private/media-versions.
            $table->string('path', 191);
            $table->string('original_name');
            $table->string('extension', 16);
            $table->unsignedBigInteger('size');
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->foreignId('replaced_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at', 3)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_versions');
        Schema::dropIfExists('saved_filters');
        Schema::table('menu_items', function (Blueprint $table): void {
            $table->dropColumn('shown_on');
        });
    }
};
