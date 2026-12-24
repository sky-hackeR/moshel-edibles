<?php

namespace App\Exports\Recipes;

use App\Models\Ingredient;
use App\Exports\Common\ExcelStyleHelper;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class RecipeIngredientsLookupSheet implements WithTitle, WithStyles
{
    public function title(): string
    {
        return 'Ingredients Reference';
    }

    public function styles(Worksheet $sheet)
    {
        ExcelStyleHelper::setTabColor($sheet, ExcelStyleHelper::TAB_REFERENCE);
        ExcelStyleHelper::applyTitleBanner($sheet, 'A1:E1', 'MOSHEL ERP — ACTIVE INGREDIENTS REFERENCE', 'Recipes may use only these approved ingredients');

        $headers = [
            'Ref',
            'Ingredient Name (Exact)',
            'Base Unit',
            'Current Stock',
            'Status',
        ];

        $sheet->fromArray($headers, null, 'A3');
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A3:E3');

        $ingredients = Ingredient::with(['baseUnit', 'inventory'])->where('is_active', true)->orderBy('name', 'asc')->get();
        $rowNum = 4;
        foreach ($ingredients as $ing) {
            $sheet->setCellValue("A{$rowNum}", $ing->id);
            $sheet->setCellValue("B{$rowNum}", $ing->name);
            $sheet->setCellValue("C{$rowNum}", $ing->baseUnit->symbol ?? 'g');
            $sheet->setCellValue("D{$rowNum}", (float) ($ing->inventory->quantity ?? 0));
            $sheet->setCellValue("E{$rowNum}", $ing->is_active ? 'ACTIVE' : 'INACTIVE');
            $rowNum++;
        }

        $lastRow = $rowNum - 1;
        if ($lastRow >= 4) {
            ExcelStyleHelper::applyDataTableStyle($sheet, 4, $lastRow, 'A', 'E', true);
            $sheet->getStyle("A4:A{$lastRow}")->getAlignment()->setHorizontal('center');
            $sheet->getStyle("C4:C{$lastRow}")->getAlignment()->setHorizontal('center');
            $sheet->getStyle("E4:E{$lastRow}")->getAlignment()->setHorizontal('center');
            ExcelStyleHelper::applyNumberFormat($sheet, "D4:D{$lastRow}", 2);
        }

        $sheet->freezePane('A4');
        $sheet->setAutoFilter("A3:E" . max(4, $lastRow));
        ExcelStyleHelper::autoSizeColumns($sheet, 'A', 'E');
        ExcelStyleHelper::configurePrintSetup($sheet, true, 3);
        $sheet->getProtection()->setSheet(true);

        return [];
    }
}
