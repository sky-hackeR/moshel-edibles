<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

class RemoveInventoryCostFromInventoryOfficer extends Migration
{
    public function up()
    {
        $roleId = DB::table('roles')->where('slug', 'inventory-officer')->value('id');
        $permissionId = DB::table('permissions')->where('name', 'inventory.cost.view')->value('id');

        if ($roleId && $permissionId) {
            DB::table('permission_role')
                ->where('role_id', $roleId)
                ->where('permission_id', $permissionId)
                ->delete();
        }
    }

    public function down()
    {
        $roleId = DB::table('roles')->where('slug', 'inventory-officer')->value('id');
        $permissionId = DB::table('permissions')->where('name', 'inventory.cost.view')->value('id');

        if ($roleId && $permissionId) {
            DB::table('permission_role')->insertOrIgnore([
                'role_id' => $roleId,
                'permission_id' => $permissionId,
            ]);
        }
    }
}
