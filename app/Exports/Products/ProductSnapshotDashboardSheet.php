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
        ExcelStyleHelper::setTabColor($sheet, ExcelStyleHelper::TAB_SNAPSHOT);
        ExcelStyleHelper::applyTitleBanner($sheet, 'A1:G1', 'MOSHEL ERP — CURRENT PRODUCTS & RETAIL STOCK', 'As of ' . now()->format('d M Y H:i'));

        $products = Product::with(['recipe.items'])->orderBy('name', 'asc')->get();

        $totalCount  = $products->count();
        $activeCount = $products->where('is_active', true)->count();
        $totalStock  = $products->sum('stock_on_hand');
        $retailValue = 0;

        foreach ($products as $p) {
            $retailValue += ($p->stock_on_hand * $p->selling_price);
        }

        ExcelStyleHelper::applyKpiCard($sheet, 'A', 'B', 3, 4, 'Total Products', $totalCount, ExcelStyleHelper::COLOR_PRIMARY_NAVY);
        ExcelStyleHelper::applyKpiCard($sheet, 'C', 'D', 3, 4, 'Active on POS', $activeCount, ExcelStyleHelper::COLOR_ACCENT_GREEN);
        ExcelStyleHelper::applyKpiCard($sheet, 'E', 'E', 3, 4, 'Units in Stock', number_format($totalStock, 0), ExcelStyleHelper::COLOR_ACCENT_BLUE);
        ExcelStyleHelper::applyKpiCard($sheet, 'F', 'G', 3, 4, 'Retail Stock Value', '₦' . number_format($retailValue, 2), ExcelStyleHelper::COLOR_ACCENT_BLUE);

        $headers = [
            'Ref',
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
            $stock     = (float) $p->stock_on_hand;
            $price     = (float) $p->selling_price;
            $val       = $stock * $price;
            $hasRecipe = $p->recipe ? 'YES (' . $p->recipe->items->count() . ' ingredients)' : 'NO (Manual)';

            $sheet->setCellValue("A{$rowNum}", $p->id);
            $sheet->setCellValue("B{$rowNum}", $p->name);
            $sheet->setCellValue("C{$rowNum}", $p->sales_unit_singular);
            $sheet->setCellValue("D{$rowNum}", $price);
            $sheet->setCellValue("E{$rowNum}", $stock);
            $sheet->setCellValue("F{$rowNum}", $val);
            $sheet->setCellValue("G{$rowNum}", $hasRecipe);

            $rowNum++;
        }

        $lastRow = $rowNum - 1;
        if ($lastRow >= 7) {
            ExcelStyleHelper::applyDataTableStyle($sheet, 7, $lastRow, 'A', 'G', true);
            $sheet->getStyle("A7:A{$lastRow}")->getAlignment()->setHorizontal('center');
            $sheet->getStyle("C7:C{$lastRow}")->getAlignment()->setHorizontal('center');
            ExcelStyleHelper::applyCurrencyFormat($sheet, "D7:D{$lastRow}");
            ExcelStyleHelper::applyNumberFormat($sheet, "E7:E{$lastRow}", 0);
            ExcelStyleHelper::applyCurrencyFormat($sheet, "F7:F{$lastRow}");

            for ($r = 7; $r <= $lastRow; $r++) {
                $stock = (float) $sheet->getCell("E{$r}")->getValue();
                if ($stock <= 0) {
                    $sheet->getStyle("E{$r}")->getFont()->getColor()->setRGB(ExcelStyleHelper::COLOR_ACCENT_RED);
                    $sheet->getStyle("E{$r}")->getFont()->setBold(true);
                } elseif ($stock <= 10) {
                    $sheet->getStyle("E{$r}")->getFont()->getColor()->setRGB(ExcelStyleHelper::COLOR_ACCENT_AMBER);
                    $sheet->getStyle("E{$r}")->getFont()->setBold(true);
                }
            }
        }

        $sheet->freezePane('A7');
        $sheet->setAutoFilter("A6:G" . max(7, $lastRow));

        $archived = Product::onlyTrashed()->orderBy('deleted_at', 'desc')->get();
        if ($archived->isNotEmpty()) {
            $baseRow   = max(6, $lastRow);
            $secRow    = $baseRow + 2;
            $hdrRow    = $baseRow + 3;
            $archStart = $baseRow + 4;

            ExcelStyleHelper::applySectionHeader($sheet, "A{$secRow}:G{$secRow}", 'ARCHIVED / DELETED PRODUCTS (SET ACTION TO "RESTORE" IN DATA ENTRY TO UNARCHIVE)');
            $sheet->fromArray(['Ref', 'Product Name', 'Sales Unit', 'Selling Price (₦)', 'Archived On', 'Status', 'How to Unarchive'], null, "A{$hdrRow}");
            ExcelStyleHelper::applyHeaderStyle($sheet, "A{$hdrRow}:G{$hdrRow}");

            $r = $archStart;
            foreach ($archived as $p) {
                $sheet->setCellValue("A{$r}", $p->id);
                $sheet->setCellValue("B{$r}", $p->name);
                $sheet->setCellValue("C{$r}", $p->sales_unit_singular);
                $sheet->setCellValue("D{$r}", (float) $p->selling_price);
                $sheet->setCellValue("E{$r}", $p->deleted_at ? $p->deleted_at->format('d M Y H:i') : '-');
                $sheet->setCellValue("F{$r}", 'Archived');
                $sheet->setCellValue("G{$r}", 'Use Action = RESTORE');
                $r++;
            }
            $archEnd = $r - 1;
            ExcelStyleHelper::applyDataTableStyle($sheet, $archStart, $archEnd, 'A', 'G', true);
            $sheet->getStyle("A{$archStart}:A{$archEnd}")->getAlignment()->setHorizontal('center');
            $sheet->getStyle("C{$archStart}:C{$archEnd}")->getAlignment()->setHorizontal('center');
            ExcelStyleHelper::applyCurrencyFormat($sheet, "D{$archStart}:D{$archEnd}");
            $sheet->getStyle("F{$archStart}:F{$archEnd}")->getFont()->getColor()->setRGB(ExcelStyleHelper::COLOR_ACCENT_AMBER);
            $sheet->getStyle("G{$archStart}:G{$archEnd}")->getFont()->getColor()->setRGB('6D28D9');
            $sheet->getStyle("G{$archStart}:G{$archEnd}")->getFont()->setBold(true);
        }

        ExcelStyleHelper::autoSizeColumns($sheet, 'A', 'G');
        ExcelStyleHelper::configurePrintSetup($sheet, true, 6);
        $sheet->getProtection()->setSheet(true);

        return [];
    }
}
