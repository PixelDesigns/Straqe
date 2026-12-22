<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Whether the sender got onto the newsletter list (D-086): pending, ok or the service's error. */
    public function up(): void
    {
        Schema::table('form_submissions', function (Blueprint $table): void {
            $table->string('newsletter', 500)->nullable()->after('page');
        });
    }

    public function down(): void
    {
        Schema::table('form_submissions', function (Blueprint $table): void {
            $table->dropColumn('newsletter');
        });
    }
};
