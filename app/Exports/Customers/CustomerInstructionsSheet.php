<?php

namespace App\Exports\Customers;

use App\Exports\Common\ExcelStyleHelper;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class CustomerInstructionsSheet implements WithTitle, WithStyles
{
    public function title(): string
    {
        return 'Instructions & Rules';
    }

    public function styles(Worksheet $sheet)
    {
        ExcelStyleHelper::applyTitleBanner($sheet, 'A1:F1', 'MOSHEL ERP — CUSTOMER DATABASE BULK IMPORT/EXPORT GUIDE');

        $sheet->setCellValue('A3', '1. WORKBOOK STRUCTURE');
        $sheet->getStyle('A3')->getFont()->setBold(true)->setSize(12);

        $structureInfo = [
            'Sheet 1: Instructions & Rules — This guide detailing contact schemas and status values.',
            'Sheet 2: Customer Snapshot — Current real-time summary of registered customer accounts.',
            'Sheet 3: Data Entry — The customer upload and bulk update template.',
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
        $sheet->setCellValue('E10', 'Description & Account Logic');
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A10:E10');

        $columns = [
            ['A', 'id', 'Optional', 'Number or Blank', 'Leave BLANK to create a new customer. Keep existing ID to update details.'],
            ['B', 'name', 'REQUIRED', 'Text (Max 190)', 'Full customer or company name.'],
            ['C', 'email', 'REQUIRED', 'Valid Email', 'Unique login and notification email address.'],
            ['D', 'phone', 'Optional', 'Phone Number', 'Customer phone number for order updates and deliveries.'],
            ['E', 'address', 'Optional', 'Text', 'Default delivery or billing address.'],
            ['F', 'status', 'Optional', 'active OR suspended', 'Default is "active".'],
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

        $sheet->setCellValue('A19', '3. BUSINESS RULES');
        $sheet->getStyle('A19')->getFont()->setBold(true)->setSize(12);

        $rules = [
            '1. Account Matching: The system uses either ID or email to detect existing customer records and prevent duplicates.',
            '2. Initial Passwords: Newly imported customers are created with a secure temporary password. They can use the "Forgot Password" link on the storefront to set their own credentials.',
            '3. Order Linking: Any past orders linked to this customer\'s email remain intact.',
        ];

        foreach ($rules as $i => $rule) {
            $sheet->setCellValue('A' . (20 + $i), $rule);
        }

        ExcelStyleHelper::autoSizeColumns($sheet, 'A', 'F');
        $sheet->getColumnDimension('E')->setWidth(40);
        return [];
    }
}
