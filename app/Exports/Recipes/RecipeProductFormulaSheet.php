<?php

namespace App\Exports\Recipes;

use App\Exports\Common\ExcelStyleHelper;
use App\Models\Product;
use App\Models\Recipe;
use App\Models\Unit;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Style\Conditional;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Protection;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** One protected, self-contained worksheet for exactly one product formula. */
class RecipeProductFormulaSheet implements WithTitle, WithStyles
{
    public function __construct(
        private Product $product,
        private ?Recipe $recipe,
        private string $sheetTitle,
    ) {
    }

    public function title(): string
    {
        return $this->sheetTitle;
    }

    public function styles(Worksheet $sheet)
    {
        ExcelStyleHelper::setTabColor($sheet, ExcelStyleHelper::TAB_ENTRY);
        ExcelStyleHelper::applyTitleBanner(
            $sheet,
            'A1:H1',
            'RECIPE FORMULA - ' . $this->product->name,
            'Only ingredients for this product belong on this worksheet'
        );

        $state = $this->recipe
            ? ($this->recipe->trashed()
                ? 'ARCHIVED - restore or replace'
                : ((float) $this->recipe->standard_yield_quantity > 0
                    ? 'ACTIVE - ready to review'
                    : 'ACTIVE - yield needs review'))
            : 'NOT CONFIGURED - create a new formula';
        $defaultAction = $this->recipe
            ? ($this->recipe->trashed() ? 'RESTORE' : 'KEEP')
            : '';

        $sheet->fromArray([
            ['Product', $this->product->name],
            ['Recipe Name', $this->recipe?->name ?? ''],
            ['Standard Batch Yield', $this->recipe?->standard_yield_quantity ?? ''],
            ['Recipe State', $state],
            ['Formula Action', $defaultAction],
            ['Recipe Notes', $this->recipe?->note ?? ''],
        ], null, 'A2');
        foreach (range(2, 7) as $metadataRow) {
            $sheet->mergeCells("B{$metadataRow}:E{$metadataRow}");
        }
        $sheet->getStyle('A2:E7')->getFont()->setName('Calibri')->setSize(10);
        $sheet->getStyle('A2:A7')->getFont()->setBold(true)->getColor()->setRGB(ExcelStyleHelper::COLOR_TEXT_MUTED);
        $sheet->getStyle('B2:E7')->getFont()->setBold(false)->getColor()->setRGB(ExcelStyleHelper::COLOR_TEXT_DARK);
        $sheet->getStyle('B2:E6')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(ExcelStyleHelper::COLOR_MUTED_BG);
        $sheet->getStyle('B7:E7')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FFFFFF');
        $sheet->getRowDimension(3)->setRowHeight(22);
        $sheet->getRowDimension(7)->setRowHeight(28);
        $sheet->getStyle('B2:E7')->getAlignment()->setWrapText(true)->setVertical('center');

        ExcelStyleHelper::applyNoticeBox(
            $sheet,
            'A8:H8',
            'Use this sheet only for ' . $this->product->name . '. Recipes can use only ingredients already approved in Ingredients. To add an ingredient, create it there first, then download a fresh recipe workbook.',
            'warning'
        );

        $headings = [
            'Ingredient Name',
            'Recipe Unit',
            'Quantity',
            'Current Formula (Info)',
            'Row Status (Auto)',
            'Ingredient Internal ID',
            'Recipe Unit Internal ID',
            'Product Internal ID',
        ];
        $sheet->fromArray($headings, null, 'A10');
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A10:H10', ExcelStyleHelper::COLOR_HEADER_BG);

        $items = $this->recipe?->items
            ? $this->recipe->items->sortBy(fn ($item) => strtolower($item->ingredient->name ?? ''))
            : collect();
        $row = 11;
        foreach ($items as $item) {
            $sheet->fromArray([
                $item->ingredient->name ?? '',
                $item->unit->symbol ?? '',
                (float) $item->quantity,
                ($this->recipe?->name ?? 'Current formula') . ' - existing ingredient',
                'Existing Formula Line',
                $item->ingredient_id,
                $item->unit_id,
                $this->product->id,
            ], null, "A{$row}");
            $row++;
        }

        $templateMaxRow = max($row + 24, 35);
        $recipeUnitSymbols = Unit::active()
            ->forRecipe()
            ->orderBy('symbol')
            ->pluck('symbol')
            ->unique()
            ->values()
            ->all();
        $unitValidationList = implode(',', $recipeUnitSymbols);

        for ($currentRow = 11; $currentRow <= $templateMaxRow; $currentRow++) {
            if ($currentRow >= $row) {
                $sheet->setCellValue("H{$currentRow}", $this->product->id);
            }

            $formula = "=IF(AND(TRIM(A{$currentRow})=\"\",TRIM(B{$currentRow})=\"\",TRIM(C{$currentRow})=\"\"),\"\",IF(AND(F{$currentRow}<>\"\",COUNTIFS(\$F\$11:\$F\${$templateMaxRow},F{$currentRow})>1),\"Duplicate Ingredient In Formula\",\"Recipe Entry\"))";
            $sheet->setCellValue("E{$currentRow}", $formula);

            $quantityValidation = $sheet->getCell("C{$currentRow}")->getDataValidation();
            $quantityValidation->setType(DataValidation::TYPE_DECIMAL);
            $quantityValidation->setOperator(DataValidation::OPERATOR_GREATERTHAN);
            $quantityValidation->setErrorStyle(DataValidation::STYLE_STOP);
            $quantityValidation->setAllowBlank(true);
            $quantityValidation->setShowErrorMessage(true);
            $quantityValidation->setErrorTitle('Invalid Quantity');
            $quantityValidation->setError('Recipe quantity must be greater than zero.');
            $quantityValidation->setFormula1('0');

            if ($unitValidationList !== '' && strlen($unitValidationList) <= 255) {
                $unitValidation = $sheet->getCell("B{$currentRow}")->getDataValidation();
                $unitValidation->setType(DataValidation::TYPE_LIST);
                $unitValidation->setErrorStyle(DataValidation::STYLE_STOP);
                $unitValidation->setAllowBlank(true);
                $unitValidation->setShowInputMessage(true);
                $unitValidation->setShowErrorMessage(true);
                $unitValidation->setShowDropDown(true);
                $unitValidation->setPromptTitle('Recipe Unit');
                $unitValidation->setPrompt('Choose a recipe unit. New or changed units must match the ingredient base-unit type.');
                $unitValidation->setErrorTitle('Invalid Recipe Unit');
                $unitValidation->setError('Choose a valid recipe unit from the list.');
                $unitValidation->setFormula1('"' . $unitValidationList . '"');
            }
        }

        $yieldValidation = $sheet->getCell('B4')->getDataValidation();
        $yieldValidation->setType(DataValidation::TYPE_DECIMAL);
        $yieldValidation->setOperator(DataValidation::OPERATOR_GREATERTHAN);
        $yieldValidation->setErrorStyle(DataValidation::STYLE_STOP);
        $yieldValidation->setAllowBlank(true);
        $yieldValidation->setShowErrorMessage(true);
        $yieldValidation->setErrorTitle('Invalid Standard Batch Yield');
        $yieldValidation->setError('Enter the number of finished units this full formula normally produces. It must be greater than zero.');
        $yieldValidation->setFormula1('0');

        $actionValidation = $sheet->getCell('B6')->getDataValidation();
        $actionValidation->setType(DataValidation::TYPE_LIST);
        $actionValidation->setErrorStyle(DataValidation::STYLE_STOP);
        $actionValidation->setAllowBlank(true);
        $actionValidation->setShowInputMessage(true);
        $actionValidation->setShowErrorMessage(true);
        $actionValidation->setShowDropDown(true);
        $actionValidation->setPromptTitle('Formula Action');
        $actionValidation->setPrompt('KEEP leaves the current formula unchanged. Choose UPDATE to replace an existing full formula, NEW for a product without one, or RESTORE for an archived formula.');
        $actionValidation->setErrorTitle('Invalid Formula Action');
        $actionValidation->setError('Formula Action must be NEW, UPDATE, KEEP, or RESTORE.');
        $actionValidation->setFormula1('"NEW,UPDATE,KEEP,RESTORE"');

        ExcelStyleHelper::applyDataTableStyle($sheet, 11, $templateMaxRow, 'A', 'E', false);
        ExcelStyleHelper::applyDataTableStyle($sheet, 11, $templateMaxRow, 'F', 'H', false);
        $sheet->getStyle("B11:B{$templateMaxRow}")->getAlignment()->setHorizontal('center');
        ExcelStyleHelper::applyNumberFormat($sheet, "B4", 2);
        ExcelStyleHelper::applyNumberFormat($sheet, "C11:C{$templateMaxRow}", 3);
        $sheet->getStyle("D11:E{$templateMaxRow}")->applyFromArray([
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => ExcelStyleHelper::COLOR_MUTED_BG]],
            'font' => ['color' => ['rgb' => ExcelStyleHelper::COLOR_TEXT_MUTED]],
        ]);

        $duplicateStatus = new Conditional();
        $duplicateStatus->setConditionType(Conditional::CONDITION_CELLIS)
            ->setOperatorType(Conditional::OPERATOR_EQUAL)
            ->addCondition('"Duplicate Ingredient In Formula"');
        $duplicateStatus->getStyle()->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FEE2E2');
        $duplicateStatus->getStyle()->getFont()->getColor()->setRGB('B91C1C');
        $duplicateStatus->getStyle()->getFont()->setBold(true);
        $sheet->getStyle("E11:E{$templateMaxRow}")->setConditionalStyles([$duplicateStatus]);

        $sheet->freezePane('A11');
        $sheet->setAutoFilter("A10:E{$templateMaxRow}");
        $sheet->getColumnDimension('A')->setWidth(30);
        $sheet->getColumnDimension('B')->setWidth(16);
        $sheet->getColumnDimension('C')->setWidth(14);
        $sheet->getColumnDimension('D')->setWidth(34);
        $sheet->getColumnDimension('E')->setWidth(28);
        $sheet->getColumnDimension('F')->setVisible(false);
        $sheet->getColumnDimension('G')->setVisible(false);
        $sheet->getColumnDimension('H')->setVisible(false);

        $sheet->getStyle('B3')->getProtection()->setLocked(Protection::PROTECTION_UNPROTECTED);
        $sheet->getStyle('B4')->getProtection()->setLocked(Protection::PROTECTION_UNPROTECTED);
        $sheet->getStyle('B6')->getProtection()->setLocked(Protection::PROTECTION_UNPROTECTED);
        $sheet->getStyle('B7')->getProtection()->setLocked(Protection::PROTECTION_UNPROTECTED);
        $sheet->getStyle("A11:C{$templateMaxRow}")->getProtection()->setLocked(Protection::PROTECTION_UNPROTECTED);
        $sheet->getProtection()->setSheet(true);
        $sheet->getProtection()->setAutoFilter(true);
        $sheet->getProtection()->setSort(true);
        $sheet->getProtection()->setInsertRows(false);
        $sheet->getProtection()->setDeleteRows(false);

        ExcelStyleHelper::configurePrintSetup($sheet, true, 10);

        return [];
    }
}
