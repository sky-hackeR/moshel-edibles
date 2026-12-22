<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

class RemoveUnavailableStaffPermissions extends Migration
{
    public function up()
    {
        $permissionNames = [
            'stock_in.create',
            'products.view', 'products.manage',
            'recipes.view', 'recipes.manage',
            'store.catalog.manage',
            'reports.sales.view', 'reports.sales.export',
            'bulk.products.upload', 'bulk.products.commit',
            'bulk.ingredients.upload', 'bulk.ingredients.commit',
            'bulk.recipes.upload', 'bulk.recipes.commit',
            'bulk.stock_in.upload', 'bulk.stock_in.commit',
            'bulk.opening_stock.upload', 'bulk.opening_stock.commit',
            'bulk.customers.upload', 'bulk.customers.commit',
        ];

        DB::table('roles')->where('slug', 'catalog-editor')->delete();
        DB::table('permissions')->whereIn('name', $permissionNames)->delete();

        $financeRoleId = DB::table('roles')->where('slug', 'finance-reconciliation')->value('id');
        $inventoryViewPermissionId = DB::table('permissions')->where('name', 'inventory.view')->value('id');
        if ($financeRoleId && $inventoryViewPermissionId) {
            DB::table('permission_role')->insertOrIgnore([
                'role_id' => $financeRoleId,
                'permission_id' => $inventoryViewPermissionId,
            ]);
        }
    }

    public function down()
    {
        // The removed entries intentionally remain unavailable until a Staff-facing workflow is built for them.
    }
}
