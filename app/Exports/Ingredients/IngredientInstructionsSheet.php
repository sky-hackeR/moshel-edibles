<?php

namespace App\Exports\Ingredients;

use App\Exports\Common\ExcelStyleHelper;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class IngredientInstructionsSheet implements WithTitle, WithStyles
{
    public function title(): string
    {
        return 'Instructions & Rules';
    }

    public function styles(Worksheet $sheet)
    {
        ExcelStyleHelper::setTabColor($sheet, ExcelStyleHelper::TAB_GUIDE);
        ExcelStyleHelper::applyTitleBanner($sheet, 'A1:E1', 'MOSHEL ERP — INGREDIENTS CATALOGUE GUIDE', 'How to review, add, update, or remove ingredients');

        ExcelStyleHelper::applyNoticeBox(
            $sheet,
            'A3:E3',
            'IMPORTANT: Clearing or deleting a row from Excel never removes an ingredient from your records. To remove an unused ingredient, set Action to DELETE.',
            'info'
        );

        // Section 1: Workbook Structure
        ExcelStyleHelper::applySectionHeader($sheet, 'A5:E5', '1. WORKSHEET OVERVIEW');

        $structureInfo = [
            ['Instructions & Rules', 'This guide explaining how to fill out the workbook safely.'],
            ['Live DB Snapshot', 'Read-only overview of your current ingredients, stock balances, and reorder status.'],
            ['Data Entry', 'Your working sheet. Update existing ingredients, add new ones, or mark unused items as DELETE.'],
            ['Units Reference', 'Read-only list of active measurement units powering the Base Unit dropdown.'],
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

        // Section 2: Column Definitions
        ExcelStyleHelper::applySectionHeader($sheet, 'A11:E11', '2. DATA ENTRY COLUMNS');

        $sheet->fromArray(['Column', 'Column Header', 'Required?', 'Allowed Input', 'How It Works'], null, 'A12');
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A12:E12');

        $columns = [
            ['A', 'Action', 'REQUIRED', 'Dropdown: NEW, UPDATE, DELETE, KEEP, RESTORE', 'KEEP = leave unchanged. UPDATE = modify existing item. NEW = add new item. DELETE = request removal. RESTORE = unarchive a previously deleted item.'],
            ['B', 'Ingredient Name', 'REQUIRED', 'Text (Max 190 chars)', 'Enter a clear, unique ingredient name. Type new ingredients into the blank rows at the bottom.'],
            ['C', 'Base Unit', 'REQUIRED', 'Dropdown Selection', 'Choose a measurement unit from the dropdown (e.g., g, ml, pcs).'],
            ['D', 'Reorder Level', 'Optional', 'Number >= 0', 'Minimum stock level before low-stock warnings appear. Leave blank to use system defaults.'],
            ['E', 'Status', 'REQUIRED', 'Dropdown: Active / Inactive', 'Active = available for recipes and purchases. Inactive = hidden from new recipes without losing history.'],
            ['F', 'Current Stock (Info)', 'Read-Only', 'System Information', 'Locked reference column showing current stock. Editing this workbook never changes stock quantities.'],
            ['G', 'Row Status (Auto)', 'Automatic', 'Automatic Indicator', 'Automatically shows Marked for Delete, Existing Record, New Ingredient, or Duplicate in Sheet.'],
            ['H', 'Internal ID (Hidden)', 'System Managed', 'Do Not Modify', 'Hidden reference used to match renamed or removed ingredients reliably. Leave blank for NEW rows.'],
        ];

        foreach ($columns as $idx => $row) {
            $rowNum = 13 + $idx;
            $sheet->fromArray($row, null, "A{$rowNum}");
            $sheet->getStyle("A{$rowNum}:E{$rowNum}")->getAlignment()->setWrapText(true);
        }
        ExcelStyleHelper::applyDataTableStyle($sheet, 13, 20, 'A', 'E', true);
        for ($r = 13; $r <= 20; $r++) {
            $sheet->getRowDimension($r)->setRowHeight(28);
            $sheet->getStyle("A{$r}")->getAlignment()->setHorizontal('center');
            $sheet->getStyle("C{$r}")->getAlignment()->setHorizontal('center');
        }

        // Section 3: Deletion Safety & Colour Legend
        ExcelStyleHelper::applySectionHeader($sheet, 'A22:E22', '3. COLOUR LEGEND & REMOVAL SAFEGUARDS');

        $rules = [
            '• Green ("New Ingredient"): New item ready to be added.',
            '• Blue ("Existing Record"): Matched to an existing ingredient. Only changed fields will be updated.',
            '• Red ("Marked for Delete" or "Duplicate in Sheet"): Item marked for removal, or duplicate name found in this sheet.',
            '• Amber ("Matches Existing Name" / "Archived (Use RESTORE)"): Name matches an active or archived ingredient—set Action to RESTORE to unarchive an exact archived match.',
            '• Purple ("Restore Archived"): Previously deleted ingredient ready to be unarchived and reactivated.',
            '• Removal Safeguards: Ingredients with stock, recipe usage, or purchase/production history cannot be removed and will block the upload until resolved.',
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
