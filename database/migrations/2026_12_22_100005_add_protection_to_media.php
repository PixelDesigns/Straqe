<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Protected folders (M11.4): their files are kept outside the public
     * folder and handed out only to signed-in users or with a share link.
     */
    public function up(): void
    {
        Schema::table('media_folders', function (Blueprint $table): void {
            $table->boolean('protected')->default(false)->after('name');
        });
        Schema::table('media', function (Blueprint $table): void {
            $table->boolean('protected')->default(false)->after('status')->index();
        });
    }

    public function down(): void
    {
        Schema::table('media_folders', fn (Blueprint $table) => $table->dropColumn('protected'));
        Schema::table('media', fn (Blueprint $table) => $table->dropColumn('protected'));
    }
};
