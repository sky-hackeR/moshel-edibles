<?php

namespace Tests\Feature\Staff;

use App\Mail\Admin\StaffApprovalRequested;
use App\Models\Admin;
use App\Models\ApprovalRequest;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Staff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class StaffRbacTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): Admin
    {
        return Admin::create([
            'name' => 'Business Owner',
            'email' => 'owner@example.test',
            'password' => Hash::make('secret-password'),
        ]);
    }

    private function staff(string $roleSlug, string $email): Staff
    {
        $staff = Staff::create([
            'name' => 'Staff ' . Str::before($email, '@'),
            'email' => $email,
            'password' => Hash::make('secret-password'),
        ]);
        $staff->roles()->attach(Role::where('slug', $roleSlug)->value('id'));

        return $staff;
    }

    private function product(float $stock = 3): Product
    {
        return Product::create([
            'name' => 'RBAC Test Bread',
            'slug' => 'rbac-test-bread-' . Str::random(8),
            'selling_price' => 1000,
            'sales_unit' => 'Loaf',
            'stock_on_hand' => $stock,
            'is_active' => true,
        ]);
    }

    private function sale(Staff $staff, Product $product, float $quantity = 1): Sale
    {
        $sale = Sale::create([
            'reference_no' => 'POS-' . Str::upper(Str::random(10)),
            'user_id' => $staff->id,
            'user_type' => 'staff',
            'total_amount' => $quantity * 1000,
            'discount_amount' => 0,
            'payable_amount' => $quantity * 1000,
            'payment_method' => 'Cash',
            'payment_status' => 'paid',
            'order_status' => 'completed',
        ]);
        $sale->items()->create([
            'product_id' => $product->id,
            'quantity' => $quantity,
            'unit_price' => 1000,
            'subtotal' => $quantity * 1000,
        ]);

        return $sale;
    }

    public function test_cashier_only_gets_sales_routes_and_their_own_receipts()
    {
        $cashier = $this->staff('cashier', 'cashier@example.test');
        $otherCashier = $this->staff('cashier', 'other-cashier@example.test');
        $product = $this->product();
        $ownSale = $this->sale($cashier, $product);
        $otherSale = $this->sale($otherCashier, $product);

        $this->actingAs($cashier, 'staff')->get('/staff/pos')->assertOk();
        $this->actingAs($cashier, 'staff')->get('/staff/inventory')->assertForbidden();
        $this->actingAs($cashier, 'staff')->get('/staff/production')->assertForbidden();

        $this->actingAs($cashier, 'staff')->get('/staff/salesHistory')
            ->assertOk()
            ->assertSee('lazy-datatables.init.js', false)
            ->assertSee('id="datatable"', false)
            ->assertSee($ownSale->reference_no)
            ->assertDontSee($otherSale->reference_no);

        $this->actingAs($cashier, 'staff')->getJson('/staff/sales/details/' . $ownSale->reference_no)
            ->assertOk()
            ->assertJsonPath('sale.reference_no', $ownSale->reference_no);

        $this->actingAs($cashier, 'staff')->getJson('/staff/sales/details/' . $otherSale->reference_no)
            ->assertForbidden();
    }

    public function test_admin_can_assign_roles_and_direct_permission_exceptions()
    {
        $admin = $this->admin();
        $staff = $this->staff('cashier', 'access@example.test');
        $supervisor = Role::where('slug', 'shift-supervisor')->firstOrFail();
        $inventoryCostPermission = \App\Models\Permission::where('name', 'inventory.cost.view')->firstOrFail();

        $this->actingAs($admin, 'admin')->post(route('staff.access.update', $staff), [
            'role_ids' => [$supervisor->id],
            'permission_ids' => [$inventoryCostPermission->id],
        ])->assertRedirect();

        $this->assertDatabaseHas('role_staff', [
            'staff_id' => $staff->id,
            'role_id' => $supervisor->id,
        ]);
        $this->assertDatabaseMissing('role_staff', [
            'staff_id' => $staff->id,
            'role_id' => Role::where('slug', 'cashier')->value('id'),
        ]);
        $this->assertDatabaseHas('permission_staff', [
            'staff_id' => $staff->id,
            'permission_id' => $inventoryCostPermission->id,
        ]);
        $this->assertTrue($staff->fresh()->hasPermission('inventory.cost.view'));
    }

    public function test_access_screen_shows_role_inherited_permissions_and_normalizes_direct_dependencies()
    {
        $admin = $this->admin();
        $staff = $this->staff('cashier', 'effective-access@example.test');
        $uploadPermission = \App\Models\Permission::where('name', 'bulk.ingredients.upload')->firstOrFail();
        $previewPermission = \App\Models\Permission::where('name', 'bulk.ingredients.preview')->firstOrFail();

        $this->actingAs($admin, 'admin')->get(route('staffs'))
            ->assertOk()
            ->assertSee('Already active via Cashier')
            ->assertSee('Open POS terminal');

        $this->actingAs($admin, 'admin')->post(route('staff.access.update', $staff), [
            'role_ids' => [Role::where('slug', 'cashier')->value('id')],
            'permission_ids' => [$uploadPermission->id],
        ])->assertRedirect();

        $this->assertDatabaseHas('permission_staff', [
            'staff_id' => $staff->id,
            'permission_id' => $previewPermission->id,
        ]);
    }

    public function test_staff_workspace_and_management_modules_only_render_when_assigned()
    {
        $cashier = $this->staff('cashier', 'restricted@example.test');
        $catalogEditor = $this->staff('catalog-editor', 'catalog@example.test');
        $bulkOperator = $this->staff('bulk-data-operator', 'bulk@example.test');

        $this->actingAs($cashier, 'staff')->get('/staff/production')
            ->assertForbidden()
            ->assertSee('This workspace is not assigned to you');

        $this->actingAs($cashier, 'staff')->get('/admin/products')
            ->assertForbidden()
            ->assertSee('This workspace is not assigned to you');

        $this->actingAs($catalogEditor, 'staff')->get('/admin/products')
            ->assertOk()
            ->assertSee('Product Management')
            ->assertSee('Catalog Management');

        $this->actingAs($bulkOperator, 'staff')->get('/staff/bulk-operations')
            ->assertOk()
            ->assertSee('Bulk Operations')
            ->assertSee('Review Only');
    }

    public function test_supervisor_can_request_but_not_directly_void_a_sale()
    {
        Mail::fake();
        $this->admin();
        $supervisor = $this->staff('shift-supervisor', 'supervisor@example.test');
        $sale = $this->sale($supervisor, $this->product());

        $this->actingAs($supervisor, 'staff')->post(route('approval-requests.sales-void'), [
            'sale_id' => $sale->id,
            'reason' => 'Duplicate terminal entry',
        ])->assertRedirect();

        $approval = ApprovalRequest::firstOrFail();
        $this->assertSame('sales.void', $approval->action);
        $this->assertSame('pending', $approval->status);
        $this->assertSame($sale->id, $approval->payload['sale_id']);
        $this->assertNull($sale->fresh()->deleted_at);
        Mail::assertQueued(StaffApprovalRequested::class);

        $this->actingAs($supervisor, 'staff')->get(route('approval-requests.index'))
            ->assertOk()
            ->assertSee('My Approval Requests')
            ->assertSee($sale->reference_no);

        $this->actingAs($supervisor, 'staff')->post(route('approval-requests.sales-void'), [
            'sale_id' => $sale->id,
            'reason' => 'Second click on the same request',
        ])->assertRedirect();
        $this->assertSame(1, ApprovalRequest::where('action', 'sales.void')->count());
    }

    public function test_admin_approval_voids_once_and_restores_stock()
    {
        Mail::fake();
        $admin = $this->admin();
        $supervisor = $this->staff('shift-supervisor', 'supervisor@example.test');
        $product = $this->product(3);
        $sale = $this->sale($supervisor, $product, 2);
        $approval = ApprovalRequest::create([
            'requester_staff_id' => $supervisor->id,
            'action' => 'sales.void',
            'payload' => ['sale_id' => $sale->id, 'reference_no' => $sale->reference_no, 'amount' => 2000],
            'reason' => 'Duplicate terminal entry',
            'expires_at' => now()->addMinutes(30),
        ]);

        $this->actingAs($admin, 'admin')->get(route('admin.approval-requests.index'))
            ->assertOk()
            ->assertSee('Staff Approval Queue')
            ->assertSee($sale->reference_no);

        $this->actingAs($admin, 'admin')->post(route('admin.approval-requests.approve', $approval), [
            'decision_note' => 'Verified against payment record.',
        ])->assertRedirect();

        $this->assertSoftDeleted('sales', ['id' => $sale->id]);
        $this->assertDatabaseHas('approval_requests', [
            'id' => $approval->id,
            'status' => 'approved',
            'decided_by_admin_id' => $admin->id,
        ]);
        $this->assertEquals(5, $product->fresh()->stock_on_hand);

        $this->actingAs($admin, 'admin')->post(route('admin.approval-requests.approve', $approval))
            ->assertRedirect();
        $this->assertEquals(5, $product->fresh()->stock_on_hand);
    }

    public function test_operations_manager_can_request_but_not_directly_clear_product_stock()
    {
        Mail::fake();
        $admin = $this->admin();
        $manager = $this->staff('operations-manager', 'operations@example.test');
        $product = $this->product(7);

        $this->actingAs($manager, 'staff')->post(route('approval-requests.stock-clear'), [
            'item_type' => 'product',
            'item_id' => $product->id,
            'reason' => 'Confirmed spoilage after the morning count.',
            'confirm_request' => '1',
        ])->assertRedirect();

        $approval = ApprovalRequest::where('action', 'inventory.product.clear')->firstOrFail();
        $this->assertSame('pending', $approval->status);
        $this->assertEquals(7, $product->fresh()->stock_on_hand);

        $this->actingAs($admin, 'admin')->post(route('admin.approval-requests.approve', $approval), [
            'decision_note' => 'Count sheet reviewed and approved.',
        ])->assertRedirect();

        $this->assertEquals(0, $product->fresh()->stock_on_hand);
        $this->assertDatabaseHas('approval_requests', [
            'id' => $approval->id,
            'status' => 'approved',
            'decided_by_admin_id' => $admin->id,
        ]);
    }
}
