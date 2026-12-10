<?php

namespace App\Exports\Sales;

use App\Models\Sale;
use App\Exports\Common\ExcelStyleHelper;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class SalesOrdersSheet implements FromCollection, WithTitle, WithHeadings, WithMapping, WithStyles
{
    public function title(): string
    {
        return 'Sales Orders Ledger';
    }

    public function headings(): array
    {
        return [
            'Reference No',
            'Date & Time',
            'Channel',
            'Processed By',
            'Customer Name',
            'Payment Method',
            'Total Amount (₦)',
            'Discount (₦)',
            'Payable Amount (₦)',
            'Payment Status',
            'Order Status',
            'Delivery Address',
        ];
    }

    public function collection()
    {
        return Sale::with(['staff', 'admin', 'customer'])->latest('created_at')->latest('id')->get();
    }

    public function map($sale): array
    {
        return [
            $sale->reference_no,
            $sale->created_at ? $sale->created_at->format('Y-m-d H:i') : '-',
            $sale->channel,
            $sale->seller_name ?? 'System',
            $sale->customer->name ?? 'Walk-in Customer',
            strtoupper($sale->payment_method ?? 'CASH'),
            $sale->total_amount,
            $sale->discount_amount,
            $sale->payable_amount,
            strtoupper($sale->payment_status ?? 'PENDING'),
            strtoupper($sale->order_status ?? 'COMPLETED'),
            $sale->delivery_address ?? 'In-Store Pickup',
        ];
    }

    public function styles(Worksheet $sheet)
    {
        ExcelStyleHelper::setTabColor($sheet, ExcelStyleHelper::TAB_SNAPSHOT);
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A1:L1', ExcelStyleHelper::COLOR_HEADER_BG);

        $lastRow = max(1, $sheet->getHighestRow());
        if ($lastRow > 1) {
            ExcelStyleHelper::applyDataTableStyle($sheet, 2, $lastRow, 'A', 'L', true);
            $sheet->getStyle("B2:C{$lastRow}")->getAlignment()->setHorizontal('center');
            $sheet->getStyle("F2:F{$lastRow}")->getAlignment()->setHorizontal('center');
            $sheet->getStyle("J2:K{$lastRow}")->getAlignment()->setHorizontal('center');
            ExcelStyleHelper::applyCurrencyFormat($sheet, "G2:I{$lastRow}");
        }

        $sheet->freezePane('A2');
        $sheet->setAutoFilter("A1:L{$lastRow}");
        ExcelStyleHelper::autoSizeColumns($sheet, 'A', 'L');
        ExcelStyleHelper::configurePrintSetup($sheet, true, 1);
        $sheet->getProtection()->setSheet(true);

        return [];
    }
}
