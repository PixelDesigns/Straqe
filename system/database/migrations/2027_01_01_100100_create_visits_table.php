<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The site's own statistics (D-202): only the sums of a day.
        Schema::create('visits', function (Blueprint $table): void {
            $table->date('day');
            $table->string('kind', 10);
            $table->string('name', 190);
            $table->unsignedInteger('views')->default(0);
            $table->unsignedInteger('visits')->default(0);
            $table->primary(['day', 'kind', 'name']);
            $table->index(['kind', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visits');
    }
};
