<?php

namespace App\Exports\Recipes;

use App\Models\Product;
use App\Models\Recipe;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class RecipeWorkbookExport implements WithMultipleSheets
{
    public function sheets(): array
    {
        $sheets = [
            'Instructions'          => new RecipeInstructionsSheet(),
            'Products Reference'    => new RecipeProductsLookupSheet(),
            'Ingredients Reference' => new RecipeIngredientsLookupSheet(),
        ];

        $products = Product::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
        $recipes = Recipe::withTrashed()
            ->with(['items.ingredient', 'items.unit'])
            ->get()
            ->keyBy('product_id');
        $usedTitles = array_fill_keys(array_keys($sheets), true);

        foreach ($products as $product) {
            $title = $this->uniqueSheetTitle($product->name, $product->id, $usedTitles);
            $usedTitles[$title] = true;
            $sheets[$title] = new RecipeProductFormulaSheet(
                $product,
                $recipes->get($product->id),
                $title,
            );
        }

        return $sheets;
    }

    private function uniqueSheetTitle(string $productName, int $productId, array $usedTitles): string
    {
        $clean = trim((string) preg_replace('/[\\\\\\/\\?\\*\[\]:]/', ' ', $productName));
        $clean = $clean !== '' ? $clean : 'Product';
        $base = mb_substr($clean, 0, 31);

        if (!isset($usedTitles[$base])) {
            return $base;
        }

        $suffix = ' #' . $productId;
        return mb_substr($clean, 0, 31 - mb_strlen($suffix)) . $suffix;
    }
}
