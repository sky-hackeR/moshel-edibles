<?php

namespace App\Imports\Ingredients;

use App\Models\Ingredient;
use App\Models\Inventory;
use App\Models\Unit;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithValidation;

class IngredientDataSheetImport implements ToCollection, WithHeadingRow, WithValidation
{
    public int $createdCount = 0;
    public int $updatedCount = 0;
    public int $skippedCount = 0;
    public array $errorsList = [];

    public function rules(): array
    {
        return [
            '*.ingredient_name'   => 'required|string|max:190',
            '*.base_unit_symbol'  => 'required|string',
            '*.reorder_level'     => 'nullable|numeric|min:0',
            '*.is_active'         => 'nullable',
        ];
    }

    public function collection(Collection $rows)
    {
        $unitsCache = Unit::all()->keyBy(function ($item) {
            return strtolower(trim($item->symbol));
        });

        DB::transaction(function () use ($rows, $unitsCache) {
            foreach ($rows as $index => $row) {
                $name = trim($row['ingredient_name'] ?? '');
                if (empty($name)) {
                    $this->skippedCount++;
                    continue;
                }

                $symbolKey = strtolower(trim($row['base_unit_symbol'] ?? ''));
                $unit = $unitsCache->get($symbolKey);

                if (!$unit) {
                    // Try by unit name fallback
                    $unit = Unit::whereRaw('LOWER(name) = ?', [$symbolKey])->first();
                }

                if (!$unit) {
                    $this->errorsList[] = "Row " . ($index + 2) . ": Unit symbol '{$row['base_unit_symbol']}' not recognized.";
                    continue;
                }

                $id = !empty($row['id']) ? (int) $row['id'] : null;
                $reorder = isset($row['reorder_level']) && is_numeric($row['reorder_level']) ? (float) $row['reorder_level'] : null;
                
                $rawActive = $row['is_active'] ?? 1;
                $isActive = in_array(strtolower((string) $rawActive), ['1', 'true', 'yes', 'y', 'active'], true);

                $ingredient = null;
                if ($id) {
                    $ingredient = Ingredient::find($id);
                }

                if ($ingredient) {
                    $ingredient->update([
                        'name'          => $name,
                        'slug'          => Str::slug($name),
                        'base_unit_id'  => $unit->id,
                        'reorder_level' => $reorder,
                        'is_active'     => $isActive,
                    ]);
                    $this->updatedCount++;
                } else {
                    $ingredient = Ingredient::create([
                        'name'          => $name,
                        'slug'          => Str::slug($name),
                        'base_unit_id'  => $unit->id,
                        'reorder_level' => $reorder,
                        'is_active'     => $isActive,
                    ]);

                    Inventory::firstOrCreate(
                        ['ingredient_id' => $ingredient->id],
                        ['quantity' => 0, 'average_cost' => 0]
                    );

                    $this->createdCount++;
                }
            }
        });
    }
}
