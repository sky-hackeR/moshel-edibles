<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

class AddStockClearRequestPermission extends Migration
{
    public function up()
    {
        $now = now();
        DB::table('permissions')->updateOrInsert(
            ['name' => 'inventory.stock-clear.request'],
            [
                'label' => 'Request a single stock clear',
                'group_name' => 'Restricted Operations',
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );

        $roleId = DB::table('roles')->where('slug', 'operations-manager')->value('id');
        $permissionId = DB::table('permissions')->where('name', 'inventory.stock-clear.request')->value('id');
        if ($roleId && $permissionId) {
            DB::table('permission_role')->insertOrIgnore([
                'role_id' => $roleId,
                'permission_id' => $permissionId,
            ]);
        }
    }

    public function down()
    {
        // Retain an audit-safe permission catalogue on rollback.
    }
}
