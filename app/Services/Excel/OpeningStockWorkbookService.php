<?php

namespace App\Services\Excel;

use App\Exceptions\UserFacingException;
use App\Models\Ingredient;
use App\Models\Inventory;
use App\Models\OpeningStock;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;

class OpeningStockWorkbookService
{
    public function inspect(string $path): array
    {
        $workbook = IOFactory::load($path);
        $items = [];
        $summary = ['total' => 0, 'create' => 0, 'update' => 0, 'unchanged' => 0, 'error' => 0];
        $seen = [];

        foreach (['product' => 'Products - Stock Count', 'ingredient' => 'Ingredients - Stock Count'] as $type => $sheetName) {
            $sheet = $workbook->getSheetByName($sheetName);
            $idColumn = $type === 'product' ? 'F' : 'H';
            $countColumn = $type === 'product' ? 'C' : 'D';
            $snapshotColumn = $type === 'product' ? 'B' : 'C';
            $notesColumn = $type === 'product' ? 'D' : 'F';
            $idHeader = $type === 'product' ? 'Product Internal ID' : 'Ingredient Internal ID';
            if (!$sheet || trim((string) $sheet->getCell($idColumn . '7')->getValue()) !== $idHeader) {
                throw new UserFacingException('This opening stock workbook is missing a required count sheet. Download a fresh workbook and enter your counts again.');
            }

            for ($row = 8; $row <= $sheet->getHighestDataRow(); $row++) {
                $name = trim((string) $sheet->getCell("A{$row}")->getValue());
                $id = trim((string) $sheet->getCell("{$idColumn}{$row}")->getValue());
                $count = trim((string) $sheet->getCell("{$countColumn}{$row}")->getValue());
                if ($name === '' && $id === '' && $count === '') {
                    continue;
                }
                $summary['total']++;
                $snapshot = trim((string) $sheet->getCell("{$snapshotColumn}{$row}")->getValue());
                $cost = $type === 'ingredient' ? trim((string) $sheet->getCell("E{$row}")->getValue()) : '';
                $snapshotCost = $type === 'ingredient' ? trim((string) $sheet->getCell("I{$row}")->getValue()) : '';
                $note = trim((string) $sheet->getCell("{$notesColumn}{$row}")->getValue());
                $model = ctype_digit($id) ? ($type === 'product'
                    ? Product::where('is_active', true)->find((int) $id)
                    : Ingredient::with(['inventory', 'baseUnit'])->where('is_active', true)->find((int) $id)) : null;
                $key = $type . ':' . $id;
                $error = null;
                if (!$model || $name !== $model->name) {
                    $error = 'The item does not match an active catalogue record. Download a fresh workbook.';
                } elseif (isset($seen[$key])) {
                    $error = 'This item appears more than once in the count.';
                } elseif (!is_numeric($snapshot) || (float) $snapshot < 0 || !is_numeric($count) || (float) $count < 0 || !is_finite((float) $count)) {
                    $error = 'Enter a valid physical count of zero or more.';
                } elseif ($cost !== '' && (!is_numeric($cost) || (float) $cost < 0 || !is_finite((float) $cost))) {
                    $error = 'Enter a valid unit cost of zero or more.';
                } elseif ($type === 'ingredient' && (!is_numeric($snapshotCost) || trim((string) $sheet->getCell("B{$row}")->getValue()) !== ($model->baseUnit->symbol ?? 'unit'))) {
                    $error = 'The ingredient unit or original cost is missing or has changed. Download a fresh workbook.';
                } elseif ($type === 'product' && trim((string) $sheet->getCell("G{$row}")->getValue()) !== $model->sales_unit_singular) {
                    $error = 'The sales unit has changed. Download a fresh workbook.';
                } elseif (($type === 'product' && ((float) $count >= 10000000000000 || abs((float) $count - round((float) $count, 2)) > 0.0000001))
                    || ($type === 'ingredient' && ((float) $count >= 1000000000 || abs((float) $count - round((float) $count, 3)) > 0.0000001))
                    || ($cost !== '' && ((float) $cost >= 100000000 || abs((float) $cost - round((float) $cost, 4)) > 0.00000001))) {
                    $error = 'The quantity or cost is too large or has too many decimal places.';
                } elseif (mb_strlen($note) > 1000) {
                    $error = 'The count note is too long.';
                }
                $seen[$key] = true;
                $current = $model ? (float) ($type === 'product' ? $model->stock_on_hand : ($model->inventory->quantity ?? 0)) : 0;
                if (!$error && abs($current - (float) $snapshot) > 0.00001) {
                    $error = 'Stock has changed since this workbook was downloaded. Download a fresh workbook and recount this item.';
                }
                $currentCost = $type === 'ingredient' && $model ? (float) ($model->inventory->average_cost ?? 0) : null;
                if (!$error && $type === 'ingredient' && abs($currentCost - (float) $snapshotCost) > 0.0000005) {
                    $error = 'The ingredient cost changed since this workbook was downloaded. Download a fresh workbook and review the count.';
                }
                $changed = !$error && (abs($current - (float) $count) > 0.00001 || ($cost !== '' && abs($currentCost - (float) $cost) > 0.0000005));
                $action = $error ? 'error' : ($changed ? 'update' : 'unchanged');
                $summary[$action]++;
                $items[] = [
                    'identifier' => ucfirst($type) . ': ' . ($name ?: 'Missing item'),
                    'excel_row' => $row,
                    'action' => $action,
                    'error' => $error ? "{$sheetName}, row {$row}: {$error}" : null,
                    'details' => $changed ? 'The recorded balance will be adjusted to the verified physical count.' : 'No stock change.',
                    'diffs' => $changed ? array_values(array_filter([
                        ['field' => 'Physical quantity', 'old' => (string) $current, 'new' => $count],
                        $type === 'ingredient' && $cost !== '' && abs($currentCost - (float) $cost) > 0.0000005 ? ['field' => 'Cost per base unit', 'old' => (string) $currentCost, 'new' => $cost] : null,
                    ])) : [],
                    '_type' => $type, '_id' => (int) $id, '_snapshot' => (float) $snapshot,
                    '_count' => (float) $count, '_cost' => $cost === '' ? null : (float) $cost,
                    '_original_cost' => $currentCost, '_note' => $note,
                ];
            }
        }

        return compact('summary', 'items');
    }

    public function apply(array $analysis, ?int $adminId, ?int $staffId): void
    {
        if (($analysis['summary']['error'] ?? 0) > 0) {
            throw new UserFacingException('Please correct all workbook errors before applying the count.');
        }
        $items = collect($analysis['items'])->where('action', 'update')->sortBy(fn ($item) => $item['_type'] . ':' . str_pad((string) $item['_id'], 12, '0', STR_PAD_LEFT));
        DB::transaction(function () use ($items, $adminId, $staffId) {
            foreach ($items as $item) {
                if ($item['_type'] === 'product') {
                    $product = Product::where('is_active', true)->lockForUpdate()->find($item['_id']);
                    if (!$product || abs((float) $product->stock_on_hand - $item['_snapshot']) > 0.00001) {
                        throw new UserFacingException('Stock changed after preview. Download a fresh workbook and review the count again.');
                    }
                    $product->update(['stock_on_hand' => $item['_count']]);
                    $cost = null;
                } else {
                    $ingredient = Ingredient::where('is_active', true)->lockForUpdate()->find($item['_id']);
                    if (!$ingredient) {
                        throw new UserFacingException('An ingredient changed after preview. Download a fresh workbook and review the count again.');
                    }
                    $inventory = Inventory::where('ingredient_id', $ingredient->id)->lockForUpdate()->first();
                    if (abs((float) ($inventory->quantity ?? 0) - $item['_snapshot']) > 0.00001 || abs((float) ($inventory->average_cost ?? 0) - $item['_original_cost']) > 0.0000005) {
                        throw new UserFacingException('Stock or cost changed after preview. Download a fresh workbook and review the count again.');
                    }
                    if (!$inventory) {
                        $inventory = Inventory::create(['ingredient_id' => $ingredient->id, 'quantity' => 0, 'average_cost' => 0]);
                    }
                    $cost = $item['_cost'] ?? (float) $inventory->average_cost;
                    $inventory->update(['quantity' => $item['_count'], 'average_cost' => $cost]);
                }
                OpeningStock::create([
                    'item_type' => $item['_type'],
                    'product_id' => $item['_type'] === 'product' ? $item['_id'] : null,
                    'ingredient_id' => $item['_type'] === 'ingredient' ? $item['_id'] : null,
                    'quantity' => $item['_count'], 'average_cost' => $cost,
                    'reason' => ($item['_note'] ?: 'Formal physical stock count') . ' (Previous balance: ' . $item['_snapshot'] . ')',
                    'admin_id' => $adminId, 'staff_id' => $staffId,
                ]);
            }
        });
    }
}
