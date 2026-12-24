<?php

namespace App\Services\Production;

use App\Exceptions\IdempotencyConflictException;
use App\Exceptions\ProductionStockUnavailableException;
use App\Exceptions\UserFacingException;
use App\Models\IdempotencyKey;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\Production;
use App\Models\Recipe;
use App\Services\Idempotency\IdempotencyService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Records one production run from a standard recipe batch. Ingredient usage is
 * always tied to planned batches; finished stock is tied to actual good output.
 */
class ProductionBatchService
{
    public function record(
        Request $request,
        object $actor,
        string $actorType,
        IdempotencyService $idempotency,
    ): array {
        $claim = $idempotency->claim($request, "production:{$actorType}:{$actor->id}");
        $record = $claim['record'];
        if ($claim['state'] === 'completed') {
            return [Production::findOrFail($record->resource_id), true];
        }

        $leaseToken = $claim['lease_token'];

        try {
            [$production, $replayed] = DB::transaction(function () use ($request, $actor, $actorType, $record, $leaseToken, $idempotency) {
                $lockedKey = IdempotencyKey::query()
                    ->whereKey($record->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($lockedKey->status === 'completed') {
                    return [Production::findOrFail($lockedKey->resource_id), true];
                }

                if ($lockedKey->status !== 'processing' || !hash_equals((string) $lockedKey->lease_token, $leaseToken)) {
                    throw new IdempotencyConflictException(
                        $lockedKey->scope,
                        $lockedKey->key,
                        $lockedKey->resource_id ? (int) $lockedKey->resource_id : null
                    );
                }

                $product = Product::query()
                    ->whereKey((int) $request->input('product_id'))
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->first();

                if (!$product) {
                    throw new UserFacingException('The selected product is no longer available for production. Please refresh the page and choose another product.');
                }

                $recipe = Recipe::query()
                    ->with(['items.ingredient.baseUnit', 'items.unit'])
                    ->where('product_id', $product->id)
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->first();

                if (!$recipe || $recipe->items->isEmpty()) {
                    throw new UserFacingException('This product does not have a complete recipe yet. Add its ingredients and a standard batch yield before recording production.');
                }

                $standardYield = (float) $recipe->standard_yield_quantity;
                if ($standardYield <= 0 || !$recipe->yield_confirmed_at) {
                    throw new UserFacingException('This recipe needs a confirmed standard batch yield before production can be recorded. Please review the recipe with an administrator.');
                }

                $batchCount = round((float) $request->input('batch_count'), 3);
                // Finished-product stock and POS quantities are stored to two
                // decimal places, so output uses the same precision end to end.
                $actualOutput = round((float) $request->input('actual_output_quantity'), 2);
                $expectedOutput = round($standardYield * $batchCount, 2);
                $waste = round(max(0, $expectedOutput - $actualOutput), 2);
                $variance = round($actualOutput - $expectedOutput, 2);
                $itemsData = [];
                $totalCost = 0.0;

                foreach ($recipe->items->sortBy('ingredient_id') as $item) {
                    $baseQuantityPerBatch = (float) $item->base_quantity;
                    if ($baseQuantityPerBatch <= 0) {
                        throw new UserFacingException("The {$item->ingredient->name} quantity in this recipe needs review before production can be recorded.");
                    }
                    $totalRequiredBaseQuantity = $baseQuantityPerBatch * $batchCount;

                    $inventory = Inventory::query()
                        ->where('ingredient_id', $item->ingredient_id)
                        ->lockForUpdate()
                        ->first();

                    if (!$inventory || (float) $inventory->quantity + 0.000001 < $totalRequiredBaseQuantity) {
                        throw new ProductionStockUnavailableException(
                            $product->name,
                            $item->ingredient->name ?? 'A required ingredient',
                            $totalRequiredBaseQuantity,
                            $item->ingredient->baseUnit->symbol ?? ($item->unit->symbol ?? 'units'),
                        );
                    }

                    $unitCost = (float) $inventory->average_cost;
                    $itemCost = $totalRequiredBaseQuantity * $unitCost;
                    $inventory->decrement('quantity', $totalRequiredBaseQuantity);

                    $itemsData[] = [
                        'ingredient_id' => $item->ingredient_id,
                        'quantity_used' => $totalRequiredBaseQuantity,
                        'unit_cost' => $unitCost,
                        'total_cost' => $itemCost,
                    ];
                    $totalCost += $itemCost;
                }

                $finalProducedAt = $request->filled('produced_at')
                    ? Carbon::parse($request->input('produced_at'))
                    : now();
                $sellingPrice = (float) $product->selling_price;
                $expectedRevenue = $sellingPrice * $actualOutput;
                $production = Production::create([
                    'product_id' => $product->id,
                    'admin_id' => $actorType === 'admin' ? $actor->id : null,
                    'staff_id' => $actorType === 'staff' ? $actor->id : null,
                    'quantity' => $actualOutput,
                    'batch_count' => $batchCount,
                    'expected_output_quantity' => $expectedOutput,
                    'actual_output_quantity' => $actualOutput,
                    'waste_quantity' => $waste,
                    'yield_variance_quantity' => $variance,
                    'recipe_name_snapshot' => $recipe->name,
                    'recipe_yield_quantity_snapshot' => $standardYield,
                    'product_unit_snapshot' => $product->sales_unit_singular,
                    'unit_cost' => $totalCost / $actualOutput,
                    'total_cost' => $totalCost,
                    'selling_price' => $sellingPrice,
                    'expected_revenue' => $expectedRevenue,
                    'profit' => $expectedRevenue - $totalCost,
                    'notes' => $request->input('notes'),
                    'produced_at' => $finalProducedAt,
                    'created_at' => $finalProducedAt,
                ]);

                foreach ($itemsData as $data) {
                    $production->items()->create($data);
                }

                $product->increment('stock_on_hand', $actualOutput);

                if (!$idempotency->complete($lockedKey, $leaseToken, $production->id, ['production_id' => $production->id])) {
                    throw new IdempotencyConflictException(
                        $lockedKey->scope,
                        $lockedKey->key,
                        $lockedKey->resource_id ? (int) $lockedKey->resource_id : null
                    );
                }

                return [$production, false];
            }, 3);
        } catch (\Throwable $exception) {
            $idempotency->releaseWithoutResource($record, $leaseToken);
            throw $exception;
        }

        return [$production, $replayed];
    }
}
