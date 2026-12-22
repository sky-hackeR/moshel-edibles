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
        ExcelStyleHelper::setTabColor($sheet, ExcelStyleHelper::TAB_ENTRY);
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A1:F1', ExcelStyleHelper::COLOR_HEADER_BG);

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
            $lastRow = max($rowNum + 25, 60);
        } else {
            $sheet->setCellValue('A2', 'Family Loaf 800g');
            $sheet->setCellValue('B2', 'Family Loaf Standard Yield');
            $sheet->setCellValue('C2', 'Wheat Flour');
            $sheet->setCellValue('D2', 'g');
            $sheet->setCellValue('E2', 500);
            $sheet->setCellValue('F2', 'Base flour per loaf');
            $sheet->getStyle('A2:F2')->getFont()->setItalic(true)->getColor()->setRGB(ExcelStyleHelper::COLOR_TEXT_MUTED);
            $lastRow = 60;
        }

        ExcelStyleHelper::applyDataTableStyle($sheet, 2, $lastRow, 'A', 'F', true);
        $sheet->getStyle("D2:D{$lastRow}")->getAlignment()->setHorizontal('center');
        ExcelStyleHelper::applyNumberFormat($sheet, "E2:E{$lastRow}", 3);

        $sheet->freezePane('A2');
        $sheet->setAutoFilter("A1:F{$lastRow}");
        $sheet->getColumnDimension('A')->setWidth(26);
        $sheet->getColumnDimension('B')->setWidth(28);
        $sheet->getColumnDimension('C')->setWidth(26);
        $sheet->getColumnDimension('D')->setWidth(14);
        $sheet->getColumnDimension('E')->setWidth(14);
        $sheet->getColumnDimension('F')->setWidth(36);

        ExcelStyleHelper::configurePrintSetup($sheet, true, 1);

        return [];
    }
}
