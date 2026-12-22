<?php

namespace App\Exports\Recipes;

use App\Exports\Common\ExcelStyleHelper;
use App\Models\Recipe;
use App\Models\Unit;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Style\Conditional;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Protection;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class RecipeDataEntrySheet implements WithTitle, WithHeadings, WithStyles
{
    public function title(): string
    {
        return 'Data Entry';
    }

    public function headings(): array
    {
        return [
            'Recipe Action',
            'Product Name',
            'Recipe Name',
            'Ingredient Name',
            'Recipe Unit',
            'Quantity',
            'Recipe Notes',
            'Current Formula (Info)',
            'Row Status (Auto)',
            'Product Internal ID',
            'Ingredient Internal ID',
        ];
    }

    public function styles(Worksheet $sheet)
    {
        ExcelStyleHelper::setTabColor($sheet, ExcelStyleHelper::TAB_ENTRY);
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A1:K1', ExcelStyleHelper::COLOR_HEADER_BG);

        $recipes = Recipe::with(['product', 'items.ingredient', 'items.unit'])
            ->where('is_active', true)
            ->get()
            ->sortBy(fn ($recipe) => strtolower($recipe->product->name ?? ''));
        $row = 2;

        foreach ($recipes as $recipe) {
            foreach ($recipe->items->sortBy(fn ($item) => strtolower($item->ingredient->name ?? '')) as $item) {
                $sheet->fromArray([
                    'KEEP',
                    $recipe->product->name ?? '',
                    $recipe->name,
                    $item->ingredient->name ?? '',
                    $item->unit->symbol ?? '',
                    (float) $item->quantity,
                    $recipe->note ?? '',
                    $recipe->name . ' · ' . $recipe->items->count() . ' ingredient lines',
                    '',
                    $recipe->product_id,
                    $item->ingredient_id,
                ], null, "A{$row}");
                $row++;
            }
        }

        $templateMaxRow = max($row + 50, 150);
        $recipeUnitSymbols = Unit::active()
            ->forRecipe()
            ->orderBy('symbol')
            ->pluck('symbol')
            ->unique()
            ->values()
            ->all();
        $unitValidationList = implode(',', $recipeUnitSymbols);

        for ($currentRow = 2; $currentRow <= $templateMaxRow; $currentRow++) {
            $formula = "=IF(AND(TRIM(B{$currentRow})=\"\",TRIM(D{$currentRow})=\"\"),\"\",IF(AND(J{$currentRow}<>\"\",K{$currentRow}<>\"\",COUNTIFS(\$J\$2:\$J\${$templateMaxRow},J{$currentRow},\$K\$2:\$K\${$templateMaxRow},K{$currentRow})>1),\"Duplicate Ingredient In Formula\",IF(AND(J{$currentRow}=\"\",K{$currentRow}=\"\",COUNTIFS(\$B\$2:\$B\${$templateMaxRow},B{$currentRow},\$D\$2:\$D\${$templateMaxRow},D{$currentRow})>1),\"Duplicate Ingredient In Formula\",IF(UPPER(TRIM(A{$currentRow}))=\"KEEP\",\"Existing Formula Line\",\"Recipe Entry\"))))";
            $sheet->setCellValue("I{$currentRow}", $formula);

            $actionValidation = $sheet->getCell("A{$currentRow}")->getDataValidation();
            $actionValidation->setType(DataValidation::TYPE_LIST);
            $actionValidation->setErrorStyle(DataValidation::STYLE_STOP);
            $actionValidation->setAllowBlank(true);
            $actionValidation->setShowInputMessage(true);
            $actionValidation->setShowErrorMessage(true);
            $actionValidation->setShowDropDown(true);
            $actionValidation->setPromptTitle('Product Formula Action');
            $actionValidation->setPrompt('Use the same action on every ingredient line for one product: NEW, UPDATE, KEEP, or RESTORE.');
            $actionValidation->setErrorTitle('Invalid Recipe Action');
            $actionValidation->setError('Recipe Action must be NEW, UPDATE, KEEP, or RESTORE.');
            $actionValidation->setFormula1('"NEW,UPDATE,KEEP,RESTORE"');

            $quantityValidation = $sheet->getCell("F{$currentRow}")->getDataValidation();
            $quantityValidation->setType(DataValidation::TYPE_DECIMAL);
            $quantityValidation->setOperator(DataValidation::OPERATOR_GREATERTHAN);
            $quantityValidation->setErrorStyle(DataValidation::STYLE_STOP);
            $quantityValidation->setAllowBlank(false);
            $quantityValidation->setShowErrorMessage(true);
            $quantityValidation->setErrorTitle('Invalid Quantity');
            $quantityValidation->setError('Recipe quantity must be greater than zero.');
            $quantityValidation->setFormula1('0');

            if ($unitValidationList !== '' && strlen($unitValidationList) <= 255) {
                $unitValidation = $sheet->getCell("E{$currentRow}")->getDataValidation();
                $unitValidation->setType(DataValidation::TYPE_LIST);
                $unitValidation->setErrorStyle(DataValidation::STYLE_STOP);
                $unitValidation->setAllowBlank(false);
                $unitValidation->setShowInputMessage(true);
                $unitValidation->setShowErrorMessage(true);
                $unitValidation->setShowDropDown(true);
                $unitValidation->setPromptTitle('Recipe Unit');
                $unitValidation->setPrompt('Choose a unit compatible with the ingredient base unit.');
                $unitValidation->setErrorTitle('Invalid Recipe Unit');
                $unitValidation->setError('Choose a valid recipe unit from the list.');
                $unitValidation->setFormula1('"' . $unitValidationList . '"');
            }
        }

        ExcelStyleHelper::applyDataTableStyle($sheet, 2, $templateMaxRow, 'A', 'G', false);
        ExcelStyleHelper::applyDataTableStyle($sheet, 2, $templateMaxRow, 'H', 'I', false);
        $sheet->getStyle("A2:A{$templateMaxRow}")->getAlignment()->setHorizontal('center');
        $sheet->getStyle("E2:E{$templateMaxRow}")->getAlignment()->setHorizontal('center');
        ExcelStyleHelper::applyNumberFormat($sheet, "F2:F{$templateMaxRow}", 3);
        $sheet->getStyle("H2:I{$templateMaxRow}")->applyFromArray([
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => ExcelStyleHelper::COLOR_MUTED_BG]],
            'font' => ['color' => ['rgb' => ExcelStyleHelper::COLOR_TEXT_MUTED]],
        ]);

        $updateAction = new Conditional();
        $updateAction->setConditionType(Conditional::CONDITION_CELLIS)
            ->setOperatorType(Conditional::OPERATOR_EQUAL)
            ->addCondition('"UPDATE"');
        $updateAction->getStyle()->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FEF3C7');
        $updateAction->getStyle()->getFont()->getColor()->setRGB('B45309');
        $updateAction->getStyle()->getFont()->setBold(true);

        $restoreAction = new Conditional();
        $restoreAction->setConditionType(Conditional::CONDITION_CELLIS)
            ->setOperatorType(Conditional::OPERATOR_EQUAL)
            ->addCondition('"RESTORE"');
        $restoreAction->getStyle()->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('EDE9FE');
        $restoreAction->getStyle()->getFont()->getColor()->setRGB('6D28D9');
        $restoreAction->getStyle()->getFont()->setBold(true);
        $sheet->getStyle("A2:A{$templateMaxRow}")->setConditionalStyles([$updateAction, $restoreAction]);

        $duplicateStatus = new Conditional();
        $duplicateStatus->setConditionType(Conditional::CONDITION_CELLIS)
            ->setOperatorType(Conditional::OPERATOR_EQUAL)
            ->addCondition('"Duplicate Ingredient In Formula"');
        $duplicateStatus->getStyle()->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FEE2E2');
        $duplicateStatus->getStyle()->getFont()->getColor()->setRGB('B91C1C');
        $duplicateStatus->getStyle()->getFont()->setBold(true);
        $sheet->getStyle("I2:I{$templateMaxRow}")->setConditionalStyles([$duplicateStatus]);

        $sheet->freezePane('A2');
        $sheet->setAutoFilter("A1:I{$templateMaxRow}");
        $sheet->getColumnDimension('A')->setWidth(15);
        $sheet->getColumnDimension('B')->setWidth(28);
        $sheet->getColumnDimension('C')->setWidth(28);
        $sheet->getColumnDimension('D')->setWidth(28);
        $sheet->getColumnDimension('E')->setWidth(16);
        $sheet->getColumnDimension('F')->setWidth(14);
        $sheet->getColumnDimension('G')->setWidth(32);
        $sheet->getColumnDimension('H')->setWidth(27);
        $sheet->getColumnDimension('I')->setWidth(28);
        $sheet->getColumnDimension('J')->setVisible(false);
        $sheet->getColumnDimension('K')->setVisible(false);

        $sheet->getStyle("A2:G{$templateMaxRow}")->getProtection()->setLocked(Protection::PROTECTION_UNPROTECTED);
        $sheet->getProtection()->setSheet(true);
        $sheet->getProtection()->setAutoFilter(true);
        $sheet->getProtection()->setSort(true);
        $sheet->getProtection()->setInsertRows(false);
        $sheet->getProtection()->setDeleteRows(false);

        ExcelStyleHelper::configurePrintSetup($sheet, true, 1);

        return [];
    }
}
