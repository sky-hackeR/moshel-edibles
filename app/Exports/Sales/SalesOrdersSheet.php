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
        return Sale::with(['staff', 'admin', 'customer'])->latest('created_at')->get();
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
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A1:L1', ExcelStyleHelper::COLOR_HEADER_BG);
        ExcelStyleHelper::autoSizeColumns($sheet, 'A', 'L');

        $lastRow = $sheet->getHighestRow();
        if ($lastRow > 1) {
            $sheet->getStyle("G2:I{$lastRow}")->getNumberFormat()->setFormatCode('#,##0.00');
        }

        return [];
    }
}
