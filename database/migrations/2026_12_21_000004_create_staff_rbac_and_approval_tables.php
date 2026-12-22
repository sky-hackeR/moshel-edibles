<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CreateStaffRbacAndApprovalTables extends Migration
{
    public function up()
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('slug')->unique();
            $table->string('description')->nullable();
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('label');
            $table->string('group_name')->index();
            $table->timestamps();
        });

        Schema::create('permission_role', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
            $table->primary(['permission_id', 'role_id']);
            $table->foreign('permission_id')->references('id')->on('permissions')->onDelete('cascade');
            $table->foreign('role_id')->references('id')->on('roles')->onDelete('cascade');
        });

        Schema::create('role_staff', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('staff_id');
            $table->primary(['role_id', 'staff_id']);
            $table->foreign('role_id')->references('id')->on('roles')->onDelete('cascade');
            $table->foreign('staff_id')->references('id')->on('staff')->onDelete('cascade');
        });

        Schema::create('permission_staff', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('staff_id');
            $table->primary(['permission_id', 'staff_id']);
            $table->foreign('permission_id')->references('id')->on('permissions')->onDelete('cascade');
            $table->foreign('staff_id')->references('id')->on('staff')->onDelete('cascade');
        });

        Schema::create('approval_requests', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->unsignedBigInteger('requester_staff_id')->index();
            $table->string('action', 100)->index();
            $table->string('status', 30)->default('pending')->index();
            $table->json('payload');
            $table->text('reason');
            $table->timestamp('expires_at')->index();
            $table->unsignedBigInteger('decided_by_admin_id')->nullable()->index();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->timestamp('executed_at')->nullable();
            $table->timestamps();
            $table->foreign('requester_staff_id')->references('id')->on('staff')->onDelete('cascade');
            $table->foreign('decided_by_admin_id')->references('id')->on('admins')->onDelete('set null');
        });

        $now = now();
        $permissions = [
            ['dashboard.view', 'View staff dashboard', 'Workspace'],
            ['profile.manage', 'Manage own profile', 'Workspace'],
            ['pos.access', 'Open POS terminal', 'Sales & POS'],
            ['sales.create', 'Process POS sales', 'Sales & POS'],
            ['sales.view.own', 'View own sales', 'Sales & POS'],
            ['sales.view.team', 'View team sales', 'Sales & POS'],
            ['sales.view.all', 'View all sales', 'Sales & POS'],
            ['sales.receipt.own', 'View own sale receipts', 'Sales & POS'],
            ['sales.receipt.all', 'View all sale receipts', 'Sales & POS'],
            ['sales.void.request', 'Request sale void approval', 'Approvals'],
            ['production.view', 'Open production workspace', 'Production'],
            ['production.create', 'Record production batches', 'Production'],
            ['production.history.own', 'View own production history', 'Production'],
            ['production.history.team', 'View team production history', 'Production'],
            ['production.history.all', 'View all production history', 'Production'],
            ['inventory.availability.view', 'View ingredient availability', 'Inventory'],
            ['inventory.view', 'View inventory quantities', 'Inventory'],
            ['inventory.cost.view', 'View inventory costs', 'Inventory'],
        ];

        DB::table('permissions')->insert(array_map(function ($permission) use ($now) {
            return [
                'name' => $permission[0],
                'label' => $permission[1],
                'group_name' => $permission[2],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }, $permissions));

        $roles = [
            ['Cashier', 'cashier', 'Counter sales and personal sales records', ['dashboard.view', 'profile.manage', 'pos.access', 'sales.create', 'sales.view.own', 'sales.receipt.own']],
            ['Production Operator', 'production-operator', 'Production batches and recipe feasibility', ['dashboard.view', 'profile.manage', 'production.view', 'production.create', 'production.history.own', 'inventory.availability.view']],
            ['Inventory Officer', 'inventory-officer', 'Inventory visibility and stock visibility', ['dashboard.view', 'profile.manage', 'inventory.availability.view', 'inventory.view']],
            ['Shift Supervisor', 'shift-supervisor', 'Shift-level POS, production, and inventory oversight', ['dashboard.view', 'profile.manage', 'pos.access', 'sales.create', 'sales.view.own', 'sales.view.team', 'sales.receipt.own', 'sales.receipt.all', 'sales.void.request', 'production.view', 'production.create', 'production.history.own', 'production.history.team', 'inventory.availability.view', 'inventory.view']],
            ['Operations Manager', 'operations-manager', 'Broader day-to-day operational management', ['dashboard.view', 'profile.manage', 'pos.access', 'sales.create', 'sales.view.all', 'sales.receipt.all', 'sales.void.request', 'production.view', 'production.create', 'production.history.all', 'inventory.availability.view', 'inventory.view', 'inventory.cost.view']],
            ['Finance & Reconciliation', 'finance-reconciliation', 'Sales and cost visibility for reconciliation', ['dashboard.view', 'profile.manage', 'sales.view.all', 'sales.receipt.all', 'inventory.view', 'inventory.cost.view']],
        ];

        foreach ($roles as [$name, $slug, $description, $permissionNames]) {
            $roleId = DB::table('roles')->insertGetId([
                'name' => $name,
                'slug' => $slug,
                'description' => $description,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $permissionIds = DB::table('permissions')->whereIn('name', $permissionNames)->pluck('id');
            DB::table('permission_role')->insert($permissionIds->map(fn ($id) => [
                'permission_id' => $id,
                'role_id' => $roleId,
            ])->all());
        }

        // Preserve the existing staff experience until the owner narrows access per account.
        $legacyRoleId = DB::table('roles')->where('slug', 'shift-supervisor')->value('id');
        $staffIds = DB::table('staff')->whereNull('deleted_at')->pluck('id');
        if ($legacyRoleId && $staffIds->isNotEmpty()) {
            DB::table('role_staff')->insert($staffIds->map(fn ($staffId) => [
                'role_id' => $legacyRoleId,
                'staff_id' => $staffId,
            ])->all());
        }
    }

    public function down()
    {
        Schema::dropIfExists('approval_requests');
        Schema::dropIfExists('permission_staff');
        Schema::dropIfExists('role_staff');
        Schema::dropIfExists('permission_role');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
    }
}
