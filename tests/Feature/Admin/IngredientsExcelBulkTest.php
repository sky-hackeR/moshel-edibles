<?php

namespace Tests\Feature\Admin;

use App\Exports\Customers\CustomerWorkbookExport;
use App\Exports\Ingredients\IngredientWorkbookExport;
use App\Exports\OpeningStock\OpeningStockWorkbookExport;
use App\Exports\Products\ProductWorkbookExport;
use App\Exports\Recipes\RecipeWorkbookExport;
use App\Exports\Sales\SalesAnalyticsWorkbookExport;
use App\Exports\StockIn\StockInWorkbookExport;
use App\Models\Admin;
use App\Models\Ingredient;
use App\Models\Inventory;
use App\Models\OpeningStock;
use App\Models\Product;
use App\Models\Production;
use App\Models\ProductionItem;
use App\Models\Recipe;
use App\Models\RecipeItem;
use App\Models\StockIn;
use App\Models\StockInItem;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Protection;
use Tests\TestCase;

class IngredientsExcelBulkTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $excelTemp = storage_path('framework/laravel-excel');
        if (!is_dir($excelTemp)) {
            @mkdir($excelTemp, 0775, true);
        }
        config(['excel.temporary_files.local_path' => $excelTemp]);
    }

    private function createAdmin(): Admin
    {
        return Admin::create([
            'name'     => 'Excel Admin',
            'email'    => 'excel-admin-' . uniqid() . '@example.test',
            'password' => bcrypt('secret123'),
        ]);
    }

    private function seedUnits(): array
    {
        $g = Unit::create([
            'name'             => 'Gram',
            'symbol'           => 'g',
            'unit_type'        => 'mass',
            'base_multiplier'  => 1.0,
            'base_unit'        => 'g',
            'is_active'        => true,
            'use_for_purchase' => true,
            'use_for_recipe'   => true,
        ]);

        $ml = Unit::create([
            'name'             => 'Milliliter',
            'symbol'           => 'ml',
            'unit_type'        => 'volume',
            'base_multiplier'  => 1.0,
            'base_unit'        => 'ml',
            'is_active'        => true,
            'use_for_purchase' => true,
            'use_for_recipe'   => true,
        ]);

        return [$g, $ml];
    }

    private function createUploadedWorkbook(array $rows, ?array $headers = null): UploadedFile
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Data Entry');

        $headers = $headers ?? [
            'Action',
            'Ingredient Name',
            'Base Unit',
            'Reorder Level',
            'Status',
            'Current Stock (Info)',
            'Row Status (Auto)',
            'Internal ID',
        ];

        $sheet->fromArray($headers, null, 'A1');
        foreach ($rows as $idx => $row) {
            $sheet->fromArray($row, null, 'A' . ($idx + 2));
        }

        $testingDir = storage_path('framework/testing');
        if (!is_dir($testingDir)) {
            @mkdir($testingDir, 0775, true);
        }

        $tempPath = $testingDir . DIRECTORY_SEPARATOR . 'ing_test_' . uniqid() . '.xlsx';
        $writer = IOFactory::createWriter($spreadsheet, 'Xlsx');
        $writer->save($tempPath);

        return new UploadedFile(
            $tempPath,
            'test_ingredients.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );
    }

    public function test_ingredients_workbook_export_has_action_column_dropdowns_and_protection()
    {
        [$g, $ml] = $this->seedUnits();
        $admin = $this->createAdmin();

        $sugar = Ingredient::create([
            'name'          => 'Granulated Sugar',
            'slug'          => 'granulated-sugar',
            'base_unit_id'  => $g->id,
            'reorder_level' => 2500,
            'is_active'     => true,
        ]);
        Inventory::create([
            'ingredient_id' => $sugar->id,
            'quantity'      => 1500,
            'average_cost'  => 2.5,
        ]);

        $response = $this->actingAs($admin, 'admin')
            ->get(route('admin.excel.ingredients.download'));

        $response->assertStatus(200);

        $tempPath = storage_path('framework/testing/ing_export_' . uniqid() . '.xlsx');
        file_put_contents($tempPath, Excel::raw(new IngredientWorkbookExport(), \Maatwebsite\Excel\Excel::XLSX));

        $spreadsheet = IOFactory::load($tempPath);
        $dataEntry = $spreadsheet->getSheetByName('Data Entry');

        $this->assertEquals('Action', $dataEntry->getCell('A1')->getValue());
        $this->assertEquals('Ingredient Name', $dataEntry->getCell('B1')->getValue());
        $this->assertEquals('Base Unit', $dataEntry->getCell('C1')->getValue());
        $this->assertEquals('Internal ID', $dataEntry->getCell('H1')->getValue());
        $this->assertFalse($dataEntry->getColumnDimension('H')->getVisible());
        $this->assertEquals('A2', $dataEntry->getFreezePane());

        // Action dropdown
        $actionValidation = $dataEntry->getCell('A2')->getDataValidation();
        $this->assertEquals(DataValidation::TYPE_LIST, $actionValidation->getType());
        $this->assertEquals('"NEW,UPDATE,DELETE,KEEP,RESTORE"', $actionValidation->getFormula1());

        // Base Unit dropdown
        $unitValidation = $dataEntry->getCell('C2')->getDataValidation();
        $this->assertEquals(DataValidation::TYPE_LIST, $unitValidation->getType());
        $this->assertStringContainsString("'Units Reference'!\$C\$4:\$C\$5", $unitValidation->getFormula1());

        // Existing row defaults to KEEP (never DELETE)
        $this->assertEquals('KEEP', $dataEntry->getCell('A2')->getValue());
        $this->assertEquals('Granulated Sugar', $dataEntry->getCell('B2')->getValue());
        $this->assertEquals($sugar->id, $dataEntry->getCell('H2')->getValue());

        // Protection: A:E editable, F locked
        $this->assertTrue($dataEntry->getProtection()->getSheet());
        $this->assertEquals(Protection::PROTECTION_UNPROTECTED, $dataEntry->getStyle('A2')->getProtection()->getLocked());
        $this->assertEquals(Protection::PROTECTION_UNPROTECTED, $dataEntry->getStyle('B2')->getProtection()->getLocked());

        @unlink($tempPath);
    }

    public function test_explicit_delete_for_eligible_ingredient_requires_confirmation_and_soft_deletes()
    {
        [$g, $ml] = $this->seedUnits();
        $admin = $this->createAdmin();

        $orphan = Ingredient::create([
            'name'          => 'Unused Saffron',
            'slug'          => 'unused-saffron',
            'base_unit_id'  => $g->id,
            'reorder_level' => 10,
            'is_active'     => true,
        ]);
        // Even with a 0-quantity initialized inventory row, unused ingredient can be deleted
        Inventory::create(['ingredient_id' => $orphan->id, 'quantity' => 0, 'average_cost' => 0]);

        $kept = Ingredient::create([
            'name'          => 'Granulated Sugar',
            'slug'          => 'granulated-sugar',
            'base_unit_id'  => $g->id,
            'reorder_level' => 1000,
            'is_active'     => true,
        ]);
        Inventory::create(['ingredient_id' => $kept->id, 'quantity' => 500, 'average_cost' => 1.2]);

        $file = $this->createUploadedWorkbook([
            ['DELETE', 'Unused Saffron', 'g', 10, 'Active', '0.00 g', '', $orphan->id],
            ['UPDATE', 'Granulated Sugar', 'g', '30,000.000', 'Active', '500.00 g', '', $kept->id],
        ]);

        $uploadResponse = $this->actingAs($admin, 'admin')
            ->post(route('admin.excel.ingredients.upload'), ['excel_file' => $file]);

        $token = basename($uploadResponse->headers->get('Location'));
        $staged = Cache::get('excel_staging_' . $token);

        $this->assertEquals(1, $staged['analysis']['summary']['delete_eligible']);
        $this->assertEquals(0, $staged['analysis']['summary']['delete_blocked']);
        $this->assertEquals(1, $staged['analysis']['summary']['update']);
        $this->assertEquals(0, $staged['analysis']['summary']['error']);

        // Attempting commit WITHOUT confirm_deletions=1 must be rejected
        $unconfirmedResponse = $this->actingAs($admin, 'admin')
            ->post(route('admin.excel.commit', $token));
        $unconfirmedResponse->assertRedirect(route('admin.excel.preview', $token));
        $this->assertDatabaseHas('ingredients', ['id' => $orphan->id, 'deleted_at' => null]);

        // Commit WITH confirm_deletions=1 succeeds and soft-deletes
        $confirmedResponse = $this->actingAs($admin, 'admin')
            ->post(route('admin.excel.commit', $token), ['confirm_deletions' => '1']);
        $confirmedResponse->assertRedirect(route('ingredients'));

        $this->assertSoftDeleted('ingredients', ['id' => $orphan->id]);
        $this->assertDatabaseHas('ingredients', ['id' => $kept->id, 'deleted_at' => null, 'reorder_level' => 30000]);

        @unlink($file->getPathname());
    }

    public function test_delete_is_blocked_for_inventory_recipe_and_historical_dependencies()
    {
        [$g, $ml] = $this->seedUnits();
        $admin = $this->createAdmin();

        // 1. With inventory stock
        $withStock = Ingredient::create(['name' => 'Stocked Flour', 'slug' => 'stocked-flour', 'base_unit_id' => $g->id, 'is_active' => true]);
        Inventory::create(['ingredient_id' => $withStock->id, 'quantity' => 500, 'average_cost' => 1.0]);

        // 2. With recipe reference
        $inRecipe = Ingredient::create(['name' => 'Recipe Yeast', 'slug' => 'recipe-yeast', 'base_unit_id' => $g->id, 'is_active' => true]);
        $product = Product::create(['name' => 'Loaf', 'slug' => 'loaf', 'sales_unit' => 'Loaf', 'selling_price' => 1000, 'is_active' => true, 'stock_on_hand' => 0]);
        $recipe = Recipe::create(['name' => 'Loaf Recipe', 'product_id' => $product->id, 'is_active' => true]);
        RecipeItem::create(['recipe_id' => $recipe->id, 'ingredient_id' => $inRecipe->id, 'unit_id' => $g->id, 'quantity' => 10, 'base_quantity' => 10]);

        // 3. With historical production, stock-in, and opening stock
        $withHistory = Ingredient::create(['name' => 'Historical Cocoa', 'slug' => 'historical-cocoa', 'base_unit_id' => $g->id, 'is_active' => true]);
        $prod = Production::create(['product_id' => $product->id, 'quantity' => 1, 'total_cost' => 100, 'unit_cost' => 100, 'selling_price' => 1000, 'expected_revenue' => 1000, 'profit' => 900, 'created_by' => $admin->id]);
        ProductionItem::create(['production_id' => $prod->id, 'ingredient_id' => $withHistory->id, 'quantity_used' => 50, 'unit_cost' => 2, 'total_cost' => 100]);
        $stockIn = StockIn::create(['reference' => 'STK-TEST1', 'purchase_date' => now()->toDateString(), 'created_by' => $admin->id]);
        StockInItem::create(['stock_in_id' => $stockIn->id, 'ingredient_id' => $withHistory->id, 'unit_id' => $g->id, 'quantity' => 50, 'base_quantity' => 50, 'unit_price' => 2, 'total_price' => 100]);
        OpeningStock::create(['item_type' => 'ingredient', 'ingredient_id' => $withHistory->id, 'quantity' => 10, 'average_cost' => 2, 'admin_id' => $admin->id]);

        // Also include a valid NEW ingredient to verify blocking errors prevent partial writes
        $file = $this->createUploadedWorkbook([
            ['DELETE', 'Stocked Flour', 'g', '', 'Active', '', '', $withStock->id],
            ['DELETE', 'Recipe Yeast', 'g', '', 'Active', '', '', $inRecipe->id],
            ['DELETE', 'Historical Cocoa', 'g', '', 'Active', '', '', $withHistory->id],
            ['NEW', 'Should Not Commit', 'g', 100, 'Active', '', '', ''],
        ]);

        $uploadResponse = $this->actingAs($admin, 'admin')
            ->post(route('admin.excel.ingredients.upload'), ['excel_file' => $file]);

        $token = basename($uploadResponse->headers->get('Location'));
        $staged = Cache::get('excel_staging_' . $token);

        $this->assertEquals(3, $staged['analysis']['summary']['delete_blocked']);
        $this->assertEquals(0, $staged['analysis']['summary']['delete_eligible']);

        // Preview renders blocked state
        $previewResponse = $this->actingAs($admin, 'admin')->get(route('admin.excel.preview', $token));
        $previewResponse->assertStatus(200);
        $previewResponse->assertSee('DELETE BLOCKED');
        $previewResponse->assertSee('Apply Blocked');

        // Server rejects commit when blocking errors exist (no partial writes!)
        $commitResponse = $this->actingAs($admin, 'admin')
            ->post(route('admin.excel.commit', $token), ['confirm_deletions' => '1']);
        $commitResponse->assertRedirect(route('admin.excel.preview', $token));

        $this->assertDatabaseHas('ingredients', ['id' => $withStock->id, 'deleted_at' => null]);
        $this->assertDatabaseHas('ingredients', ['id' => $inRecipe->id, 'deleted_at' => null]);
        $this->assertDatabaseHas('ingredients', ['id' => $withHistory->id, 'deleted_at' => null]);
        $this->assertDatabaseMissing('ingredients', ['name' => 'Should Not Commit']);

        @unlink($staged['file_path']);
        @unlink($file->getPathname());
        Cache::forget('excel_staging_' . $token);
    }

    public function test_deletion_dependencies_are_revalidated_during_commit()
    {
        [$g, $ml] = $this->seedUnits();
        $admin = $this->createAdmin();

        $target = Ingredient::create(['name' => 'Volatile Spice', 'slug' => 'volatile-spice', 'base_unit_id' => $g->id, 'is_active' => true]);

        $file = $this->createUploadedWorkbook([
            ['DELETE', 'Volatile Spice', 'g', '', 'Active', '', '', $target->id],
            ['NEW', 'Fresh Herb', 'g', 50, 'Active', '', '', ''],
        ]);

        $uploadResponse = $this->actingAs($admin, 'admin')
            ->post(route('admin.excel.ingredients.upload'), ['excel_file' => $file]);

        $token = basename($uploadResponse->headers->get('Location'));
        $staged = Cache::get('excel_staging_' . $token);
        $this->assertEquals(1, $staged['analysis']['summary']['delete_eligible']);

        // Between preview and commit, another user adds inventory to Volatile Spice!
        Inventory::create(['ingredient_id' => $target->id, 'quantity' => 100, 'average_cost' => 5.0]);

        $commitResponse = $this->actingAs($admin, 'admin')
            ->post(route('admin.excel.commit', $token), ['confirm_deletions' => '1']);

        // Commit must reject and roll back transaction (neither deleted nor partially created)
        $commitResponse->assertRedirect(route('admin.excel.preview', $token));
        $this->assertDatabaseHas('ingredients', ['id' => $target->id, 'deleted_at' => null]);
        $this->assertDatabaseMissing('ingredients', ['name' => 'Fresh Herb']);

        @unlink($staged['file_path']);
        @unlink($file->getPathname());
        Cache::forget('excel_staging_' . $token);
    }

    public function test_create_update_keep_omitted_and_fuzzy_duplicate_behaviour()
    {
        [$g, $ml] = $this->seedUnits();
        $admin = $this->createAdmin();

        $sugar = Ingredient::create(['name' => 'Granulated Sugar', 'slug' => 'granulated-sugar', 'base_unit_id' => $g->id, 'reorder_level' => 2000, 'is_active' => true]);
        Inventory::create(['ingredient_id' => $sugar->id, 'quantity' => 5000, 'average_cost' => 1.5]);

        $flour = Ingredient::create(['name' => 'Wheat Flour', 'slug' => 'wheat-flour', 'base_unit_id' => $g->id, 'reorder_level' => 1000, 'is_active' => true]);
        Inventory::create(['ingredient_id' => $flour->id, 'quantity' => 12000, 'average_cost' => 0.8]);

        $water = Ingredient::create(['name' => 'Water', 'slug' => 'water', 'base_unit_id' => $ml->id, 'reorder_level' => 1000, 'is_active' => true]);
        Inventory::create(['ingredient_id' => $water->id, 'quantity' => 100000, 'average_cost' => 0]);

        // Omit Water; KEEP Sugar; UPDATE Flour; NEW Vanilla; Fuzzy duplicate Granulated Suger
        $file = $this->createUploadedWorkbook([
            ['KEEP', 'Granulated Sugar', 'g', 2000, 'Active', '5,000.00 g', '', $sugar->id],
            ['UPDATE', 'Wheat Flour', 'g', 3000, 'Inactive', '12,000.00 g', '', $flour->id],
            ['NEW', 'Vanilla Extract', 'ml', 250, 'Active', '25ml', '', ''],
            ['NEW', 'Granulated Suger', 'g', 500, 'Active', '', '', ''],
            ['', '', '', '', '', '', '', ''],
        ]);

        $uploadResponse = $this->actingAs($admin, 'admin')
            ->post(route('admin.excel.ingredients.upload'), ['excel_file' => $file]);

        $token = basename($uploadResponse->headers->get('Location'));
        $staged = Cache::get('excel_staging_' . $token);
        $summary = $staged['analysis']['summary'];

        $this->assertEquals(1, $summary['unchanged']);
        $this->assertEquals(1, $summary['update']);
        $this->assertEquals(1, $summary['create']);
        $this->assertEquals(1, $summary['duplicate']);
        $this->assertEquals(1, $summary['omitted']);
        $this->assertEquals(0, $summary['error']);

        // Commit succeeds (omitted and fuzzy duplicate warnings do not block)
        $commitResponse = $this->actingAs($admin, 'admin')
            ->post(route('admin.excel.commit', $token));
        $commitResponse->assertRedirect(route('ingredients'));

        // Water remains active and untouched
        $this->assertDatabaseHas('ingredients', ['id' => $water->id, 'deleted_at' => null]);

        // Flour updated, inventory preserved
        $flour->refresh();
        $this->assertEquals(3000.0, (float) $flour->reorder_level);
        $this->assertFalse($flour->is_active);
        $this->assertEquals(12000.0, (float) $flour->inventory->quantity);

        // Vanilla created with 0-qty inventory
        $vanilla = Ingredient::where('name', 'Vanilla Extract')->first();
        $this->assertNotNull($vanilla);
        $this->assertEquals(0.0, (float) $vanilla->inventory->quantity);

        @unlink($file->getPathname());
    }

    public function test_in_sheet_duplicates_and_invalid_actions_are_blocking_errors()
    {
        [$g, $ml] = $this->seedUnits();
        $admin = $this->createAdmin();

        $file = $this->createUploadedWorkbook([
            ['NEW', 'Sea Salt', 'g', 500, 'Active', '', '', ''],
            ['NEW', 'sea  salt', 'g', 500, 'Active', '', '', ''],
            ['DESTROY', 'Bad Action', 'g', 100, 'Active', '', '', ''],
        ]);

        $uploadResponse = $this->actingAs($admin, 'admin')
            ->post(route('admin.excel.ingredients.upload'), ['excel_file' => $file]);

        $token = basename($uploadResponse->headers->get('Location'));
        $staged = Cache::get('excel_staging_' . $token);

        $this->assertEquals(3, $staged['analysis']['summary']['error']);

        $commitResponse = $this->actingAs($admin, 'admin')
            ->post(route('admin.excel.commit', $token));
        $commitResponse->assertRedirect(route('admin.excel.preview', $token));
        $this->assertDatabaseMissing('ingredients', ['name' => 'Sea Salt']);

        @unlink($staged['file_path']);
        @unlink($file->getPathname());
        Cache::forget('excel_staging_' . $token);
    }

    public function test_cancel_discards_staged_upload_and_performs_no_deletion()
    {
        [$g, $ml] = $this->seedUnits();
        $admin = $this->createAdmin();

        $orphan = Ingredient::create(['name' => 'Unused Clove', 'slug' => 'unused-clove', 'base_unit_id' => $g->id, 'is_active' => true]);

        $file = $this->createUploadedWorkbook([
            ['DELETE', 'Unused Clove', 'g', '', 'Active', '', '', $orphan->id],
        ]);

        $uploadResponse = $this->actingAs($admin, 'admin')
            ->post(route('admin.excel.ingredients.upload'), ['excel_file' => $file]);

        $token = basename($uploadResponse->headers->get('Location'));
        $staged = Cache::get('excel_staging_' . $token);
        $stagedPath = $staged['file_path'];

        $cancelResponse = $this->actingAs($admin, 'admin')
            ->post(route('admin.excel.cancel', $token));

        $cancelResponse->assertRedirect(route('ingredients'));
        $this->assertDatabaseHas('ingredients', ['id' => $orphan->id, 'deleted_at' => null]);
        $this->assertNull(Cache::get('excel_staging_' . $token));
        $this->assertFileDoesNotExist($stagedPath);

        @unlink($file->getPathname());
    }

    public function test_other_excel_workbooks_and_shared_preview_have_not_regressed()
    {
        $this->seedUnits();
        $admin = $this->createAdmin();

        $exports = [
            new ProductWorkbookExport(),
            new StockInWorkbookExport(),
            new RecipeWorkbookExport(),
            new OpeningStockWorkbookExport(),
            new SalesAnalyticsWorkbookExport(),
            new CustomerWorkbookExport(),
        ];

        foreach ($exports as $export) {
            $raw = Excel::raw($export, \Maatwebsite\Excel\Excel::XLSX);
            $this->assertNotEmpty($raw);
        }

        // Verify shared preview renders cleanly for another domain (products)
        $productSheet = $this->createUploadedWorkbook([
            ['', 'Test Bread Loaf', 'Loaf', 1200, 1],
        ], ['id', 'product_name', 'sales_unit', 'selling_price', 'is_active']);

        $uploadResponse = $this->actingAs($admin, 'admin')
            ->post(route('admin.excel.products.upload'), ['excel_file' => $productSheet]);

        $token = basename($uploadResponse->headers->get('Location'));
        $previewResponse = $this->actingAs($admin, 'admin')->get(route('admin.excel.preview', $token));
        $previewResponse->assertStatus(200);
        $previewResponse->assertSee('Test Bread Loaf');

        $staged = Cache::get('excel_staging_' . $token);
        @unlink($staged['file_path']);
        @unlink($productSheet->getPathname());
        Cache::forget('excel_staging_' . $token);
    }

    public function test_archived_ingredient_is_pointed_out_and_can_be_unarchived_via_restore(): void
    {
        [$g] = $this->seedUnits();
        $admin = $this->createAdmin();

        $archived = Ingredient::create([
            'name'          => 'Cardamom Pods',
            'slug'          => 'cardamom-pods',
            'base_unit_id'  => $g->id,
            'reorder_level' => 250,
            'is_active'     => true,
        ]);
        $archivedInventory = Inventory::create([
            'ingredient_id' => $archived->id,
            'quantity'      => 0,
            'average_cost'  => 0,
        ]);
        $archivedInventory->delete();
        $archived->delete();

        $file = $this->createUploadedWorkbook([
            ['RESTORE', 'Cardamom Pods', 'g', '300', 'Active', '', '', ''],
        ]);

        $uploadResp = $this->actingAs($admin, 'admin')
            ->post(route('admin.excel.ingredients.upload'), ['excel_file' => $file]);
        $uploadResp->assertRedirect();

        $token = basename(parse_url((string) $uploadResp->headers->get('Location'), PHP_URL_PATH));
        $staged = Cache::get('excel_staging_' . $token);
        $this->assertSame(1, $staged['analysis']['summary']['restore']);
        $this->assertSame(0, $staged['analysis']['summary']['error']);

        $this->actingAs($admin, 'admin')->post(route('admin.excel.commit', $token))->assertRedirect();

        $restored = Ingredient::find($archived->id);
        $this->assertNotNull($restored);
        $this->assertNull($restored->deleted_at);
        $this->assertEquals(300, (float) $restored->reorder_level);
    }
}
