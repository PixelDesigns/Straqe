<?php

declare(strict_types=1);

use App\Core\System\Value;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The privacy tools (M10.4): admins may use them. The activity log is kept
     * for two years (the IP address only 90 days) unless someone changed it.
     */
    public function up(): void
    {
        foreach (DB::table('roles')->where('key', 'admin')->get() as $role) {
            $capabilities = Value::strings(json_decode(Value::string($role->capabilities), true));
            DB::table('roles')->where('id', $role->id)->update(['capabilities' => json_encode(array_values(array_unique([...$capabilities, 'privacy.manage'])))]);
        }

        $retention = DB::table('settings')->where('key', 'log.retention_days')->value('value');

        if ($retention !== null && json_decode(Value::string($retention)) === 180) {
            DB::table('settings')->where('key', 'log.retention_days')->update(['value' => json_encode(730)]);
        }
    }

    public function down(): void
    {
        foreach (DB::table('roles')->get() as $role) {
            $capabilities = Value::strings(json_decode(Value::string($role->capabilities), true));
            DB::table('roles')->where('id', $role->id)->update(['capabilities' => json_encode(array_values(array_diff($capabilities, ['privacy.manage'])))]);
        }
    }
};
