<?php

namespace App\Services\Excel;

use App\Models\Ingredient;
use App\Models\Product;
use App\Models\Recipe;
use App\Models\Unit;
use Illuminate\Support\Collection;

/**
 * Builds and validates product-level recipe definitions from the workbook's
 * line-oriented Data Entry sheet. Workbook rows do not need to be adjacent or
 * sorted: each formula is assembled with the stable product reference.
 */
class RecipeWorkbookValidator
{
    private const ACTIONS = ['NEW', 'UPDATE', 'KEEP', 'RESTORE'];

    public function inspect(Collection $rows): array
    {
        $products = Product::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get()
            ->keyBy('id');
        $productsByName = $products->keyBy(fn ($product) => $this->normalise($product->name));

        $ingredients = Ingredient::query()
            ->with('baseUnit')
            ->where('is_active', true)
            ->orderBy('id')
            ->get()
            ->keyBy('id');
        $ingredientsByName = $ingredients->keyBy(fn ($ingredient) => $this->normalise($ingredient->name));

        $recipeUnits = Unit::query()
            ->where('is_active', true)
            ->where('use_for_recipe', true)
            ->get()
            ->keyBy(fn ($unit) => strtolower(trim($unit->unit_type)) . '|' . strtolower(trim($unit->symbol)));
        $unitsById = Unit::withTrashed()->get()->keyBy('id');

        $recipesByProduct = Recipe::withTrashed()
            ->with(['items.ingredient', 'items.unit'])
            ->get()
            ->keyBy('product_id');

        $groups = [];

        foreach ($rows->values() as $index => $row) {
            $row = is_array($row) ? $row : $row->all();
            $excelRow = $row['_excel_ref'] ?? $row['_excel_row'] ?? ($index + 2);

            $action = strtoupper($this->value($row, 'recipe_action'));
            $productName = $this->value($row, 'product_name');
            $productId = $this->positiveInteger($row['product_internal_id'] ?? null);
            $recipeName = $this->value($row, 'recipe_name');
            $ingredientName = $this->value($row, 'ingredient_name');
            $ingredientId = $this->positiveInteger($row['ingredient_internal_id'] ?? null);
            $unitId = $this->positiveInteger($row['recipe_unit_internal_id'] ?? null);
            $unitSymbol = $this->value($row, 'recipe_unit');
            $rawQuantity = str_replace(',', '', $this->value($row, 'quantity'));
            $notes = $this->value($row, 'recipe_notes');
            $rawYield = str_replace(',', '', $this->value($row, 'standard_batch_yield'));

            if ($this->isBlankRow($action, $recipeName, $ingredientName, $ingredientId, $unitSymbol, $rawQuantity, $notes, $rawYield)) {
                continue;
            }

            $product = $productId ? $products->get($productId) : $productsByName->get($this->normalise($productName));
            $groupKey = $product
                ? 'product:' . $product->id
                : 'unresolved:' . ($productId ?: ($this->normalise($productName) ?: $excelRow));

            if (!isset($groups[$groupKey])) {
                $groups[$groupKey] = $this->newGroup($product, $productName, $productId, $recipesByProduct->get($product?->id));
            }

            $group =& $groups[$groupKey];
            $group['excel_rows'][] = $excelRow;

            if ($action === '') {
                $this->addIssue($group, $excelRow, 'Recipe Action is required. Choose NEW, UPDATE, KEEP, or RESTORE.');
            } elseif (!in_array($action, self::ACTIONS, true)) {
                $this->addIssue($group, $excelRow, "Unsupported Recipe Action '{$action}'. Choose NEW, UPDATE, KEEP, or RESTORE.");
            } else {
                $group['actions'][] = $action;
            }

            if (!$product) {
                $reference = $productId ? "Internal ID #{$productId}" : "'{$productName}'";
                $this->addIssue($group, $excelRow, "Active product {$reference} was not found.");
            } elseif ($productName === '') {
                $this->addIssue($group, $excelRow, 'Product Name is required, even when the hidden Internal ID is present.');
            } elseif ($this->normalise($product->name) !== $this->normalise($productName)) {
                $this->addIssue($group, $excelRow, "Product Name '{$productName}' does not match Internal ID #{$product->id} ({$product->name}).");
            }

            if ($recipeName === '') {
                $this->addIssue($group, $excelRow, 'Recipe Name is required for every ingredient line in a formula.');
            } else {
                $group['recipe_names'][] = $recipeName;
            }

            $ingredient = $ingredientId ? $ingredients->get($ingredientId) : $ingredientsByName->get($this->normalise($ingredientName));
            if (!$ingredient) {
                $reference = $ingredientId ? "Internal ID #{$ingredientId}" : "'{$ingredientName}'";
                $this->addIssue($group, $excelRow, "Approved ingredient {$reference} was not found. Add it through Ingredients first, then download a fresh recipe workbook.");
            } elseif ($ingredientName === '') {
                $this->addIssue($group, $excelRow, 'Ingredient Name is required, even when the hidden Internal ID is present.');
            } elseif ($this->normalise($ingredient->name) !== $this->normalise($ingredientName)) {
                $this->addIssue($group, $excelRow, "Ingredient Name '{$ingredientName}' does not match Internal ID #{$ingredient->id} ({$ingredient->name}).");
            }

            $unit = null;
            if ($unitSymbol === '') {
                $this->addIssue($group, $excelRow, 'Recipe Unit is required.');
            } elseif ($ingredient?->baseUnit) {
                $unit = $this->resolveUnit($group, $ingredient, $unitId, $unitSymbol, $recipeUnits, $unitsById);
                if (!$unit) {
                    $baseType = $ingredient->baseUnit->unit_type;
                    $this->addIssue($group, $excelRow, "Recipe Unit '{$unitSymbol}' is not an active recipe unit compatible with {$ingredient->name}'s {$baseType} base unit.");
                }
            }

            if ($rawQuantity === '' || !is_numeric($rawQuantity) || (float) $rawQuantity <= 0) {
                $this->addIssue($group, $excelRow, 'Quantity must be a number greater than zero.');
            } elseif (abs((float) $rawQuantity - round((float) $rawQuantity, 3)) > 0.0000001) {
                $this->addIssue($group, $excelRow, 'Quantity may use at most three decimal places.');
            }

            $group['notes'][] = $notes;
            if ($rawYield !== '') {
                if (!is_numeric($rawYield) || (float) $rawYield <= 0) {
                    $this->addIssue($group, $excelRow, 'Standard Batch Yield must be a number greater than zero.');
                } elseif (abs((float) $rawYield - round((float) $rawYield, 2)) > 0.0000001) {
                    $this->addIssue($group, $excelRow, 'Standard Batch Yield may use at most two decimal places.');
                } else {
                    $group['yield_values'][] = round((float) $rawYield, 2);
                }
            }

            if ($product && $ingredient && $unit && $recipeName !== '' && in_array($action, self::ACTIONS, true)
                && is_numeric($rawQuantity) && (float) $rawQuantity > 0 && abs((float) $rawQuantity - round((float) $rawQuantity, 3)) <= 0.0000001) {
                $group['line_items'][] = [
                    'excel_row' => $excelRow,
                    'ingredient' => $ingredient,
                    'unit' => $unit,
                    'quantity' => round((float) $rawQuantity, 3),
                    'base_quantity' => $this->baseQuantity($group, $ingredient->id, $unit->id, (float) $rawQuantity, $unit),
                ];
            }
            unset($group);
        }

        foreach ($groups as &$group) {
            $this->finaliseGroup($group);
        }
        unset($group);

        $groups = array_values($groups);
        $errors = collect($groups)
            ->flatMap(fn ($group) => $group['issues'])
            ->map(fn ($issue) => 'Row ' . $issue['row'] . ': ' . $issue['message'])
            ->values()
            ->all();

        return [
            'groups' => $groups,
            'errors' => $errors,
            'has_errors' => !empty($errors),
        ];
    }

    private function newGroup(?Product $product, string $rawProductName, ?int $rawProductId, ?Recipe $existingRecipe): array
    {
        return [
            'product' => $product,
            'raw_product_name' => $rawProductName,
            'raw_product_id' => $rawProductId,
            'existing_recipe' => $existingRecipe,
            'excel_rows' => [],
            'actions' => [],
            'recipe_names' => [],
            'notes' => [],
            'yield_values' => [],
            'line_items' => [],
            'issues' => [],
            'issue_keys' => [],
            'action' => null,
            'recipe_name' => null,
            'note' => '',
            'standard_yield_quantity' => null,
            'operation' => 'error',
            'has_changes' => false,
        ];
    }

    private function finaliseGroup(array &$group): void
    {
        $firstRow = $group['excel_rows'][0] ?? 2;

        if (!$group['product']) {
            return;
        }

        $actions = array_values(array_unique($group['actions']));
        if (count($actions) !== 1) {
            $this->addIssue($group, $firstRow, 'Every ingredient line for a product must use the same Recipe Action.');
        } else {
            $group['action'] = $actions[0];
        }

        $recipeNames = array_values(array_unique(array_map(fn ($name) => $this->normalise($name), $group['recipe_names'])));
        if (count($recipeNames) !== 1) {
            $this->addIssue($group, $firstRow, 'Every ingredient line for a product must use the same Recipe Name.');
        } elseif (!empty($group['recipe_names'])) {
            $group['recipe_name'] = $group['recipe_names'][0];
        }

        $nonEmptyNotes = array_values(array_unique(array_filter($group['notes'], fn ($note) => $note !== '')));
        if (count($nonEmptyNotes) > 1) {
            $this->addIssue($group, $firstRow, 'Recipe Notes may be repeated on every row or entered once, but conflicting notes are not allowed.');
        } else {
            $group['note'] = $nonEmptyNotes[0] ?? '';
        }

        $yieldValues = array_values(array_unique(array_map(
            fn ($yield) => $this->quantitySignature($yield),
            $group['yield_values']
        )));
        if (count($yieldValues) > 1) {
            $this->addIssue($group, $firstRow, 'Every ingredient line for a product must use the same Standard Batch Yield.');
        } elseif (!empty($group['yield_values'])) {
            $group['standard_yield_quantity'] = (float) $group['yield_values'][0];
        }

        if (empty($group['line_items'])) {
            $this->addIssue($group, $firstRow, 'A recipe must contain at least one valid ingredient line.');
        }

        $ingredientRows = [];
        foreach ($group['line_items'] as $line) {
            $ingredientRows[$line['ingredient']->id][] = $line['excel_row'];
        }
        foreach ($ingredientRows as $ingredientId => $rows) {
            if (count($rows) > 1) {
                $ingredient = collect($group['line_items'])->first(fn ($line) => $line['ingredient']->id === $ingredientId)['ingredient'];
                $this->addIssue($group, $rows[0], "Ingredient '{$ingredient->name}' appears more than once in this product formula (rows " . implode(', ', $rows) . ').');
            }
        }

        if (!empty($group['issues'])) {
            return;
        }

        $existingRecipe = $group['existing_recipe'];
        $hasActiveRecipe = $existingRecipe && !$existingRecipe->trashed();
        $hasArchivedRecipe = $existingRecipe && $existingRecipe->trashed();
        $group['has_changes'] = !$hasActiveRecipe || !$this->sameFormula($existingRecipe, $group);

        if (in_array($group['action'], ['NEW', 'UPDATE', 'RESTORE'], true)
            && (float) ($group['standard_yield_quantity'] ?? 0) <= 0) {
            $this->addIssue($group, $firstRow, 'Standard Batch Yield is required when creating, updating, or restoring a recipe. Enter the finished output from one full batch.');
        }

        if ($group['action'] === 'NEW') {
            if ($hasActiveRecipe) {
                $this->addIssue($group, $firstRow, "{$group['product']->name} already has an active recipe. Use UPDATE or KEEP.");
            } elseif ($hasArchivedRecipe) {
                $this->addIssue($group, $firstRow, "{$group['product']->name} has an archived recipe. Use RESTORE to reactivate it.");
            } else {
                $group['operation'] = 'create';
            }
        } elseif ($group['action'] === 'UPDATE') {
            if (!$hasActiveRecipe) {
                $this->addIssue($group, $firstRow, "{$group['product']->name} has no active recipe to update. Use NEW or RESTORE.");
            } else {
                $group['operation'] = $group['has_changes'] ? 'update' : 'unchanged';
            }
        } elseif ($group['action'] === 'KEEP') {
            if (!$hasActiveRecipe) {
                $this->addIssue($group, $firstRow, "{$group['product']->name} has no active recipe to keep. Use NEW or RESTORE.");
            } elseif ($group['has_changes']) {
                $this->addIssue($group, $firstRow, 'This formula differs from the active recipe. Set Recipe Action to UPDATE for every line before committing.');
            } else {
                $group['operation'] = 'unchanged';
            }
        } elseif ($group['action'] === 'RESTORE') {
            if (!$hasArchivedRecipe) {
                $this->addIssue($group, $firstRow, "{$group['product']->name} has no archived recipe to restore.");
            } else {
                $group['operation'] = 'restore';
            }
        }
    }

    private function sameFormula(Recipe $recipe, array $group): bool
    {
        if ($this->normalise($recipe->name) !== $this->normalise($group['recipe_name'])
            || $this->normalise((string) $recipe->note) !== $this->normalise($group['note'])) {
            return false;
        }

        if ($group['standard_yield_quantity'] !== null
            && $this->quantitySignature($recipe->standard_yield_quantity) !== $this->quantitySignature($group['standard_yield_quantity'])) {
            return false;
        }

        $existing = $recipe->items
            ->mapWithKeys(fn ($item) => [$item->ingredient_id => [
                'unit_id' => (int) $item->unit_id,
                'quantity' => $this->quantitySignature($item->quantity),
                'base_quantity' => $this->quantitySignature($item->base_quantity),
            ]])
            ->sortKeys()
            ->all();
        $proposed = collect($group['line_items'])
            ->mapWithKeys(fn ($line) => [$line['ingredient']->id => [
                'unit_id' => (int) $line['unit']->id,
                'quantity' => $this->quantitySignature($line['quantity']),
                'base_quantity' => $this->quantitySignature($line['base_quantity']),
            ]])
            ->sortKeys()
            ->all();

        return $existing === $proposed;
    }

    /**
     * A current formula can contain a historical unit that was allowed before
     * unit-type enforcement. Keep that exact saved unit usable for that exact
     * ingredient, so a downloaded workbook always round-trips. Newly selected
     * units still have to be active recipe units of the base-unit type.
     */
    private function resolveUnit(array $group, Ingredient $ingredient, ?int $unitId, string $unitSymbol, Collection $recipeUnits, Collection $unitsById): ?Unit
    {
        $symbol = strtolower(trim($unitSymbol));
        $declaredUnit = $unitId ? $unitsById->get($unitId) : null;

        if ($declaredUnit && strtolower(trim($declaredUnit->symbol)) === $symbol
            && $this->isExistingUnitForIngredient($group, $ingredient->id, $declaredUnit->id)) {
            return $declaredUnit;
        }

        $compatibleUnit = $recipeUnits->get(
            strtolower(trim($ingredient->baseUnit->unit_type)) . '|' . $symbol
        );
        if ($compatibleUnit) {
            return $compatibleUnit;
        }

        // Legacy Data Entry workbooks did not include a unit ID. Resolve the
        // current saved unit by its displayed symbol when it is unambiguous.
        $legacyItem = collect($group['existing_recipe']?->items ?? [])
            ->first(function ($item) use ($ingredient, $symbol, $unitsById) {
                $unit = $unitsById->get($item->unit_id);

                return $item->ingredient_id === $ingredient->id
                    && $unit
                    && strtolower(trim($unit->symbol)) === $symbol;
            });

        return $legacyItem ? $unitsById->get($legacyItem->unit_id) : null;
    }

    private function isExistingUnitForIngredient(array $group, int $ingredientId, int $unitId): bool
    {
        return collect($group['existing_recipe']?->items ?? [])
            ->contains(fn ($item) => $item->ingredient_id === $ingredientId && $item->unit_id === $unitId);
    }

    private function baseQuantity(array $group, int $ingredientId, int $unitId, float $quantity, Unit $unit): float
    {
        $existingItem = collect($group['existing_recipe']?->items ?? [])
            ->first(fn ($item) => $item->ingredient_id === $ingredientId
                && $item->unit_id === $unitId
                && $this->quantitySignature($item->quantity) === $this->quantitySignature($quantity));

        return $existingItem
            ? (float) $existingItem->base_quantity
            : $unit->toBase($quantity);
    }

    private function addIssue(array &$group, $row, string $message): void
    {
        $key = $row . '|' . $message;
        if (isset($group['issue_keys'][$key])) {
            return;
        }

        $group['issue_keys'][$key] = true;
        $group['issues'][] = ['row' => $row, 'message' => $message];
    }

    private function value(array $row, string $key): string
    {
        return trim((string) ($row[$key] ?? ''));
    }

    private function positiveInteger($value): ?int
    {
        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }

    private function isBlankRow(...$values): bool
    {
        foreach ($values as $value) {
            if ($value !== null && $value !== '') {
                return false;
            }
        }

        return true;
    }

    private function normalise(string $value): string
    {
        return strtolower(trim((string) preg_replace('/\s+/', ' ', $value)));
    }

    private function quantitySignature($value): string
    {
        return number_format((float) $value, 6, '.', '');
    }
}
