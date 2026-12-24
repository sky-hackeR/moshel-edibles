<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\Ingredient;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\Production;
use App\Models\Recipe;
use App\Models\RecipeItem;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ProductionBatchYieldTest extends TestCase
{
    use RefreshDatabase;

    private function setupProduction(float $yield = 20, bool $confirmYield = true): array
    {
        $admin = Admin::create([
            'name' => 'Production Owner',
            'email' => 'production-owner-' . uniqid() . '@example.test',
            'password' => bcrypt('secret123'),
        ]);

        $gram = Unit::create([
            'name' => 'Gram',
            'symbol' => 'g',
            'unit_type' => 'mass',
            'base_multiplier' => 1,
            'base_unit' => 'g',
            'is_active' => true,
            'use_for_purchase' => true,
            'use_for_recipe' => true,
        ]);

        $product = Product::create([
            'name' => 'Batch Test Loaf',
            'slug' => 'batch-test-loaf-' . uniqid(),
            'sales_unit' => 'Loaves',
            'selling_price' => 1000,
            'stock_on_hand' => 3,
            'is_active' => true,
        ]);

        $ingredient = Ingredient::create([
            'name' => 'Batch Test Flour',
            'slug' => 'batch-test-flour-' . uniqid(),
            'base_unit_id' => $gram->id,
            'reorder_level' => 0,
            'is_active' => true,
        ]);

        $inventory = Inventory::create([
            'ingredient_id' => $ingredient->id,
            'quantity' => 1000,
            'average_cost' => 2,
        ]);

        $recipe = Recipe::create([
            'product_id' => $product->id,
            'name' => 'Twenty Loaf Standard Batch',
            'standard_yield_quantity' => $yield,
            'yield_confirmed_at' => $confirmYield ? now() : null,
            'is_active' => true,
        ]);

        RecipeItem::create([
            'recipe_id' => $recipe->id,
            'ingredient_id' => $ingredient->id,
            'unit_id' => $gram->id,
            'quantity' => 100,
            'base_quantity' => 100,
        ]);

        return compact('admin', 'product', 'ingredient', 'inventory', 'recipe');
    }

    public function test_production_uses_recipe_yield_for_finished_stock_and_batches_for_ingredients(): void
    {
        Mail::fake();
        ['admin' => $admin, 'product' => $product, 'inventory' => $inventory, 'recipe' => $recipe] = $this->setupProduction();

        $response = $this->actingAs($admin, 'admin')->post('/admin/produce', [
            'product_id' => $product->id,
            'batch_count' => 2,
            'actual_output_quantity' => 36.5,
            'idempotency_key' => 'batch-yield-test-001',
        ]);

        $response->assertRedirect();
        $production = Production::sole();

        $this->assertSame(2.0, $production->batch_count);
        $this->assertSame(40.0, $production->expected_output_quantity);
        $this->assertSame(36.5, $production->actual_output_quantity);
        $this->assertSame(3.5, $production->waste_quantity);
        $this->assertSame(-3.5, $production->yield_variance_quantity);
        $this->assertSame('Twenty Loaf Standard Batch', $production->recipe_name_snapshot);
        $this->assertSame(20.0, $production->recipe_yield_quantity_snapshot);
        $this->assertSame('Loaf', $production->product_unit_snapshot);
        $this->assertEquals(400.0, (float) $production->total_cost);
        $this->assertEqualsWithDelta(400 / 36.5, (float) $production->unit_cost, 0.000001);
        $this->assertSame(800.0, (float) $inventory->fresh()->quantity);
        $this->assertSame(39.5, (float) $product->fresh()->stock_on_hand);
        $this->assertCount(1, $production->items);
        $this->assertSame(200.0, (float) $production->items->first()->quantity_used);

        $recipe->update(['standard_yield_quantity' => 10]);
        $this->assertSame(20.0, $production->fresh()->recipe_yield_quantity_snapshot);
    }

    public function test_replaying_the_same_production_submission_does_not_deduct_stock_twice(): void
    {
        Mail::fake();
        ['admin' => $admin, 'product' => $product, 'inventory' => $inventory] = $this->setupProduction();
        $payload = [
            'product_id' => $product->id,
            'batch_count' => 1,
            'actual_output_quantity' => 20,
            'idempotency_key' => 'batch-yield-test-replay',
        ];

        $this->actingAs($admin, 'admin')->post('/admin/produce', $payload)->assertRedirect();
        $this->actingAs($admin, 'admin')->post('/admin/produce', $payload)->assertRedirect();

        $this->assertSame(1, Production::count());
        $this->assertSame(900.0, (float) $inventory->fresh()->quantity);
        $this->assertSame(23.0, (float) $product->fresh()->stock_on_hand);
    }

    public function test_unconfirmed_yield_blocks_production_without_changing_stock(): void
    {
        Mail::fake();
        ['admin' => $admin, 'product' => $product, 'inventory' => $inventory] = $this->setupProduction(confirmYield: false);

        $this->actingAs($admin, 'admin')->post('/admin/produce', [
            'product_id' => $product->id,
            'batch_count' => 1,
            'actual_output_quantity' => 20,
            'idempotency_key' => 'batch-yield-test-unconfirmed',
        ])->assertRedirect();

        $this->assertSame(0, Production::count());
        $this->assertSame(1000.0, (float) $inventory->fresh()->quantity);
        $this->assertSame(3.0, (float) $product->fresh()->stock_on_hand);
    }
}
