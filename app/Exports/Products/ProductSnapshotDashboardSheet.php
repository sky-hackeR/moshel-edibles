<?php

namespace App\Exports\Products;

use App\Models\Product;
use App\Exports\Common\ExcelStyleHelper;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ProductSnapshotDashboardSheet implements WithTitle, WithStyles
{
    public function title(): string
    {
        return 'Live DB Snapshot';
    }

    public function styles(Worksheet $sheet)
    {
        ExcelStyleHelper::applyTitleBanner($sheet, 'A1:G1', 'MOSHEL ERP — FINISHED PRODUCTS LIVE CATALOG & STOCK', 'As of ' . now()->format('d M Y H:i:s'));

        $products = Product::with(['recipe'])->orderBy('name', 'asc')->get();

        $totalCount    = $products->count();
        $activeCount   = $products->where('is_active', true)->count();
        $totalStock    = $products->sum('stock_on_hand');
        $retailValue   = 0;

        foreach ($products as $p) {
            $retailValue += ($p->stock_on_hand * $p->selling_price);
        }

        // Summary Cards
        $sheet->setCellValue('A3', 'Total Products');
        $sheet->setCellValue('A4', $totalCount);
        $sheet->setCellValue('C3', 'Active on POS');
        $sheet->setCellValue('C4', $activeCount);
        $sheet->setCellValue('E3', 'Total Units in Stock');
        $sheet->setCellValue('E4', number_format($totalStock, 0));
        $sheet->setCellValue('G3', 'Stock Retail Value (₦)');
        $sheet->setCellValue('G4', number_format($retailValue, 2));

        foreach (['A', 'C', 'E', 'G'] as $col) {
            $nextCol = chr(ord($col) + 1);
            $sheet->mergeCells("{$col}3:{$nextCol}3");
            $sheet->mergeCells("{$col}4:{$nextCol}4");
            $sheet->getStyle("{$col}3:{$nextCol}3")->applyFromArray([
                'font' => ['bold' => true, 'size' => 9, 'color' => ['rgb' => '64748B']],
                'alignment' => ['horizontal' => 'center'],
            ]);
            $sheet->getStyle("{$col}4:{$nextCol}4")->applyFromArray([
                'font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => '0F172A']],
                'alignment' => ['horizontal' => 'center'],
            ]);
        }

        // Table Header
        $headers = [
            'ID',
            'Product Name',
            'Sales Unit',
            'Selling Price (₦)',
            'Stock on Hand',
            'Total Retail Value (₦)',
            'Recipe Configured?',
        ];

        $sheet->fromArray($headers, null, 'A6');
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A6:G6');

        $rowNum = 7;
        foreach ($products as $p) {
            $stock = (float) $p->stock_on_hand;
            $price = (float) $p->selling_price;
            $val = $stock * $price;
            $hasRecipe = $p->recipe ? 'YES (' . $p->recipe->items->count() . ' ingredients)' : 'NO (Manual)';

            $sheet->setCellValue("A{$rowNum}", $p->id);
            $sheet->setCellValue("B{$rowNum}", $p->name);
            $sheet->setCellValue("C{$rowNum}", $p->sales_unit);
            $sheet->setCellValue("D{$rowNum}", $price);
            $sheet->setCellValue("E{$rowNum}", $stock);
            $sheet->setCellValue("F{$rowNum}", $val);
            $sheet->setCellValue("G{$rowNum}", $hasRecipe);

            if ($stock <= 0) {
                $sheet->getStyle("E{$rowNum}")->getFont()->getColor()->setRGB('DC2626');
                $sheet->getStyle("E{$rowNum}")->getFont()->setBold(true);
            } elseif ($stock <= 10) {
                $sheet->getStyle("E{$rowNum}")->getFont()->getColor()->setRGB('D97706');
                $sheet->getStyle("E{$rowNum}")->getFont()->setBold(true);
            }

            $rowNum++;
        }

        ExcelStyleHelper::autoSizeColumns($sheet, 'A', 'G');
        return [];
    }
}
