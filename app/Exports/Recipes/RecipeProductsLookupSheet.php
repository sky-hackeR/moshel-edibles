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
        ExcelStyleHelper::applyTitleBanner($sheet, 'A1:E1', 'MOSHEL ERP — PRODUCTS MASTER REFERENCE', 'Use these exact names or IDs in Data Entry');

        $headers = [
            'Product ID',
            'Product Name (Exact)',
            'Sales Unit',
            'Current Selling Price (₦)',
            'Recipe Already Defined?',
        ];

        $sheet->fromArray($headers, null, 'A3');
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A3:E3');

        $products = Product::with('recipe')->where('is_active', true)->orderBy('name', 'asc')->get();
        $rowNum = 4;
        foreach ($products as $p) {
            $sheet->setCellValue("A{$rowNum}", $p->id);
            $sheet->setCellValue("B{$rowNum}", $p->name);
            $sheet->setCellValue("C{$rowNum}", $p->sales_unit);
            $sheet->setCellValue("D{$rowNum}", (float) $p->selling_price);
            $sheet->setCellValue("E{$rowNum}", $p->recipe ? 'YES (' . $p->recipe->name . ')' : 'NO (Recipe Needed)');
            $rowNum++;
        }

        ExcelStyleHelper::autoSizeColumns($sheet, 'A', 'E');
        return [];
    }
}
