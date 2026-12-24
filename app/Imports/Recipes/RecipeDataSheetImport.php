<?php

namespace App\Imports\Recipes;

use App\Models\Ingredient;
use App\Models\Product;
use App\Models\Recipe;
use App\Models\RecipeItem;
use App\Services\Excel\RecipeWorkbookValidator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecipeDataSheetImport
{
    public int $recipesCreated = 0;
    public int $recipesUpdated = 0;
    public int $recipesRestored = 0;
    public int $recipesUnchanged = 0;
    public int $itemsConfigured = 0;

    public function apply(Collection $rows): void
    {
        $inspection = app(RecipeWorkbookValidator::class)->inspect($rows->values());

        // Validate every formula before changing a single one. This prevents a
        // valid first recipe being committed beside a later invalid group.
        if ($inspection['has_errors']) {
            throw ValidationException::withMessages([
                'recipe_workbook' => array_slice($inspection['errors'], 0, 12),
            ]);
        }

        DB::transaction(function () use ($inspection) {
            foreach ($inspection['groups'] as $group) {
                if ($group['operation'] === 'unchanged') {
                    $this->recipesUnchanged++;
                    continue;
                }

                $product = Product::query()
                    ->whereKey($group['product']->id)
                    ->lockForUpdate()
                    ->firstOrFail();
                $recipe = Recipe::withTrashed()
                    ->where('product_id', $product->id)
                    ->lockForUpdate()
                    ->first();

                $this->assertRecipeStateStillMatchesAction($group['action'], $recipe, $product->name);

                if ($group['operation'] === 'create') {
                    $recipe = Recipe::create([
                        'product_id' => $product->id,
                        'name' => $group['recipe_name'],
                        'standard_yield_quantity' => $group['standard_yield_quantity'],
                        'yield_confirmed_at' => now(),
                        'note' => $group['note'],
                        'is_active' => true,
                    ]);
                    $this->recipesCreated++;
                } else {
                    if ($group['operation'] === 'restore') {
                        $recipe->restore();
                        $this->recipesRestored++;
                    } else {
                        $this->recipesUpdated++;
                    }

                    $recipe->update([
                        'name' => $group['recipe_name'],
                        'standard_yield_quantity' => $group['standard_yield_quantity'],
                        'yield_confirmed_at' => now(),
                        'note' => $group['note'],
                        'is_active' => true,
                    ]);
                    $recipe->items()->delete();
                }

                $ingredientIds = collect($group['line_items'])->pluck('ingredient.id')->all();
                $activeIngredientCount = Ingredient::query()
                    ->whereIn('id', $ingredientIds)
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->count();
                if ($activeIngredientCount !== count($ingredientIds)) {
                    throw ValidationException::withMessages([
                        'recipe_workbook' => ['An ingredient changed while this workbook was being committed. Re-upload the workbook and review the preview again.'],
                    ]);
                }

                foreach ($group['line_items'] as $line) {
                    RecipeItem::create([
                        'recipe_id' => $recipe->id,
                        'ingredient_id' => $line['ingredient']->id,
                        'unit_id' => $line['unit']->id,
                        'quantity' => $line['quantity'],
                        'base_quantity' => $line['base_quantity'],
                    ]);
                    $this->itemsConfigured++;
                }
            }
        });
    }

    // Retained for callers that still provide a parsed legacy Data Entry sheet.
    public function collection(Collection $rows): void
    {
        $this->apply($rows);
    }

    private function assertRecipeStateStillMatchesAction(string $action, ?Recipe $recipe, string $productName): void
    {
        $isActive = $recipe && !$recipe->trashed();
        $isArchived = $recipe && $recipe->trashed();

        $valid = match ($action) {
            'NEW' => !$recipe,
            'UPDATE', 'KEEP' => $isActive,
            'RESTORE' => $isArchived,
            default => false,
        };

        if (!$valid) {
            throw ValidationException::withMessages([
                'recipe_workbook' => ["The recipe state for {$productName} changed after preview. Re-upload the workbook and review the latest formula before committing."],
            ]);
        }
    }
}
