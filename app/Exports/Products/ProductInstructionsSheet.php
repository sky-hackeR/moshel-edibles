<?php

namespace App\Exports\Products;

use App\Exports\Common\ExcelStyleHelper;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ProductInstructionsSheet implements WithTitle, WithStyles
{
    public function title(): string
    {
        return 'Instructions & Rules';
    }

    public function styles(Worksheet $sheet)
    {
        ExcelStyleHelper::setTabColor($sheet, ExcelStyleHelper::TAB_GUIDE);
        ExcelStyleHelper::applyTitleBanner($sheet, 'A1:E1', 'MOSHEL ERP — FINISHED PRODUCTS & PRICING GUIDE', 'How to review, add, and update your retail product catalogue');

        ExcelStyleHelper::applyNoticeBox(
            $sheet,
            'A3:E3',
            'IMPORTANT: Updating prices or details here never overwrites your current finished-goods stock counts. New products always start with 0 stock.',
            'info'
        );

        ExcelStyleHelper::applySectionHeader($sheet, 'A5:E5', '1. WORKSHEET OVERVIEW');

        $structureInfo = [
            ['Instructions & Rules', 'This guide explaining column rules and pricing guidelines.'],
            ['Live DB Snapshot', 'Read-only overview of your current product catalogue, stock on hand, and recipe status.'],
            ['Data Entry', 'Your working sheet. Add new finished products or update prices and availability.'],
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
            ['A', 'id', 'Optional', 'Number or Blank', 'Leave BLANK to add a new product. Keep the existing reference to update prices or details.'],
            ['B', 'product_name', 'REQUIRED', 'Text (Max 190 chars)', 'The finished retail product name (e.g., "Family Loaf 800g", "Meat Pie Deluxe").'],
            ['C', 'sales_unit', 'REQUIRED', 'Text (e.g., Loaf, Pcs, Box)', 'The selling unit printed on POS and customer receipts.'],
            ['D', 'selling_price', 'REQUIRED', 'Number >= 0', 'The retail selling price in Naira (₦).'],
            ['E', 'is_active', 'REQUIRED', '1 or 0 (or YES / NO)', '1 = Available on POS and Storefront. 0 = Inactive / Hidden.'],
        ];

        foreach ($columns as $idx => $row) {
            $rowNum = 12 + $idx;
            $sheet->fromArray($row, null, "A{$rowNum}");
            $sheet->getStyle("A{$rowNum}:E{$rowNum}")->getAlignment()->setWrapText(true);
        }
        ExcelStyleHelper::applyDataTableStyle($sheet, 12, 16, 'A', 'E', true);
        for ($r = 12; $r <= 16; $r++) {
            $sheet->getRowDimension($r)->setRowHeight(26);
            $sheet->getStyle("A{$r}")->getAlignment()->setHorizontal('center');
            $sheet->getStyle("C{$r}")->getAlignment()->setHorizontal('center');
        }

        ExcelStyleHelper::applySectionHeader($sheet, 'A18:E18', '3. CATALOGUE & STOCK RULES');

        $rules = [
            '• Stock Protection: Stock on hand is updated through Production runs or Opening Stock counts—not from this sheet.',
            '• Recipe Linking: After adding products, configure their ingredient formulas in the Recipes module.',
            '• Unique Names: Use distinct product names so cashiers and customers can identify items easily.',
        ];

        foreach ($rules as $i => $rule) {
            $r = 19 + $i;
            $sheet->setCellValue("A{$r}", $rule);
            $sheet->mergeCells("A{$r}:E{$r}");
            $sheet->getStyle("A{$r}")->getFont()->setName('Calibri')->setSize(10);
            $sheet->getRowDimension($r)->setRowHeight(20);
        }

        $sheet->getColumnDimension('A')->setWidth(18);
        $sheet->getColumnDimension('B')->setWidth(22);
        $sheet->getColumnDimension('C')->setWidth(24);
        $sheet->getColumnDimension('D')->setWidth(24);
        $sheet->getColumnDimension('E')->setWidth(58);

        ExcelStyleHelper::configurePrintSetup($sheet, true);
        $sheet->getProtection()->setSheet(true);

        return [];
    }
}
