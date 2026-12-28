<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('entries', function (Blueprint $table): void {
            // The settings of the page itself (D-166): who sees it, its look, its own code.
            $table->json('page')->nullable()->after('seo');
            // Kept from its conditions: only for those signed in, so it is in no list.
            $table->boolean('gated')->default(false)->after('noindex');
        });
    }

    public function down(): void
    {
        Schema::table('entries', function (Blueprint $table): void {
            $table->dropColumn(['page', 'gated']);
        });
    }
};
