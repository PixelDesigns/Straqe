<?php

declare(strict_types=1);

use App\Core\System\Value;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The Forms module (MENUS-FORMS.md 4.): the forms and what visitors sent. */
    public function up(): void
    {
        Schema::create('forms', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('name', 100);
            // The fields and the settings: read whole, never searched in (spec 6.).
            $table->json('fields');
            $table->json('settings');
            $table->timestamps();
        });

        Schema::create('form_submissions', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('form_id')->constrained('forms')->cascadeOnDelete();
            // The answers with the labels of the moment: a field renamed later does not change them.
            $table->json('data');
            $table->string('page', 1000)->nullable();
            $table->timestamp('read_at')->nullable();
            $table->boolean('starred')->default(false);
            $table->timestamp('created_at')->nullable();

            $table->index(['form_id', 'created_at']);
        });

        $grants = ['admin' => ['forms.manage', 'forms.submissions'], 'editor' => ['forms.submissions']];

        foreach (DB::table('roles')->whereIn('key', array_keys($grants))->get() as $role) {
            $capabilities = Value::strings(json_decode(Value::string($role->capabilities), true));
            DB::table('roles')->where('id', $role->id)->update(['capabilities' => json_encode(array_values(array_unique([...$capabilities, ...$grants[Value::string($role->key)]])))]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('form_submissions');
        Schema::dropIfExists('forms');

        foreach (DB::table('roles')->get() as $role) {
            $capabilities = Value::strings(json_decode(Value::string($role->capabilities), true));
            DB::table('roles')->where('id', $role->id)->update(['capabilities' => json_encode(array_values(array_diff($capabilities, ['forms.manage', 'forms.submissions'])))]);
        }
    }
};
