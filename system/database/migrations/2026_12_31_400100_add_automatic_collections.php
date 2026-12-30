<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** The collections every site starts with (D-192): the home page and the legal pages find their own way into them. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('entry_collections', function (Blueprint $table): void {
            // Without a name of its own it is called by its rule, in the language of whoever looks.
            $table->string('name', 40)->nullable()->change();
            $table->string('rule', 16)->nullable()->after('type_key');
        });

        Schema::table('entries', function (Blueprint $table): void {
            // Off once somebody has taken it out: no rule brings it back.
            $table->boolean('collection_auto')->default(true)->after('collection_id');
        });

        foreach (['home' => 'green', 'legal' => 'gray'] as $rule => $color) {
            DB::table('entry_collections')->insert([
                'id' => strtolower((string) Str::ulid()), 'type_key' => 'page', 'rule' => $rule, 'color' => $color,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('entry_collections')->whereNotNull('rule')->delete();
        Schema::table('entries', fn (Blueprint $table) => $table->dropColumn('collection_auto'));
        Schema::table('entry_collections', function (Blueprint $table): void {
            $table->dropColumn('rule');
            $table->string('name', 40)->nullable(false)->change();
        });
    }
};
