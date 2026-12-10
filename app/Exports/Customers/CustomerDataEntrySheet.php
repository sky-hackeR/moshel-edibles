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
        ExcelStyleHelper::setTabColor($sheet, ExcelStyleHelper::TAB_ENTRY);
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A1:F1', ExcelStyleHelper::COLOR_HEADER_BG);

        $lastRow = max(1, $sheet->getHighestRow());
        $templateMaxRow = max($lastRow + 30, 80);

        ExcelStyleHelper::applyDataTableStyle($sheet, 2, $templateMaxRow, 'A', 'F', true);
        $sheet->getStyle("A2:A{$templateMaxRow}")->getAlignment()->setHorizontal('center');
        $sheet->getStyle("A2:A{$templateMaxRow}")->getFont()->getColor()->setRGB(ExcelStyleHelper::COLOR_TEXT_MUTED);
        $sheet->getStyle("F2:F{$templateMaxRow}")->getAlignment()->setHorizontal('center');

        $sheet->freezePane('A2');
        $sheet->setAutoFilter("A1:F{$templateMaxRow}");
        $sheet->getColumnDimension('A')->setWidth(10);
        $sheet->getColumnDimension('B')->setWidth(26);
        $sheet->getColumnDimension('C')->setWidth(30);
        $sheet->getColumnDimension('D')->setWidth(18);
        $sheet->getColumnDimension('E')->setWidth(34);
        $sheet->getColumnDimension('F')->setWidth(14);

        ExcelStyleHelper::configurePrintSetup($sheet, true, 1);

        return [];
    }
}
