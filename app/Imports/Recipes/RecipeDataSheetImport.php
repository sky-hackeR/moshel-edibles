<?php

namespace App\Imports\Recipes;

use App\Models\Ingredient;
use App\Models\Product;
use App\Models\Recipe;
use App\Models\RecipeItem;
use App\Models\Unit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithValidation;

class RecipeDataSheetImport implements ToCollection, WithHeadingRow, WithValidation
{
    public int $recipesConfigured = 0;
    public int $itemsConfigured = 0;
    public array $errorsList = [];

    public function rules(): array
    {
        return [
            '*.product_name_or_id'    => 'required',
            '*.recipe_name'           => 'required',
            '*.ingredient_name_or_id' => 'required',
            '*.unit_symbol'           => 'required',
            '*.quantity'              => 'required|numeric|min:0.0001',
        ];
    }

    public function collection(Collection $rows)
    {
        $productsByName = Product::all()->keyBy(function ($p) {
            return strtolower(trim($p->name));
        });
        $productsById = Product::all()->keyBy('id');

        $ingredientsByName = Ingredient::all()->keyBy(function ($i) {
            return strtolower(trim($i->name));
        });
        $ingredientsById = Ingredient::all()->keyBy('id');

        $unitsBySymbol = Unit::all()->keyBy(function ($u) {
            return strtolower(trim($u->symbol));
        });

        // Group rows by Product
        $grouped = [];

        foreach ($rows as $index => $row) {
            $rowNum = $index + 2;

            $productKey = trim($row['product_name_or_id'] ?? '');
            if (empty($productKey) || empty($row['ingredient_name_or_id'])) {
                continue;
            }

            // Skip sample placeholder if unchanged
            if ($productKey === 'Family Loaf 800g' && trim($row['recipe_notes'] ?? '') === 'Base flour per loaf') {
                continue;
            }

            // Find Product
            $product = null;
            if (is_numeric($productKey)) {
                $product = $productsById->get((int) $productKey);
            }
            if (!$product) {
                $product = $productsByName->get(strtolower($productKey));
            }

            if (!$product) {
                $this->errorsList[] = "Row {$rowNum}: Product '{$productKey}' not found in database.";
                continue;
            }

            // Find Ingredient
            $ingKey = trim($row['ingredient_name_or_id']);
            $ingredient = null;
            if (is_numeric($ingKey)) {
                $ingredient = $ingredientsById->get((int) $ingKey);
            }
            if (!$ingredient) {
                $ingredient = $ingredientsByName->get(strtolower($ingKey));
            }

            if (!$ingredient) {
                $this->errorsList[] = "Row {$rowNum}: Ingredient '{$ingKey}' not found in database.";
                continue;
            }

            // Find Unit
            $unitSymbolKey = strtolower(trim($row['unit_symbol']));
            $unit = $unitsBySymbol->get($unitSymbolKey);

            if (!$unit) {
                $this->errorsList[] = "Row {$rowNum}: Unit symbol '{$row['unit_symbol']}' not recognized.";
                continue;
            }

            $dbNote = trim((string)($product->recipe->note ?? ''));

            if (!isset($grouped[$product->id])) {
                $grouped[$product->id] = [
                    'product'     => $product,
                    'recipe_name' => trim($row['recipe_name'] ?? ($product->name . ' Recipe')),
                    'notes'       => trim($row['recipe_notes'] ?? ''),
                    'items'       => [],
                ];
            } else {
                $incomingNote = trim($row['recipe_notes'] ?? '');
                if (!empty($incomingNote) && $incomingNote !== $dbNote) {
                    $grouped[$product->id]['notes'] = $incomingNote;
                }

                $incomingName = trim($row['recipe_name'] ?? '');
                if (!empty($incomingName)) {
                    $grouped[$product->id]['recipe_name'] = $incomingName;
                }
            }

            $grouped[$product->id]['items'][] = [
                'ingredient' => $ingredient,
                'unit'       => $unit,
                'quantity'   => (float) $row['quantity'],
            ];
        }

        DB::transaction(function () use ($grouped) {
            foreach ($grouped as $productId => $group) {
                if (empty($group['items'])) {
                    continue;
                }

                $recipe = Recipe::updateOrCreate(
                    ['product_id' => $productId],
                    [
                        'name'      => $group['recipe_name'],
                        'note'      => $group['notes'],
                        'is_active' => true,
                    ]
                );

                // Clear previous recipe items to overwrite with new formula
                RecipeItem::where('recipe_id', $recipe->id)->delete();

                foreach ($group['items'] as $item) {
                    $baseQuantity = $item['unit']->toBase($item['quantity']);

                    RecipeItem::create([
                        'recipe_id'     => $recipe->id,
                        'ingredient_id' => $item['ingredient']->id,
                        'unit_id'       => $item['unit']->id,
                        'quantity'      => $item['quantity'],
                        'base_quantity' => $baseQuantity,
                    ]);

                    $this->itemsConfigured++;
                }

                $this->recipesConfigured++;
            }
        });
    }
}
