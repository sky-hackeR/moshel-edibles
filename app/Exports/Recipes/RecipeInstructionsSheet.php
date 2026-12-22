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
            'IMPORTANT: One product formula spans multiple rows (one row per ingredient). Keep the same Product, Recipe Name, and Recipe Action on every line. Rows may be sorted in Excel: Moshel groups them safely by the hidden Product ID.',
            'info'
        );

        ExcelStyleHelper::applySectionHeader($sheet, 'A5:E5', '1. WORKSHEET OVERVIEW');

        $structureInfo = [
            ['Instructions & Rules', 'This guide explains how product formulas and ingredient lists are structured.'],
            ['Products Reference', 'Read-only active products and their current recipe status.'],
            ['Ingredients Reference', 'Read-only active ingredients, stock balances, and base units.'],
            ['Data Entry', 'One row per ingredient, grouped safely into each product formula.'],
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

        ExcelStyleHelper::applySectionHeader($sheet, 'A11:E11', '2. DATA ENTRY COLUMNS');
        $sheet->fromArray(['Column', 'Field Name', 'Required?', 'Allowed Values', 'How It Works'], null, 'A12');
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A12:E12');

        $columns = [
            ['A', 'recipe_action', 'REQUIRED', 'NEW, UPDATE, KEEP, RESTORE', 'Repeat the same action for every ingredient line in one product formula.'],
            ['B', 'product_name', 'REQUIRED', 'Exact name from Products Reference', 'The finished product that this formula produces.'],
            ['C', 'recipe_name', 'REQUIRED', 'Text', 'Repeat the same formula name on every ingredient line for that product.'],
            ['D', 'ingredient_name', 'REQUIRED', 'Exact name from Ingredients Reference', 'The raw ingredient used in this formula.'],
            ['E', 'recipe_unit', 'REQUIRED', 'Compatible recipe unit', 'Must match the ingredient base-unit type: mass, volume, or count.'],
            ['F', 'quantity', 'REQUIRED', 'Number greater than zero', 'Exact quantity of this ingredient needed per product yield.'],
            ['G', 'recipe_notes', 'Optional', 'Text', 'Repeat the note or enter it once for the product formula.'],
        ];

        foreach ($columns as $idx => $row) {
            $rowNum = 13 + $idx;
            $sheet->fromArray($row, null, "A{$rowNum}");
            $sheet->getStyle("A{$rowNum}:E{$rowNum}")->getAlignment()->setWrapText(true);
        }
        ExcelStyleHelper::applyDataTableStyle($sheet, 13, 19, 'A', 'E', true);
        for ($r = 13; $r <= 19; $r++) {
            $sheet->getRowDimension($r)->setRowHeight(28);
            $sheet->getStyle("A{$r}")->getAlignment()->setHorizontal('center');
            $sheet->getStyle("C{$r}")->getAlignment()->setHorizontal('center');
        }

        ExcelStyleHelper::applySectionHeader($sheet, 'A21:E21', '3. GROUPING & PRODUCTION RULES');
        $rules = [
            '- One Formula per Product: For a five-ingredient recipe, enter five rows with the same Product Name, Recipe Name, and Recipe Action.',
            '- Safe Sorting: You may sort or filter Excel rows. Hidden Product and Ingredient IDs keep each line assigned to the right product.',
            '- Full Formula Updates: UPDATE replaces the complete ingredient list for that product only after every line passes validation.',
            '- KEEP Is Protective: If anything changes in an active formula, use UPDATE on every line for that product.',
            '- Production Deduction: When a production batch is recorded, the system automatically deducts these ingredient quantities from stock.',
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
