<?php

namespace Tests\Feature\Admin;

use Tests\TestCase;
use App\Models\Admin;
use App\Models\Staff;
use App\Models\Product;
use App\Models\Ingredient;
use App\Models\Inventory;
use App\Models\Unit;
use App\Models\Recipe;
use App\Models\RecipeItem;
use Illuminate\Foundation\Testing\RefreshDatabase;

class ProductionFeasibilityTest extends TestCase
{
    use RefreshDatabase;

    private function createAdmin(): Admin
    {
        return Admin::create([
            'name' => 'Production Admin',
            'email' => 'prod-admin-' . uniqid() . '@example.test',
            'password' => bcrypt('secret123'),
        ]);
    }

    private function createStaff(): Staff
    {
        $staff = Staff::create([
            'name' => 'Baker Staff',
            'email' => 'baker-' . uniqid() . '@example.test',
            'password' => bcrypt('secret123'),
        ]);
        $staff->roles()->attach(\App\Models\Role::where('slug', 'production-operator')->value('id'));

        return $staff;
    }

    public function test_admin_can_view_production_page_with_matrix()
    {
        $admin = $this->createAdmin();

        $response = $this->actingAs($admin, 'admin')->get('/admin/production');

        $response->assertStatus(200);
        $response->assertSee('Production Feasibility Engine');
        $response->assertSee('Live Pantry Audit');
        $response->assertSee('data-inventory-status-url="' . route('admin.production.inventoryStatus', [], false) . '"', false);
        $response->assertSee('renderIngredientTableSkeleton', false);
        $response->assertSee('syncLiveInventory({ showSkeleton: true });', false);
        $response->assertViewHas('productionMatrix');
    }

    public function test_admin_can_poll_live_inventory_status()
    {
        $admin = $this->createAdmin();

        $response = $this->actingAs($admin, 'admin')->get(route('admin.production.inventoryStatus'));

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'status',
            'timestamp',
            'inventories',
        ]);
        $response->assertJson(['status' => 'success']);
    }

    public function test_staff_can_poll_live_inventory_status()
    {
        $staff = $this->createStaff();

        $response = $this->actingAs($staff, 'staff')->get(route('staff.production.inventoryStatus'));

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'status',
            'timestamp',
            'inventories',
        ]);
        $response->assertJson(['status' => 'success']);
    }

    public function test_staff_with_only_production_workspace_access_can_poll_ingredient_availability(): void
    {
        $staff = Staff::create([
            'name' => 'Production Viewer',
            'email' => 'production-viewer-' . uniqid() . '@example.test',
            'password' => bcrypt('secret123'),
        ]);
        $staff->directPermissions()->attach(
            \App\Models\Permission::where('name', 'production.view')->value('id')
        );

        $this->actingAs($staff, 'staff')
            ->get(route('staff.production.inventoryStatus'))
            ->assertOk()
            ->assertJson(['status' => 'success']);
    }

    public function test_staff_production_page_uses_the_staff_inventory_sync_endpoint(): void
    {
        $staff = $this->createStaff();

        $this->actingAs($staff, 'staff')
            ->get('/staff/production')
            ->assertOk()
            ->assertSee('data-inventory-status-url="' . route('staff.production.inventoryStatus', [], false) . '"', false);
    }
}
