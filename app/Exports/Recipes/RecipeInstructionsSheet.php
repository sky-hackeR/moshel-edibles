<?php

namespace App\Exports\Recipes;

use App\Exports\Common\ExcelStyleHelper;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithStyles;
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
        ExcelStyleHelper::applyTitleBanner($sheet, 'A1:E1', 'MOSHEL ERP — RECIPES & FORMULAS GUIDE', 'How to define product recipes and ingredient quantities');

        ExcelStyleHelper::applyNoticeBox(
            $sheet,
            'A3:E3',
            'IMPORTANT: One product recipe can span multiple rows (one row per ingredient). Re-uploading a product\'s recipe replaces its ingredient list with the new formula.',
            'info'
        );

        ExcelStyleHelper::applySectionHeader($sheet, 'A5:E5', '1. WORKSHEET OVERVIEW');

        $structureInfo = [
            ['Instructions & Rules', 'This guide explaining how product formulas and ingredient lists are structured.'],
            ['Products Reference', 'Read-only list of active products and whether they already have a recipe.'],
            ['Ingredients Reference', 'Read-only list of active ingredients, stock balances, and base units.'],
            ['Data Entry', 'Your recipe sheet. Define each ingredient and quantity needed per product yield.'],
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
            ['A', 'product_name_or_id', 'REQUIRED', 'Name or Ref from Sheet 2', 'The finished product that this recipe produces.'],
            ['B', 'recipe_name', 'REQUIRED', 'Text', 'Formula name or batch description (e.g., "Standard Formula").'],
            ['C', 'ingredient_name_or_id', 'REQUIRED', 'Name or Ref from Sheet 3', 'The raw ingredient used in this recipe.'],
            ['D', 'unit_symbol', 'REQUIRED', 'Valid Unit (g, ml, pcs, kg)', 'Measurement unit used for this ingredient in the recipe.'],
            ['E', 'quantity', 'REQUIRED', 'Number > 0', 'Exact quantity of this ingredient required per unit yield.'],
            ['F', 'recipe_notes', 'Optional', 'Text', 'Preparation notes, baking temperatures, or mixing steps.'],
        ];

        foreach ($columns as $idx => $row) {
            $rowNum = 13 + $idx;
            $sheet->fromArray($row, null, "A{$rowNum}");
            $sheet->getStyle("A{$rowNum}:E{$rowNum}")->getAlignment()->setWrapText(true);
        }
        ExcelStyleHelper::applyDataTableStyle($sheet, 13, 18, 'A', 'E', true);
        for ($r = 13; $r <= 18; $r++) {
            $sheet->getRowDimension($r)->setRowHeight(24);
            $sheet->getStyle("A{$r}")->getAlignment()->setHorizontal('center');
            $sheet->getStyle("C{$r}")->getAlignment()->setHorizontal('center');
        }

        ExcelStyleHelper::applySectionHeader($sheet, 'A20:E20', '3. GROUPING & PRODUCTION RULES');

        $rules = [
            '• Multiple Rows per Product: To define a recipe with 5 ingredients, enter 5 rows with the same product_name_or_id.',
            '• Production Deduction: When a production batch is recorded, the system automatically deducts these ingredient quantities from stock.',
            '• Sample Row: Replace or remove the sample placeholder row if no recipes exist yet.',
        ];

        foreach ($rules as $i => $rule) {
            $r = 21 + $i;
            $sheet->setCellValue("A{$r}", $rule);
            $sheet->mergeCells("A{$r}:E{$r}");
            $sheet->getStyle("A{$r}")->getFont()->setName('Calibri')->setSize(10);
            $sheet->getRowDimension($r)->setRowHeight(20);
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
