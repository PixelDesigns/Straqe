<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_folders', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('parent_id')->nullable()->constrained('media_folders')->restrictOnDelete();
            $table->string('name');
            $table->integer('sort_order')->default(0);
            $table->timestamps();

            $table->index(['parent_id', 'sort_order']);
        });

        Schema::create('media', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('folder_id')->nullable()->constrained('media_folders')->nullOnDelete();
            // Relative to public/media. Empty while the file waits to be processed.
            $table->string('path', 512);
            $table->string('filename');
            $table->string('original_name');
            $table->string('extension', 16);
            $table->string('mime', 128);
            $table->string('kind', 16);
            $table->unsignedBigInteger('size');
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->char('checksum', 64)->index();
            $table->json('alt');
            $table->json('title');
            $table->json('caption');
            $table->decimal('focal_x', 5, 4)->nullable();
            $table->decimal('focal_y', 5, 4)->nullable();
            $table->string('status', 16);
            $table->json('variants');
            // Names, titles and alt texts in one column, for the search box.
            $table->text('search_text');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['folder_id', 'created_at']);
            $table->index(['kind', 'created_at']);
            $table->index('status');
        });

        Schema::create('media_usages', function (Blueprint $table): void {
            $table->foreignUlid('media_id')->constrained('media')->cascadeOnDelete();
            $table->foreignUlid('entry_id')->constrained('entries')->cascadeOnDelete();
            $table->string('field_key', 191);

            $table->unique(['media_id', 'entry_id', 'field_key']);
            $table->index('entry_id');
        });
    }

    public function down(): void
    {
        foreach (['media_usages', 'media', 'media_folders'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
