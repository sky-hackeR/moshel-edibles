<?php

namespace App\Exports\StockIn;

use App\Exports\Common\ExcelStyleHelper;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class StockInMigrationGuideSheet implements WithTitle, WithStyles
{
    public function title(): string { return 'Instructions & Rules'; }

    public function styles(Worksheet $sheet)
    {
        ExcelStyleHelper::setTabColor($sheet, ExcelStyleHelper::TAB_GUIDE);
        ExcelStyleHelper::applyTitleBanner($sheet, 'A1:E1', 'MOSHEL ERP - HISTORIC STOCK-IN MIGRATION', 'Import verified historical supplier invoices');
        ExcelStyleHelper::applyNoticeBox($sheet, 'A3:E3', 'Historical imports record purchases only. They do not increase current stock or recalculate its cost.', 'warning');
        ExcelStyleHelper::applySectionHeader($sheet, 'A5:E5', 'HOW TO PREPARE THE WORKBOOK');
        $lines = [
            'Use the normal Stock In screen for current purchases. Use this workbook only for previously recorded historical invoices.',
            'Enter one ingredient line per row. Supplier and supplier invoice reference are required on every line.',
            'Lines with the same supplier and invoice reference form one purchase. Dates and notes for that invoice must match.',
            'Use active ingredient names or IDs and compatible purchase units from the reference tabs. Enter a valid date, quantity and total line cost.',
            'An invoice reference already imported for the same supplier cannot be imported again. Review existing manually recorded purchases before importing.',
            'This imports history only; use an approved opening balance or formal physical count to set current inventory.',
        ];
        foreach ($lines as $index => $line) {
            $row = 7 + $index;
            $sheet->mergeCells("A{$row}:E{$row}");
            $sheet->setCellValue("A{$row}", $line);
            $sheet->getStyle("A{$row}:E{$row}")->getAlignment()->setWrapText(true)->setVertical('center');
            $sheet->getRowDimension($row)->setRowHeight(35);
        }
        foreach (range('A', 'E') as $column) $sheet->getColumnDimension($column)->setWidth(24);
        $sheet->getProtection()->setSheet(true);
        ExcelStyleHelper::configurePrintSetup($sheet, true);
        return [];
    }
}
