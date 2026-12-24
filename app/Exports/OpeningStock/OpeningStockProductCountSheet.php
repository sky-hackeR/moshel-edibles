<?php

namespace App\Exports\OpeningStock;

use App\Exports\Common\ExcelStyleHelper;
use App\Models\Product;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Protection;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class OpeningStockProductCountSheet implements WithTitle, WithStyles
{
    public function title(): string
    {
        return 'Products - Stock Count';
    }

    public function styles(Worksheet $sheet)
    {
        ExcelStyleHelper::setTabColor($sheet, ExcelStyleHelper::TAB_ENTRY);
        ExcelStyleHelper::applyTitleBanner(
            $sheet,
            'A1:G1',
            'FORMAL STOCK COUNT - FINISHED PRODUCTS',
            'Only finished product counts belong on this worksheet'
        );

        $sheet->fromArray([
            ['Count Purpose', 'Formal physical stock count', 'Count Date', now()->format('Y-m-d')],
            ['Count Notes', 'Verify finished goods on shelves, in storage, and in transit before changing the counted quantity.'],
        ], null, 'A2');
        $sheet->mergeCells('D2:F2');
        $sheet->mergeCells('B3:F3');
        $sheet->getStyle('A2:F3')->getFont()->setName('Calibri')->setSize(10);
        $sheet->getStyle('A2:A3')->getFont()->setBold(true)->getColor()->setRGB(ExcelStyleHelper::COLOR_TEXT_MUTED);
        $sheet->getStyle('C2')->getFont()->setBold(true)->getColor()->setRGB(ExcelStyleHelper::COLOR_TEXT_MUTED);
        $sheet->getStyle('B2:B3')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FFFFFF');
        $sheet->getStyle('D2:F2')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(ExcelStyleHelper::COLOR_MUTED_BG);
        $sheet->getStyle('B2:F3')->getAlignment()->setWrapText(true)->setVertical('center');
        $sheet->getRowDimension(3)->setRowHeight(30);

        ExcelStyleHelper::applyNoticeBox(
            $sheet,
            'A5:F5',
            'Use this sheet only after an onboarding count or a completed formal stock count. The system checks the downloaded system quantity again before applying any adjustment, so do not reuse an old workbook.',
            'warning'
        );

        $headings = [
            'Product Name',
            'System Quantity (Read Only)',
            'Counted Physical Quantity',
            'Count Notes',
            'Row Status (Auto)',
            'Product Internal ID',
            'Sales Unit',
        ];
        $sheet->fromArray($headings, null, 'A7');
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A7:G7', ExcelStyleHelper::COLOR_HEADER_BG);

        $products = Product::query()->where('is_active', true)->orderBy('name')->get();
        $row = 8;
        foreach ($products as $product) {
            $systemQuantity = (float) $product->stock_on_hand;
            $sheet->fromArray([
                $product->name,
                $systemQuantity,
                $systemQuantity,
                'Formal physical stock count',
                '',
                $product->id,
                $product->sales_unit_singular,
            ], null, "A{$row}");
            $row++;
        }

        $lastRow = max(8, $row + 14);
        for ($currentRow = 8; $currentRow <= $lastRow; $currentRow++) {
            $sheet->setCellValue(
                "E{$currentRow}",
                "=IF(AND(TRIM(A{$currentRow})=\"\",TRIM(C{$currentRow})=\"\"),\"\",IF(B{$currentRow}=C{$currentRow},\"No change\",\"Count adjustment\"))"
            );

            $countValidation = $sheet->getCell("C{$currentRow}")->getDataValidation();
            $countValidation->setType(DataValidation::TYPE_DECIMAL);
            $countValidation->setOperator(DataValidation::OPERATOR_GREATERTHANOREQUAL);
            $countValidation->setErrorStyle(DataValidation::STYLE_STOP);
            $countValidation->setAllowBlank(true);
            $countValidation->setShowErrorMessage(true);
            $countValidation->setErrorTitle('Invalid physical count');
            $countValidation->setError('Enter zero or a positive physical quantity.');
            $countValidation->setFormula1('0');
        }

        ExcelStyleHelper::applyDataTableStyle($sheet, 8, $lastRow, 'A', 'G', false);
        ExcelStyleHelper::applyNumberFormat($sheet, "B8:C{$lastRow}", 2);
        $sheet->getStyle("B8:B{$lastRow}")->applyFromArray([
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => ExcelStyleHelper::COLOR_MUTED_BG]],
            'font' => ['color' => ['rgb' => ExcelStyleHelper::COLOR_TEXT_MUTED]],
        ]);
        $sheet->getStyle("E8:E{$lastRow}")->applyFromArray([
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => ExcelStyleHelper::COLOR_MUTED_BG]],
            'font' => ['color' => ['rgb' => ExcelStyleHelper::COLOR_TEXT_MUTED]],
        ]);

        $sheet->freezePane('A8');
        $sheet->setAutoFilter("A7:G{$lastRow}");
        $sheet->getColumnDimension('A')->setWidth(31);
        $sheet->getColumnDimension('B')->setWidth(24);
        $sheet->getColumnDimension('C')->setWidth(25);
        $sheet->getColumnDimension('D')->setWidth(42);
        $sheet->getColumnDimension('E')->setWidth(22);
        $sheet->getColumnDimension('F')->setVisible(false);
        $sheet->getColumnDimension('G')->setWidth(18);

        $sheet->getStyle('B2')->getProtection()->setLocked(Protection::PROTECTION_UNPROTECTED);
        $sheet->getStyle('B3')->getProtection()->setLocked(Protection::PROTECTION_UNPROTECTED);
        $sheet->getStyle("C8:D{$lastRow}")->getProtection()->setLocked(Protection::PROTECTION_UNPROTECTED);
        $sheet->getProtection()->setSheet(true);
        $sheet->getProtection()->setAutoFilter(true);
        $sheet->getProtection()->setSort(true);

        ExcelStyleHelper::configurePrintSetup($sheet, true, 7);

        return [];
    }
}
