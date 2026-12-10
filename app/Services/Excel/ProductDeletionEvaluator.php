<?php

namespace App\Services\Excel;

use App\Models\OpeningStock;
use App\Models\Product;
use App\Models\Production;
use App\Models\SaleItem;
use App\Models\StoreProduct;

class ProductDeletionEvaluator
{
    /**
     * Evaluate whether a product can be safely soft-deleted without
     * violating foreign keys, stock integrity, storefront listings, or historical records.
     */
    public function evaluate(Product $product): array
    {
        $stockQty          = (float) ($product->stock_on_hand ?? 0);
        $hasRecipe         = $product->recipe()->exists();
        $productionCount   = Production::where('product_id', $product->id)->count();
        $saleItemCount     = SaleItem::where('product_id', $product->id)->count();
        $openingStockCount = OpeningStock::where('product_id', $product->id)->count();
        $storeProductCount = StoreProduct::where('product_id', $product->id)->count();

        $reasons = [];

        if ($stockQty > 0) {
            $unit = $product->sales_unit ?? '';
            $reasons[] = "Has active stock on hand ({$stockQty} {$unit})";
        }

        if ($hasRecipe) {
            $reasons[] = 'Has an active recipe formula configured';
        }

        if ($productionCount > 0) {
            $reasons[] = "Used in {$productionCount} historical production batch(es)";
        }

        if ($saleItemCount > 0) {
            $reasons[] = "Referenced in {$saleItemCount} POS/sales transaction line(s)";
        }

        if ($openingStockCount > 0) {
            $reasons[] = "Referenced in {$openingStockCount} opening stock audit record(s)";
        }

        if ($storeProductCount > 0) {
            $reasons[] = 'Linked to an online storefront listing';
        }

        return [
            'eligible'            => empty($reasons),
            'reasons'             => $reasons,
            'stock_qty'           => $stockQty,
            'has_recipe'          => $hasRecipe,
            'production_count'    => $productionCount,
            'sale_item_count'     => $saleItemCount,
            'opening_stock_count' => $openingStockCount,
            'store_product_count' => $storeProductCount,
        ];
    }
}
