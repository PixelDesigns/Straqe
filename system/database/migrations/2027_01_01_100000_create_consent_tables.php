<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What the cookie banner said, once for each wording (D-202).
        Schema::create('consent_texts', function (Blueprint $table): void {
            $table->char('id', 64)->primary();
            $table->string('language', 12);
            $table->unsignedInteger('version');
            $table->string('title', 200);
            $table->text('text');
            $table->json('categories');
            $table->json('listed');
            $table->dateTime('created_at');
        });

        // Who chose what, without a name or an address.
        Schema::create('consent_log', function (Blueprint $table): void {
            $table->id();
            $table->char('consent_id', 24)->nullable()->index();
            $table->char('previous_id', 24)->nullable();
            $table->string('event', 12);
            $table->boolean('statistics');
            $table->boolean('marketing');
            $table->char('text_id', 64)->index();
            $table->dateTime('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consent_log');
        Schema::dropIfExists('consent_texts');
    }
};
