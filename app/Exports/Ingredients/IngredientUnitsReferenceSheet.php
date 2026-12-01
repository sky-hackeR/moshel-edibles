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
        ExcelStyleHelper::applyTitleBanner($sheet, 'A1:F1', 'MOSHEL ERP — UNITS MASTER REFERENCE', 'Use these exact symbols in Data Entry');

        $headers = [
            'Unit ID',
            'Unit Name',
            'Unit Symbol (Exact)',
            'Base Unit',
            'Base Multiplier',
            'Used For Purchase',
        ];

        $sheet->fromArray($headers, null, 'A3');
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A3:F3');

        $units = Unit::all();
        $rowNum = 4;
        foreach ($units as $unit) {
            $sheet->setCellValue("A{$rowNum}", $unit->id);
            $sheet->setCellValue("B{$rowNum}", $unit->name);
            $sheet->setCellValue("C{$rowNum}", $unit->symbol);
            $sheet->setCellValue("D{$rowNum}", $unit->base_unit);
            $sheet->setCellValue("E{$rowNum}", $unit->base_multiplier);
            $sheet->setCellValue("F{$rowNum}", $unit->use_for_purchase ? 'YES' : 'NO');
            $rowNum++;
        }

        ExcelStyleHelper::autoSizeColumns($sheet, 'A', 'F');
        return [];
    }
}
