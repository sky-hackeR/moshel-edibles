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
        ExcelStyleHelper::applyTitleBanner($sheet, 'A1:F1', 'MOSHEL ERP — BULK STOCK-IN & PURCHASES GUIDE');

        $sheet->setCellValue('A3', '1. WORKBOOK STRUCTURE');
        $sheet->getStyle('A3')->getFont()->setBold(true)->setSize(12);

        $structureInfo = [
            'Sheet 1: Instructions & Rules — This guide detailing how raw material purchases are recorded.',
            'Sheet 2: Ingredients Master Snapshot — Live list of ingredients, their system IDs, current stock, and base units.',
            'Sheet 3: Purchase Units Reference — Valid purchase units (e.g., kg, g, l, pcs) and their multiplier factors.',
            'Sheet 4: Data Entry — The purchase lines sheet. Fill your invoice batches here for bulk upload.',
        ];
        foreach ($structureInfo as $i => $text) {
            $sheet->setCellValue('A' . (4 + $i), '• ' . $text);
        }

        $sheet->setCellValue('A9', '2. COLUMN DEFINITIONS (DATA ENTRY SHEET)');
        $sheet->getStyle('A9')->getFont()->setBold(true)->setSize(12);

        $sheet->setCellValue('A11', 'Column');
        $sheet->setCellValue('B11', 'Field Name');
        $sheet->setCellValue('C11', 'Required?');
        $sheet->setCellValue('D11', 'Allowed Values');
        $sheet->setCellValue('E11', 'Description & Business Logic');
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A11:E11');

        $columns = [
            ['A', 'purchase_date', 'REQUIRED', 'YYYY-MM-DD', 'Date of purchase invoice (e.g., ' . now()->format('Y-m-d') . ').'],
            ['B', 'supplier', 'Optional', 'Text (e.g., Dangote Mills)', 'Name of supplier or procurement vendor.'],
            ['C', 'ingredient_name_or_id', 'REQUIRED', 'Exact Name or ID from Sheet 2', 'Must match an existing ingredient in the system.'],
            ['D', 'unit_symbol', 'REQUIRED', 'Symbol from Sheet 3', 'Unit in which the purchase was made (e.g., "kg", "bag-50kg", "pcs").'],
            ['E', 'quantity', 'REQUIRED', 'Positive Number > 0', 'The quantity purchased in the specified unit (e.g., 10 for 10 bags).'],
            ['F', 'total_price_ngn', 'REQUIRED', 'Positive Number >= 0', 'Total amount spent on this line item in Naira (₦).'],
            ['G', 'notes', 'Optional', 'Text', 'Batch numbers, invoice numbers, or delivery notes.'],
        ];

        foreach ($columns as $idx => $row) {
            $rowNum = 12 + $idx;
            $sheet->setCellValue("A{$rowNum}", $row[0]);
            $sheet->setCellValue("B{$rowNum}", $row[1]);
            $sheet->setCellValue("C{$rowNum}", $row[2]);
            $sheet->setCellValue("D{$rowNum}", $row[3]);
            $sheet->setCellValue("E{$rowNum}", $row[4]);
            $sheet->getStyle("A{$rowNum}:E{$rowNum}")->getAlignment()->setWrapText(true);
        }

        $sheet->setCellValue('A21', '3. AUTOMATED INVENTORY & COST ENGINE');
        $sheet->getStyle('A21')->getFont()->setBold(true)->setSize(12);

        $rules = [
            '1. Multiplier Conversion: If you enter 2 bags of flour with unit "bag-50kg", the system automatically converts it to 100,000 grams in inventory.',
            '2. Weighted Average Costing: The system automatically recalibrates your inventory unit cost based on previous stock value + new invoice amount.',
            '3. Grouping: Multiple rows sharing the same purchase_date and supplier are automatically grouped into a single Stock-In voucher.',
        ];

        foreach ($rules as $i => $rule) {
            $sheet->setCellValue('A' . (22 + $i), $rule);
        }

        ExcelStyleHelper::autoSizeColumns($sheet, 'A', 'G');
        $sheet->getColumnDimension('E')->setWidth(45);
        return [];
    }
}
