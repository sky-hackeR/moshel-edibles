<?php

namespace App\Exports\OpeningStock;

use App\Exports\Common\ExcelStyleHelper;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class OpeningStockInstructionsSheet implements WithTitle, WithStyles
{
    public function title(): string
    {
        return 'Instructions & Rules';
    }

    public function styles(Worksheet $sheet)
    {
        ExcelStyleHelper::applyTitleBanner($sheet, 'A1:F1', 'MOSHEL ERP — OPENING STOCK & PHYSICAL AUDIT RECONCILIATION');

        $sheet->setCellValue('A3', '1. WORKBOOK STRUCTURE');
        $sheet->getStyle('A3')->getFont()->setBold(true)->setSize(12);

        $structureInfo = [
            'Sheet 1: Instructions & Rules — This guide on physical stock reconciliation and opening balance setup.',
            'Sheet 2: Current Ledger Snapshot — Snapshot of all products and ingredients with current ledger balances.',
            'Sheet 3: Data Entry — Enter your physical counts here to calibrate inventory.',
        ];
        foreach ($structureInfo as $i => $text) {
            $sheet->setCellValue('A' . (4 + $i), '• ' . $text);
        }

        $sheet->setCellValue('A8', '2. COLUMN DEFINITIONS (DATA ENTRY SHEET)');
        $sheet->getStyle('A8')->getFont()->setBold(true)->setSize(12);

        $sheet->setCellValue('A10', 'Column');
        $sheet->setCellValue('B10', 'Field Name');
        $sheet->setCellValue('C10', 'Required?');
        $sheet->setCellValue('D10', 'Allowed Values');
        $sheet->setCellValue('E10', 'Description & Audit Impact');
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A10:E10');

        $columns = [
            ['A', 'item_type', 'REQUIRED', 'product OR ingredient', 'Specify whether the item is a finished retail product or a raw material ingredient.'],
            ['B', 'item_name_or_id', 'REQUIRED', 'Exact Name or ID from Sheet 2', 'Must match an existing product or ingredient.'],
            ['C', 'counted_physical_quantity', 'REQUIRED', 'Positive Number >= 0', 'The actual physical quantity counted on shelf / warehouse.'],
            ['D', 'unit_cost_ngn', 'Optional', 'Number >= 0', 'Average unit cost. Leave blank to retain existing average cost.'],
            ['E', 'reason_or_notes', 'Optional', 'Text', 'Audit reason (e.g., "Monthly Stock Take", "Opening Balance Calibration").'],
        ];

        foreach ($columns as $idx => $row) {
            $rowNum = 11 + $idx;
            $sheet->setCellValue("A{$rowNum}", $row[0]);
            $sheet->setCellValue("B{$rowNum}", $row[1]);
            $sheet->setCellValue("C{$rowNum}", $row[2]);
            $sheet->setCellValue("D{$rowNum}", $row[3]);
            $sheet->setCellValue("E{$rowNum}", $row[4]);
            $sheet->getStyle("A{$rowNum}:E{$rowNum}")->getAlignment()->setWrapText(true);
        }

        $sheet->setCellValue('A18', '3. RECONCILIATION & AUDIT LOGIC');
        $sheet->getStyle('A18')->getFont()->setBold(true)->setSize(12);

        $rules = [
            '1. Ledger Calibration: Uploading this file resets the item’s on-hand stock directly to the counted_physical_quantity.',
            '2. Full Audit Trail: Every adjustment creates an immutable OpeningStock audit record capturing the user, date, quantity, and reason.',
            '3. Unit Consistency: For ingredients, always input quantities in their Base Unit (grams, milliliters, pieces) as shown on Sheet 2.',
        ];

        foreach ($rules as $i => $rule) {
            $sheet->setCellValue('A' . (19 + $i), $rule);
        }

        ExcelStyleHelper::autoSizeColumns($sheet, 'A', 'E');
        $sheet->getColumnDimension('E')->setWidth(50);
        return [];
    }
}
