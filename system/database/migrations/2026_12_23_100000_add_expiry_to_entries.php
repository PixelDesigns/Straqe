<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The expiry date of an entry (M13.1): then it goes back to draft, and its
 * address may lead somewhere else.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('entries', function (Blueprint $table): void {
            $table->dateTime('expires_at')->nullable()->after('published_at');
            $table->string('expiry_redirect', 1000)->nullable()->after('expires_at');
            $table->index(['status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::table('entries', function (Blueprint $table): void {
            $table->dropIndex(['status', 'expires_at']);
            $table->dropColumn(['expires_at', 'expiry_redirect']);
        });
    }
};
