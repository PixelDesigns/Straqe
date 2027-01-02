<?php

declare(strict_types=1);

use App\Core\System\Value;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * M11.2: who changed an entry last (the list shows it), and "noindex" as
     * a column, because a JSON column is not filtered.
     */
    public function up(): void
    {
        Schema::table('entries', function (Blueprint $table): void {
            $table->foreignId('updated_by')->nullable()->after('author_id')->constrained('users')->nullOnDelete();
            $table->boolean('noindex')->default(false)->after('seo')->index();
        });

        DB::table('entries')->whereNotNull('seo')->orderBy('id')->select(['id', 'seo'])->chunk(500, function ($entries): void {
            foreach ($entries as $entry) {
                $seo = json_decode(Value::string($entry->seo), true);

                if (is_array($seo) && ($seo['noindex'] ?? false) === true) {
                    DB::table('entries')->where('id', $entry->id)->update(['noindex' => true]);
                }
            }
        });

        // The last revision's writer is the best guess for what is already there.
        DB::statement('UPDATE entries e JOIN (SELECT entry_id, MAX(created_at) AS at FROM entry_revisions WHERE user_id IS NOT NULL GROUP BY entry_id) last ON last.entry_id = e.id JOIN entry_revisions r ON r.entry_id = last.entry_id AND r.created_at = last.at SET e.updated_by = r.user_id');
        DB::table('entries')->whereNull('updated_by')->update(['updated_by' => DB::raw('author_id')]);
    }

    public function down(): void
    {
        Schema::table('entries', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('updated_by');
            $table->dropColumn('noindex');
        });
    }
};
