<?php

namespace App\Exports\StockIn;

use App\Exports\Common\ExcelStyleHelper;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class StockInInstructionsSheet implements WithTitle, WithStyles
{
    public function title(): string
    {
        return 'Instructions & Rules';
    }

    public function styles(Worksheet $sheet)
    {
        ExcelStyleHelper::setTabColor($sheet, ExcelStyleHelper::TAB_GUIDE);
        ExcelStyleHelper::applyTitleBanner($sheet, 'A1:E1', 'MOSHEL ERP — STOCK RECEIVING & PURCHASES GUIDE', 'How to record raw material purchases in bulk');

        ExcelStyleHelper::applyNoticeBox(
            $sheet,
            'A3:E3',
            'IMPORTANT: Multiple purchase lines sharing the same Purchase Date and Supplier are automatically grouped into a single Stock-In voucher.',
            'info'
        );

        ExcelStyleHelper::applySectionHeader($sheet, 'A5:E5', '1. WORKSHEET OVERVIEW');

        $structureInfo = [
            ['Instructions & Rules', 'This guide explaining how raw material purchases and unit conversions work.'],
            ['Ingredients Reference', 'Read-only list of active ingredients, current stock levels, and base units.'],
            ['Purchase Units', 'Read-only list of allowed purchase units (e.g., kg, g, bag, pcs) and conversion ratios.'],
            ['Data Entry', 'Your receiving sheet. Enter supplier invoice lines here for bulk upload.'],
        ];
        foreach ($structureInfo as $i => $row) {
            $r = 6 + $i;
            $sheet->setCellValue("A{$r}", $row[0]);
            $sheet->setCellValue("B{$r}", $row[1]);
            $sheet->mergeCells("B{$r}:E{$r}");
            $sheet->getStyle("A{$r}")->getFont()->setName('Calibri')->setBold(true)->setSize(10);
            $sheet->getStyle("B{$r}")->getFont()->setName('Calibri')->setSize(10);
            $sheet->getRowDimension($r)->setRowHeight(20);
        }

        ExcelStyleHelper::applySectionHeader($sheet, 'A11:E11', '2. DATA ENTRY COLUMNS');

        $sheet->fromArray(['Column', 'Field Name', 'Required?', 'Allowed Values', 'How It Works'], null, 'A12');
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A12:E12');

        $columns = [
            ['A', 'purchase_date', 'REQUIRED', 'YYYY-MM-DD', 'Date of purchase invoice (e.g., ' . now()->format('Y-m-d') . ').'],
            ['B', 'supplier', 'Optional', 'Text (e.g., Dangote Mills)', 'Name of supplier or vendor.'],
            ['C', 'ingredient_name_or_id', 'REQUIRED', 'Name or Ref from Sheet 2', 'Must match an active ingredient in your current records.'],
            ['D', 'unit_symbol', 'REQUIRED', 'Symbol from Sheet 3', 'Unit in which the purchase was made (e.g., "kg", "pcs").'],
            ['E', 'quantity', 'REQUIRED', 'Number > 0', 'Quantity purchased in the specified unit.'],
            ['F', 'total_price_ngn', 'REQUIRED', 'Number >= 0', 'Total amount spent on this line item in Naira (₦).'],
            ['G', 'notes', 'Optional', 'Text', 'Invoice numbers, batch references, or delivery notes.'],
        ];

        foreach ($columns as $idx => $row) {
            $rowNum = 13 + $idx;
            $sheet->fromArray($row, null, "A{$rowNum}");
            $sheet->getStyle("A{$rowNum}:E{$rowNum}")->getAlignment()->setWrapText(true);
        }
        ExcelStyleHelper::applyDataTableStyle($sheet, 13, 19, 'A', 'E', true);
        for ($r = 13; $r <= 19; $r++) {
            $sheet->getRowDimension($r)->setRowHeight(24);
            $sheet->getStyle("A{$r}")->getAlignment()->setHorizontal('center');
            $sheet->getStyle("C{$r}")->getAlignment()->setHorizontal('center');
        }

        ExcelStyleHelper::applySectionHeader($sheet, 'A21:E21', '3. INVENTORY & COSTING RULES');

        $rules = [
            '• Automatic Unit Conversion: Purchases in larger units (e.g., kg) are automatically converted into the ingredient\'s base unit.',
            '• Weighted Average Costing: The system recalculates each ingredient\'s average unit cost using previous stock value plus the new invoice cost.',
            '• Sample Row: Replace or remove the sample placeholder row on Data Entry before uploading your real purchases.',
        ];

        foreach ($rules as $i => $rule) {
            $r = 22 + $i;
            $sheet->setCellValue("A{$r}", $rule);
            $sheet->mergeCells("A{$r}:E{$r}");
            $sheet->getStyle("A{$r}")->getFont()->setName('Calibri')->setSize(10);
            $sheet->getRowDimension($r)->setRowHeight(20);
        }

        $sheet->getColumnDimension('A')->setWidth(18);
        $sheet->getColumnDimension('B')->setWidth(24);
        $sheet->getColumnDimension('C')->setWidth(24);
        $sheet->getColumnDimension('D')->setWidth(26);
        $sheet->getColumnDimension('E')->setWidth(56);

        ExcelStyleHelper::configurePrintSetup($sheet, true);
        $sheet->getProtection()->setSheet(true);

        return [];
    }
}
