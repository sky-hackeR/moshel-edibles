<?php

namespace App\Exports\Sales;

use App\Models\SaleItem;
use App\Exports\Common\ExcelStyleHelper;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class SalesItemizedBreakdownSheet implements FromCollection, WithTitle, WithHeadings, WithMapping, WithStyles
{
    public function title(): string
    {
        return 'Itemized Line Items';
    }

    public function headings(): array
    {
        return [
            'Sale Reference',
            'Sale Date',
            'Product ID',
            'Product Name',
            'Unit Sold',
            'Quantity Sold',
            'Unit Price (₦)',
            'Line Total (₦)',
        ];
    }

    public function collection()
    {
        return SaleItem::with(['sale', 'product'])->latest('created_at')->get();
    }

    public function map($item): array
    {
        return [
            $item->sale->reference_no ?? '-',
            $item->sale && $item->sale->created_at ? $item->sale->created_at->format('Y-m-d H:i') : '-',
            $item->product_id,
            $item->product->name ?? 'Unknown Product',
            $item->product->sales_unit ?? 'Pcs',
            (float) $item->quantity,
            (float) $item->unit_price,
            (float) $item->total_price,
        ];
    }

    public function styles(Worksheet $sheet)
    {
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A1:H1', ExcelStyleHelper::COLOR_HEADER_BG);
        ExcelStyleHelper::autoSizeColumns($sheet, 'A', 'H');

        $lastRow = $sheet->getHighestRow();
        if ($lastRow > 1) {
            $sheet->getStyle("G2:H{$lastRow}")->getNumberFormat()->setFormatCode('#,##0.00');
        }

        return [];
    }
}
