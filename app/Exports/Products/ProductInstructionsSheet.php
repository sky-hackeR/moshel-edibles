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
        ExcelStyleHelper::applyTitleBanner($sheet, 'A1:E1', 'MOSHEL ERP — FINISHED PRODUCTS & PRICING GUIDE', 'How to review, add, update, or safely remove retail products');

        ExcelStyleHelper::applyNoticeBox(
            $sheet,
            'A3:E3',
            'IMPORTANT: Clearing or deleting a row from Excel never removes a product from your records. To remove an unused product, set Action to DELETE. Updating prices never overwrites finished-goods stock counts.',
            'info'
        );

        ExcelStyleHelper::applySectionHeader($sheet, 'A5:E5', '1. WORKSHEET OVERVIEW');

        $structureInfo = [
            ['Instructions & Rules', 'This guide explaining column rules, pricing guidelines, and removal safeguards.'],
            ['Live DB Snapshot', 'Read-only overview of your current product catalogue, stock on hand, retail value, and recipe status.'],
            ['Data Entry', 'Your working sheet. Update existing products, add new ones in blank rows, or mark unused items as DELETE.'],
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

        $sheet->fromArray(['Column', 'Column Header', 'Required?', 'Allowed Input', 'How It Works'], null, 'A11');
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A11:E11');

        $columns = [
            ['A', 'Action', 'REQUIRED', 'Dropdown: NEW, UPDATE, DELETE, KEEP, RESTORE', 'KEEP = leave unchanged. UPDATE = update existing product. NEW = add new product. DELETE = request removal. RESTORE = unarchive a previously deleted product.'],
            ['B', 'Product Name', 'REQUIRED', 'Text (Max 190 chars)', 'The finished retail product name (e.g., "Family Loaf 800g", "Meat Pie Deluxe").'],
            ['C', 'Sales Unit', 'REQUIRED', 'Text (Max 20 chars)', 'Use the singular selling unit, such as Loaf, Piece, Box, or Pack. The system uses the correct plural automatically.'],
            ['D', 'Selling Price (₦)', 'REQUIRED', 'Number >= 0', 'The retail selling price in Naira (₦). Commas (e.g., 30,000.00) are supported.'],
            ['E', 'Status', 'REQUIRED', 'Dropdown: Active / Inactive', 'Active = Available on POS and Storefront. Inactive = Hidden without losing history.'],
            ['F', 'Current Stock (Info)', 'Read-Only', 'System Information', 'Locked reference showing current stock on hand. New products always start with 0 stock.'],
            ['G', 'Recipe Status (Info)', 'Read-Only', 'System Information', 'Locked reference showing whether a recipe formula is configured for this product.'],
            ['H', 'Row Status (Auto)', 'Automatic', 'Automatic Indicator', 'Automatically shows Marked for Delete, Existing Record, New Product, or Duplicate in Sheet.'],
            ['I', 'Internal ID (Hidden)', 'System Managed', 'Do Not Modify', 'Hidden reference used to match renamed or removed products reliably. Leave blank for NEW rows.'],
        ];

        foreach ($columns as $idx => $row) {
            $rowNum = 12 + $idx;
            $sheet->fromArray($row, null, "A{$rowNum}");
            $sheet->getStyle("A{$rowNum}:E{$rowNum}")->getAlignment()->setWrapText(true);
        }
        ExcelStyleHelper::applyDataTableStyle($sheet, 12, 20, 'A', 'E', true);
        for ($r = 12; $r <= 20; $r++) {
            $sheet->getRowDimension($r)->setRowHeight(28);
            $sheet->getStyle("A{$r}")->getAlignment()->setHorizontal('center');
            $sheet->getStyle("C{$r}")->getAlignment()->setHorizontal('center');
        }

        ExcelStyleHelper::applySectionHeader($sheet, 'A22:E22', '3. COLOUR LEGEND & REMOVAL SAFEGUARDS');

        $rules = [
            '• Green ("New Product"): New item ready to be added with 0 initial stock.',
            '• Blue ("Existing Record"): Matched to an existing product. Only changed fields will be updated.',
            '• Red ("Marked for Delete" or "Duplicate in Sheet"): Item marked for removal, or duplicate name found in this sheet.',
            '• Amber ("Matches Existing Name" / "Archived (Use RESTORE)"): Name matches an active or archived product—set Action to RESTORE to unarchive an exact archived match.',
            '• Purple ("Restore Archived"): Previously deleted product ready to be unarchived and reactivated.',
            '• Removal Safeguards: Products with stock on hand, a configured recipe, storefront listing, or production/sales history cannot be removed and will block the upload until resolved.',
        ];

        foreach ($rules as $i => $rule) {
            $r = 23 + $i;
            $sheet->setCellValue("A{$r}", $rule);
            $sheet->mergeCells("A{$r}:E{$r}");
            $sheet->getStyle("A{$r}")->getFont()->setName('Calibri')->setSize(10);
            $sheet->getRowDimension($r)->setRowHeight(20);
        }

        $sheet->getColumnDimension('A')->setWidth(18);
        $sheet->getColumnDimension('B')->setWidth(24);
        $sheet->getColumnDimension('C')->setWidth(14);
        $sheet->getColumnDimension('D')->setWidth(28);
        $sheet->getColumnDimension('E')->setWidth(62);

        ExcelStyleHelper::configurePrintSetup($sheet, true);
        $sheet->getProtection()->setSheet(true);

        return [];
    }
}
