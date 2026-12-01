<?php

namespace App\Exports\StockIn;

use App\Models\Unit;
use App\Exports\Common\ExcelStyleHelper;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class StockInUnitsLookupSheet implements WithTitle, WithStyles
{
    public function title(): string
    {
        return 'Purchase Units';
    }

    public function styles(Worksheet $sheet)
    {
        ExcelStyleHelper::setTabColor($sheet, ExcelStyleHelper::TAB_REFERENCE);
        ExcelStyleHelper::applyTitleBanner($sheet, 'A1:E1', 'MOSHEL ERP — ALLOWED PURCHASE UNITS', 'Use these exact symbols in Data Entry');

        $headers = [
            'Ref',
            'Unit Name',
            'Symbol (Exact)',
            'Base Multiplier',
            'Base Unit',
        ];

        $sheet->fromArray($headers, null, 'A3');
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A3:E3');

        $units = Unit::active()->forPurchase()->orderBy('name', 'asc')->get();
        if ($units->isEmpty()) {
            $units = Unit::active()->get();
        }

        $rowNum = 4;
        foreach ($units as $unit) {
            $sheet->setCellValue("A{$rowNum}", $unit->id);
            $sheet->setCellValue("B{$rowNum}", $unit->name);
            $sheet->setCellValue("C{$rowNum}", $unit->symbol);
            $sheet->setCellValue("D{$rowNum}", (float) $unit->base_multiplier);
            $sheet->setCellValue("E{$rowNum}", $unit->base_unit);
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
        ExcelStyleHelper::autoSizeColumns($sheet, 'A', 'E');
        ExcelStyleHelper::configurePrintSetup($sheet, false, 3);
        $sheet->getProtection()->setSheet(true);

        return [];
    }
}
