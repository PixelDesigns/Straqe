<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            // The last day somebody gets in (D-181), on the calendar of the site.
            $table->date('access_until')->nullable()->after('status');
            $table->date('access_warned_for')->nullable()->after('access_until');
            // What differs from the role: {"granted": [...], "denied": [...]}.
            $table->json('exceptions')->nullable()->after('access_warned_for');
            // The only contents they may change: {"entries": [...], "terms": [...]}, by translation group.
            $table->json('content_scope')->nullable()->after('exceptions');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['access_until', 'access_warned_for', 'exceptions', 'content_scope']);
        });
    }
};
