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
        ExcelStyleHelper::setTabColor($sheet, ExcelStyleHelper::TAB_SNAPSHOT);
        ExcelStyleHelper::applyTitleBanner($sheet, 'A1:H1', 'MOSHEL ERP — CURRENT INGREDIENTS & STOCK OVERVIEW', 'As of ' . now()->format('d M Y H:i'));

        $ingredients = Ingredient::with(['baseUnit', 'inventory'])->orderBy('name', 'asc')->get();

        $totalCount     = $ingredients->count();
        $activeCount    = $ingredients->where('is_active', true)->count();
        $totalValuation = 0;
        $lowStockCount  = 0;

        foreach ($ingredients as $ing) {
            $qty     = (float) ($ing->inventory->quantity ?? 0);
            $avgCost = (float) ($ing->inventory->average_cost ?? 0);
            $totalValuation += ($qty * $avgCost);
            $reorder = (float) $ing->effective_reorder_level;
            if ($qty <= $reorder) {
                $lowStockCount++;
            }
        }

        ExcelStyleHelper::applyKpiCard($sheet, 'A', 'B', 3, 4, 'Total Ingredients', $totalCount, ExcelStyleHelper::COLOR_PRIMARY_NAVY);
        ExcelStyleHelper::applyKpiCard($sheet, 'C', 'D', 3, 4, 'Active Items', $activeCount, ExcelStyleHelper::COLOR_ACCENT_GREEN);
        ExcelStyleHelper::applyKpiCard($sheet, 'E', 'F', 3, 4, 'Low Stock Alerts', $lowStockCount, $lowStockCount > 0 ? ExcelStyleHelper::COLOR_ACCENT_AMBER : ExcelStyleHelper::COLOR_ACCENT_GREEN);
        ExcelStyleHelper::applyKpiCard($sheet, 'G', 'H', 3, 4, 'Total Stock Value', '₦' . number_format($totalValuation, 2), ExcelStyleHelper::COLOR_ACCENT_BLUE);

        $headers = [
            'Ref',
            'Ingredient Name',
            'Base Unit',
            'Current Stock',
            'Average Unit Cost (₦)',
            'Total Value (₦)',
            'Reorder Level',
            'Stock Health',
        ];

        $sheet->fromArray($headers, null, 'A6');
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A6:H6');

        $rowNum = 7;
        foreach ($ingredients as $ing) {
            $qty     = (float) ($ing->inventory->quantity ?? 0);
            $avgCost = (float) ($ing->inventory->average_cost ?? 0);
            $val     = $qty * $avgCost;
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

            $rowNum++;
        }

        $lastRow = $rowNum - 1;
        if ($lastRow >= 7) {
            ExcelStyleHelper::applyDataTableStyle($sheet, 7, $lastRow, 'A', 'H', true);
            $sheet->getStyle("A7:A{$lastRow}")->getAlignment()->setHorizontal('center');
            $sheet->getStyle("C7:C{$lastRow}")->getAlignment()->setHorizontal('center');
            $sheet->getStyle("H7:H{$lastRow}")->getAlignment()->setHorizontal('center');
            ExcelStyleHelper::applyNumberFormat($sheet, "D7:D{$lastRow}", 2);
            ExcelStyleHelper::applyCurrencyFormat($sheet, "E7:F{$lastRow}");
            ExcelStyleHelper::applyNumberFormat($sheet, "G7:G{$lastRow}", 2);

            for ($r = 7; $r <= $lastRow; $r++) {
                $status = $sheet->getCell("H{$r}")->getValue();
                if ($status === 'OUT OF STOCK') {
                    $sheet->getStyle("H{$r}")->getFont()->getColor()->setRGB(ExcelStyleHelper::COLOR_ACCENT_RED);
                    $sheet->getStyle("H{$r}")->getFont()->setBold(true);
                } elseif ($status === 'LOW STOCK WARNING') {
                    $sheet->getStyle("H{$r}")->getFont()->getColor()->setRGB(ExcelStyleHelper::COLOR_ACCENT_AMBER);
                    $sheet->getStyle("H{$r}")->getFont()->setBold(true);
                } else {
                    $sheet->getStyle("H{$r}")->getFont()->getColor()->setRGB(ExcelStyleHelper::COLOR_ACCENT_GREEN);
                }
            }
        }

        $sheet->freezePane('A7');
        $sheet->setAutoFilter("A6:H" . max(7, $lastRow));

        $archived = Ingredient::onlyTrashed()->with(['baseUnit'])->orderBy('deleted_at', 'desc')->get();
        if ($archived->isNotEmpty()) {
            $baseRow   = max(6, $lastRow);
            $secRow    = $baseRow + 2;
            $hdrRow    = $baseRow + 3;
            $archStart = $baseRow + 4;

            ExcelStyleHelper::applySectionHeader($sheet, "A{$secRow}:H{$secRow}", 'ARCHIVED / DELETED INGREDIENTS (SET ACTION TO "RESTORE" IN DATA ENTRY TO UNARCHIVE)');
            $sheet->fromArray(['Ref', 'Ingredient Name', 'Base Unit', 'Archived On', 'Reorder Level', 'Status', '', 'How to Unarchive'], null, "A{$hdrRow}");
            ExcelStyleHelper::applyHeaderStyle($sheet, "A{$hdrRow}:H{$hdrRow}");

            $r = $archStart;
            foreach ($archived as $ing) {
                $sheet->setCellValue("A{$r}", $ing->id);
                $sheet->setCellValue("B{$r}", $ing->name);
                $sheet->setCellValue("C{$r}", $ing->baseUnit->symbol ?? '-');
                $sheet->setCellValue("D{$r}", $ing->deleted_at ? $ing->deleted_at->format('d M Y H:i') : '-');
                $sheet->setCellValue("E{$r}", $ing->reorder_level !== null ? (float) $ing->reorder_level : '-');
                $sheet->setCellValue("F{$r}", 'Archived');
                $sheet->setCellValue("G{$r}", '');
                $sheet->setCellValue("H{$r}", 'Use Action = RESTORE');
                $r++;
            }
            $archEnd = $r - 1;
            ExcelStyleHelper::applyDataTableStyle($sheet, $archStart, $archEnd, 'A', 'H', true);
            $sheet->getStyle("A{$archStart}:A{$archEnd}")->getAlignment()->setHorizontal('center');
            $sheet->getStyle("C{$archStart}:C{$archEnd}")->getAlignment()->setHorizontal('center');
            $sheet->getStyle("F{$archStart}:F{$archEnd}")->getFont()->getColor()->setRGB(ExcelStyleHelper::COLOR_ACCENT_AMBER);
            $sheet->getStyle("H{$archStart}:H{$archEnd}")->getFont()->getColor()->setRGB('6D28D9');
            $sheet->getStyle("H{$archStart}:H{$archEnd}")->getFont()->setBold(true);
        }

        ExcelStyleHelper::autoSizeColumns($sheet, 'A', 'H');
        ExcelStyleHelper::configurePrintSetup($sheet, true, 6);
        $sheet->getProtection()->setSheet(true);

        return [];
    }
}
