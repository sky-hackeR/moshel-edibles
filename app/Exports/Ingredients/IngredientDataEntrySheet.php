<?php

namespace App\Exports\Ingredients;

use App\Models\Ingredient;
use App\Exports\Common\ExcelStyleHelper;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class IngredientDataEntrySheet implements FromCollection, WithTitle, WithHeadings, WithMapping, WithStyles
{
    public function title(): string
    {
        return 'Data Entry';
    }

    public function headings(): array
    {
        return [
            'id',
            'ingredient_name',
            'base_unit_symbol',
            'reorder_level',
            'is_active',
        ];
    }

    public function collection()
    {
        return Ingredient::with('baseUnit')->orderBy('name', 'asc')->get();
    }

    public function map($ingredient): array
    {
        return [
            $ingredient->id,
            $ingredient->name,
            $ingredient->baseUnit->symbol ?? 'g',
            $ingredient->reorder_level ?? '',
            $ingredient->is_active ? 1 : 0,
        ];
    }

    public function styles(Worksheet $sheet)
    {
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A1:E1', ExcelStyleHelper::COLOR_HEADER_BG);
        ExcelStyleHelper::autoSizeColumns($sheet, 'A', 'E');

        // Style the ID column to show it is system managed
        $lastRow = $sheet->getHighestRow();
        if ($lastRow > 1) {
            $sheet->getStyle("A2:A{$lastRow}")->getFont()->getColor()->setRGB('64748B');
        }

        return [];
    }
}
