<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shop_customers', function (Blueprint $table): void {
            // What was ticked at the registration, with the words that stood there (D-202).
            $table->json('choices')->nullable();
            // When the letter went out that the unused account will be deleted.
            $table->timestamp('warned_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('shop_customers', fn (Blueprint $table) => $table->dropColumn(['choices', 'warned_at']));
    }
};
