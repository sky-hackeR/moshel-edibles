<?php

namespace Tests\Feature\Admin;

use App\Exports\Recipes\RecipeWorkbookExport;
use App\Models\Admin;
use App\Models\Ingredient;
use App\Models\Product;
use App\Models\Recipe;
use App\Models\RecipeItem;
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

class RecipesExcelBulkTest extends TestCase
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

    private function admin(): Admin
    {
        return Admin::create([
            'name' => 'Recipe Workbook Owner',
            'email' => 'recipe-owner-' . uniqid() . '@example.test',
            'password' => bcrypt('secret123'),
        ]);
    }

    private function unit(string $name, string $symbol, string $type = 'mass', float $multiplier = 1): Unit
    {
        return Unit::create([
            'name' => $name,
            'symbol' => $symbol,
            'unit_type' => $type,
            'base_multiplier' => $multiplier,
            'base_unit' => $type === 'mass' ? 'g' : ($type === 'volume' ? 'ml' : 'pcs'),
            'is_active' => true,
            'use_for_purchase' => true,
            'use_for_recipe' => true,
        ]);
    }

    private function product(string $name): Product
    {
        return Product::create([
            'name' => $name,
            'slug' => str_replace(' ', '-', strtolower($name)) . '-' . uniqid(),
            'selling_price' => 1500,
            'sales_unit' => 'Pcs',
            'stock_on_hand' => 0,
            'is_active' => true,
        ]);
    }

    private function ingredient(string $name, Unit $baseUnit): Ingredient
    {
        return Ingredient::create([
            'name' => $name,
            'slug' => str_replace(' ', '-', strtolower($name)) . '-' . uniqid(),
            'base_unit_id' => $baseUnit->id,
            'reorder_level' => 0,
            'is_active' => true,
        ]);
    }

    private function workbook(array $rows): UploadedFile
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Data Entry');
        $sheet->fromArray([
            'Recipe Action', 'Product Name', 'Recipe Name', 'Ingredient Name', 'Recipe Unit', 'Quantity', 'Standard Batch Yield',
            'Recipe Notes', 'Current Formula (Info)', 'Row Status (Auto)', 'Product Internal ID', 'Ingredient Internal ID',
        ], null, 'A1');
        foreach ($rows as $index => $row) {
            $sheet->fromArray($row, null, 'A' . ($index + 2));
        }

        $testingDir = storage_path('framework/testing');
        if (!is_dir($testingDir)) {
            @mkdir($testingDir, 0775, true);
        }
        $path = $testingDir . DIRECTORY_SEPARATOR . 'moshel_recipe_test_' . uniqid() . '.xlsx';
        IOFactory::createWriter($spreadsheet, 'Xlsx')->save($path);

        return new UploadedFile(
            $path,
            'recipes_test.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );
    }

    private function token($response): string
    {
        return basename(parse_url((string) $response->headers->get('Location'), PHP_URL_PATH));
    }

    private function row(string $action, Product $product, string $recipeName, Ingredient $ingredient, Unit $unit, float $quantity, string $note = '', ?float $yield = 12): array
    {
        return [$action, $product->name, $recipeName, $ingredient->name, $unit->symbol, $quantity, $yield, $note, '', '', $product->id, $ingredient->id];
    }

    public function test_recipe_workbook_has_one_protected_formula_sheet_per_product(): void
    {
        $gram = $this->unit('Gram', 'g');
        $product = $this->product('Chocolate Cake');
        $ingredient = $this->ingredient('Cake Flour', $gram);
        $recipe = Recipe::create(['product_id' => $product->id, 'name' => 'Chocolate Cake Standard', 'standard_yield_quantity' => 12, 'yield_confirmed_at' => now(), 'is_active' => true]);
        RecipeItem::create(['recipe_id' => $recipe->id, 'ingredient_id' => $ingredient->id, 'unit_id' => $gram->id, 'quantity' => 500, 'base_quantity' => 500]);

        $raw = Excel::raw(new RecipeWorkbookExport(), \Maatwebsite\Excel\Excel::XLSX);
        $path = storage_path('framework/testing/recipe-export-' . uniqid() . '.xlsx');
        file_put_contents($path, $raw);
        $spreadsheet = IOFactory::load($path);
        @unlink($path);

        $this->assertSame(['Instructions & Rules', 'Products Reference', 'Ingredients Reference', 'Chocolate Cake'], $spreadsheet->getSheetNames());
        $sheet = $spreadsheet->getSheetByName('Chocolate Cake');
        $this->assertSame('Ingredient Name', $sheet->getCell('A10')->getValue());
        $this->assertSame('Product Internal ID', $sheet->getCell('H10')->getValue());
        $this->assertSame('Chocolate Cake', $sheet->getCell('B2')->getValue());
        $this->assertSame('Chocolate Cake Standard', $sheet->getCell('B3')->getValue());
        $this->assertSame(12.0, (float) $sheet->getCell('B4')->getValue());
        $this->assertSame('KEEP', $sheet->getCell('B6')->getValue());
        foreach (['A2', 'A3', 'A4', 'A5', 'A6', 'A7'] as $cell) {
            $this->assertTrue((bool) $sheet->getStyle($cell)->getFont()->getBold(), "{$cell} should be bold for clear formula context.");
        }
        foreach (['B2', 'B3', 'B4', 'B5', 'B6', 'B7'] as $cell) {
            $this->assertFalse((bool) $sheet->getStyle($cell)->getFont()->getBold(), "{$cell} should remain regular text.");
        }
        $this->assertSame($product->id, $sheet->getCell('H11')->getValue());
        $this->assertFalse($sheet->getColumnDimension('F')->getVisible());
        $this->assertFalse($sheet->getColumnDimension('G')->getVisible());
        $this->assertFalse($sheet->getColumnDimension('H')->getVisible());
        $this->assertSame('"NEW,UPDATE,KEEP,RESTORE"', $sheet->getCell('B6')->getDataValidation()->getFormula1());
        $this->assertTrue((bool) $sheet->getProtection()->getSheet());
        $this->assertSame(Protection::PROTECTION_UNPROTECTED, $sheet->getStyle('B3')->getProtection()->getLocked());
        $this->assertNotSame(Protection::PROTECTION_UNPROTECTED, $sheet->getStyle('H11')->getProtection()->getLocked());
    }

    public function test_product_formula_tabs_keep_products_visually_separate(): void
    {
        $gram = $this->unit('Gram', 'g');
        $bread = $this->product('Bread');
        $sausageRoll = $this->product('Sausage Roll');
        $flour = $this->ingredient('Bread Flour', $gram);
        $sausage = $this->ingredient('Sausage Filling', $gram);
        $breadRecipe = Recipe::create(['product_id' => $bread->id, 'name' => 'Bread Standard', 'standard_yield_quantity' => 8, 'yield_confirmed_at' => now(), 'is_active' => true]);
        $sausageRecipe = Recipe::create(['product_id' => $sausageRoll->id, 'name' => 'Sausage Roll Standard', 'standard_yield_quantity' => 20, 'yield_confirmed_at' => now(), 'is_active' => true]);
        RecipeItem::create(['recipe_id' => $breadRecipe->id, 'ingredient_id' => $flour->id, 'unit_id' => $gram->id, 'quantity' => 500, 'base_quantity' => 500]);
        RecipeItem::create(['recipe_id' => $sausageRecipe->id, 'ingredient_id' => $sausage->id, 'unit_id' => $gram->id, 'quantity' => 120, 'base_quantity' => 120]);

        $raw = Excel::raw(new RecipeWorkbookExport(), \Maatwebsite\Excel\Excel::XLSX);
        $path = storage_path('framework/testing/recipe-tabs-' . uniqid() . '.xlsx');
        file_put_contents($path, $raw);
        $spreadsheet = IOFactory::load($path);
        @unlink($path);

        $this->assertNotNull($spreadsheet->getSheetByName('Bread'));
        $this->assertNotNull($spreadsheet->getSheetByName('Sausage Roll'));
        $this->assertSame('Bread Flour', $spreadsheet->getSheetByName('Bread')->getCell('A11')->getValue());
        $this->assertSame('Sausage Filling', $spreadsheet->getSheetByName('Sausage Roll')->getCell('A11')->getValue());
        $this->assertNotSame('Sausage Filling', $spreadsheet->getSheetByName('Bread')->getCell('A11')->getValue());
    }

    public function test_downloaded_formula_with_a_legacy_unit_round_trips_without_error(): void
    {
        $admin = $this->admin();
        $gram = $this->unit('Gram', 'g');
        $tablespoon = $this->unit('Tablespoon', 'tbsp', 'volume', 15);
        $product = $this->product('Sausage Roll');
        $ingredient = $this->ingredient('Coriander Powder', $gram);
        $recipe = Recipe::create(['product_id' => $product->id, 'name' => 'Sausage Roll Standard', 'is_active' => true]);
        RecipeItem::create(['recipe_id' => $recipe->id, 'ingredient_id' => $ingredient->id, 'unit_id' => $tablespoon->id, 'quantity' => 0.25, 'base_quantity' => 3.75]);

        $path = storage_path('framework/testing/recipe-roundtrip-' . uniqid() . '.xlsx');
        file_put_contents($path, Excel::raw(new RecipeWorkbookExport(), \Maatwebsite\Excel\Excel::XLSX));
        $upload = new UploadedFile($path, 'recipes-roundtrip.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $response = $this->actingAs($admin, 'admin')->post(route('admin.excel.recipes.upload'), ['excel_file' => $upload]);
        $response->assertRedirect();
        $staged = Cache::get('excel_staging_' . $this->token($response));
        $this->assertNotNull($staged);
        $analysis = $staged['analysis'];
        $this->assertSame(0, $analysis['summary']['error']);
        $this->assertSame(1, $analysis['summary']['unchanged']);

        $this->actingAs($admin, 'admin')->post(route('admin.excel.commit', $this->token($response)))->assertRedirect();
        $this->assertSame($tablespoon->id, $recipe->fresh()->items->sole()->unit_id);
        $this->assertSame(0.25, (float) $recipe->fresh()->items->sole()->quantity);
    }

    public function test_product_scoped_sheet_updates_only_its_own_complete_formula(): void
    {
        $admin = $this->admin();
        $gram = $this->unit('Gram', 'g');
        $flour = $this->ingredient('Cake Flour', $gram);
        $sugar = $this->ingredient('Sugar', $gram);
        $product = $this->product('Vanilla Cake');
        $recipe = Recipe::create(['product_id' => $product->id, 'name' => 'Original Formula', 'is_active' => true]);
        RecipeItem::create(['recipe_id' => $recipe->id, 'ingredient_id' => $flour->id, 'unit_id' => $gram->id, 'quantity' => 400, 'base_quantity' => 400]);

        $path = storage_path('framework/testing/recipe-product-sheet-' . uniqid() . '.xlsx');
        file_put_contents($path, Excel::raw(new RecipeWorkbookExport(), \Maatwebsite\Excel\Excel::XLSX));
        $spreadsheet = IOFactory::load($path);
        $sheet = $spreadsheet->getSheetByName('Vanilla Cake');
        $sheet->setCellValue('B3', 'Vanilla Cake Standard');
        $sheet->setCellValue('B4', 12);
        $sheet->setCellValue('B6', 'UPDATE');
        $sheet->setCellValue('A12', $sugar->name);
        $sheet->setCellValue('B12', $gram->symbol);
        $sheet->setCellValue('C12', 180);
        IOFactory::createWriter($spreadsheet, 'Xlsx')->save($path);

        $upload = new UploadedFile($path, 'product-scoped-recipes.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
        $response = $this->actingAs($admin, 'admin')->post(route('admin.excel.recipes.upload'), ['excel_file' => $upload]);
        $token = $this->token($response);
        $this->assertSame(1, Cache::get('excel_staging_' . $token)['analysis']['summary']['update']);

        $this->actingAs($admin, 'admin')->post(route('admin.excel.commit', $token))->assertRedirect();
        $recipe->refresh();
        $this->assertSame('Vanilla Cake Standard', $recipe->name);
        $this->assertEqualsCanonicalizing([$flour->id, $sugar->id], $recipe->items->pluck('ingredient_id')->all());
    }

    public function test_out_of_order_rows_are_grouped_by_product_and_committed_as_complete_formulas(): void
    {
        $admin = $this->admin();
        $gram = $this->unit('Gram', 'g');
        $flour = $this->ingredient('Cake Flour', $gram);
        $sugar = $this->ingredient('Sugar', $gram);
        $butter = $this->ingredient('Butter', $gram);
        $cake = $this->product('Vanilla Cake');
        $cookie = $this->product('Butter Cookie');

        $upload = $this->actingAs($admin, 'admin')->post(route('admin.excel.recipes.upload'), [
            'excel_file' => $this->workbook([
                $this->row('NEW', $cake, 'Vanilla Cake Standard', $flour, $gram, 500, 'Bake at 180C.'),
                $this->row('NEW', $cookie, 'Butter Cookie Standard', $butter, $gram, 200),
                $this->row('NEW', $cake, 'Vanilla Cake Standard', $sugar, $gram, 160, 'Bake at 180C.'),
            ]),
        ]);
        $upload->assertRedirect();

        $token = $this->token($upload);
        $analysis = Cache::get('excel_staging_' . $token)['analysis'];
        $this->assertSame(2, $analysis['summary']['create']);
        $cakeGroup = collect($analysis['items'])->firstWhere('identifier', 'Vanilla Cake');
        $this->assertSame([2, 4], $cakeGroup['excel_rows']);
        $this->assertCount(2, $cakeGroup['formula_lines']);

        $this->actingAs($admin, 'admin')->get(route('admin.excel.preview', $token))
            ->assertOk()
            ->assertSee('Product Formula Groups')
            ->assertSee('Vanilla Cake')
            ->assertSee('Butter Cookie');

        $this->actingAs($admin, 'admin')->post(route('admin.excel.commit', $token))->assertRedirect();
        $this->assertSame(2, Recipe::count());
        $cakeRecipe = Recipe::where('product_id', $cake->id)->firstOrFail();
        $this->assertCount(2, $cakeRecipe->items);
        $this->assertSame(12.0, (float) $cakeRecipe->standard_yield_quantity);
        $this->assertNotNull($cakeRecipe->yield_confirmed_at);
        $this->assertCount(1, Recipe::where('product_id', $cookie->id)->firstOrFail()->items);
    }

    public function test_changed_formula_requires_a_standard_batch_yield(): void
    {
        $admin = $this->admin();
        $gram = $this->unit('Gram', 'g');
        $flour = $this->ingredient('Cake Flour', $gram);
        $cake = $this->product('Yield Review Cake');
        $recipe = Recipe::create([
            'product_id' => $cake->id,
            'name' => 'Legacy Cake Formula',
            'is_active' => true,
        ]);
        RecipeItem::create([
            'recipe_id' => $recipe->id,
            'ingredient_id' => $flour->id,
            'unit_id' => $gram->id,
            'quantity' => 500,
            'base_quantity' => 500,
        ]);

        $response = $this->actingAs($admin, 'admin')->post(route('admin.excel.recipes.upload'), [
            'excel_file' => $this->workbook([
                $this->row('UPDATE', $cake, 'Legacy Cake Formula', $flour, $gram, 500, '', null),
            ]),
        ]);

        $analysis = Cache::get('excel_staging_' . $this->token($response))['analysis'];
        $this->assertSame(1, $analysis['summary']['error']);
        $this->assertStringContainsString('Standard Batch Yield is required', $analysis['items'][0]['error']);
    }

    public function test_invalid_formula_group_blocks_the_entire_workbook_without_partial_recipe_changes(): void
    {
        $admin = $this->admin();
        $gram = $this->unit('Gram', 'g');
        $millilitre = $this->unit('Millilitre', 'ml', 'volume');
        $flour = $this->ingredient('Cake Flour', $gram);
        $milkPowder = $this->ingredient('Milk Powder', $gram);
        $cake = $this->product('Marble Cake');
        $cookie = $this->product('Shortbread Cookie');

        $upload = $this->actingAs($admin, 'admin')->post(route('admin.excel.recipes.upload'), [
            'excel_file' => $this->workbook([
                $this->row('NEW', $cake, 'Marble Cake Standard', $flour, $gram, 500),
                $this->row('NEW', $cookie, 'Shortbread Standard', $milkPowder, $millilitre, 80),
            ]),
        ]);
        $token = $this->token($upload);
        $analysis = Cache::get('excel_staging_' . $token)['analysis'];
        $this->assertSame(1, $analysis['summary']['error']);

        $this->actingAs($admin, 'admin')->post(route('admin.excel.commit', $token))
            ->assertRedirect(route('admin.excel.preview', $token));
        $this->assertSame(0, Recipe::count());
    }

    public function test_keep_action_cannot_replace_a_formula_and_update_replaces_it_atomically(): void
    {
        $admin = $this->admin();
        $gram = $this->unit('Gram', 'g');
        $flour = $this->ingredient('Cake Flour', $gram);
        $sugar = $this->ingredient('Sugar', $gram);
        $cake = $this->product('Red Velvet Cake');
        $recipe = Recipe::create(['product_id' => $cake->id, 'name' => 'Original Formula', 'note' => 'Original note', 'is_active' => true]);
        RecipeItem::create(['recipe_id' => $recipe->id, 'ingredient_id' => $flour->id, 'unit_id' => $gram->id, 'quantity' => 400, 'base_quantity' => 400]);

        $keepUpload = $this->actingAs($admin, 'admin')->post(route('admin.excel.recipes.upload'), [
            'excel_file' => $this->workbook([
                $this->row('KEEP', $cake, 'Original Formula', $sugar, $gram, 200, 'Original note'),
            ]),
        ]);
        $keepToken = $this->token($keepUpload);
        $this->assertSame(1, Cache::get('excel_staging_' . $keepToken)['analysis']['summary']['error']);
        $this->actingAs($admin, 'admin')->post(route('admin.excel.commit', $keepToken));
        $this->assertSame($flour->id, $recipe->fresh()->items->first()->ingredient_id);

        $updateUpload = $this->actingAs($admin, 'admin')->post(route('admin.excel.recipes.upload'), [
            'excel_file' => $this->workbook([
                $this->row('UPDATE', $cake, 'Red Velvet Standard', $flour, $gram, 450, 'Updated formula'),
                $this->row('UPDATE', $cake, 'Red Velvet Standard', $sugar, $gram, 180, 'Updated formula'),
            ]),
        ]);
        $updateToken = $this->token($updateUpload);
        $this->assertSame(1, Cache::get('excel_staging_' . $updateToken)['analysis']['summary']['update']);
        $this->actingAs($admin, 'admin')->post(route('admin.excel.commit', $updateToken))->assertRedirect();

        $recipe->refresh();
        $this->assertSame('Red Velvet Standard', $recipe->name);
        $this->assertSame('Updated formula', $recipe->note);
        $this->assertCount(2, $recipe->items);
        $this->assertEqualsCanonicalizing([$flour->id, $sugar->id], $recipe->items->pluck('ingredient_id')->all());
    }
}
