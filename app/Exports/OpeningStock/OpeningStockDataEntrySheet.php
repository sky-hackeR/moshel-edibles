<?php

namespace App\Exports\OpeningStock;

use App\Models\Ingredient;
use App\Models\Product;
use App\Exports\Common\ExcelStyleHelper;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class OpeningStockDataEntrySheet implements WithTitle, WithHeadings, WithStyles
{
    public function title(): string
    {
        return 'Data Entry';
    }

    public function headings(): array
    {
        return [
            'item_type',
            'item_name_or_id',
            'counted_physical_quantity',
            'unit_cost_ngn',
            'reason_or_notes',
        ];
    }

    public function styles(Worksheet $sheet)
    {
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A1:E1', ExcelStyleHelper::COLOR_HEADER_BG);

        // Pre-populate with items to audit
        $rowNum = 2;
        $products = Product::where('is_active', true)->orderBy('name', 'asc')->get();
        foreach ($products as $p) {
            $sheet->setCellValue("A{$rowNum}", 'product');
            $sheet->setCellValue("B{$rowNum}", $p->name);
            $sheet->setCellValue("C{$rowNum}", (float) $p->stock_on_hand);
            $sheet->setCellValue("D{$rowNum}", '');
            $sheet->setCellValue("E{$rowNum}", 'Physical Stock Audit');
            $rowNum++;
        }

        $ingredients = Ingredient::with(['baseUnit', 'inventory'])->where('is_active', true)->orderBy('name', 'asc')->get();
        foreach ($ingredients as $ing) {
            $sheet->setCellValue("A{$rowNum}", 'ingredient');
            $sheet->setCellValue("B{$rowNum}", $ing->name);
            $sheet->setCellValue("C{$rowNum}", (float) ($ing->inventory->quantity ?? 0));
            $sheet->setCellValue("D{$rowNum}", (float) ($ing->inventory->average_cost ?? 0));
            $sheet->setCellValue("E{$rowNum}", 'Physical Stock Audit');
            $rowNum++;
        }

        ExcelStyleHelper::autoSizeColumns($sheet, 'A', 'E');
        return [];
    }
}
