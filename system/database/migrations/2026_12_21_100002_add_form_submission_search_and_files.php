<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** M6.3: searching the sends (no filtering in JSON, spec 6.) and the files sent with them. */
    public function up(): void
    {
        Schema::table('form_submissions', function (Blueprint $table): void {
            $table->text('search')->nullable()->after('data');
        });

        Schema::create('form_submission_files', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('submission_id')->constrained('form_submissions')->cascadeOnDelete();
            $table->string('field', 40);
            $table->string('name', 255);
            // Under storage/app/private/form-uploads: never in the public folder.
            $table->string('path', 255);
            $table->string('mime', 100);
            $table->unsignedBigInteger('size');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('form_submission_files');

        Schema::table('form_submissions', function (Blueprint $table): void {
            $table->dropColumn('search');
        });
    }
};
