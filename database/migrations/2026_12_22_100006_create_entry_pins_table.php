<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Pinned entries (M11.5): each user's own shortcuts on the dashboard. */
    public function up(): void
    {
        Schema::create('entry_pins', function (Blueprint $table): void {
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUlid('entry_id')->constrained('entries')->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->primary(['user_id', 'entry_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('entry_pins');
    }
};
