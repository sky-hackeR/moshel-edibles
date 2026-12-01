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
        ExcelStyleHelper::applyTitleBanner($sheet, 'A1:F1', 'MOSHEL ERP — RECIPES & BILL OF MATERIALS (BOM) GUIDE');

        $sheet->setCellValue('A3', '1. WORKBOOK STRUCTURE');
        $sheet->getStyle('A3')->getFont()->setBold(true)->setSize(12);

        $structureInfo = [
            'Sheet 1: Instructions & Rules — This guide on configuring recipe formulas and BOM.',
            'Sheet 2: Products Reference — Live catalog of products and their current recipe status.',
            'Sheet 3: Ingredients Reference — Master ingredients lookup with exact names and base units.',
            'Sheet 4: Data Entry — The recipe formulation sheet. Define ingredients per product yield.',
        ];
        foreach ($structureInfo as $i => $text) {
            $sheet->setCellValue('A' . (4 + $i), '• ' . $text);
        }

        $sheet->setCellValue('A9', '2. COLUMN DEFINITIONS (DATA ENTRY SHEET)');
        $sheet->getStyle('A9')->getFont()->setBold(true)->setSize(12);

        $sheet->setCellValue('A11', 'Column');
        $sheet->setCellValue('B11', 'Field Name');
        $sheet->setCellValue('C11', 'Required?');
        $sheet->setCellValue('D11', 'Allowed Values');
        $sheet->setCellValue('E11', 'Description & Formulation Logic');
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A11:E11');

        $columns = [
            ['A', 'product_name_or_id', 'REQUIRED', 'Exact Name or ID from Sheet 2', 'The finished good product that this recipe produces.'],
            ['B', 'recipe_name', 'REQUIRED', 'Text', 'The name or batch description (e.g., "Standard Formula - 1 Batch").'],
            ['C', 'ingredient_name_or_id', 'REQUIRED', 'Exact Name or ID from Sheet 3', 'The raw material ingredient consumed.'],
            ['D', 'unit_symbol', 'REQUIRED', 'Valid Unit Symbol (e.g., g, ml, pcs)', 'Measurement unit used in the recipe.'],
            ['E', 'quantity', 'REQUIRED', 'Positive Number > 0', 'The exact quantity consumed for this product yield.'],
            ['F', 'recipe_notes', 'Optional', 'Text', 'Preparation instructions, baking notes, or mixing steps.'],
        ];

        foreach ($columns as $idx => $row) {
            $rowNum = 12 + $idx;
            $sheet->setCellValue("A{$rowNum}", $row[0]);
            $sheet->setCellValue("B{$rowNum}", $row[1]);
            $sheet->setCellValue("C{$rowNum}", $row[2]);
            $sheet->setCellValue("D{$rowNum}", $row[3]);
            $sheet->setCellValue("E{$rowNum}", $row[4]);
            $sheet->getStyle("A{$rowNum}:E{$rowNum}")->getAlignment()->setWrapText(true);
        }

        $sheet->setCellValue('A20', '3. MULTI-INGREDIENT GROUPING LOGIC');
        $sheet->getStyle('A20')->getFont()->setBold(true)->setSize(12);

        $rules = [
            '1. One Product = Multiple Rows: To define a recipe with 5 ingredients, enter 5 rows with the SAME product_name_or_id.',
            '2. Formula Overwrite: When re-importing a recipe for a product that already has one, the system automatically replaces the old ingredient list with the new formula.',
            '3. Production Consumption: Once imported, entering a production run in Moshel will automatically deduct these exact quantities from raw inventory.',
        ];

        foreach ($rules as $i => $rule) {
            $sheet->setCellValue('A' . (21 + $i), $rule);
        }

        ExcelStyleHelper::autoSizeColumns($sheet, 'A', 'F');
        $sheet->getColumnDimension('E')->setWidth(45);
        return [];
    }
}
