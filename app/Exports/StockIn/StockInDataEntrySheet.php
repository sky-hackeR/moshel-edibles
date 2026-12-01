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
        ];
    }

    public function styles(Worksheet $sheet)
    {
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A1:G1', ExcelStyleHelper::COLOR_HEADER_BG);

        // Add 2 helpful sample rows so the user clearly sees how to populate it
        $sheet->setCellValue('A2', now()->format('Y-m-d'));
        $sheet->setCellValue('B2', 'Sample Supplier Ltd');
        $sheet->setCellValue('C2', 'Wheat Flour');
        $sheet->setCellValue('D2', 'kg');
        $sheet->setCellValue('E2', 50);
        $sheet->setCellValue('F2', 65000);
        $sheet->setCellValue('G2', 'Invoice #10492 - Quality Batch');

        $sheet->getStyle('A2:G2')->getFont()->setItalic(true)->getColor()->setRGB('64748B');

        ExcelStyleHelper::autoSizeColumns($sheet, 'A', 'G');
        return [];
    }
}
