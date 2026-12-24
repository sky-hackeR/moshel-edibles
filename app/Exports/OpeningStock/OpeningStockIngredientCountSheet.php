<?php

namespace App\Exports\OpeningStock;

use App\Exports\Common\ExcelStyleHelper;
use App\Models\Ingredient;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Protection;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class OpeningStockIngredientCountSheet implements WithTitle, WithStyles
{
    public function title(): string
    {
        return 'Ingredients - Stock Count';
    }

    public function styles(Worksheet $sheet)
    {
        ExcelStyleHelper::setTabColor($sheet, ExcelStyleHelper::TAB_ENTRY);
        ExcelStyleHelper::applyTitleBanner(
            $sheet,
            'A1:H1',
            'FORMAL STOCK COUNT - RAW INGREDIENTS',
            'Only raw-material counts and base-unit costs belong on this worksheet'
        );

        $sheet->fromArray([
            ['Count Purpose', 'Formal physical stock count', 'Count Date', now()->format('Y-m-d')],
            ['Count Notes', 'Count each approved ingredient in its base unit. Review a cost only when a verified count requires it.'],
        ], null, 'A2');
        $sheet->mergeCells('D2:H2');
        $sheet->mergeCells('B3:H3');
        $sheet->getStyle('A2:H3')->getFont()->setName('Calibri')->setSize(10);
        $sheet->getStyle('A2:A3')->getFont()->setBold(true)->getColor()->setRGB(ExcelStyleHelper::COLOR_TEXT_MUTED);
        $sheet->getStyle('C2')->getFont()->setBold(true)->getColor()->setRGB(ExcelStyleHelper::COLOR_TEXT_MUTED);
        $sheet->getStyle('B2:B3')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FFFFFF');
        $sheet->getStyle('D2:H2')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(ExcelStyleHelper::COLOR_MUTED_BG);
        $sheet->getStyle('B2:H3')->getAlignment()->setWrapText(true)->setVertical('center');
        $sheet->getRowDimension(3)->setRowHeight(30);

        ExcelStyleHelper::applyNoticeBox(
            $sheet,
            'A5:H5',
            'Use this sheet only after an onboarding count or a completed formal count. Do not add a new ingredient here: it must already be approved in Ingredients. The system quantity is checked again before stock can be adjusted.',
            'warning'
        );

        $headings = [
            'Ingredient Name',
            'Base Unit',
            'System Quantity (Read Only)',
            'Counted Physical Quantity',
            'Unit Cost (NGN)',
            'Count Notes',
            'Row Status (Auto)',
            'Ingredient Internal ID',
            'Original Unit Cost',
        ];
        $sheet->fromArray($headings, null, 'A7');
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A7:H7', ExcelStyleHelper::COLOR_HEADER_BG);

        $ingredients = Ingredient::query()->with(['baseUnit', 'inventory'])->where('is_active', true)->orderBy('name')->get();
        $row = 8;
        foreach ($ingredients as $ingredient) {
            $systemQuantity = (float) ($ingredient->inventory->quantity ?? 0);
            $sheet->fromArray([
                $ingredient->name,
                $ingredient->baseUnit->symbol ?? 'unit',
                $systemQuantity,
                $systemQuantity,
                (float) ($ingredient->inventory->average_cost ?? 0),
                'Formal physical stock count',
                '',
                $ingredient->id,
                (float) ($ingredient->inventory->average_cost ?? 0),
            ], null, "A{$row}");
            $row++;
        }

        $lastRow = max(8, $row + 14);
        for ($currentRow = 8; $currentRow <= $lastRow; $currentRow++) {
            $sheet->setCellValue(
                "G{$currentRow}",
                "=IF(AND(TRIM(A{$currentRow})=\"\",TRIM(D{$currentRow})=\"\"),\"\",IF(C{$currentRow}=D{$currentRow},\"No change\",\"Count adjustment\"))"
            );

            foreach (['D' => 'Invalid physical count', 'E' => 'Invalid unit cost'] as $column => $title) {
                $validation = $sheet->getCell("{$column}{$currentRow}")->getDataValidation();
                $validation->setType(DataValidation::TYPE_DECIMAL);
                $validation->setOperator(DataValidation::OPERATOR_GREATERTHANOREQUAL);
                $validation->setErrorStyle(DataValidation::STYLE_STOP);
                $validation->setAllowBlank($column === 'E');
                $validation->setShowErrorMessage(true);
                $validation->setErrorTitle($title);
                $validation->setError($column === 'D' ? 'Enter zero or a positive physical quantity.' : 'Enter zero or a positive cost per base unit.');
                $validation->setFormula1('0');
            }
        }

        ExcelStyleHelper::applyDataTableStyle($sheet, 8, $lastRow, 'A', 'H', false);
        ExcelStyleHelper::applyNumberFormat($sheet, "C8:D{$lastRow}", 3);
        ExcelStyleHelper::applyNumberFormat($sheet, "E8:E{$lastRow}", 4);
        $sheet->getStyle("B8:C{$lastRow}")->applyFromArray([
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => ExcelStyleHelper::COLOR_MUTED_BG]],
            'font' => ['color' => ['rgb' => ExcelStyleHelper::COLOR_TEXT_MUTED]],
        ]);
        $sheet->getStyle("G8:G{$lastRow}")->applyFromArray([
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => ExcelStyleHelper::COLOR_MUTED_BG]],
            'font' => ['color' => ['rgb' => ExcelStyleHelper::COLOR_TEXT_MUTED]],
        ]);

        $sheet->freezePane('A8');
        $sheet->setAutoFilter("A7:G{$lastRow}");
        $sheet->getColumnDimension('A')->setWidth(31);
        $sheet->getColumnDimension('B')->setWidth(14);
        $sheet->getColumnDimension('C')->setWidth(24);
        $sheet->getColumnDimension('D')->setWidth(25);
        $sheet->getColumnDimension('E')->setWidth(18);
        $sheet->getColumnDimension('F')->setWidth(42);
        $sheet->getColumnDimension('G')->setWidth(22);
        $sheet->getColumnDimension('H')->setVisible(false);
        $sheet->getColumnDimension('I')->setVisible(false);

        $sheet->getStyle('B2')->getProtection()->setLocked(Protection::PROTECTION_UNPROTECTED);
        $sheet->getStyle('B3')->getProtection()->setLocked(Protection::PROTECTION_UNPROTECTED);
        $sheet->getStyle("D8:F{$lastRow}")->getProtection()->setLocked(Protection::PROTECTION_UNPROTECTED);
        $sheet->getProtection()->setSheet(true);
        $sheet->getProtection()->setAutoFilter(true);
        $sheet->getProtection()->setSort(true);

        ExcelStyleHelper::configurePrintSetup($sheet, true, 7);

        return [];
    }
}
