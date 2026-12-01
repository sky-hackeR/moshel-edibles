<?php

namespace App\Exports\OpeningStock;

use App\Models\Ingredient;
use App\Models\Product;
use App\Exports\Common\ExcelStyleHelper;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class OpeningStockSystemLedgerSheet implements WithTitle, WithStyles
{
    public function title(): string
    {
        return 'Current Ledger Snapshot';
    }

    public function styles(Worksheet $sheet)
    {
        ExcelStyleHelper::applyTitleBanner($sheet, 'A1:F1', 'MOSHEL ERP — INVENTORY & PRODUCT LEDGER SNAPSHOT', 'As of ' . now()->format('d M Y H:i:s'));

        $headers = [
            'Item Type',
            'Item ID',
            'Item Name',
            'Unit of Measure',
            'Current System Stock',
            'Current Unit Cost (₦)',
        ];

        $sheet->fromArray($headers, null, 'A3');
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A3:F3');

        $rowNum = 4;

        // 1. Finished Products
        $products = Product::where('is_active', true)->orderBy('name', 'asc')->get();
        foreach ($products as $p) {
            $sheet->setCellValue("A{$rowNum}", 'product');
            $sheet->setCellValue("B{$rowNum}", $p->id);
            $sheet->setCellValue("C{$rowNum}", $p->name);
            $sheet->setCellValue("D{$rowNum}", $p->sales_unit);
            $sheet->setCellValue("E{$rowNum}", (float) $p->stock_on_hand);
            $sheet->setCellValue("F{$rowNum}", (float) $p->selling_price);
            $rowNum++;
        }

        // 2. Raw Ingredients
        $ingredients = Ingredient::with(['baseUnit', 'inventory'])->where('is_active', true)->orderBy('name', 'asc')->get();
        foreach ($ingredients as $ing) {
            $sheet->setCellValue("A{$rowNum}", 'ingredient');
            $sheet->setCellValue("B{$rowNum}", $ing->id);
            $sheet->setCellValue("C{$rowNum}", $ing->name);
            $sheet->setCellValue("D{$rowNum}", $ing->baseUnit->symbol ?? 'g');
            $sheet->setCellValue("E{$rowNum}", (float) ($ing->inventory->quantity ?? 0));
            $sheet->setCellValue("F{$rowNum}", (float) ($ing->inventory->average_cost ?? 0));
            $rowNum++;
        }

        ExcelStyleHelper::autoSizeColumns($sheet, 'A', 'F');
        return [];
    }
}
