<?php

namespace Tests\Feature\Admin;

use App\Exceptions\UserFacingException;
use App\Exports\Customers\CustomerWorkbookExport;
use App\Exports\OpeningStock\OpeningStockWorkbookExport;
use App\Exports\StockIn\StockInWorkbookExport;
use App\Models\Admin;
use App\Models\Ingredient;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\Permission;
use App\Models\Staff;
use App\Models\Unit;
use App\Services\Excel\OpeningStockWorkbookService;
use App\Services\Excel\HistoricStockInWorkbookService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class StockWorkbookHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function workbook(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('counts.xlsx', Excel::raw(new OpeningStockWorkbookExport(), \Maatwebsite\Excel\Excel::XLSX));
    }

    public function test_count_sheets_round_trip_and_reject_changes_after_preview(): void
    {
        $unit = Unit::create(['name' => 'Gram', 'symbol' => 'g', 'unit_type' => 'mass', 'base_unit' => 'g', 'base_multiplier' => 1, 'is_active' => true]);
        $product = Product::create(['name' => 'Bread', 'slug' => 'bread', 'sales_unit' => 'Loaf', 'selling_price' => 100, 'stock_on_hand' => 10, 'is_active' => true]);
        $ingredient = Ingredient::create(['name' => 'Flour', 'slug' => 'flour', 'base_unit_id' => $unit->id, 'is_active' => true]);
        $inventory = Inventory::create(['ingredient_id' => $ingredient->id, 'quantity' => 50, 'average_cost' => 2]);
        $file = $this->workbook();
        $book = IOFactory::load($file->getPathname());
        $this->assertNotNull($book->getSheetByName('Products - Stock Count'));
        $this->assertNotNull($book->getSheetByName('Ingredients - Stock Count'));
        $this->assertSame('Bread', $book->getSheetByName('Products - Stock Count')->getCell('A8')->getValue());
        $this->assertSame('Flour', $book->getSheetByName('Ingredients - Stock Count')->getCell('A8')->getValue());
        $service = app(OpeningStockWorkbookService::class);
        $this->assertSame(0, $service->inspect($file->getPathname())['summary']['error']);
        $this->assertSame(2, $service->inspect($file->getPathname())['summary']['unchanged']);
        $book->getSheetByName('Products - Stock Count')->setCellValue('C8', 8);
        $book->getSheetByName('Ingredients - Stock Count')->setCellValue('D8', 40);
        IOFactory::createWriter($book, 'Xlsx')->save($file->getPathname());
        $analysis = $service->inspect($file->getPathname());
        $this->assertSame(2, $analysis['summary']['update']);
        $product->update(['stock_on_hand' => 9]);
        try {
            $service->apply($analysis, null, null);
            $this->fail('A stale count must not be applied.');
        } catch (UserFacingException $e) {
            $this->assertStringContainsString('changed after preview', $e->getMessage());
        }
        $this->assertEquals(9, $product->fresh()->stock_on_hand);
        $this->assertEquals(50, $inventory->fresh()->quantity);
        $this->assertDatabaseCount('opening_stocks', 0);
        $this->assertGreaterThan(0, $service->inspect($file->getPathname())['summary']['error']);
    }

    public function test_customer_workbook_is_download_only_and_cannot_be_uploaded(): void
    {
        $admin = Admin::create(['name' => 'Owner', 'email' => 'owner@example.test', 'password' => bcrypt('secret123')]);
        $file = UploadedFile::fake()->createWithContent('customers.xlsx', Excel::raw(new CustomerWorkbookExport(), \Maatwebsite\Excel\Excel::XLSX));
        $book = IOFactory::load($file->getPathname());
        $this->assertNotNull($book->getSheetByName('Customer Snapshot'));
        $this->assertNull($book->getSheetByName('Data Entry'));
        $this->actingAs($admin, 'admin')->post(route('admin.excel.customers.upload'), ['excel_file' => $file])->assertForbidden();
    }

    public function test_old_customer_import_grants_do_not_grant_access_or_appear_in_effective_permissions(): void
    {
        $staff = Staff::create(['name' => 'Staff', 'email' => 'staff@example.test', 'password' => bcrypt('secret123')]);
        $permission = Permission::where('name', 'bulk.customers.upload')->firstOrFail();
        $staff->directPermissions()->attach($permission->id);
        $this->assertFalse($staff->hasPermission('bulk.customers.upload'));
        $this->assertFalse($staff->permissionNames()->contains('bulk.customers.upload'));
        $this->actingAs($staff, 'staff')->post(route('admin.excel.customers.upload'))->assertForbidden();
    }

    public function test_historic_invoice_is_recorded_once_without_changing_current_inventory(): void
    {
        $admin = Admin::create(['name' => 'Owner', 'email' => 'owner@example.test', 'password' => bcrypt('secret123')]);
        $unit = Unit::create(['name' => 'Gram', 'symbol' => 'g', 'unit_type' => 'mass', 'base_unit' => 'g', 'base_multiplier' => 1, 'is_active' => true, 'use_for_purchase' => true]);
        $ingredient = Ingredient::create(['name' => 'Flour', 'slug' => 'flour', 'base_unit_id' => $unit->id, 'is_active' => true]);
        $inventory = Inventory::create(['ingredient_id' => $ingredient->id, 'quantity' => 50, 'average_cost' => 2]);
        $file = UploadedFile::fake()->createWithContent('history.xlsx', Excel::raw(new StockInWorkbookExport(), \Maatwebsite\Excel\Excel::XLSX));
        $book = IOFactory::load($file->getPathname());
        $book->getSheetByName('Data Entry')->fromArray([['2026-01-01', 'Mill', 'Flour', 'g', 20, 80, 'Old purchase', 'INV-123']], null, 'A2');
        IOFactory::createWriter($book, 'Xlsx')->save($file->getPathname());
        $service = app(HistoricStockInWorkbookService::class);
        $analysis = $service->inspect($file->getPathname());
        $this->assertSame(0, $analysis['summary']['error']);
        $this->assertSame(1, $analysis['summary']['create']);
        $service->apply($analysis, $admin->id, null);
        $this->assertDatabaseHas('stock_ins', ['supplier' => 'Mill', 'source_document_reference' => 'INV-123']);
        $this->assertDatabaseHas('stock_in_items', ['ingredient_id' => $ingredient->id, 'quantity' => 20, 'total_price' => 80]);
        $this->assertEquals(50, $inventory->fresh()->quantity);
        $this->assertEquals(2, $inventory->fresh()->average_cost);
        $this->assertSame(1, $service->inspect($file->getPathname())['summary']['error']);
        try {
            $service->apply($analysis, $admin->id, null);
            $this->fail('A previously imported invoice must not be imported twice.');
        } catch (UserFacingException $e) {
            $this->assertStringContainsString('already imported', $e->getMessage());
        }
        $this->assertDatabaseCount('stock_ins', 1);
    }

    public function test_formal_count_upload_previews_and_applies_the_reviewed_count(): void
    {
        $admin = Admin::create(['name' => 'Owner', 'email' => 'owner@example.test', 'password' => bcrypt('secret123')]);
        $product = Product::create(['name' => 'Bread', 'slug' => 'bread', 'sales_unit' => 'Loaf', 'selling_price' => 100, 'stock_on_hand' => 10, 'is_active' => true]);
        $file = $this->workbook();
        $book = IOFactory::load($file->getPathname());
        $book->getSheetByName('Products - Stock Count')->setCellValue('C8', 7);
        IOFactory::createWriter($book, 'Xlsx')->save($file->getPathname());
        $response = $this->actingAs($admin, 'admin')->post(route('admin.excel.openingStock.upload'), [
            'excel_file' => $file, 'formal_stock_count_confirmation' => '1',
        ]);
        $token = basename(parse_url($response->headers->get('Location'), PHP_URL_PATH));
        $this->assertSame(1, Cache::get('excel_staging_' . $token)['analysis']['summary']['update']);
        $this->actingAs($admin, 'admin')->get(route('admin.excel.preview', $token))->assertOk()->assertSee('Product: Bread');
        $this->actingAs($admin, 'admin')->post(route('admin.excel.commit', $token))->assertRedirect(route('openingStock'));
        $this->assertEquals(7, $product->fresh()->stock_on_hand);
        $this->assertDatabaseHas('opening_stocks', ['product_id' => $product->id, 'quantity' => 7, 'admin_id' => $admin->id]);
        $this->assertNull(Cache::get('excel_staging_' . $token));
    }

    public function test_stock_in_rejects_a_purchase_unit_from_a_different_measurement_type(): void
    {
        $admin = Admin::create(['name' => 'Owner', 'email' => 'owner@example.test', 'password' => bcrypt('secret123')]);
        $gram = Unit::create(['name' => 'Gram', 'symbol' => 'g', 'unit_type' => 'mass', 'base_unit' => 'g', 'base_multiplier' => 1, 'is_active' => true]);
        $litre = Unit::create(['name' => 'Litre', 'symbol' => 'l', 'unit_type' => 'volume', 'base_unit' => 'ml', 'base_multiplier' => 1000, 'is_active' => true, 'use_for_purchase' => true]);
        $ingredient = Ingredient::create(['name' => 'Flour', 'slug' => 'flour', 'base_unit_id' => $gram->id, 'is_active' => true]);
        $this->actingAs($admin, 'admin')->post(route('newStockIn'), [
            'purchase_date' => today()->toDateString(), 'items' => [['ingredient_id' => $ingredient->id, 'unit_id' => $litre->id, 'quantity' => 1, 'total_price' => 100]],
        ])->assertRedirect();
        $this->assertDatabaseCount('stock_ins', 0);
        $this->assertDatabaseCount('stock_in_items', 0);
    }

    public function test_historic_upload_requires_confirmation_and_can_be_reviewed_and_committed(): void
    {
        $admin = Admin::create(['name' => 'Owner', 'email' => 'owner@example.test', 'password' => bcrypt('secret123')]);
        $unit = Unit::create(['name' => 'Gram', 'symbol' => 'g', 'unit_type' => 'mass', 'base_unit' => 'g', 'base_multiplier' => 1, 'is_active' => true, 'use_for_purchase' => true]);
        $ingredient = Ingredient::create(['name' => 'Flour', 'slug' => 'flour', 'base_unit_id' => $unit->id, 'is_active' => true]);
        $inventory = Inventory::create(['ingredient_id' => $ingredient->id, 'quantity' => 50, 'average_cost' => 2]);
        $file = UploadedFile::fake()->createWithContent('history.xlsx', Excel::raw(new StockInWorkbookExport(), \Maatwebsite\Excel\Excel::XLSX));
        $book = IOFactory::load($file->getPathname());
        $book->getSheetByName('Data Entry')->fromArray([['2025-01-01', 'Mill', 'Flour', 'g', 20, 80, 'Old purchase', 'INV-123']], null, 'A2');
        IOFactory::createWriter($book, 'Xlsx')->save($file->getPathname());
        $this->actingAs($admin, 'admin')->from(route('stockIn'))->post(route('admin.excel.stockIn.upload'), ['excel_file' => $file])->assertRedirect(route('stockIn'));
        $this->assertDatabaseCount('stock_ins', 0);
        $response = $this->actingAs($admin, 'admin')->post(route('admin.excel.stockIn.upload'), [
            'excel_file' => $file, 'historic_migration_confirmation' => '1',
        ]);
        $token = basename(parse_url($response->headers->get('Location'), PHP_URL_PATH));
        $this->actingAs($admin, 'admin')->get(route('admin.excel.preview', $token))->assertOk()->assertSee('current stock and cost will not change');
        $this->actingAs($admin, 'admin')->post(route('admin.excel.commit', $token))->assertRedirect(route('stockIn'));
        $this->assertDatabaseCount('stock_ins', 1);
        $this->assertEquals(50, $inventory->fresh()->quantity);
        $this->assertEquals(2, $inventory->fresh()->average_cost);
        $this->actingAs($admin, 'admin')->get(route('stockIn'))->assertOk()->assertViewHas('stats', function ($stats) {
            return $stats['today'] === 0 && (float) $stats['month'] === 0.0;
        });
    }
}
