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
        ExcelStyleHelper::applyTitleBanner($sheet, 'A1:E1', 'MOSHEL ERP — ALLOWED PURCHASE UNITS', 'Use these symbols in Data Entry');

        $headers = [
            'Unit ID',
            'Unit Name',
            'Symbol (Exact)',
            'Base Multiplier Factor',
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

        ExcelStyleHelper::autoSizeColumns($sheet, 'A', 'E');
        return [];
    }
}
