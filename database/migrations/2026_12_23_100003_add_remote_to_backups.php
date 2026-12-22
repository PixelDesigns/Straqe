<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The copies of a backup elsewhere (M14.3): { "s3": { "status": "done", … } }. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('backups', fn (Blueprint $table) => $table->json('remote')->nullable()->after('state'));
    }

    public function down(): void
    {
        Schema::table('backups', fn (Blueprint $table) => $table->dropColumn('remote'));
    }
};
