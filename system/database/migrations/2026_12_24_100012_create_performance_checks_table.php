<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What a page weighs and how fast it draws, measured from the admin (D-124). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('performance_checks', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('path', 300);
            // desktop or mobile
            $table->string('device', 10);
            $table->unsignedTinyInteger('score');
            $table->json('measurement');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->index();
            $table->index(['path', 'device']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('performance_checks');
    }
};
