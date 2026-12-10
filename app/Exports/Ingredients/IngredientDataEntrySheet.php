<?php

namespace App\Exports\Ingredients;

use App\Models\Ingredient;
use App\Models\Unit;
use App\Exports\Common\ExcelStyleHelper;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Style\Conditional;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Protection;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class IngredientDataEntrySheet implements FromCollection, WithTitle, WithHeadings, WithMapping, WithStyles
{
    public function title(): string
    {
        return 'Data Entry';
    }

    public function headings(): array
    {
        return [
            'Action',
            'Ingredient Name',
            'Base Unit',
            'Reorder Level',
            'Status',
            'Current Stock (Info)',
            'Row Status (Auto)',
            'Internal ID',
        ];
    }

    public function collection()
    {
        return Ingredient::with(['baseUnit', 'inventory'])->orderBy('name', 'asc')->get();
    }

    public function map($ingredient): array
    {
        $qty    = (float) ($ingredient->inventory->quantity ?? 0);
        $symbol = $ingredient->baseUnit->symbol ?? 'g';

        return [
            'KEEP',
            $ingredient->name,
            $symbol,
            $ingredient->reorder_level !== null ? (float) $ingredient->reorder_level : '',
            $ingredient->is_active ? 'Active' : 'Inactive',
            number_format($qty, 2) . ' ' . $symbol,
            '', // Populated dynamically via Excel formula in styles()
            $ingredient->id,
        ];
    }

    public function styles(Worksheet $sheet)
    {
        ExcelStyleHelper::setTabColor($sheet, ExcelStyleHelper::TAB_ENTRY);
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A1:H1', ExcelStyleHelper::COLOR_HEADER_BG);

        $dataRowCount   = max(1, $sheet->getHighestRow());
        $templateMaxRow = max($dataRowCount + 50, 150);
        $activeCount    = Ingredient::count();
        $snapshotLast   = max(7, 6 + $activeCount);
        $trashedCount   = Ingredient::onlyTrashed()->count();
        $archivedStart  = max(6, 6 + $activeCount) + 4;
        $archivedEnd    = $archivedStart + max(0, $trashedCount - 1);

        $baseUnitsCount = Unit::active()->whereColumn('symbol', 'base_unit')->count();
        if ($baseUnitsCount === 0) {
            $baseUnitsCount = Unit::active()->count();
        }
        $unitsLastRow = max(4, 3 + $baseUnitsCount);

        for ($row = 2; $row <= $templateMaxRow; $row++) {
            // Live Row Status formula (Column G)
            $archivedBranch = $trashedCount > 0
                ? "IF(COUNTIF('Live DB Snapshot'!\$B\${$archivedStart}:\$B\${$archivedEnd},B{$row})>0,\"Archived (Use RESTORE)\",\"New Ingredient\")"
                : "\"New Ingredient\"";
            $formula = "=IF(AND(TRIM(A{$row})=\"\",TRIM(B{$row})=\"\"),\"\",IF(UPPER(TRIM(A{$row}))=\"DELETE\",\"Marked for Delete\",IF(UPPER(TRIM(A{$row}))=\"RESTORE\",\"Restore Archived\",IF(COUNTIF(B\$2:B\${$templateMaxRow},B{$row})>1,\"Duplicate in Sheet\",IF(H{$row}<>\"\",\"Existing Record\",IF(COUNTIF('Live DB Snapshot'!\$B\$7:\$B\${$snapshotLast},B{$row})>0,\"Matches Existing Name\",{$archivedBranch}))))))";
            $sheet->setCellValue("G{$row}", $formula);

            // Action Dropdown (Column A)
            $actionValidation = $sheet->getCell("A{$row}")->getDataValidation();
            $actionValidation->setType(DataValidation::TYPE_LIST);
            $actionValidation->setErrorStyle(DataValidation::STYLE_STOP);
            $actionValidation->setAllowBlank(true);
            $actionValidation->setShowInputMessage(true);
            $actionValidation->setShowErrorMessage(true);
            $actionValidation->setShowDropDown(true);
            $actionValidation->setPromptTitle('Row Action');
            $actionValidation->setPrompt('Choose NEW, UPDATE, DELETE, KEEP, or RESTORE.');
            $actionValidation->setErrorTitle('Invalid Action');
            $actionValidation->setError('Action must be NEW, UPDATE, DELETE, KEEP, or RESTORE.');
            $actionValidation->setFormula1('"NEW,UPDATE,DELETE,KEEP,RESTORE"');

            // Base Unit Dropdown (Column C) backed by Units Reference sheet
            $unitValidation = $sheet->getCell("C{$row}")->getDataValidation();
            $unitValidation->setType(DataValidation::TYPE_LIST);
            $unitValidation->setErrorStyle(DataValidation::STYLE_STOP);
            $unitValidation->setAllowBlank(false);
            $unitValidation->setShowInputMessage(true);
            $unitValidation->setShowErrorMessage(true);
            $unitValidation->setShowDropDown(true);
            $unitValidation->setPromptTitle('Base Unit');
            $unitValidation->setPrompt('Select a valid base unit from the dropdown.');
            $unitValidation->setErrorTitle('Invalid Base Unit');
            $unitValidation->setError('Please select a Base Unit from the Units Reference dropdown.');
            $unitValidation->setFormula1("='Units Reference'!\$C\$4:\$C\${$unitsLastRow}");

            // Reorder Level numeric >= 0 validation (Column D)
            $reorderValidation = $sheet->getCell("D{$row}")->getDataValidation();
            $reorderValidation->setType(DataValidation::TYPE_DECIMAL);
            $reorderValidation->setOperator(DataValidation::OPERATOR_GREATERTHANOREQUAL);
            $reorderValidation->setErrorStyle(DataValidation::STYLE_STOP);
            $reorderValidation->setAllowBlank(true);
            $reorderValidation->setShowErrorMessage(true);
            $reorderValidation->setErrorTitle('Invalid Reorder Level');
            $reorderValidation->setError('Reorder level must be 0 or greater.');
            $reorderValidation->setFormula1('0');

            // Status Dropdown (Column E)
            $statusValidation = $sheet->getCell("E{$row}")->getDataValidation();
            $statusValidation->setType(DataValidation::TYPE_LIST);
            $statusValidation->setErrorStyle(DataValidation::STYLE_STOP);
            $statusValidation->setAllowBlank(false);
            $statusValidation->setShowInputMessage(true);
            $statusValidation->setShowErrorMessage(true);
            $statusValidation->setShowDropDown(true);
            $statusValidation->setPromptTitle('Ingredient Status');
            $statusValidation->setPrompt('Choose Active or Inactive.');
            $statusValidation->setErrorTitle('Invalid Status');
            $statusValidation->setError('Status must be Active or Inactive.');
            $statusValidation->setFormula1('"Active,Inactive"');
        }

        // Apply consistent table typography, borders, and alignment across editable & template rows
        ExcelStyleHelper::applyDataTableStyle($sheet, 2, $templateMaxRow, 'A', 'E', false);
        ExcelStyleHelper::applyDataTableStyle($sheet, 2, $templateMaxRow, 'F', 'G', false);
        $sheet->getStyle("A2:A{$templateMaxRow}")->getAlignment()->setHorizontal('center');
        $sheet->getStyle("C2:C{$templateMaxRow}")->getAlignment()->setHorizontal('center');
        $sheet->getStyle("D2:D{$templateMaxRow}")->getNumberFormat()->setFormatCode('#,##0.###');
        $sheet->getStyle("D2:D{$templateMaxRow}")->getAlignment()->setHorizontal('right');
        $sheet->getStyle("E2:E{$templateMaxRow}")->getAlignment()->setHorizontal('center');
        $sheet->getStyle("F2:F{$templateMaxRow}")->getAlignment()->setHorizontal('right');

        // Visual styling for informational & auto-status columns (F & G)
        $sheet->getStyle("F2:G{$templateMaxRow}")->applyFromArray([
            'fill' => [
                'fillType'   => Fill::FILL_SOLID,
                'startColor' => ['rgb' => ExcelStyleHelper::COLOR_MUTED_BG],
            ],
            'font' => [
                'color' => ['rgb' => ExcelStyleHelper::COLOR_TEXT_MUTED],
            ],
        ]);

        // Conditional Formatting for Action (Column A)
        $condActionDelete = new Conditional();
        $condActionDelete->setConditionType(Conditional::CONDITION_CELLIS)
            ->setOperatorType(Conditional::OPERATOR_EQUAL)
            ->addCondition('"DELETE"');
        $condActionDelete->getStyle()->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FEE2E2');
        $condActionDelete->getStyle()->getFont()->getColor()->setRGB('B91C1C');
        $condActionDelete->getStyle()->getFont()->setBold(true);

        $condActionRestore = new Conditional();
        $condActionRestore->setConditionType(Conditional::CONDITION_CELLIS)
            ->setOperatorType(Conditional::OPERATOR_EQUAL)
            ->addCondition('"RESTORE"');
        $condActionRestore->getStyle()->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('EDE9FE');
        $condActionRestore->getStyle()->getFont()->getColor()->setRGB('6D28D9');
        $condActionRestore->getStyle()->getFont()->setBold(true);
        $sheet->getStyle("A2:A{$templateMaxRow}")->setConditionalStyles([$condActionDelete, $condActionRestore]);

        // Conditional Formatting for Row Status (Column G)
        $condMarkedDelete = new Conditional();
        $condMarkedDelete->setConditionType(Conditional::CONDITION_CELLIS)
            ->setOperatorType(Conditional::OPERATOR_EQUAL)
            ->addCondition('"Marked for Delete"');
        $condMarkedDelete->getStyle()->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FEE2E2');
        $condMarkedDelete->getStyle()->getFont()->getColor()->setRGB('B91C1C');
        $condMarkedDelete->getStyle()->getFont()->setBold(true);

        $condNew = new Conditional();
        $condNew->setConditionType(Conditional::CONDITION_CELLIS)
            ->setOperatorType(Conditional::OPERATOR_EQUAL)
            ->addCondition('"New Ingredient"');
        $condNew->getStyle()->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('DCFCE7');
        $condNew->getStyle()->getFont()->getColor()->setRGB('15803D');
        $condNew->getStyle()->getFont()->setBold(true);

        $condExisting = new Conditional();
        $condExisting->setConditionType(Conditional::CONDITION_CELLIS)
            ->setOperatorType(Conditional::OPERATOR_EQUAL)
            ->addCondition('"Existing Record"');
        $condExisting->getStyle()->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E0F2FE');
        $condExisting->getStyle()->getFont()->getColor()->setRGB('0369A1');

        $condDupSheet = new Conditional();
        $condDupSheet->setConditionType(Conditional::CONDITION_CELLIS)
            ->setOperatorType(Conditional::OPERATOR_EQUAL)
            ->addCondition('"Duplicate in Sheet"');
        $condDupSheet->getStyle()->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FEE2E2');
        $condDupSheet->getStyle()->getFont()->getColor()->setRGB('B91C1C');
        $condDupSheet->getStyle()->getFont()->setBold(true);

        $condMatchDb = new Conditional();
        $condMatchDb->setConditionType(Conditional::CONDITION_CELLIS)
            ->setOperatorType(Conditional::OPERATOR_EQUAL)
            ->addCondition('"Matches Existing Name"');
        $condMatchDb->getStyle()->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FEF3C7');
        $condMatchDb->getStyle()->getFont()->getColor()->setRGB('B45309');
        $condMatchDb->getStyle()->getFont()->setBold(true);

        $condRestoreArchived = new Conditional();
        $condRestoreArchived->setConditionType(Conditional::CONDITION_CELLIS)
            ->setOperatorType(Conditional::OPERATOR_EQUAL)
            ->addCondition('"Restore Archived"');
        $condRestoreArchived->getStyle()->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('EDE9FE');
        $condRestoreArchived->getStyle()->getFont()->getColor()->setRGB('6D28D9');
        $condRestoreArchived->getStyle()->getFont()->setBold(true);

        $condArchivedMatch = new Conditional();
        $condArchivedMatch->setConditionType(Conditional::CONDITION_CELLIS)
            ->setOperatorType(Conditional::OPERATOR_EQUAL)
            ->addCondition('"Archived (Use RESTORE)"');
        $condArchivedMatch->getStyle()->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FEF3C7');
        $condArchivedMatch->getStyle()->getFont()->getColor()->setRGB('B45309');
        $condArchivedMatch->getStyle()->getFont()->setBold(true);

        $sheet->getStyle("G2:G{$templateMaxRow}")->setConditionalStyles([
            $condMarkedDelete,
            $condRestoreArchived,
            $condNew,
            $condExisting,
            $condDupSheet,
            $condMatchDb,
            $condArchivedMatch,
        ]);

        // Freeze header, add AutoFilter, set clean column widths, hide Internal ID (H)
        $sheet->freezePane('A2');
        $sheet->setAutoFilter("A1:G{$templateMaxRow}");

        $sheet->getColumnDimension('A')->setWidth(13);
        $sheet->getColumnDimension('B')->setWidth(32);
        $sheet->getColumnDimension('C')->setWidth(14);
        $sheet->getColumnDimension('D')->setWidth(16);
        $sheet->getColumnDimension('E')->setWidth(14);
        $sheet->getColumnDimension('F')->setWidth(22);
        $sheet->getColumnDimension('G')->setWidth(24);
        $sheet->getColumnDimension('H')->setVisible(false);

        // Unlock editable data-entry columns (A:E) and protect read-only info/formula/ID columns (F:H)
        $sheet->getStyle("A2:E{$templateMaxRow}")
            ->getProtection()
            ->setLocked(Protection::PROTECTION_UNPROTECTED);

        $sheet->getProtection()->setSheet(true);
        $sheet->getProtection()->setAutoFilter(false);
        $sheet->getProtection()->setSort(false);
        $sheet->getProtection()->setInsertRows(false);
        $sheet->getProtection()->setDeleteRows(false);

        ExcelStyleHelper::configurePrintSetup($sheet, true, 1);

        return [];
    }
}
