<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

class ExpandStaffPermissionCatalog extends Migration
{
    public function up()
    {
        $now = now();

        $permissions = [
            ['units.manage', 'Manage units of measure', 'Catalog Management'],
            ['ingredients.manage', 'Manage ingredients', 'Catalog Management'],
            ['products.manage', 'Manage products', 'Catalog Management'],
            ['recipes.manage', 'Manage recipes', 'Catalog Management'],
            ['stock-in.view', 'View stock-in purchases', 'Procurement & Stock'],
            ['stock-in.create', 'Record stock-in purchases', 'Procurement & Stock'],
            ['opening-stock.view', 'View opening-stock ledger', 'Restricted Operations'],
            ['opening-stock.create', 'Record opening stock', 'Restricted Operations'],
            ['storefront.manage', 'Manage storefront listings', 'Storefront & Customers'],
            ['customers.manage', 'Manage customer records', 'Storefront & Customers'],
            ['reports.sales.export', 'Export sales analytics workbook', 'Reports'],
            ['bulk.ingredients.download', 'Download ingredient workbooks', 'Bulk Operations'],
            ['bulk.ingredients.upload', 'Upload ingredient workbooks', 'Bulk Operations'],
            ['bulk.ingredients.preview', 'Review ingredient import previews', 'Bulk Operations'],
            ['bulk.ingredients.commit', 'Commit ingredient workbook changes', 'Bulk Operations'],
            ['bulk.products.download', 'Download product workbooks', 'Bulk Operations'],
            ['bulk.products.upload', 'Upload product workbooks', 'Bulk Operations'],
            ['bulk.products.preview', 'Review product import previews', 'Bulk Operations'],
            ['bulk.products.commit', 'Commit product workbook changes', 'Bulk Operations'],
            ['bulk.recipes.download', 'Download recipe workbooks', 'Bulk Operations'],
            ['bulk.recipes.upload', 'Upload recipe workbooks', 'Bulk Operations'],
            ['bulk.recipes.preview', 'Review recipe import previews', 'Bulk Operations'],
            ['bulk.recipes.commit', 'Commit recipe workbook changes', 'Bulk Operations'],
            ['bulk.stock-in.download', 'Download stock-in workbooks', 'Bulk Operations'],
            ['bulk.stock-in.upload', 'Upload stock-in workbooks', 'Bulk Operations'],
            ['bulk.stock-in.preview', 'Review stock-in import previews', 'Bulk Operations'],
            ['bulk.stock-in.commit', 'Commit stock-in workbook changes', 'Bulk Operations'],
            ['bulk.customers.download', 'Download customer workbooks', 'Bulk Operations'],
            ['bulk.customers.upload', 'Upload customer workbooks', 'Bulk Operations'],
            ['bulk.customers.preview', 'Review customer import previews', 'Bulk Operations'],
            ['bulk.customers.commit', 'Commit customer workbook changes', 'Bulk Operations'],
            ['bulk.opening-stock.download', 'Download opening-stock workbooks', 'Restricted Operations'],
            ['bulk.opening-stock.upload', 'Upload opening-stock workbooks', 'Restricted Operations'],
            ['bulk.opening-stock.preview', 'Review opening-stock import previews', 'Restricted Operations'],
            ['bulk.opening-stock.commit', 'Commit opening-stock workbook changes', 'Restricted Operations'],
        ];

        foreach ($permissions as [$name, $label, $group]) {
            DB::table('permissions')->updateOrInsert(
                ['name' => $name],
                ['label' => $label, 'group_name' => $group, 'updated_at' => $now, 'created_at' => $now]
            );
        }

        $roles = [
            ['Catalog Editor', 'catalog-editor', 'Products, recipes, and storefront listings without sales or accounting access'],
            ['Bulk Data Operator', 'bulk-data-operator', 'Can prepare and review bulk workbook imports; a manager commits the changes'],
        ];

        foreach ($roles as [$name, $slug, $description]) {
            DB::table('roles')->updateOrInsert(
                ['slug' => $slug],
                ['name' => $name, 'description' => $description, 'updated_at' => $now, 'created_at' => $now]
            );
        }

        $rolePermissions = [
            'inventory-officer' => ['stock-in.view', 'stock-in.create'],
            'operations-manager' => [
                'units.manage', 'ingredients.manage', 'products.manage', 'recipes.manage',
                'stock-in.view', 'stock-in.create', 'storefront.manage', 'customers.manage',
                'opening-stock.view', 'opening-stock.create',
                'reports.sales.export',
                'bulk.ingredients.download', 'bulk.ingredients.upload', 'bulk.ingredients.preview', 'bulk.ingredients.commit',
                'bulk.products.download', 'bulk.products.upload', 'bulk.products.preview', 'bulk.products.commit',
                'bulk.recipes.download', 'bulk.recipes.upload', 'bulk.recipes.preview', 'bulk.recipes.commit',
                'bulk.stock-in.download', 'bulk.stock-in.upload', 'bulk.stock-in.preview', 'bulk.stock-in.commit',
                'bulk.customers.download', 'bulk.customers.upload', 'bulk.customers.preview', 'bulk.customers.commit',
            ],
            'finance-reconciliation' => ['reports.sales.export'],
            'catalog-editor' => ['products.manage', 'recipes.manage', 'storefront.manage'],
            'bulk-data-operator' => [
                'bulk.ingredients.download', 'bulk.ingredients.upload', 'bulk.ingredients.preview',
                'bulk.products.download', 'bulk.products.upload', 'bulk.products.preview',
                'bulk.recipes.download', 'bulk.recipes.upload', 'bulk.recipes.preview',
                'bulk.stock-in.download', 'bulk.stock-in.upload', 'bulk.stock-in.preview',
                'bulk.customers.download', 'bulk.customers.upload', 'bulk.customers.preview',
            ],
        ];

        foreach ($rolePermissions as $roleSlug => $permissionNames) {
            $roleId = DB::table('roles')->where('slug', $roleSlug)->value('id');
            if (!$roleId) {
                continue;
            }

            $permissionIds = DB::table('permissions')->whereIn('name', $permissionNames)->pluck('id');
            foreach ($permissionIds as $permissionId) {
                DB::table('permission_role')->insertOrIgnore([
                    'role_id' => $roleId,
                    'permission_id' => $permissionId,
                ]);
            }
        }
    }

    public function down()
    {
        // Existing staff assignments are intentionally retained on rollback.
    }
}
