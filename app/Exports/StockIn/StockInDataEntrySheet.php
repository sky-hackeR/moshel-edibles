<?php

namespace App\Exports\StockIn;

use App\Exports\Common\ExcelStyleHelper;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class StockInDataEntrySheet implements WithTitle, WithHeadings, WithStyles
{
    public function title(): string
    {
        return 'Data Entry';
    }

    public function headings(): array
    {
        return [
            'purchase_date',
            'supplier',
            'ingredient_name_or_id',
            'unit_symbol',
            'quantity',
            'total_price_ngn',
            'notes',
            'supplier_invoice_reference',
        ];
    }

    public function styles(Worksheet $sheet)
    {
        ExcelStyleHelper::setTabColor($sheet, ExcelStyleHelper::TAB_ENTRY);
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A1:H1', ExcelStyleHelper::COLOR_HEADER_BG);

        ExcelStyleHelper::applyDataTableStyle($sheet, 2, 60, 'A', 'H', false);
        $sheet->getStyle('A2:A60')->getAlignment()->setHorizontal('center');
        $sheet->getStyle('D2:D60')->getAlignment()->setHorizontal('center');
        ExcelStyleHelper::applyNumberFormat($sheet, 'E2:E60', 2);
        ExcelStyleHelper::applyCurrencyFormat($sheet, 'F2:F60');

        $sheet->freezePane('A2');
        $sheet->setAutoFilter('A1:H60');
        $sheet->getColumnDimension('A')->setWidth(16);
        $sheet->getColumnDimension('B')->setWidth(24);
        $sheet->getColumnDimension('C')->setWidth(28);
        $sheet->getColumnDimension('D')->setWidth(14);
        $sheet->getColumnDimension('E')->setWidth(14);
        $sheet->getColumnDimension('F')->setWidth(18);
        $sheet->getColumnDimension('G')->setWidth(32);
        $sheet->getColumnDimension('H')->setWidth(28);

        ExcelStyleHelper::configurePrintSetup($sheet, true, 1);

        return [];
    }
}
