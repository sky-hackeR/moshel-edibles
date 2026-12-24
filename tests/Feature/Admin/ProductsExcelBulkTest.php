<?php

namespace Tests\Feature\Admin;

use App\Exports\Products\ProductWorkbookExport;
use App\Models\Admin;
use App\Models\Customer;
use App\Models\OpeningStock;
use App\Models\Product;
use App\Models\Production;
use App\Models\Recipe;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StoreProduct;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Protection;
use Tests\TestCase;

class ProductsExcelBulkTest extends TestCase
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
            'name'     => 'Product Excel Admin',
            'email'    => 'prod-excel-admin-' . uniqid() . '@example.test',
            'password' => bcrypt('secret123'),
        ]);
    }

    private function createUploadedWorkbook(array $rows, ?array $headers = null): UploadedFile
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Data Entry');

        $headers = $headers ?? [
            'Action',
            'Product Name',
            'Sales Unit',
            'Selling Price (₦)',
            'Status',
            'Current Stock (Info)',
            'Recipe Status (Info)',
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

        $tmpPath = $testingDir . DIRECTORY_SEPARATOR . 'moshel_prod_test_' . uniqid() . '.xlsx';
        $writer = IOFactory::createWriter($spreadsheet, 'Xlsx');
        $writer->save($tmpPath);

        return new UploadedFile(
            $tmpPath,
            'products_test.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );
    }

    private function extractToken($response): string
    {
        $location = (string) $response->headers->get('Location');
        $this->assertStringContainsString('/excel/preview/', $location, 'Expected redirect to excel preview, got: ' . $location);
        return basename(parse_url($location, PHP_URL_PATH));
    }

    public function test_exported_workbook_has_guided_columns_dropdowns_protection_and_hidden_id(): void
    {
        $admin = $this->createAdmin();

        $product = Product::create([
            'name'          => 'Family Loaf 800g',
            'slug'          => 'family-loaf-800g',
            'sales_unit'    => 'Loaf',
            'selling_price' => 1500.00,
            'stock_on_hand' => 25,
            'is_active'     => true,
        ]);

        $raw = Excel::raw(new ProductWorkbookExport(), \Maatwebsite\Excel\Excel::XLSX);
        $tmpPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'moshel_prod_export_' . uniqid() . '.xlsx';
        file_put_contents($tmpPath, $raw);

        $spreadsheet = IOFactory::load($tmpPath);
        @unlink($tmpPath);

        $this->assertSame(
            ['Instructions & Rules', 'Live DB Snapshot', 'Data Entry'],
            $spreadsheet->getSheetNames()
        );

        $dataEntry = $spreadsheet->getSheetByName('Data Entry');
        $this->assertSame('Action', $dataEntry->getCell('A1')->getValue());
        $this->assertSame('Product Name', $dataEntry->getCell('B1')->getValue());
        $this->assertSame('Sales Unit', $dataEntry->getCell('C1')->getValue());
        $this->assertSame('Selling Price (₦)', $dataEntry->getCell('D1')->getValue());
        $this->assertSame('Status', $dataEntry->getCell('E1')->getValue());
        $this->assertSame('Current Stock (Info)', $dataEntry->getCell('F1')->getValue());
        $this->assertSame('Recipe Status (Info)', $dataEntry->getCell('G1')->getValue());
        $this->assertSame('Row Status (Auto)', $dataEntry->getCell('H1')->getValue());
        $this->assertSame('Internal ID', $dataEntry->getCell('I1')->getValue());

        $this->assertSame('KEEP', $dataEntry->getCell('A2')->getValue());
        $this->assertSame('Family Loaf 800g', $dataEntry->getCell('B2')->getValue());
        $this->assertSame('Loaf', $dataEntry->getCell('C2')->getValue());
        $this->assertEquals(1500.00, $dataEntry->getCell('D2')->getValue());
        $this->assertSame('Active', $dataEntry->getCell('E2')->getValue());
        $this->assertSame('25 Loaves', $dataEntry->getCell('F2')->getValue());
        $this->assertSame('No Recipe', $dataEntry->getCell('G2')->getValue());
        $this->assertEquals($product->id, $dataEntry->getCell('I2')->getValue());
        $this->assertStringStartsWith('=IF(', (string) $dataEntry->getCell('H2')->getValue());

        // Internal ID column I must be hidden
        $this->assertFalse($dataEntry->getColumnDimension('I')->getVisible());

        // Action & Status dropdown validations
        $this->assertSame(DataValidation::TYPE_LIST, $dataEntry->getCell('A2')->getDataValidation()->getType());
        $this->assertSame('"NEW,UPDATE,DELETE,KEEP,RESTORE"', $dataEntry->getCell('A2')->getDataValidation()->getFormula1());
        $this->assertSame(DataValidation::TYPE_LIST, $dataEntry->getCell('E2')->getDataValidation()->getType());
        $this->assertSame('"Active,Inactive"', $dataEntry->getCell('E2')->getDataValidation()->getFormula1());

        // Sheet protection: A2:E2 unlocked, F2:I2 locked
        $this->assertTrue((bool) $dataEntry->getProtection()->getSheet());
        $this->assertSame(
            Protection::PROTECTION_UNPROTECTED,
            $dataEntry->getStyle('B2')->getProtection()->getLocked()
        );
        $this->assertNotSame(
            Protection::PROTECTION_UNPROTECTED,
            $dataEntry->getStyle('H2')->getProtection()->getLocked()
        );

        // Download route works for authenticated admin
        $response = $this->actingAs($admin, 'admin')->get(route('admin.excel.products.download'));
        $response->assertStatus(200);
    }

    public function test_create_update_keep_omitted_and_comma_price_parsing(): void
    {
        $admin = $this->createAdmin();

        $existing = Product::create([
            'name'          => 'Sourdough Loaf',
            'slug'          => 'sourdough-loaf',
            'sales_unit'    => 'Loaf',
            'selling_price' => 2500.00,
            'stock_on_hand' => 40,
            'is_active'     => true,
        ]);

        $omitted = Product::create([
            'name'          => 'Cinnamon Roll',
            'slug'          => 'cinnamon-roll',
            'sales_unit'    => 'Pcs',
            'selling_price' => 800.00,
            'stock_on_hand' => 15,
            'is_active'     => true,
        ]);

        $file = $this->createUploadedWorkbook([
            ['UPDATE', 'Sourdough Loaf', 'Loaf', '₦30,000.00', 'Active', '999 Loaf', 'No Recipe', '', $existing->id],
            ['NEW', 'Brioche Bun', 'Pack', '₦4,500.50', 'Active', '50 Pack', '', '', ''],
        ]);

        $uploadResp = $this->actingAs($admin, 'admin')->post(route('admin.excel.products.upload'), [
            'excel_file' => $file,
        ]);
        $uploadResp->assertRedirect();

        $token = $this->extractToken($uploadResp);
        $staged = Cache::get('excel_staging_' . $token);
        $this->assertNotNull($staged);
        $summary = $staged['analysis']['summary'];
        $this->assertSame(1, $summary['create']);
        $this->assertSame(1, $summary['update']);
        $this->assertSame(1, $summary['omitted']);
        $this->assertSame(0, $summary['error']);

        $commitResp = $this->actingAs($admin, 'admin')->post(route('admin.excel.commit', $token));
        $commitResp->assertRedirect();

        $existing->refresh();
        $this->assertEquals(30000.00, (float) $existing->selling_price);
        // Stock on hand must NOT be overwritten by Current Stock (Info)
        $this->assertEquals(40, (float) $existing->stock_on_hand);

        $created = Product::where('name', 'Brioche Bun')->first();
        $this->assertNotNull($created);
        $this->assertSame('Pack', $created->sales_unit);
        $this->assertEquals(4500.50, (float) $created->selling_price);
        $this->assertEquals(0, (float) $created->stock_on_hand);

        // Omitted product remains untouched
        $this->assertNotNull(Product::find($omitted->id));
    }

    public function test_fuzzy_duplicate_warning_on_similar_product_name(): void
    {
        $admin = $this->createAdmin();

        $existing = Product::create([
            'name'          => 'Chocolate Croissant',
            'slug'          => 'chocolate-croissant',
            'sales_unit'    => 'Pcs',
            'selling_price' => 1200.00,
            'stock_on_hand' => 0,
            'is_active'     => true,
        ]);

        $file = $this->createUploadedWorkbook([
            ['KEEP', 'Chocolate Croissant', 'Pcs', '1200', 'Active', '0 Pcs', 'No Recipe', '', $existing->id],
            ['NEW', 'Chocolate Croisants', 'Pcs', '1300', 'Active', '', '', '', ''],
        ]);

        $uploadResp = $this->actingAs($admin, 'admin')->post(route('admin.excel.products.upload'), [
            'excel_file' => $file,
        ]);
        $uploadResp->assertRedirect();

        $token = $this->extractToken($uploadResp);
        $staged = Cache::get('excel_staging_' . $token);
        $this->assertSame(1, $staged['analysis']['summary']['duplicate']);
        $this->assertSame(1, $staged['analysis']['summary']['unchanged']);
        $this->assertSame(0, $staged['analysis']['summary']['error']);
    }

    public function test_eligible_deletion_requires_confirmation_and_soft_deletes(): void
    {
        $admin = $this->createAdmin();

        $unused = Product::create([
            'name'          => 'Unused Sample Tart',
            'slug'          => 'unused-sample-tart',
            'sales_unit'    => 'Pcs',
            'selling_price' => 500.00,
            'stock_on_hand' => 0,
            'is_active'     => true,
        ]);

        $file = $this->createUploadedWorkbook([
            ['DELETE', 'Unused Sample Tart', 'Pcs', '500', 'Active', '0 Pcs', 'No Recipe', '', $unused->id],
        ]);

        $uploadResp = $this->actingAs($admin, 'admin')->post(route('admin.excel.products.upload'), [
            'excel_file' => $file,
        ]);
        $uploadResp->assertRedirect();

        $token = $this->extractToken($uploadResp);
        $staged = Cache::get('excel_staging_' . $token);
        $this->assertSame(1, $staged['analysis']['summary']['delete_eligible']);
        $this->assertSame(0, $staged['analysis']['summary']['delete_blocked']);

        // Without confirm_deletions=1, commit must NOT delete
        $this->actingAs($admin, 'admin')->post(route('admin.excel.commit', $token), [])
            ->assertRedirect(route('admin.excel.preview', $token));
        $this->assertNull($unused->fresh()->deleted_at);

        // With confirm_deletions=1, commit soft-deletes
        $this->actingAs($admin, 'admin')->post(route('admin.excel.commit', $token), [
            'confirm_deletions' => '1',
        ])->assertRedirect();
        $this->assertNotNull($unused->fresh()->deleted_at);
    }

    public function test_deletion_blocked_when_product_has_dependencies(): void
    {
        $admin = $this->createAdmin();

        $withStock = Product::create([
            'name'          => 'Stocked Bread',
            'slug'          => 'stocked-bread',
            'sales_unit'    => 'Loaf',
            'selling_price' => 1000.00,
            'stock_on_hand' => 5,
            'is_active'     => true,
        ]);

        $withRecipe = Product::create([
            'name'          => 'Recipe Cake',
            'slug'          => 'recipe-cake',
            'sales_unit'    => 'Cake',
            'selling_price' => 15000.00,
            'stock_on_hand' => 0,
            'is_active'     => true,
        ]);
        Recipe::create([
            'name'       => 'Recipe Cake Formula',
            'product_id' => $withRecipe->id,
            'is_active'  => true,
        ]);

        $withSale = Product::create([
            'name'          => 'Sold Cookie',
            'slug'          => 'sold-cookie',
            'sales_unit'    => 'Pack',
            'selling_price' => 600.00,
            'stock_on_hand' => 0,
            'is_active'     => true,
        ]);
        $customer = Customer::create([
            'name'     => 'Walk-in',
            'email'    => 'walkin-' . uniqid() . '@example.test',
            'phone'    => '08000000001',
            'password' => bcrypt('secret123'),
        ]);
        $sale = Sale::create([
            'customer_id'    => $customer->id,
            'user_id'        => $admin->id,
            'user_type'      => Admin::class,
            'reference_no'   => 'SALE-' . uniqid(),
            'total_amount'   => 600.00,
            'payable_amount' => 600.00,
            'payment_method' => 'cash',
        ]);
        SaleItem::create([
            'sale_id'    => $sale->id,
            'product_id' => $withSale->id,
            'quantity'   => 1,
            'unit_price' => 600.00,
            'subtotal'   => 600.00,
        ]);

        $withStore = Product::create([
            'name'          => 'Storefront Donut',
            'slug'          => 'storefront-donut',
            'sales_unit'    => 'Pcs',
            'selling_price' => 700.00,
            'stock_on_hand' => 0,
            'is_active'     => true,
        ]);
        StoreProduct::create([
            'product_id'   => $withStore->id,
            'store_title'  => 'Storefront Donut',
            'is_published' => true,
        ]);

        $file = $this->createUploadedWorkbook([
            ['DELETE', $withStock->name, 'Loaf', '1000', 'Active', '', '', '', $withStock->id],
            ['DELETE', $withRecipe->name, 'Cake', '15000', 'Active', '', '', '', $withRecipe->id],
            ['DELETE', $withSale->name, 'Pack', '600', 'Active', '', '', '', $withSale->id],
            ['DELETE', $withStore->name, 'Pcs', '700', 'Active', '', '', '', $withStore->id],
        ]);

        $uploadResp = $this->actingAs($admin, 'admin')->post(route('admin.excel.products.upload'), [
            'excel_file' => $file,
        ]);
        $uploadResp->assertRedirect();

        $token = $this->extractToken($uploadResp);
        $staged = Cache::get('excel_staging_' . $token);
        $this->assertSame(4, $staged['analysis']['summary']['delete_blocked']);
        $this->assertSame(0, $staged['analysis']['summary']['delete_eligible']);

        // Commit must be blocked
        $this->actingAs($admin, 'admin')->post(route('admin.excel.commit', $token), [
            'confirm_deletions' => '1',
        ])->assertRedirect(route('admin.excel.preview', $token));

        $this->assertNull($withStock->fresh()->deleted_at);
        $this->assertNull($withRecipe->fresh()->deleted_at);
        $this->assertNull($withSale->fresh()->deleted_at);
        $this->assertNull($withStore->fresh()->deleted_at);
    }

    public function test_commit_revalidates_dependencies_and_rolls_back_if_recipe_added_after_preview(): void
    {
        $admin = $this->createAdmin();

        $target = Product::create([
            'name'          => 'Butter Roll',
            'slug'          => 'butter-roll',
            'sales_unit'    => 'Pcs',
            'selling_price' => 450.00,
            'stock_on_hand' => 0,
            'is_active'     => true,
        ]);

        $file = $this->createUploadedWorkbook([
            ['DELETE', 'Butter Roll', 'Pcs', '450', 'Active', '', '', '', $target->id],
            ['NEW', 'Fresh Baguette', 'Loaf', '1200', 'Active', '', '', '', ''],
        ]);

        $uploadResp = $this->actingAs($admin, 'admin')->post(route('admin.excel.products.upload'), [
            'excel_file' => $file,
        ]);
        $uploadResp->assertRedirect();

        $token = $this->extractToken($uploadResp);

        // Add recipe after preview staging
        Recipe::create([
            'name'       => 'Butter Roll Formula',
            'product_id' => $target->id,
            'is_active'  => true,
        ]);

        $this->actingAs($admin, 'admin')->post(route('admin.excel.commit', $token), [
            'confirm_deletions' => '1',
        ])->assertRedirect(route('admin.excel.preview', $token));

        // Transaction must roll back both deletion and new product creation
        $this->assertNull($target->fresh()->deleted_at);
        $this->assertNull(Product::where('name', 'Fresh Baguette')->first());
    }

    public function test_blocking_errors_for_in_sheet_duplicates_and_invalid_actions(): void
    {
        $admin = $this->createAdmin();

        $existing = Product::create([
            'name'          => 'Vanilla Cupcake',
            'slug'          => 'vanilla-cupcake',
            'sales_unit'    => 'Pcs',
            'selling_price' => 500.00,
            'stock_on_hand' => 0,
            'is_active'     => true,
        ]);

        $file = $this->createUploadedWorkbook([
            ['NEW', 'Vanilla Cupcake', 'Pcs', '500', 'Active', '', '', '', $existing->id], // NEW with ID
            ['UPDATE', 'Missing ID Row', 'Pcs', '900', 'Active', '', '', '', ''],         // UPDATE without ID
            ['NEW', 'Honey Bun', 'Pcs', '400', 'Active', '', '', '', ''],
            ['NEW', 'honey   bun!', 'Pcs', '450', 'Active', '', '', '', ''],              // In-sheet duplicate
        ]);

        $uploadResp = $this->actingAs($admin, 'admin')->post(route('admin.excel.products.upload'), [
            'excel_file' => $file,
        ]);
        $uploadResp->assertRedirect();

        $token = $this->extractToken($uploadResp);
        $staged = Cache::get('excel_staging_' . $token);
        $this->assertSame(4, $staged['analysis']['summary']['error']);

        // Commit must be blocked
        $this->actingAs($admin, 'admin')->post(route('admin.excel.commit', $token))
            ->assertRedirect(route('admin.excel.preview', $token));
        $this->assertNull(Product::where('name', 'Honey Bun')->first());
    }

    public function test_discard_upload_cancels_staging_without_changes(): void
    {
        $admin = $this->createAdmin();

        $file = $this->createUploadedWorkbook([
            ['NEW', 'Discarded Tart', 'Pcs', '950', 'Active', '', '', '', ''],
        ]);

        $uploadResp = $this->actingAs($admin, 'admin')->post(route('admin.excel.products.upload'), [
            'excel_file' => $file,
        ]);
        $uploadResp->assertRedirect();

        $token = $this->extractToken($uploadResp);

        $this->actingAs($admin, 'admin')->post(route('admin.excel.cancel', $token))
            ->assertRedirect();

        $this->assertNull(Cache::get('excel_staging_' . $token));
        $this->assertNull(Product::where('name', 'Discarded Tart')->first());
    }

    public function test_cross_domain_workbook_upload_is_rejected_and_excel_rows_start_at_2(): void
    {
        $admin = $this->createAdmin();

        // 1. Uploading a Products workbook into Ingredients must be rejected before staging
        $productFile = $this->createUploadedWorkbook([
            ['NEW', 'Cross Domain Loaf', 'Loaf', '₦1,200.00', 'Active', '', '', '', ''],
        ]);

        $crossResp = $this->actingAs($admin, 'admin')->post(route('admin.excel.ingredients.upload'), [
            'excel_file' => $productFile,
        ]);
        $crossResp->assertRedirect();
        $this->assertStringNotContainsString('/excel/preview/', (string) $crossResp->headers->get('Location'));

        // 2. Uploading an Ingredients workbook into Products must be rejected before staging
        $ingredientFile = $this->createUploadedWorkbook([
            ['NEW', 'Flour', 'g', '100', 'Active', '', '', ''],
        ], [
            'Action',
            'Ingredient Name',
            'Base Unit',
            'Reorder Level',
            'Status',
            'Current Stock (Info)',
            'Row Status (Auto)',
            'Internal ID',
        ]);

        $crossResp2 = $this->actingAs($admin, 'admin')->post(route('admin.excel.products.upload'), [
            'excel_file' => $ingredientFile,
        ]);
        $crossResp2->assertRedirect();
        $this->assertStringNotContainsString('/excel/preview/', (string) $crossResp2->headers->get('Location'));

        // 3. Verify excel_row starts at 2 (never 0) on valid Products upload
        $validProductFile = $this->createUploadedWorkbook([
            ['NEW', 'Row Check Bread', 'Loaf', '₦1,200.00', 'Active', '', '', '', ''],
        ]);
        $validResp = $this->actingAs($admin, 'admin')->post(route('admin.excel.products.upload'), [
            'excel_file' => $validProductFile,
        ]);
        $token = $this->extractToken($validResp);
        $staged = Cache::get('excel_staging_' . $token);
        $this->assertSame(2, $staged['analysis']['items'][0]['excel_row']);
    }

    public function test_in_preview_row_edit_and_clear_reanalyzes_and_unblocks_commit(): void
    {
        $admin = $this->createAdmin();

        $file = $this->createUploadedWorkbook([
            ['NEW', 'Inline Fix Tart', 'Pcs', '-500', 'Active', '', '', '', ''],
            ['NEW', 'Inline Fix Tart', 'Pcs', '1200', 'Active', '', '', '', ''],
        ]);

        $uploadResp = $this->actingAs($admin, 'admin')->post(route('admin.excel.products.upload'), [
            'excel_file' => $file,
        ]);
        $token = $this->extractToken($uploadResp);

        // Preview page renders Edit button and shows blocking errors
        $previewResp = $this->actingAs($admin, 'admin')->get(route('admin.excel.preview', $token));
        $previewResp->assertStatus(200);
        $previewResp->assertSee('js-edit-preview-row');
        $previewResp->assertSee('editPreviewRowModal');

        // Fix Row 2 price from -500 to 1850
        $this->actingAs($admin, 'admin')->post(route('admin.excel.preview.updateRow', $token), [
            'excel_row'     => 2,
            'action'        => 'NEW',
            'name'          => 'Inline Fix Tart',
            'unit'          => 'Pcs',
            'numeric_value' => '1850',
            'status'        => 'Active',
        ])->assertRedirect(route('admin.excel.preview', $token));

        // Remove duplicate Row 3 from upload
        $this->actingAs($admin, 'admin')->post(route('admin.excel.preview.updateRow', $token), [
            'excel_row' => 3,
            'clear_row' => '1',
        ])->assertRedirect(route('admin.excel.preview', $token));

        $staged = Cache::get('excel_staging_' . $token);
        $this->assertSame(0, $staged['analysis']['summary']['error']);
        $this->assertSame(1, $staged['analysis']['summary']['create']);

        // Commit now succeeds cleanly
        $this->actingAs($admin, 'admin')->post(route('admin.excel.commit', $token))
            ->assertRedirect();

        $created = Product::where('name', 'Inline Fix Tart')->first();
        $this->assertNotNull($created);
        $this->assertEquals(1850.00, (float) $created->selling_price);
    }

    public function test_archived_product_is_pointed_out_in_workbook_and_can_be_unarchived_via_restore(): void
    {
        $admin = $this->createAdmin();

        $archived = Product::create([
            'name'          => 'Seasonal Fruit Cake',
            'slug'          => 'seasonal-fruit-cake',
            'sales_unit'    => 'Cake',
            'selling_price' => 9500.00,
            'stock_on_hand' => 0,
            'is_active'     => true,
        ]);
        $archived->delete();

        // 1. Exported workbook points out archived item in Live DB Snapshot and includes RESTORE in Action dropdown
        $raw = Excel::raw(new ProductWorkbookExport(), \Maatwebsite\Excel\Excel::XLSX);
        $tmpPath = storage_path('framework/testing/moshel_prod_arch_' . uniqid() . '.xlsx');
        file_put_contents($tmpPath, $raw);
        $spreadsheet = IOFactory::load($tmpPath);
        @unlink($tmpPath);

        $snapshot = $spreadsheet->getSheetByName('Live DB Snapshot');
        $snapshotValues = array_merge(...$snapshot->toArray());
        $this->assertContains('Seasonal Fruit Cake', $snapshotValues);

        $dataEntry = $spreadsheet->getSheetByName('Data Entry');
        $this->assertSame('"NEW,UPDATE,DELETE,KEEP,RESTORE"', $dataEntry->getCell('A2')->getDataValidation()->getFormula1());
        $this->assertStringContainsString('Archived (Use RESTORE)', (string) $dataEntry->getCell('H2')->getValue());

        // 2. Uploading NEW with exact archived name points out the archived match
        $file = $this->createUploadedWorkbook([
            ['NEW', 'Seasonal Fruit Cake', 'Cake', '11000', 'Active', '', '', '', ''],
        ]);
        $uploadResp = $this->actingAs($admin, 'admin')->post(route('admin.excel.products.upload'), [
            'excel_file' => $file,
        ]);
        $token = $this->extractToken($uploadResp);
        $staged = Cache::get('excel_staging_' . $token);
        $this->assertSame(1, $staged['analysis']['summary']['error']);
        $this->assertStringContainsString('RESTORE', $staged['analysis']['items'][0]['error']);

        // 3. Switch Action to RESTORE via inline edit -> preview shows restore -> commit unarchives
        $this->actingAs($admin, 'admin')->post(route('admin.excel.preview.updateRow', $token), [
            'excel_row'     => 2,
            'action'        => 'RESTORE',
            'name'          => 'Seasonal Fruit Cake',
            'unit'          => 'Cake',
            'numeric_value' => '11000',
            'status'        => 'Active',
        ])->assertRedirect(route('admin.excel.preview', $token));

        $staged = Cache::get('excel_staging_' . $token);
        $this->assertSame(0, $staged['analysis']['summary']['error']);
        $this->assertSame(1, $staged['analysis']['summary']['restore']);

        $previewResp = $this->actingAs($admin, 'admin')->get(route('admin.excel.preview', $token));
        $previewResp->assertStatus(200);
        $previewResp->assertSee('RESTORE');

        $this->actingAs($admin, 'admin')->post(route('admin.excel.commit', $token))->assertRedirect();

        $restored = Product::find($archived->id);
        $this->assertNotNull($restored);
        $this->assertNull($restored->deleted_at);
        $this->assertEquals(11000.00, (float) $restored->selling_price);
    }
}
