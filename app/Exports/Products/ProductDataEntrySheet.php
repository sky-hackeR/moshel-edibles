<?php

namespace App\Exports\Products;

use App\Models\Product;
use App\Exports\Common\ExcelStyleHelper;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ProductDataEntrySheet implements FromCollection, WithTitle, WithHeadings, WithMapping, WithStyles
{
    public function title(): string
    {
        return 'Data Entry';
    }

    public function headings(): array
    {
        return [
            'id',
            'product_name',
            'sales_unit',
            'selling_price',
            'is_active',
        ];
    }

    public function collection()
    {
        return Product::orderBy('name', 'asc')->get();
    }

    public function map($product): array
    {
        return [
            $product->id,
            $product->name,
            $product->sales_unit,
            $product->selling_price,
            $product->is_active ? 1 : 0,
        ];
    }

    public function styles(Worksheet $sheet)
    {
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A1:E1', ExcelStyleHelper::COLOR_HEADER_BG);
        ExcelStyleHelper::autoSizeColumns($sheet, 'A', 'E');

        $lastRow = $sheet->getHighestRow();
        if ($lastRow > 1) {
            $sheet->getStyle("A2:A{$lastRow}")->getFont()->getColor()->setRGB('64748B');
            $sheet->getStyle("D2:D{$lastRow}")->getNumberFormat()->setFormatCode('#,##0.00');
        }

        return [];
    }
}
