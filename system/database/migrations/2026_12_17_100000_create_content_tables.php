<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('entries', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('type', 64);
            $table->foreignUlid('parent_id')->nullable()->constrained('entries')->restrictOnDelete();
            $table->string('locale', 10);
            $table->ulid('translation_group')->index();
            $table->string('title');
            $table->string('slug');
            // Null for types without a URL, and in the trash, where it is free for others.
            $table->string('path', 512)->nullable();
            $table->string('status', 16);
            $table->dateTime('published_at')->nullable();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('template')->nullable();
            $table->integer('sort_order')->default(0);
            $table->json('fields');
            $table->json('blocks')->nullable();
            $table->string('password')->nullable();
            $table->mediumText('search_text');
            $table->foreignId('locked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('locked_at')->nullable();
            $table->timestamps();
            $table->dateTime('trashed_at')->nullable();

            $table->index(['type', 'status', 'published_at']);
            $table->index(['type', 'updated_at']);
            $table->index(['parent_id', 'sort_order']);
            $table->unique(['locale', 'path']);
            $table->fullText(['title', 'search_text']);
        });

        Schema::create('entry_field_index', function (Blueprint $table): void {
            $table->foreignUlid('entry_id')->constrained('entries')->cascadeOnDelete();
            $table->string('field_key', 64);
            $table->string('value_string', 191)->nullable();
            $table->decimal('value_number', 20, 6)->nullable();
            $table->dateTime('value_date')->nullable();

            $table->index(['entry_id', 'field_key']);
            $table->index(['field_key', 'value_string']);
            $table->index(['field_key', 'value_number']);
            $table->index(['field_key', 'value_date']);
        });

        Schema::create('entry_revisions', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('entry_id')->constrained('entries')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 16);
            $table->json('snapshot');
            $table->dateTime('created_at');

            $table->index(['entry_id', 'kind']);
        });

        Schema::create('terms', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('taxonomy', 64);
            $table->foreignUlid('parent_id')->nullable()->constrained('terms')->nullOnDelete();
            $table->string('locale', 10);
            $table->ulid('translation_group')->index();
            $table->string('name');
            $table->string('slug');
            $table->text('description')->nullable();
            $table->json('fields');
            $table->integer('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['taxonomy', 'locale', 'slug']);
        });

        Schema::create('entry_term', function (Blueprint $table): void {
            $table->foreignUlid('entry_id')->constrained('entries')->cascadeOnDelete();
            $table->foreignUlid('term_id')->constrained('terms')->cascadeOnDelete();
            $table->integer('sort_order')->default(0);

            $table->unique(['entry_id', 'term_id']);
        });

        Schema::create('entry_relations', function (Blueprint $table): void {
            $table->foreignUlid('from_entry_id')->constrained('entries')->cascadeOnDelete();
            $table->string('field_key', 64);
            $table->foreignUlid('to_entry_id')->constrained('entries')->cascadeOnDelete();
            $table->integer('sort_order')->default(0);

            $table->unique(['from_entry_id', 'field_key', 'to_entry_id']);
        });

        // Redirects are made from this in M5 (spec 6.7).
        Schema::create('entry_path_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignUlid('entry_id')->constrained('entries')->cascadeOnDelete();
            $table->string('old_path', 512);
            $table->string('locale', 10);
            $table->dateTime('created_at');

            $table->unique(['locale', 'old_path']);
        });
    }

    public function down(): void
    {
        foreach (['entry_path_history', 'entry_relations', 'entry_term', 'terms', 'entry_revisions', 'entry_field_index', 'entries'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
