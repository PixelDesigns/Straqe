<?php

declare(strict_types=1);

use App\Core\System\Value;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** The visits on the dashboard (D-096): admins and editors see them. */
    public function up(): void
    {
        foreach (DB::table('roles')->whereIn('key', ['admin', 'editor'])->get() as $role) {
            $capabilities = Value::strings(json_decode(Value::string($role->capabilities), true));
            DB::table('roles')->where('id', $role->id)->update(['capabilities' => json_encode(array_values(array_unique([...$capabilities, 'analytics.view'])))]);
        }
    }

    public function down(): void
    {
        foreach (DB::table('roles')->get() as $role) {
            $capabilities = Value::strings(json_decode(Value::string($role->capabilities), true));
            DB::table('roles')->where('id', $role->id)->update(['capabilities' => json_encode(array_values(array_diff($capabilities, ['analytics.view'])))]);
        }
    }
};
