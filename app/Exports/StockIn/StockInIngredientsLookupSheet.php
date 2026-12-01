<?php

namespace App\Exports\StockIn;

use App\Models\Ingredient;
use App\Exports\Common\ExcelStyleHelper;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class StockInIngredientsLookupSheet implements WithTitle, WithStyles
{
    public function title(): string
    {
        return 'Ingredients Reference';
    }

    public function styles(Worksheet $sheet)
    {
        ExcelStyleHelper::applyTitleBanner($sheet, 'A1:F1', 'MOSHEL ERP — INGREDIENTS MASTER LOOKUP', 'Copy exact names or IDs into Data Entry');

        $headers = [
            'Ingredient ID',
            'Ingredient Name (Exact)',
            'Base Unit',
            'Current Stock (Base)',
            'Current Average Cost (₦)',
            'Status',
        ];

        $sheet->fromArray($headers, null, 'A3');
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A3:F3');

        $ingredients = Ingredient::with(['baseUnit', 'inventory'])->where('is_active', true)->orderBy('name', 'asc')->get();
        $rowNum = 4;
        foreach ($ingredients as $ing) {
            $sheet->setCellValue("A{$rowNum}", $ing->id);
            $sheet->setCellValue("B{$rowNum}", $ing->name);
            $sheet->setCellValue("C{$rowNum}", $ing->baseUnit->symbol ?? '-');
            $sheet->setCellValue("D{$rowNum}", (float) ($ing->inventory->quantity ?? 0));
            $sheet->setCellValue("E{$rowNum}", (float) ($ing->inventory->average_cost ?? 0));
            $sheet->setCellValue("F{$rowNum}", $ing->is_active ? 'ACTIVE' : 'INACTIVE');
            $rowNum++;
        }

        ExcelStyleHelper::autoSizeColumns($sheet, 'A', 'F');
        return [];
    }
}
