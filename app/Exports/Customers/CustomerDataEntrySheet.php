<?php

namespace App\Exports\Customers;

use App\Models\Customer;
use App\Exports\Common\ExcelStyleHelper;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class CustomerDataEntrySheet implements FromCollection, WithTitle, WithHeadings, WithMapping, WithStyles
{
    public function title(): string
    {
        return 'Data Entry';
    }

    public function headings(): array
    {
        return [
            'id',
            'name',
            'email',
            'phone',
            'address',
            'status',
        ];
    }

    public function collection()
    {
        return Customer::orderBy('name', 'asc')->get();
    }

    public function map($customer): array
    {
        return [
            $customer->id,
            $customer->name,
            $customer->email,
            $customer->phone ?? '',
            $customer->address ?? '',
            $customer->status ?? 'active',
        ];
    }

    public function styles(Worksheet $sheet)
    {
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A1:F1', ExcelStyleHelper::COLOR_HEADER_BG);
        ExcelStyleHelper::autoSizeColumns($sheet, 'A', 'F');

        $lastRow = $sheet->getHighestRow();
        if ($lastRow > 1) {
            $sheet->getStyle("A2:A{$lastRow}")->getFont()->getColor()->setRGB('64748B');
        }

        return [];
    }
}
