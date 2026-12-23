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
            'Product Ref',
            'Product Name',
            'Unit Sold',
            'Quantity Sold',
            'Unit Price (₦)',
            'Line Total (₦)',
        ];
    }

    public function collection()
    {
        return SaleItem::with(['sale', 'product'])->latest('created_at')->latest('id')->get();
    }

    public function map($item): array
    {
        return [
            $item->sale->reference_no ?? '-',
            $item->sale && $item->sale->created_at ? $item->sale->created_at->format('Y-m-d H:i') : '-',
            $item->product_id,
            $item->product->name ?? 'Unknown Product',
            $item->product?->salesUnitFor($item->quantity) ?? 'Units',
            (float) $item->quantity,
            (float) $item->unit_price,
            (float) $item->total_price,
        ];
    }

    public function styles(Worksheet $sheet)
    {
        ExcelStyleHelper::setTabColor($sheet, ExcelStyleHelper::TAB_REFERENCE);
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A1:H1', ExcelStyleHelper::COLOR_HEADER_BG);

        $lastRow = max(1, $sheet->getHighestRow());
        if ($lastRow > 1) {
            ExcelStyleHelper::applyDataTableStyle($sheet, 2, $lastRow, 'A', 'H', true);
            $sheet->getStyle("B2:C{$lastRow}")->getAlignment()->setHorizontal('center');
            $sheet->getStyle("E2:E{$lastRow}")->getAlignment()->setHorizontal('center');
            ExcelStyleHelper::applyNumberFormat($sheet, "F2:F{$lastRow}", 2);
            ExcelStyleHelper::applyCurrencyFormat($sheet, "G2:H{$lastRow}");
        }

        $sheet->freezePane('A2');
        $sheet->setAutoFilter("A1:H{$lastRow}");
        ExcelStyleHelper::autoSizeColumns($sheet, 'A', 'H');
        ExcelStyleHelper::configurePrintSetup($sheet, true, 1);
        $sheet->getProtection()->setSheet(true);

        return [];
    }
}
