<?php

namespace App\Exports\StockIn;

use App\Models\Ingredient;
use App\Exports\Common\ExcelStyleHelper;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class StockInIngredientsLookupSheet implements WithTitle, WithStyles
{
    public function title(): string
    {
        return 'Ingredients Reference';
    }

    public function styles(Worksheet $sheet)
    {
        ExcelStyleHelper::setTabColor($sheet, ExcelStyleHelper::TAB_REFERENCE);
        ExcelStyleHelper::applyTitleBanner($sheet, 'A1:F1', 'MOSHEL ERP — ACTIVE INGREDIENTS REFERENCE', 'Copy exact names into Data Entry');

        $headers = [
            'Ref',
            'Ingredient Name (Exact)',
            'Base Unit',
            'Current Stock',
            'Current Avg Cost (₦)',
            'Status',
        ];

        $sheet->fromArray($headers, null, 'A3');
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A3:F3');

        $ingredients = Ingredient::with(['baseUnit', 'inventory'])->where('is_active', true)->orderBy('name', 'asc')->get();
        $rowNum = 4;
        foreach ($ingredients as $ing) {
            $sheet->setCellValue("A{$rowNum}", $ing->id);
            $sheet->setCellValue("B{$rowNum}", $ing->name);
            $sheet->setCellValue("C{$rowNum}", $ing->baseUnit->symbol ?? '-');
            $sheet->setCellValue("D{$rowNum}", (float) ($ing->inventory->quantity ?? 0));
            $sheet->setCellValue("E{$rowNum}", (float) ($ing->inventory->average_cost ?? 0));
            $sheet->setCellValue("F{$rowNum}", $ing->is_active ? 'ACTIVE' : 'INACTIVE');
            $rowNum++;
        }

        $lastRow = $rowNum - 1;
        if ($lastRow >= 4) {
            ExcelStyleHelper::applyDataTableStyle($sheet, 4, $lastRow, 'A', 'F', true);
            $sheet->getStyle("A4:A{$lastRow}")->getAlignment()->setHorizontal('center');
            $sheet->getStyle("C4:C{$lastRow}")->getAlignment()->setHorizontal('center');
            $sheet->getStyle("F4:F{$lastRow}")->getAlignment()->setHorizontal('center');
            ExcelStyleHelper::applyNumberFormat($sheet, "D4:D{$lastRow}", 2);
            ExcelStyleHelper::applyCurrencyFormat($sheet, "E4:E{$lastRow}");
        }

        $sheet->freezePane('A4');
        $sheet->setAutoFilter("A3:F" . max(4, $lastRow));
        ExcelStyleHelper::autoSizeColumns($sheet, 'A', 'F');
        ExcelStyleHelper::configurePrintSetup($sheet, true, 3);
        $sheet->getProtection()->setSheet(true);

        return [];
    }
}
