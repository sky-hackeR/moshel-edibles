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
        ExcelStyleHelper::setTabColor($sheet, ExcelStyleHelper::TAB_GUIDE);
        ExcelStyleHelper::applyTitleBanner($sheet, 'A1:E1', 'MOSHEL ERP — CUSTOMER REGISTER GUIDE', 'How to review, add, and update customer accounts');

        ExcelStyleHelper::applyNoticeBox(
            $sheet,
            'A3:E3',
            'IMPORTANT: Existing customers are matched by reference or email address so past orders and account history remain intact.',
            'info'
        );

        ExcelStyleHelper::applySectionHeader($sheet, 'A5:E5', '1. WORKSHEET OVERVIEW');

        $structureInfo = [
            ['Instructions & Rules', 'This guide explaining customer fields and account status options.'],
            ['Customer Snapshot', 'Read-only overview of your registered storefront customers.'],
            ['Data Entry', 'Your working sheet. Add new customers or update contact information.'],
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
            ['A', 'id', 'Optional', 'Number or Blank', 'Leave BLANK to create a new customer. Keep the existing reference to update details.'],
            ['B', 'name', 'REQUIRED', 'Text (Max 190 chars)', 'Full customer or business name.'],
            ['C', 'email', 'REQUIRED', 'Valid Email', 'Unique email address for order notifications and sign-in.'],
            ['D', 'phone', 'Optional', 'Phone Number', 'Customer phone number for delivery updates.'],
            ['E', 'address', 'Optional', 'Text', 'Default delivery or billing address.'],
            ['F', 'status', 'Optional', 'active OR suspended', 'Defaults to "active".'],
        ];

        foreach ($columns as $idx => $row) {
            $rowNum = 12 + $idx;
            $sheet->fromArray($row, null, "A{$rowNum}");
            $sheet->getStyle("A{$rowNum}:E{$rowNum}")->getAlignment()->setWrapText(true);
        }
        ExcelStyleHelper::applyDataTableStyle($sheet, 12, 17, 'A', 'E', true);
        for ($r = 12; $r <= 17; $r++) {
            $sheet->getRowDimension($r)->setRowHeight(24);
            $sheet->getStyle("A{$r}")->getAlignment()->setHorizontal('center');
            $sheet->getStyle("C{$r}")->getAlignment()->setHorizontal('center');
        }

        ExcelStyleHelper::applySectionHeader($sheet, 'A19:E19', '3. ACCOUNT & PRIVACY RULES');

        $rules = [
            '• Duplicate Prevention: The system matches existing accounts by reference or email address.',
            '• Account Access: Newly added customers receive a secure temporary password and can use "Forgot Password" on the storefront.',
            '• Order History: Past orders linked to a customer remain intact when contact details are updated.',
        ];

        foreach ($rules as $i => $rule) {
            $r = 20 + $i;
            $sheet->setCellValue("A{$r}", $rule);
            $sheet->mergeCells("A{$r}:E{$r}");
            $sheet->getStyle("A{$r}")->getFont()->setName('Calibri')->setSize(10);
            $sheet->getRowDimension($r)->setRowHeight(20);
        }

        $sheet->getColumnDimension('A')->setWidth(18);
        $sheet->getColumnDimension('B')->setWidth(22);
        $sheet->getColumnDimension('C')->setWidth(24);
        $sheet->getColumnDimension('D')->setWidth(24);
        $sheet->getColumnDimension('E')->setWidth(56);

        ExcelStyleHelper::configurePrintSetup($sheet, true);
        $sheet->getProtection()->setSheet(true);

        return [];
    }
}
