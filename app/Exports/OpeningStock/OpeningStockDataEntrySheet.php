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
        ExcelStyleHelper::setTabColor($sheet, ExcelStyleHelper::TAB_ENTRY);
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A1:E1', ExcelStyleHelper::COLOR_HEADER_BG);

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

        $lastRow = max(2, $rowNum - 1);
        ExcelStyleHelper::applyDataTableStyle($sheet, 2, $lastRow, 'A', 'E', true);
        $sheet->getStyle("A2:A{$lastRow}")->getAlignment()->setHorizontal('center');
        ExcelStyleHelper::applyNumberFormat($sheet, "C2:C{$lastRow}", 2);
        ExcelStyleHelper::applyCurrencyFormat($sheet, "D2:D{$lastRow}");

        $sheet->freezePane('A2');
        $sheet->setAutoFilter("A1:E{$lastRow}");
        $sheet->getColumnDimension('A')->setWidth(15);
        $sheet->getColumnDimension('B')->setWidth(32);
        $sheet->getColumnDimension('C')->setWidth(24);
        $sheet->getColumnDimension('D')->setWidth(18);
        $sheet->getColumnDimension('E')->setWidth(30);

        ExcelStyleHelper::configurePrintSetup($sheet, true, 1);

        return [];
    }
}
