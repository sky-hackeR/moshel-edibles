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
        ExcelStyleHelper::setTabColor($sheet, ExcelStyleHelper::TAB_GUIDE);
        ExcelStyleHelper::applyTitleBanner($sheet, 'A1:E1', 'MOSHEL ERP — OPENING STOCK & STOCK-TAKE GUIDE', 'How to reconcile physical counts with your current stock balances');

        ExcelStyleHelper::applyNoticeBox(
            $sheet,
            'A3:E3',
            'IMPORTANT: Uploading this workbook updates each item\'s stock balance to your counted_physical_quantity and creates an audit log.',
            'warning'
        );

        ExcelStyleHelper::applySectionHeader($sheet, 'A5:E5', '1. WORKSHEET OVERVIEW');

        $structureInfo = [
            ['Instructions & Rules', 'This guide explaining stock reconciliation and measurement rules.'],
            ['Current Ledger Snapshot', 'Read-only overview of all active products and ingredients with current system balances.'],
            ['Data Entry', 'Your stock-take sheet. Enter counted physical quantities here.'],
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

        ExcelStyleHelper::applySectionHeader($sheet, 'A10:E10', '2. DATA ENTRY COLUMNS');

        $sheet->fromArray(['Column', 'Field Name', 'Required?', 'Allowed Values', 'How It Works'], null, 'A11');
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A11:E11');

        $columns = [
            ['A', 'item_type', 'REQUIRED', 'product OR ingredient', 'Specify whether the item is a finished product or a raw ingredient.'],
            ['B', 'item_name_or_id', 'REQUIRED', 'Name or Ref from Sheet 2', 'Must match an existing product or ingredient.'],
            ['C', 'counted_physical_quantity', 'REQUIRED', 'Number >= 0', 'The actual physical quantity counted on the shelf or in the warehouse.'],
            ['D', 'unit_cost_ngn', 'Optional', 'Number >= 0', 'Average unit cost in Naira (₦). Leave blank to keep the existing unit cost.'],
            ['E', 'reason_or_notes', 'Optional', 'Text', 'Audit note (e.g., "Monthly Stock Take", "Opening Balance").'],
        ];

        foreach ($columns as $idx => $row) {
            $rowNum = 12 + $idx;
            $sheet->fromArray($row, null, "A{$rowNum}");
            $sheet->getStyle("A{$rowNum}:E{$rowNum}")->getAlignment()->setWrapText(true);
        }
        ExcelStyleHelper::applyDataTableStyle($sheet, 12, 16, 'A', 'E', true);
        for ($r = 12; $r <= 16; $r++) {
            $sheet->getRowDimension($r)->setRowHeight(24);
            $sheet->getStyle("A{$r}")->getAlignment()->setHorizontal('center');
            $sheet->getStyle("C{$r}")->getAlignment()->setHorizontal('center');
        }

        ExcelStyleHelper::applySectionHeader($sheet, 'A18:E18', '3. RECONCILIATION & AUDIT RULES');

        $rules = [
            '• Balance Calibration: Each row sets the item\'s on-hand stock to the counted_physical_quantity you entered.',
            '• Audit Trail: Every adjustment is logged with the staff/admin user, date, quantity, and reason.',
            '• Base Units: For ingredients, enter quantities in their Base Unit (e.g., g, ml, pcs) shown on Sheet 2.',
        ];

        foreach ($rules as $i => $rule) {
            $r = 19 + $i;
            $sheet->setCellValue("A{$r}", $rule);
            $sheet->mergeCells("A{$r}:E{$r}");
            $sheet->getStyle("A{$r}")->getFont()->setName('Calibri')->setSize(10);
            $sheet->getRowDimension($r)->setRowHeight(20);
        }

        $sheet->getColumnDimension('A')->setWidth(18);
        $sheet->getColumnDimension('B')->setWidth(26);
        $sheet->getColumnDimension('C')->setWidth(24);
        $sheet->getColumnDimension('D')->setWidth(24);
        $sheet->getColumnDimension('E')->setWidth(56);

        ExcelStyleHelper::configurePrintSetup($sheet, true);
        $sheet->getProtection()->setSheet(true);

        return [];
    }
}
