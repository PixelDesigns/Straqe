<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Menus and forms get a language and a translation group (MULTILINGUAL.md 5.);
     * the sends keep the language they were made in.
     */
    public function up(): void
    {
        $stored = DB::table('settings')->where('key', 'site.locale')->value('value');
        $locale = is_string($stored) ? (json_decode($stored, true) ?: 'hu') : 'hu';

        foreach (['menus', 'forms'] as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->string('locale', 10)->default('hu')->after('id');
                $blueprint->ulid('translation_group')->nullable()->after('locale')->index();
            });

            foreach (DB::table($table)->pluck('id') as $id) {
                DB::table($table)->where('id', $id)->update(['locale' => $locale, 'translation_group' => strtolower((string) Str::ulid())]);
            }
        }

        Schema::table('form_submissions', function (Blueprint $table): void {
            $table->string('locale', 10)->nullable()->after('page');
        });
    }

    public function down(): void
    {
        Schema::table('form_submissions', function (Blueprint $table): void {
            $table->dropColumn('locale');
        });

        foreach (['menus', 'forms'] as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->dropIndex(['translation_group']);
                $blueprint->dropColumn(['locale', 'translation_group']);
            });
        }
    }
};
