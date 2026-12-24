<?php

namespace App\Services\Excel;

use App\Exceptions\UserFacingException;
use App\Models\Ingredient;
use App\Models\StockIn;
use App\Models\StockInItem;
use App\Models\Unit;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;

class HistoricStockInWorkbookService
{
    private function normalize(string $value): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $value)));
    }

    public function inspect(string $path): array
    {
        $book = IOFactory::load($path);
        $sheet = $book->getSheetByName('Data Entry');
        $expected = ['purchase_date', 'supplier', 'ingredient_name_or_id', 'unit_symbol', 'quantity', 'total_price_ngn', 'notes', 'supplier_invoice_reference'];
        if (!$sheet || array_map(fn ($cell) => trim((string) $cell), array_values($sheet->rangeToArray('A1:H1')[0])) !== $expected) {
            throw new UserFacingException('Please download and use the current historic Stock-In workbook. Older templates cannot be imported safely.');
        }
        $ingredients = Ingredient::with('baseUnit')->where('is_active', true)->get();
        $units = Unit::active()->forPurchase()->get();
        $items = [];
        $summary = ['total' => 0, 'create' => 0, 'update' => 0, 'unchanged' => 0, 'error' => 0];
        $groups = [];
        foreach ($sheet->rangeToArray('A2:H' . max(2, $sheet->getHighestDataRow()), null, false, false) as $index => $values) {
            $row = $index + 2;
            $values = array_map(fn ($value) => trim((string) ($value ?? '')), $values);
            if (implode('', $values) === '') continue;
            [$date, $supplier, $ingredientName, $unitSymbol, $quantity, $price, $note, $invoice] = $values;
            $summary['total']++;
            $error = null;
            $parsedDate = null;
            try {
                $parsedDate = is_numeric($date) ? Carbon::instance(Date::excelToDateTimeObject((float) $date)) : Carbon::createFromFormat('!Y-m-d', $date);
                if (!$parsedDate || (!is_numeric($date) && $parsedDate->format('Y-m-d') !== $date) || $parsedDate->isFuture()) $parsedDate = null;
            } catch (\Throwable $e) {
                $parsedDate = null;
            }
            $matches = $ingredients->filter(fn ($ingredient) => ctype_digit($ingredientName) ? $ingredient->id === (int) $ingredientName : $this->normalize($ingredient->name) === $this->normalize($ingredientName));
            $ingredient = $matches->count() === 1 ? $matches->first() : null;
            $unitMatches = $units->filter(fn ($unit) => $this->normalize($unit->symbol) === $this->normalize($unitSymbol) && $ingredient && $ingredient->baseUnit && $unit->unit_type === $ingredient->baseUnit->unit_type);
            $unit = $unitMatches->count() === 1 ? $unitMatches->first() : null;
            $key = hash('sha256', json_encode([$this->normalize($supplier), $this->normalize($invoice)], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            if (!$parsedDate) $error = 'Enter a valid purchase date in YYYY-MM-DD format, not a future date.';
            elseif ($supplier === '' || $invoice === '' || mb_strlen($supplier) > 255 || mb_strlen($invoice) > 120) $error = 'Enter a supplier and supplier invoice reference.';
            elseif (!$ingredient) $error = 'Choose an existing active ingredient from the reference sheet.';
            elseif (!$unit || $unit->base_multiplier <= 0) $error = 'Choose an active purchase unit compatible with this ingredient.';
            elseif (!is_numeric($quantity) || !is_finite((float) $quantity) || (float) $quantity <= 0 || !is_numeric($price) || !is_finite((float) $price) || (float) $price < 0) $error = 'Enter a positive quantity and a total cost of zero or more.';
            elseif ((float) $quantity >= 1000000000 || abs((float) $quantity - round((float) $quantity, 3)) > 0.0000001 || $unit->toBase((float) $quantity) >= 1000000000 || abs($unit->toBase((float) $quantity) - round($unit->toBase((float) $quantity), 3)) > 0.0000001 || (float) $price >= 1000000000000 || abs((float) $price - round((float) $price, 2)) > 0.0000001 || ((float) $price / (float) $quantity) >= 10000000000) $error = 'The quantity or cost is too large or has too many decimal places.';
            elseif (StockIn::withTrashed()->where('source_document_key', $key)->exists()) $error = 'This supplier invoice was already imported.';
            elseif (isset($groups[$key]) && ($groups[$key]['date'] !== $parsedDate->toDateString() || $groups[$key]['note'] !== $note)) $error = 'Lines for the same supplier invoice must have the same purchase date and notes.';
            if ($parsedDate && !isset($groups[$key])) $groups[$key] = ['date' => $parsedDate->toDateString(), 'note' => $note];
            $action = $error ? 'error' : 'create';
            $summary[$action]++;
            $items[] = [
                'identifier' => $ingredientName ?: 'Missing ingredient', 'excel_row' => $row, 'action' => $action,
                'error' => $error ? "Row {$row}: {$error}" : null,
                'details' => 'Historic purchase record only; current stock and cost will not change.',
                'diffs' => $error ? [] : [
                    ['field' => 'Supplier invoice', 'old' => '-', 'new' => $supplier . ' / ' . $invoice],
                    ['field' => 'Purchase date', 'old' => '-', 'new' => $parsedDate->toDateString()],
                    ['field' => 'Quantity', 'old' => '-', 'new' => $quantity . ' ' . $unitSymbol],
                    ['field' => 'Total cost', 'old' => '-', 'new' => $price],
                ],
                '_supplier' => $supplier, '_invoice' => $invoice, '_key' => $key, '_date' => $parsedDate?->toDateString(),
                '_note' => $note, '_ingredient_id' => $ingredient?->id, '_unit_id' => $unit?->id,
                '_quantity' => (float) $quantity, '_price' => (float) $price,
                '_base_quantity' => $unit ? $unit->toBase((float) $quantity) : 0,
            ];
        }
        return compact('summary', 'items');
    }

    public function apply(array $analysis, ?int $adminId, ?int $staffId): void
    {
        if (($analysis['summary']['error'] ?? 0) > 0) throw new UserFacingException('Correct all workbook errors before applying the migration.');
        $groups = collect($analysis['items'])->groupBy('_key')->sortKeys();
        DB::transaction(function () use ($groups, $adminId, $staffId) {
            foreach ($groups as $key => $items) {
                $first = $items->first();
                if (StockIn::withTrashed()->where('source_document_key', $key)->exists()) throw new UserFacingException('A supplier invoice was already imported. Download a fresh workbook and review the migration.');
                foreach ($items as $item) {
                    $ingredient = Ingredient::with('baseUnit')->where('is_active', true)->find($item['_ingredient_id']);
                    $unit = Unit::active()->forPurchase()->find($item['_unit_id']);
                    if (!$ingredient || !$ingredient->baseUnit || !$unit || $unit->unit_type !== $ingredient->baseUnit->unit_type || abs($unit->toBase($item['_quantity']) - $item['_base_quantity']) > 0.000001) {
                        throw new UserFacingException('An ingredient or unit changed after preview. Please upload and review the workbook again.');
                    }
                }
                $stockIn = StockIn::create([
                    'reference' => 'STK-BULK-' . strtoupper(Str::random(8)), 'source_document_reference' => $first['_invoice'],
                    'source_document_key' => $key, 'purchase_date' => $first['_date'], 'supplier' => $first['_supplier'],
                    'note' => $first['_note'], 'created_by' => (string) ($adminId ?? $staffId), 'staff_id' => $staffId,
                ]);
                foreach ($items as $item) {
                    StockInItem::create([
                        'stock_in_id' => $stockIn->id, 'ingredient_id' => $item['_ingredient_id'], 'unit_id' => $item['_unit_id'],
                        'quantity' => $item['_quantity'], 'base_quantity' => $item['_base_quantity'],
                        'unit_price' => $item['_price'] / $item['_quantity'], 'total_price' => $item['_price'],
                    ]);
                }
            }
        });
    }
}
