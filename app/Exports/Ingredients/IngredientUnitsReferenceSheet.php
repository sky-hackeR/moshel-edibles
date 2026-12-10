<?php

namespace App\Exports\Ingredients;

use App\Models\Unit;
use App\Exports\Common\ExcelStyleHelper;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class IngredientUnitsReferenceSheet implements WithTitle, WithStyles
{
    public function title(): string
    {
        return 'Units Reference';
    }

    public function styles(Worksheet $sheet)
    {
        ExcelStyleHelper::setTabColor($sheet, ExcelStyleHelper::TAB_REFERENCE);
        ExcelStyleHelper::applyTitleBanner($sheet, 'A1:F1', 'MOSHEL ERP — SUPPORTED MEASUREMENT UNITS', 'Powers the Base Unit dropdown in Data Entry');

        $headers = [
            'Ref',
            'Unit Name',
            'Unit Symbol',
            'Base Unit',
            'Multiplier',
            'Used For Purchase',
        ];

        $sheet->fromArray($headers, null, 'A3');
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A3:F3');

        $units = Unit::active()->whereColumn('symbol', 'base_unit')->orderBy('name', 'asc')->get();
        if ($units->isEmpty()) {
            $units = Unit::active()->orderBy('name', 'asc')->get();
        }

        $rowNum = 4;
        foreach ($units as $unit) {
            $sheet->setCellValue("A{$rowNum}", $unit->id);
            $sheet->setCellValue("B{$rowNum}", $unit->name);
            $sheet->setCellValue("C{$rowNum}", $unit->symbol);
            $sheet->setCellValue("D{$rowNum}", $unit->base_unit);
            $sheet->setCellValue("E{$rowNum}", (float) $unit->base_multiplier);
            $sheet->setCellValue("F{$rowNum}", $unit->use_for_purchase ? 'YES' : 'NO');
            $rowNum++;
        }

        $lastRow = $rowNum - 1;
        if ($lastRow >= 4) {
            ExcelStyleHelper::applyDataTableStyle($sheet, 4, $lastRow, 'A', 'F', true);
            $sheet->getStyle("A4:A{$lastRow}")->getAlignment()->setHorizontal('center');
            $sheet->getStyle("C4:D{$lastRow}")->getAlignment()->setHorizontal('center');
            $sheet->getStyle("F4:F{$lastRow}")->getAlignment()->setHorizontal('center');
            ExcelStyleHelper::applyNumberFormat($sheet, "E4:E{$lastRow}", 2);
        }

        $sheet->freezePane('A4');
        ExcelStyleHelper::autoSizeColumns($sheet, 'A', 'F');
        ExcelStyleHelper::configurePrintSetup($sheet, false, 3);
        $sheet->getProtection()->setSheet(true);

        return [];
    }
}
