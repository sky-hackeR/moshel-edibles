<?php

namespace App\Exports\OpeningStock;

use App\Exports\Common\ExcelStyleHelper;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class OpeningStockCountGuideSheet implements WithTitle, WithStyles
{
    public function title(): string
    {
        return 'Instructions & Rules';
    }

    public function styles(Worksheet $sheet)
    {
        ExcelStyleHelper::setTabColor($sheet, ExcelStyleHelper::TAB_GUIDE);
        ExcelStyleHelper::applyTitleBanner($sheet, 'A1:E1', 'MOSHEL ERP - OPENING STOCK & FORMAL COUNT', 'Use for onboarding or an approved physical stock count');
        ExcelStyleHelper::applyNoticeBox($sheet, 'A3:E3', 'A count sets the balance to the verified quantity. It is not a routine purchase or a request to add stock.', 'warning');
        ExcelStyleHelper::applySectionHeader($sheet, 'A5:E5', 'WORKBOOK GUIDE');
        $lines = [
            'Products - Stock Count contains only finished products. Ingredients - Stock Count contains only raw materials.',
            'Download a fresh workbook, physically count each item, and enter its counted quantity. Enter zero when the item is absent.',
            'Ingredient quantities and unit costs use the ingredient base unit. Create missing items through the appropriate catalogue first.',
            'Unchanged items are not adjusted. Review every proposed adjustment on the preview before confirming.',
            'The system checks balances and costs again before applying the count. If they changed, download and recount using a fresh workbook.',
            'Use the normal Stock In screen for routine purchases. A historic stock-in import is a separate migration process.',
        ];
        foreach ($lines as $index => $line) {
            $row = 7 + $index;
            $sheet->mergeCells("A{$row}:E{$row}");
            $sheet->setCellValue("A{$row}", $line);
            $sheet->getStyle("A{$row}:E{$row}")->getAlignment()->setWrapText(true)->setVertical('center');
            $sheet->getRowDimension($row)->setRowHeight(35);
        }
        foreach (range('A', 'E') as $column) {
            $sheet->getColumnDimension($column)->setWidth(24);
        }
        $sheet->getProtection()->setSheet(true);
        ExcelStyleHelper::configurePrintSetup($sheet, true);
        return [];
    }
}
