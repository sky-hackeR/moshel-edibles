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
        ExcelStyleHelper::applyTitleBanner($sheet, 'A1:F1', 'MOSHEL ERP — FINISHED PRODUCTS BULK IMPORT/EXPORT GUIDE');

        // Section Headers
        $sheet->setCellValue('A3', '1. WORKBOOK STRUCTURE');
        $sheet->getStyle('A3')->getFont()->setBold(true)->setSize(12);

        $structureInfo = [
            'Sheet 1: Instructions & Rules — This guide with validation constraints and pricing guidelines.',
            'Sheet 2: Live DB Snapshot — Current real-time product catalog, current stock on hand, and price list.',
            'Sheet 3: Data Entry — The upload sheet. Add new finished goods or update prices/status in bulk.',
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
        $sheet->setCellValue('E10', 'Description & Business Logic');
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A10:E10');

        $columns = [
            ['A', 'id', 'Optional', 'Number or Blank', 'Leave BLANK to create a new product. Keep existing ID to update prices or details.'],
            ['B', 'product_name', 'REQUIRED', 'Text (Max 190)', 'The finished retail product name (e.g., "Family Loaf 800g", "Meat Pie Deluxe").'],
            ['C', 'sales_unit', 'REQUIRED', 'Text (e.g., Loaf, Pcs, Box, Pack)', 'The packaging or selling unit displayed on POS and customer receipts.'],
            ['D', 'selling_price', 'REQUIRED', 'Positive Number (e.g., 1500)', 'The retail selling price in Naira (₦). Must be >= 0.'],
            ['E', 'is_active', 'REQUIRED', '1 or 0 (or YES/NO)', '1 = Available for POS and Storefront, 0 = Inactive/Hidden.'],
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

        $sheet->setCellValue('A18', '3. BUSINESS RULES & STOCK LOGIC');
        $sheet->getStyle('A18')->getFont()->setBold(true)->setSize(12);

        $rules = [
            '1. Stock-on-Hand: Importing products does not directly overwrite stock counts (stock is incremented via Production batches or Opening Stock audits). Newly created products start with 0 stock.',
            '2. Recipes Link: After importing products, you can configure their Bills of Materials in the Recipes module so ingredient deduction is automated upon production.',
            '3. Unique Names: Each product must have a distinct name to avoid confusing POS cashiers and customers.',
        ];

        foreach ($rules as $i => $rule) {
            $sheet->setCellValue('A' . (19 + $i), $rule);
        }

        ExcelStyleHelper::autoSizeColumns($sheet, 'A', 'E');
        $sheet->getColumnDimension('E')->setWidth(50);

        return [];
    }
}
