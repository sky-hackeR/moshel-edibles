<?php

namespace App\Imports\OpeningStock;

use App\Models\Ingredient;
use App\Models\Inventory;
use App\Models\OpeningStock;
use App\Models\Product;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithValidation;

class OpeningStockDataSheetImport implements ToCollection, WithHeadingRow, WithValidation
{
    public int $productsReconciled = 0;
    public int $ingredientsReconciled = 0;
    public array $errorsList = [];

    public function rules(): array
    {
        return [
            '*.item_type'                 => 'required|string',
            '*.item_name_or_id'           => 'required',
            '*.counted_physical_quantity' => 'required|numeric|min:0',
            '*.unit_cost_ngn'             => 'nullable|numeric|min:0',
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

        $adminId = auth()->id() ?? 1;

        DB::transaction(function () use ($rows, $productsByName, $productsById, $ingredientsByName, $ingredientsById, $adminId) {
            foreach ($rows as $index => $row) {
                $rowNum = $index + 2;

                $type = strtolower(trim($row['item_type'] ?? ''));
                $itemKey = trim($row['item_name_or_id'] ?? '');

                if (empty($itemKey) || !in_array($type, ['product', 'ingredient'], true)) {
                    continue;
                }

                $countedQty = (float) ($row['counted_physical_quantity'] ?? 0);
                $unitCost = isset($row['unit_cost_ngn']) && is_numeric($row['unit_cost_ngn'])
                    ? (float) $row['unit_cost_ngn']
                    : null;
                $reason = trim($row['reason_or_notes'] ?? 'Excel Bulk Stock Reconciliation');

                if ($type === 'product') {
                    $product = null;
                    if (is_numeric($itemKey)) {
                        $product = $productsById->get((int) $itemKey);
                    }
                    if (!$product) {
                        $product = $productsByName->get(strtolower($itemKey));
                    }

                    if (!$product) {
                        $this->errorsList[] = "Row {$rowNum}: Product '{$itemKey}' not found.";
                        continue;
                    }

                    $product->update(['stock_on_hand' => $countedQty]);

                    OpeningStock::create([
                        'item_type'    => 'product',
                        'product_id'   => $product->id,
                        'quantity'     => $countedQty,
                        'average_cost' => $unitCost ?? $product->selling_price,
                        'reason'       => $reason,
                        'admin_id'     => $adminId,
                    ]);

                    $this->productsReconciled++;
                } elseif ($type === 'ingredient') {
                    $ingredient = null;
                    if (is_numeric($itemKey)) {
                        $ingredient = $ingredientsById->get((int) $itemKey);
                    }
                    if (!$ingredient) {
                        $ingredient = $ingredientsByName->get(strtolower($itemKey));
                    }

                    if (!$ingredient) {
                        $this->errorsList[] = "Row {$rowNum}: Ingredient '{$itemKey}' not found.";
                        continue;
                    }

                    $inventory = Inventory::lockForUpdate()->firstOrCreate(
                        ['ingredient_id' => $ingredient->id],
                        ['quantity' => 0, 'average_cost' => 0]
                    );

                    $updatePayload = ['quantity' => $countedQty];
                    if ($unitCost !== null && $unitCost >= 0) {
                        $updatePayload['average_cost'] = $unitCost;
                    }

                    $inventory->update($updatePayload);

                    OpeningStock::create([
                        'item_type'     => 'ingredient',
                        'ingredient_id' => $ingredient->id,
                        'quantity'      => $countedQty,
                        'average_cost'  => $unitCost ?? $inventory->average_cost,
                        'reason'        => $reason,
                        'admin_id'      => $adminId,
                    ]);

                    $this->ingredientsReconciled++;
                }
            }
        });
    }
}
