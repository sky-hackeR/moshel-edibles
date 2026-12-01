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
        ExcelStyleHelper::applyTitleBanner($sheet, 'A1:F1', 'MOSHEL ERP — INGREDIENTS BULK IMPORT/EXPORT GUIDE');

        // Section Headers
        $sheet->setCellValue('A3', '1. WORKBOOK STRUCTURE');
        $sheet->getStyle('A3')->getFont()->setBold(true)->setSize(12);

        $structureInfo = [
            'Sheet 1: Instructions & Rules — This guide detailing rules, column definitions, and validations.',
            'Sheet 2: Live DB Snapshot — Current real-time database snapshot showing stock levels, costs, and alert statuses.',
            'Sheet 3: Data Entry — The active upload template. Enter new ingredients or edit existing rows here.',
            'Sheet 4: Units Reference — Valid unit symbols accepted by Moshel ERP (e.g., g, kg, ml, l, pcs).',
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
        $sheet->setCellValue('E11', 'Description & Business Logic');
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A11:E11');

        $columns = [
            ['A', 'ID', 'Optional', 'Number or Blank', 'Leave BLANK to create a new ingredient. Keep existing ID to update an existing record.'],
            ['B', 'Ingredient Name', 'REQUIRED', 'Text (Max 190)', 'The unique name of the raw material (e.g., "Wheat Flour", "Refined Sugar").'],
            ['C', 'Base Unit Symbol', 'REQUIRED', 'Exact Unit Symbol', 'Must match a valid unit symbol from Sheet 4 (e.g., "g", "ml", "pcs").'],
            ['D', 'Reorder Level', 'Optional', 'Positive Number', 'Stock threshold that triggers low-stock reorder warnings (e.g., 5000 for 5000g).'],
            ['E', 'Is Active', 'REQUIRED', '1 or 0 (or YES/NO)', '1 = Active in production & recipes, 0 = Disabled/Archived.'],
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

        $sheet->setCellValue('A18', '3. IMPORTANT BUSINESS RULES');
        $sheet->getStyle('A18')->getFont()->setBold(true)->setSize(12);

        $rules = [
            '1. Unit Consistency: Ingredients must have a base unit (usually grams "g", milliliters "ml", or pieces "pcs"). All recipes and productions will calculate based on this base unit.',
            '2. Initial Inventory: When a new ingredient is imported, the system automatically initializes an inventory record with 0 quantity. To record actual purchases with suppliers, use the Stock-In bulk import.',
            '3. Deletion Safety: Re-importing does NOT delete unlisted ingredients. To deactivate an ingredient, change "Is Active" to 0.',
            '4. Updating Names: Changing the name of an existing ingredient with a valid ID will update its name across all recipes seamlessly.',
        ];

        foreach ($rules as $i => $rule) {
            $sheet->setCellValue('A' . (19 + $i), $rule);
        }

        ExcelStyleHelper::autoSizeColumns($sheet, 'A', 'E');
        $sheet->getColumnDimension('E')->setWidth(50);

        return [];
    }
}
