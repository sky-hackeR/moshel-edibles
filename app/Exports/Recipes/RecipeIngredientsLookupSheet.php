<?php

namespace App\Exports\Recipes;

use App\Models\Ingredient;
use App\Exports\Common\ExcelStyleHelper;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class RecipeIngredientsLookupSheet implements WithTitle, WithStyles
{
    public function title(): string
    {
        return 'Ingredients Reference';
    }

    public function styles(Worksheet $sheet)
    {
        ExcelStyleHelper::applyTitleBanner($sheet, 'A1:E1', 'MOSHEL ERP — INGREDIENTS MASTER REFERENCE', 'Use these exact names or IDs in Data Entry');

        $headers = [
            'Ingredient ID',
            'Ingredient Name (Exact)',
            'Base Unit Symbol',
            'Current Stock',
            'Status',
        ];

        $sheet->fromArray($headers, null, 'A3');
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A3:E3');

        $ingredients = Ingredient::with(['baseUnit', 'inventory'])->where('is_active', true)->orderBy('name', 'asc')->get();
        $rowNum = 4;
        foreach ($ingredients as $ing) {
            $sheet->setCellValue("A{$rowNum}", $ing->id);
            $sheet->setCellValue("B{$rowNum}", $ing->name);
            $sheet->setCellValue("C{$rowNum}", $ing->baseUnit->symbol ?? 'g');
            $sheet->setCellValue("D{$rowNum}", (float) ($ing->inventory->quantity ?? 0));
            $sheet->setCellValue("E{$rowNum}", $ing->is_active ? 'ACTIVE' : 'INACTIVE');
            $rowNum++;
        }

        ExcelStyleHelper::autoSizeColumns($sheet, 'A', 'E');
        return [];
    }
}
