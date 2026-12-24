<?php

namespace App\Exports\Recipes;

use App\Exports\Common\ExcelStyleHelper;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class RecipeInstructionsSheet implements WithTitle, WithStyles
{
    public function title(): string
    {
        return 'Instructions & Rules';
    }

    public function styles(Worksheet $sheet)
    {
        ExcelStyleHelper::setTabColor($sheet, ExcelStyleHelper::TAB_GUIDE);
        ExcelStyleHelper::applyTitleBanner($sheet, 'A1:E1', 'MOSHEL ERP - RECIPES & FORMULAS GUIDE', 'How to define safe product recipes and ingredient quantities');

        ExcelStyleHelper::applyNoticeBox(
            $sheet,
            'A3:E3',
            'IMPORTANT: Each product now has its own worksheet. Only put that product\'s ingredients on its tab. A formula action is selected once at the top, so Bread and Sausage Roll can never be mixed together in the same entry table.',
            'info'
        );

        ExcelStyleHelper::applySectionHeader($sheet, 'A5:E5', '1. WORKSHEET OVERVIEW');

        $structureInfo = [
            ['Instructions & Rules', 'This guide explains how product formulas and ingredient lists are structured.'],
            ['Products Reference', 'Read-only active products and their current recipe status.'],
            ['Ingredients Reference', 'Read-only active ingredients, stock balances, and base units.'],
            ['One tab per product', 'Each active product has a dedicated recipe-formula worksheet.'],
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

        ExcelStyleHelper::applySectionHeader($sheet, 'A11:E11', '2. PRODUCT FORMULA WORKSHEET');
        $sheet->fromArray(['Column', 'Field Name', 'Required?', 'Allowed Values', 'How It Works'], null, 'A12');
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A12:E12');

        $columns = [
            ['Top card', 'Recipe Name', 'REQUIRED', 'Text', 'One name for the complete formula on this product tab.'],
            ['Top card', 'Standard Batch Yield', 'REQUIRED when changing', 'Number greater than zero', 'The expected number of good finished units from one complete formula. For example, enter 24 when this formula normally makes 24 loaves.'],
            ['Top card', 'Formula Action', 'REQUIRED when changing', 'NEW, UPDATE, KEEP, RESTORE', 'Choose once for the complete formula. KEEP is the safe no-change default.'],
            ['Table', 'Ingredient Name', 'REQUIRED', 'Exact name from Ingredients Reference', 'Recipes use approved ingredients only; they never create a new ingredient record.'],
            ['Table', 'Recipe Unit', 'REQUIRED', 'Compatible recipe unit', 'New or changed units must match the ingredient base-unit type: mass, volume, or count.'],
            ['Table', 'Quantity', 'REQUIRED', 'Number greater than zero', 'Exact quantity of this ingredient required for one standard batch, not for one finished unit.'],
            ['Top card', 'Recipe Notes', 'Optional', 'Text', 'One note for the complete formula.'],
            ['Hidden', 'Internal IDs', 'AUTO', 'Do not edit', 'They protect the product and current ingredient references.'],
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

        ExcelStyleHelper::applySectionHeader($sheet, 'A21:E21', '3. GROUPING & PRODUCTION RULES');
        $rules = [
            '- One Product Per Tab: Bread has a Bread tab and Sausage Roll has a Sausage Roll tab. Never copy ingredients between product tabs.',
            '- Safe Formula Editing: Add, amend, or clear ingredient rows only on that product\'s worksheet. The product reference is locked.',
            '- Full Formula Updates: UPDATE replaces the complete ingredient list for that product only after every line passes validation.',
            '- KEEP Is Protective: A downloaded workbook can be uploaded unchanged. Set Formula Action to UPDATE before saving any change to an active formula.',
            '- Ingredient Control: Do not type a new ingredient name into a recipe. Add and approve it through Ingredients first, then download a fresh recipe workbook.',
            '- Batch Yield Is Required: A new, updated, or restored formula must state the good finished output from one standard batch. Existing formulas without a confirmed yield stay blocked from production until reviewed.',
            '- Production Deduction: When a production batch is recorded, the system deducts these ingredient quantities once for every batch planned, then records expected output, actual good output, and waste.',
        ];

        foreach ($rules as $i => $rule) {
            $r = 22 + $i;
            $sheet->setCellValue("A{$r}", $rule);
            $sheet->mergeCells("A{$r}:E{$r}");
            $sheet->getStyle("A{$r}")->getFont()->setName('Calibri')->setSize(10);
            $sheet->getRowDimension($r)->setRowHeight(24);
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
