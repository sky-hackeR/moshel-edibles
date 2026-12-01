<?php

namespace App\Exports\Ingredients;

use App\Models\Ingredient;
use App\Exports\Common\ExcelStyleHelper;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class IngredientSnapshotDashboardSheet implements WithTitle, WithStyles
{
    public function title(): string
    {
        return 'Live DB Snapshot';
    }

    public function styles(Worksheet $sheet)
    {
        ExcelStyleHelper::applyTitleBanner($sheet, 'A1:H1', 'MOSHEL ERP — INGREDIENTS REAL-TIME INVENTORY SNAPSHOT', 'As of ' . now()->format('d M Y H:i:s'));

        $ingredients = Ingredient::with(['baseUnit', 'inventory'])->get();

        $totalCount    = $ingredients->count();
        $activeCount   = $ingredients->where('is_active', true)->count();
        $totalValuation = 0;
        $lowStockCount = 0;

        foreach ($ingredients as $ing) {
            $qty = $ing->inventory->quantity ?? 0;
            $avgCost = $ing->inventory->average_cost ?? 0;
            $totalValuation += ($qty * $avgCost);
            $reorder = $ing->effective_reorder_level;
            if ($qty <= $reorder) {
                $lowStockCount++;
            }
        }

        // Metric Summary Cards
        $sheet->setCellValue('A3', 'Total Ingredients');
        $sheet->setCellValue('A4', $totalCount);
        $sheet->setCellValue('C3', 'Active Items');
        $sheet->setCellValue('C4', $activeCount);
        $sheet->setCellValue('E3', 'Low Stock / Alert');
        $sheet->setCellValue('E4', $lowStockCount);
        $sheet->setCellValue('G3', 'Total Stock Valuation (₦)');
        $sheet->setCellValue('G4', number_format($totalValuation, 2));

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
            'Ingredient Name',
            'Base Unit',
            'Current Stock (Base)',
            'Average Unit Cost (₦)',
            'Total Valuation (₦)',
            'Reorder Level',
            'Stock Health Status',
        ];

        $sheet->fromArray($headers, null, 'A6');
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A6:H6');

        $rowNum = 7;
        foreach ($ingredients as $ing) {
            $qty = (float) ($ing->inventory->quantity ?? 0);
            $avgCost = (float) ($ing->inventory->average_cost ?? 0);
            $val = $qty * $avgCost;
            $reorder = (float) $ing->effective_reorder_level;

            $status = 'NORMAL';
            if ($qty <= 0) {
                $status = 'OUT OF STOCK';
            } elseif ($qty <= $reorder) {
                $status = 'LOW STOCK WARNING';
            }

            $sheet->setCellValue("A{$rowNum}", $ing->id);
            $sheet->setCellValue("B{$rowNum}", $ing->name);
            $sheet->setCellValue("C{$rowNum}", $ing->baseUnit->symbol ?? '-');
            $sheet->setCellValue("D{$rowNum}", $qty);
            $sheet->setCellValue("E{$rowNum}", $avgCost);
            $sheet->setCellValue("F{$rowNum}", $val);
            $sheet->setCellValue("G{$rowNum}", $reorder);
            $sheet->setCellValue("H{$rowNum}", $status);

            // Conditional formatting color for status
            if ($status === 'OUT OF STOCK') {
                $sheet->getStyle("H{$rowNum}")->getFont()->getColor()->setRGB('DC2626');
                $sheet->getStyle("H{$rowNum}")->getFont()->setBold(true);
            } elseif ($status === 'LOW STOCK WARNING') {
                $sheet->getStyle("H{$rowNum}")->getFont()->getColor()->setRGB('D97706');
                $sheet->getStyle("H{$rowNum}")->getFont()->setBold(true);
            } else {
                $sheet->getStyle("H{$rowNum}")->getFont()->getColor()->setRGB('059669');
            }

            $rowNum++;
        }

        ExcelStyleHelper::autoSizeColumns($sheet, 'A', 'H');
        return [];
    }
}
