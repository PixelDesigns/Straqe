<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The SEO panel of an entry (FRONTEND.md 6., D-071): title, description, image, noindex, canonical. */
    public function up(): void
    {
        Schema::table('entries', function (Blueprint $table): void {
            $table->json('seo')->nullable()->after('blocks');
        });
    }

    public function down(): void
    {
        Schema::table('entries', function (Blueprint $table): void {
            $table->dropColumn('seo');
        });
    }
};
