<?php

namespace App\Imports\StockIn;

use App\Models\Ingredient;
use App\Models\Inventory;
use App\Models\StockIn;
use App\Models\StockInItem;
use App\Models\Unit;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithValidation;

class StockInDataSheetImport implements ToCollection, WithHeadingRow, WithValidation
{
    public int $vouchersCreated = 0;
    public int $itemsImported = 0;
    public float $totalExpenditure = 0.0;
    public array $errorsList = [];

    public function rules(): array
    {
        return [
            '*.purchase_date'          => 'required',
            '*.ingredient_name_or_id'  => 'required',
            '*.unit_symbol'            => 'required',
            '*.quantity'               => 'required|numeric|min:0.0001',
            '*.total_price_ngn'        => 'required|numeric|min:0',
        ];
    }

    public function collection(Collection $rows)
    {
        // Cache lookups
        $ingredientsByName = Ingredient::all()->keyBy(function ($i) {
            return strtolower(trim($i->name));
        });
        $ingredientsById = Ingredient::all()->keyBy('id');

        $unitsBySymbol = Unit::all()->keyBy(function ($u) {
            return strtolower(trim($u->symbol));
        });

        // Group rows by Date + Supplier
        $grouped = [];

        foreach ($rows as $index => $row) {
            $rowNum = $index + 2;

            // Skip sample placeholder if unchanged
            if (isset($row['supplier']) && trim($row['supplier']) === 'Sample Supplier Ltd' && (float) ($row['total_price_ngn'] ?? 0) === 65000.0) {
                continue;
            }

            $rawDate = trim($row['purchase_date'] ?? '');
            if (empty($rawDate) || empty($row['ingredient_name_or_id'])) {
                continue;
            }

            try {
                if (is_numeric($rawDate)) {
                    // Excel serialized date
                    $purchaseDate = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($rawDate)->format('Y-m-d');
                } else {
                    $purchaseDate = Carbon::parse($rawDate)->format('Y-m-d');
                }
            } catch (\Exception $e) {
                $purchaseDate = now()->format('Y-m-d');
            }

            $supplier = trim($row['supplier'] ?? 'General Supplier');
            $groupKey = $purchaseDate . '|' . strtolower($supplier);

            // Find ingredient
            $ingKey = trim($row['ingredient_name_or_id']);
            $ingredient = null;
            if (is_numeric($ingKey)) {
                $ingredient = $ingredientsById->get((int) $ingKey);
            }
            if (!$ingredient) {
                $ingredient = $ingredientsByName->get(strtolower($ingKey));
            }

            if (!$ingredient) {
                $this->errorsList[] = "Row {$rowNum}: Ingredient '{$ingKey}' was not found in your approved ingredients list.";
                continue;
            }

            // Find unit
            $unitSymbolKey = strtolower(trim($row['unit_symbol']));
            $unit = $unitsBySymbol->get($unitSymbolKey);

            if (!$unit) {
                $this->errorsList[] = "Row {$rowNum}: Unit '{$row['unit_symbol']}' was not found in your approved units list.";
                continue;
            }

            $grouped[$groupKey]['date'] = $purchaseDate;
            $grouped[$groupKey]['supplier'] = $supplier;
            $grouped[$groupKey]['note'] = trim($row['notes'] ?? 'Bulk Excel Import');
            $grouped[$groupKey]['items'][] = [
                'ingredient'  => $ingredient,
                'unit'        => $unit,
                'quantity'    => (float) $row['quantity'],
                'total_price' => (float) $row['total_price_ngn'],
            ];
        }

        DB::transaction(function () use ($grouped) {
            $userId = auth()->id() ?? 1;

            foreach ($grouped as $group) {
                if (empty($group['items'])) {
                    continue;
                }

                $stockIn = StockIn::create([
                    'reference'     => 'STK-BULK-' . strtoupper(Str::random(8)),
                    'purchase_date' => $group['date'],
                    'supplier'      => $group['supplier'],
                    'note'          => $group['note'],
                    'created_by'    => $userId,
                ]);

                $this->vouchersCreated++;

                foreach (collect($group['items'])->sortBy(fn ($item) => $item['ingredient']->id) as $itemData) {
                    $ingredient = $itemData['ingredient'];
                    $unit       = $itemData['unit'];
                    $qty        = $itemData['quantity'];
                    $totalPrice = $itemData['total_price'];

                    // Normalize to Base Truth
                    $baseQty = $unit->toBase($qty);
                    $unitPrice = $qty > 0 ? ($totalPrice / $qty) : 0;

                    StockInItem::create([
                        'stock_in_id'   => $stockIn->id,
                        'ingredient_id' => $ingredient->id,
                        'unit_id'       => $unit->id,
                        'quantity'      => $qty,
                        'unit_price'    => $unitPrice,
                        'total_price'   => $totalPrice,
                        'base_quantity' => $baseQty,
                    ]);

                    $inventory = Inventory::lockForUpdate()->firstOrCreate(
                        ['ingredient_id' => $ingredient->id],
                        ['quantity' => 0, 'average_cost' => 0]
                    );

                    $existingQty  = (float) $inventory->quantity;
                    $existingCost = (float) $inventory->average_cost;

                    $newTotalQty = $existingQty + $baseQty;
                    $weightedCost = $newTotalQty > 0
                        ? (($existingQty * $existingCost) + $totalPrice) / $newTotalQty
                        : $existingCost;

                    $inventory->update([
                        'quantity'     => $newTotalQty,
                        'average_cost' => $weightedCost,
                    ]);

                    $this->itemsImported++;
                    $this->totalExpenditure += $totalPrice;
                }
            }
        });
    }
}
