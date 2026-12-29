<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The document library (M18, docs/DOCUMENTS.md). A document is the
 * translation group of its entries: every language of the page shares the
 * same releases, files and rules.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            // Without a foreign key: it is chosen from the document's own releases.
            $table->ulid('current_release_id')->nullable();
            $table->string('access', 12)->default('all');
            $table->json('access_data')->nullable();
            // Its title stands in the lists for everybody, also when they cannot open it.
            $table->boolean('teaser')->default(false);
            $table->boolean('acknowledge')->default(false);
            $table->boolean('history')->default(true);
            $table->date('valid_until')->nullable()->index();
            // The last stage of the warning that went out: "soon" or "expired".
            $table->string('warned', 10)->nullable();
            $table->unsignedInteger('downloads')->default(0);
            $table->dateTime('released_at')->nullable();
            $table->timestamps();
        });

        Schema::create('document_releases', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('document_id')->constrained('documents')->cascadeOnDelete();
            $table->unsignedInteger('seq');
            $table->string('label', 60)->default('');
            $table->text('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at');

            $table->unique(['document_id', 'seq']);
        });

        Schema::create('document_files', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('document_id')->constrained('documents')->cascadeOnDelete();
            $table->foreignUlid('release_id')->constrained('document_releases')->cascadeOnDelete();
            $table->string('language', 8);
            $table->string('path', 190)->unique();
            $table->string('name');
            $table->string('extension', 8);
            $table->unsignedBigInteger('size');
            $table->char('checksum', 64);
            // For a ZIP written while it is sent.
            $table->unsignedInteger('crc');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at');

            $table->unique(['release_id', 'language']);
        });

        // Numbers only, nothing about the visitor.
        Schema::create('document_stats', function (Blueprint $table): void {
            $table->id();
            $table->date('day');
            $table->foreignUlid('document_id')->constrained('documents')->cascadeOnDelete();
            $table->string('event', 10);
            $table->unsignedInteger('hits')->default(0);

            $table->unique(['document_id', 'day', 'event']);
            $table->index('day');
        });

        Schema::create('document_links', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('document_id')->constrained('documents')->cascadeOnDelete();
            $table->string('note', 190)->default('');
            $table->string('email', 190)->nullable()->index();
            $table->string('locale', 8);
            $table->dateTime('expires_at');
            $table->dateTime('revoked_at')->nullable();
            $table->unsignedInteger('uses')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at');
        });

        // Who confirmed having read which file. The person is a user, an account of a module or the holder of a link.
        Schema::create('document_acknowledgements', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('document_id')->constrained('documents')->cascadeOnDelete();
            $table->foreignUlid('release_id')->constrained('document_releases')->cascadeOnDelete();
            $table->foreignUlid('file_id')->constrained('document_files')->cascadeOnDelete();
            $table->string('reader', 60);
            $table->string('name', 120);
            $table->string('email', 190)->nullable()->index();
            $table->dateTime('created_at');

            $table->unique(['file_id', 'reader']);
        });
    }

    public function down(): void
    {
        foreach (['document_acknowledgements', 'document_links', 'document_stats', 'document_files', 'document_releases', 'documents'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
