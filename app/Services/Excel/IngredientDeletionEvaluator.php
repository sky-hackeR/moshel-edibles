<?php

namespace App\Services\Excel;

use App\Models\Ingredient;
use App\Models\OpeningStock;
use App\Models\ProductionItem;
use App\Models\StockInItem;

class IngredientDeletionEvaluator
{
    /**
     * Evaluate whether an ingredient can be safely soft-deleted without
     * violating foreign keys, inventory integrity, or historical records.
     */
    public function evaluate(Ingredient $ingredient): array
    {
        $hasInventoryRecord = $ingredient->inventory()->exists();
        $stockQty           = (float) ($ingredient->inventory->quantity ?? 0);
        $recipeCount        = $ingredient->recipeItems()->count();
        $productionCount    = ProductionItem::where('ingredient_id', $ingredient->id)->count();
        $stockInCount       = StockInItem::where('ingredient_id', $ingredient->id)->count();
        $openingStockCount  = OpeningStock::where('ingredient_id', $ingredient->id)->count();

        $reasons = [];

        if ($stockQty > 0) {
            $unit = $ingredient->baseUnit->symbol ?? '';
            $reasons[] = "Has active inventory stock ({$stockQty} {$unit})";
        }

        if ($recipeCount > 0) {
            $reasons[] = "Referenced in {$recipeCount} recipe item(s)";
        }

        if ($productionCount > 0) {
            $reasons[] = "Used in {$productionCount} historical production batch(es)";
        }

        if ($stockInCount > 0) {
            $reasons[] = "Referenced in {$stockInCount} stock-in purchase record(s)";
        }

        if ($openingStockCount > 0) {
            $reasons[] = "Referenced in {$openingStockCount} opening stock audit record(s)";
        }

        return [
            'eligible'            => empty($reasons),
            'reasons'             => $reasons,
            'has_inventory'       => $hasInventoryRecord,
            'stock_qty'           => $stockQty,
            'recipe_count'        => $recipeCount,
            'production_count'    => $productionCount,
            'stock_in_count'      => $stockInCount,
            'opening_stock_count' => $openingStockCount,
        ];
    }
}
