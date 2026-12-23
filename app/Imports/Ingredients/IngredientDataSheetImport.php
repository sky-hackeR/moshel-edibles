<?php

namespace App\Imports\Ingredients;

use App\Exceptions\UserFacingException;
use App\Models\Ingredient;
use App\Models\Inventory;
use App\Models\Unit;
use App\Services\Excel\IngredientDeletionEvaluator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class IngredientDataSheetImport implements ToCollection, WithHeadingRow
{
    public int $createdCount = 0;
    public int $updatedCount = 0;
    public int $restoredCount = 0;
    public int $deletedCount = 0;
    public int $unchangedCount = 0;
    public int $skippedCount = 0;
    public array $errorsList = [];

    public function collection(Collection $rows)
    {
        $unitsBySymbol = Unit::all()->keyBy(fn($item) => strtolower(trim($item->symbol)));
        $unitsByName   = Unit::all()->keyBy(fn($item) => strtolower(trim($item->name)));
        $evaluator     = new IngredientDeletionEvaluator();

        DB::transaction(function () use ($rows, $unitsBySymbol, $unitsByName, $evaluator) {
            $seenNames      = [];
            $seenIds        = [];
            $blockingErrors = [];

            foreach ($rows as $index => $row) {
                $excelRow     = $index + 2;
                $rawAction    = strtoupper(trim((string) ($row['action'] ?? '')));
                $name         = trim((string) ($row['ingredient_name'] ?? ''));
                $rawUnit      = trim((string) ($row['base_unit'] ?? $row['base_unit_symbol'] ?? ''));
                $rawReorder   = str_replace(',', '', trim((string) ($row['reorder_level'] ?? '')));
                $rawStatus    = trim((string) ($row['status'] ?? $row['is_active'] ?? ''));
                $rawStockInfo = trim((string) ($row['current_stock_info'] ?? ''));
                $idRaw        = trim((string) ($row['internal_id'] ?? $row['id'] ?? ''));
                $id           = is_numeric($idRaw) && (int) $idRaw > 0 ? (int) $idRaw : null;

                // Skip completely blank template rows
                if ($rawAction === '' && $name === '' && $rawUnit === '' && $rawReorder === '' && $rawStatus === '' && $rawStockInfo === '' && $id === null) {
                    $this->skippedCount++;
                    continue;
                }

                if (!in_array($rawAction, ['', 'NEW', 'UPDATE', 'DELETE', 'KEEP', 'RESTORE'], true)) {
                    $blockingErrors[] = "Row {$excelRow}: Unsupported Action '{$rawAction}'.";
                    continue;
                }

                if ($id !== null) {
                    if (isset($seenIds[$id])) {
                        $blockingErrors[] = "Row {$excelRow}: Conflicting duplicate Internal ID #{$id} (also on Row {$seenIds[$id]}).";
                        continue;
                    }
                    $seenIds[$id] = $excelRow;
                }

                // Handle explicit DELETE
                if ($rawAction === 'DELETE') {
                    if ($id === null) {
                        $blockingErrors[] = "Row {$excelRow}: Missing Internal ID for DELETE.";
                        continue;
                    }

                    $ingredient = Ingredient::withTrashed()->find($id);
                    if (!$ingredient) {
                        $blockingErrors[] = "Row {$excelRow}: Internal ID #{$id} not found for deletion.";
                        continue;
                    }
                    if ($ingredient->deleted_at !== null) {
                        $blockingErrors[] = "Row {$excelRow}: Ingredient '{$ingredient->name}' is already deleted.";
                        continue;
                    }

                    // Re-evaluate deletion dependencies against live DB state
                    $eval = $evaluator->evaluate($ingredient);
                    if (!$eval['eligible']) {
                        $blockingErrors[] = "Row {$excelRow} ({$ingredient->name}): Deletion blocked — " . implode('; ', $eval['reasons']) . '.';
                        continue;
                    }

                    $ingredient->inventory()->where('quantity', '<=', 0)->delete();
                    $ingredient->delete();
                    $this->deletedCount++;
                    continue;
                }

                // Validate non-delete rows
                $validator = Validator::make([
                    'ingredient_name' => $name,
                    'base_unit'       => $rawUnit,
                    'reorder_level'   => $rawReorder !== '' ? $rawReorder : null,
                ], [
                    'ingredient_name' => 'required|string|max:190',
                    'base_unit'       => 'required|string',
                    'reorder_level'   => 'nullable|numeric|min:0',
                ]);

                if ($validator->fails()) {
                    $blockingErrors[] = "Row {$excelRow}: " . $validator->errors()->first();
                    continue;
                }

                if ($rawAction === 'NEW' && $id !== null) {
                    $blockingErrors[] = "Row {$excelRow}: Action 'NEW' cannot be used with existing Internal ID #{$id}.";
                    continue;
                }
                if ($rawAction === 'UPDATE' && $id === null) {
                    $blockingErrors[] = "Row {$excelRow}: Missing Internal ID for UPDATE.";
                    continue;
                }
                if ($rawAction === 'KEEP' && $id === null) {
                    $blockingErrors[] = "Row {$excelRow}: Action 'KEEP' requires an existing Internal ID.";
                    continue;
                }

                $unitKey = strtolower($rawUnit);
                $unit    = $unitsBySymbol->get($unitKey) ?? $unitsByName->get($unitKey);

                if (!$unit) {
                    $blockingErrors[] = "Row {$excelRow}: Base Unit '{$rawUnit}' not recognized.";
                    continue;
                }

                // Guard against duplicate names within the same sheet
                $normName = preg_replace('/[^a-z0-9\s]/', ' ', strtolower($name));
                $normName = preg_replace('/\s+/', ' ', trim($normName));
                if (isset($seenNames[$normName])) {
                    $blockingErrors[] = "Row {$excelRow}: Duplicate ingredient name '{$name}' (also on Row {$seenNames[$normName]}).";
                    continue;
                }
                $seenNames[$normName] = $excelRow;

                $reorder   = $rawReorder !== '' ? round((float) $rawReorder, 3) : null;
                $statusVal = $rawStatus !== '' ? $rawStatus : 'Active';
                $isActive  = in_array(strtolower($statusVal), ['1', 'true', 'yes', 'y', 'active'], true);
                $slug      = Str::slug($name);

                $ingredient = null;
                if ($id !== null) {
                    $ingredient = Ingredient::withTrashed()->find($id);
                    if (!$ingredient) {
                        $blockingErrors[] = "Row {$excelRow}: Internal ID #{$id} not found.";
                        continue;
                    }
                    if ($ingredient->deleted_at !== null && $rawAction !== 'RESTORE') {
                        $blockingErrors[] = "Row {$excelRow}: Ingredient '{$ingredient->name}' is deleted and cannot be updated.";
                        continue;
                    }
                } elseif ($rawAction === 'RESTORE') {
                    $ingredient = Ingredient::onlyTrashed()
                        ->get()
                        ->first(function ($item) use ($normName, $name) {
                            $itemNorm = preg_replace('/\s+/', ' ', trim(preg_replace('/[^a-z0-9\s]/', ' ', strtolower($item->name))));
                            return $itemNorm === $normName || strtolower(trim($item->name)) === strtolower($name);
                        });
                } else {
                    $ingredient = Ingredient::whereRaw('LOWER(name) = ?', [strtolower($name)])
                        ->orWhere('slug', $slug)
                        ->first();
                }

                if ($rawAction === 'RESTORE') {
                    if (!$ingredient || $ingredient->deleted_at === null) {
                        $blockingErrors[] = "Row {$excelRow}: No archived ingredient matching '{$name}' was found to restore.";
                        continue;
                    }

                    $conflict = Ingredient::withTrashed()
                        ->where('id', '!=', $ingredient->id)
                        ->where(function ($q) use ($name, $slug) {
                            $q->whereRaw('LOWER(name) = ?', [strtolower($name)])
                              ->orWhere('slug', $slug);
                        })
                        ->first();

                    if ($conflict) {
                        $blockingErrors[] = "Row {$excelRow}: Cannot restore '{$ingredient->name}' as '{$name}' — another record already uses that name.";
                        continue;
                    }

                    $ingredient->restore();
                    $ingredient->update([
                        'name'          => $name,
                        'slug'          => $slug,
                        'base_unit_id'  => $unit->id,
                        'reorder_level' => $reorder,
                        'is_active'     => $isActive,
                    ]);

                    $existingInventory = Inventory::withTrashed()
                        ->where('ingredient_id', $ingredient->id)
                        ->first();
                    if ($existingInventory) {
                        if ($existingInventory->deleted_at !== null) {
                            $existingInventory->restore();
                        }
                    } else {
                        Inventory::create([
                            'ingredient_id' => $ingredient->id,
                            'quantity'      => 0,
                            'average_cost'  => 0,
                        ]);
                    }

                    $this->restoredCount++;
                    continue;
                }

                if ($ingredient) {
                    $conflict = Ingredient::withTrashed()
                        ->where('id', '!=', $ingredient->id)
                        ->where(function ($q) use ($name, $slug) {
                            $q->whereRaw('LOWER(name) = ?', [strtolower($name)])
                              ->orWhere('slug', $slug);
                        })
                        ->first();

                    if ($conflict) {
                        $blockingErrors[] = "Row {$excelRow}: Cannot rename '{$ingredient->name}' to '{$name}' — another record already uses that name.";
                        continue;
                    }

                    $oldReorder = $ingredient->reorder_level !== null ? round((float) $ingredient->reorder_level, 3) : null;
                    $hasChanges = ($ingredient->name !== $name)
                        || ((int) $ingredient->base_unit_id !== (int) $unit->id)
                        || ($oldReorder !== $reorder)
                        || ((bool) $ingredient->is_active !== $isActive);

                    if (!$hasChanges) {
                        $this->unchangedCount++;
                        continue;
                    }

                    $ingredient->update([
                        'name'          => $name,
                        'slug'          => $slug,
                        'base_unit_id'  => $unit->id,
                        'reorder_level' => $reorder,
                        'is_active'     => $isActive,
                    ]);
                    $this->updatedCount++;
                } else {
                    $trashedExact = Ingredient::withTrashed()
                        ->whereRaw('LOWER(name) = ?', [strtolower($name)])
                        ->first();
                    if ($trashedExact) {
                        $blockingErrors[] = "Row {$excelRow}: Ingredient '{$trashedExact->name}' exists in deleted records and cannot be recreated with the same exact name.";
                        continue;
                    }

                    if (Ingredient::withTrashed()->where('slug', $slug)->exists()) {
                        $slug = $slug . '-' . Str::lower(Str::random(4));
                    }

                    $ingredient = Ingredient::create([
                        'name'          => $name,
                        'slug'          => $slug,
                        'base_unit_id'  => $unit->id,
                        'reorder_level' => $reorder,
                        'is_active'     => $isActive,
                    ]);

                    $existingInventory = Inventory::withTrashed()
                        ->where('ingredient_id', $ingredient->id)
                        ->first();
                    if ($existingInventory) {
                        if ($existingInventory->deleted_at !== null) {
                            $existingInventory->restore();
                        }
                    } else {
                        Inventory::create([
                            'ingredient_id' => $ingredient->id,
                            'quantity'      => 0,
                            'average_cost'  => 0,
                        ]);
                    }

                    $this->createdCount++;
                }
            }

            if (!empty($blockingErrors)) {
                $this->errorsList = $blockingErrors;
                throw new UserFacingException(implode(' | ', array_slice($blockingErrors, 0, 5)));
            }
        });
    }
}
