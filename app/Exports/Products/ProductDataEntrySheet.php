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
        ExcelStyleHelper::setTabColor($sheet, ExcelStyleHelper::TAB_ENTRY);
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A1:E1', ExcelStyleHelper::COLOR_HEADER_BG);

        $lastRow = max(1, $sheet->getHighestRow());
        $templateMaxRow = max($lastRow + 30, 80);

        ExcelStyleHelper::applyDataTableStyle($sheet, 2, $templateMaxRow, 'A', 'E', true);
        $sheet->getStyle("A2:A{$templateMaxRow}")->getAlignment()->setHorizontal('center');
        $sheet->getStyle("A2:A{$templateMaxRow}")->getFont()->getColor()->setRGB(ExcelStyleHelper::COLOR_TEXT_MUTED);
        $sheet->getStyle("C2:C{$templateMaxRow}")->getAlignment()->setHorizontal('center');
        ExcelStyleHelper::applyCurrencyFormat($sheet, "D2:D{$templateMaxRow}");
        $sheet->getStyle("E2:E{$templateMaxRow}")->getAlignment()->setHorizontal('center');

        $sheet->freezePane('A2');
        $sheet->setAutoFilter("A1:E{$templateMaxRow}");
        $sheet->getColumnDimension('A')->setWidth(10);
        $sheet->getColumnDimension('B')->setWidth(34);
        $sheet->getColumnDimension('C')->setWidth(16);
        $sheet->getColumnDimension('D')->setWidth(18);
        $sheet->getColumnDimension('E')->setWidth(12);

        ExcelStyleHelper::configurePrintSetup($sheet, true, 1);

        return [];
    }
}
