<?php

namespace App\Exports\Recipes;

use App\Models\Product;
use App\Exports\Common\ExcelStyleHelper;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class RecipeProductsLookupSheet implements WithTitle, WithStyles
{
    public function title(): string
    {
        return 'Products Reference';
    }

    public function styles(Worksheet $sheet)
    {
        ExcelStyleHelper::setTabColor($sheet, ExcelStyleHelper::TAB_REFERENCE);
        ExcelStyleHelper::applyTitleBanner($sheet, 'A1:E1', 'MOSHEL ERP — ACTIVE PRODUCTS REFERENCE', 'Each active product has its own recipe worksheet');

        $headers = [
            'Ref',
            'Product Name (Exact)',
            'Sales Unit',
            'Selling Price (₦)',
            'Standard Batch Yield',
            'Recipe Status',
        ];

        $sheet->fromArray($headers, null, 'A3');
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A3:F3');

        $products = Product::with('recipe')->where('is_active', true)->orderBy('name', 'asc')->get();
        $rowNum = 4;
        foreach ($products as $p) {
            $sheet->setCellValue("A{$rowNum}", $p->id);
            $sheet->setCellValue("B{$rowNum}", $p->name);
            $sheet->setCellValue("C{$rowNum}", $p->sales_unit_singular);
            $sheet->setCellValue("D{$rowNum}", (float) $p->selling_price);
            $sheet->setCellValue("E{$rowNum}", $p->recipe?->standard_yield_quantity ?: 'Needs review');
            $sheet->setCellValue("F{$rowNum}", $p->recipe ? 'CONFIGURED (' . $p->recipe->name . ')' : 'NOT CONFIGURED');
            $rowNum++;
        }

        $lastRow = $rowNum - 1;
        if ($lastRow >= 4) {
            ExcelStyleHelper::applyDataTableStyle($sheet, 4, $lastRow, 'A', 'F', true);
            $sheet->getStyle("A4:A{$lastRow}")->getAlignment()->setHorizontal('center');
            $sheet->getStyle("C4:C{$lastRow}")->getAlignment()->setHorizontal('center');
            ExcelStyleHelper::applyCurrencyFormat($sheet, "D4:D{$lastRow}");
            ExcelStyleHelper::applyNumberFormat($sheet, "E4:E{$lastRow}", 3);
        }

        $sheet->freezePane('A4');
        $sheet->setAutoFilter("A3:F" . max(4, $lastRow));
        ExcelStyleHelper::autoSizeColumns($sheet, 'A', 'F');
        ExcelStyleHelper::configurePrintSetup($sheet, true, 3);
        $sheet->getProtection()->setSheet(true);

        return [];
    }
}
