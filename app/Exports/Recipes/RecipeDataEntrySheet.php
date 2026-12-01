<?php

namespace App\Exports\Recipes;

use App\Models\Recipe;
use App\Exports\Common\ExcelStyleHelper;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class RecipeDataEntrySheet implements WithTitle, WithHeadings, WithStyles
{
    public function title(): string
    {
        return 'Data Entry';
    }

    public function headings(): array
    {
        return [
            'product_name_or_id',
            'recipe_name',
            'ingredient_name_or_id',
            'unit_symbol',
            'quantity',
            'recipe_notes',
        ];
    }

    public function styles(Worksheet $sheet)
    {
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A1:F1', ExcelStyleHelper::COLOR_HEADER_BG);

        // Pre-populate with current recipe definitions
        $recipes = Recipe::with(['product', 'items.ingredient', 'items.unit'])->get();
        $rowNum = 2;

        if ($recipes->isNotEmpty()) {
            foreach ($recipes as $recipe) {
                $productName = $recipe->product->name ?? $recipe->product_id;
                foreach ($recipe->items as $item) {
                    $sheet->setCellValue("A{$rowNum}", $productName);
                    $sheet->setCellValue("B{$rowNum}", $recipe->name);
                    $sheet->setCellValue("C{$rowNum}", $item->ingredient->name ?? $item->ingredient_id);
                    $sheet->setCellValue("D{$rowNum}", $item->unit->symbol ?? 'g');
                    $sheet->setCellValue("E{$rowNum}", (float) $item->quantity);
                    $sheet->setCellValue("F{$rowNum}", $recipe->note ?? '');
                    $rowNum++;
                }
            }
        } else {
            // Sample row
            $sheet->setCellValue('A2', 'Family Loaf 800g');
            $sheet->setCellValue('B2', 'Family Loaf Standard Yield');
            $sheet->setCellValue('C2', 'Wheat Flour');
            $sheet->setCellValue('D2', 'g');
            $sheet->setCellValue('E2', 500);
            $sheet->setCellValue('F2', 'Base flour per loaf');
            $sheet->getStyle('A2:F2')->getFont()->setItalic(true)->getColor()->setRGB('64748B');
        }

        ExcelStyleHelper::autoSizeColumns($sheet, 'A', 'F');
        return [];
    }
}
