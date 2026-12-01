<?php

namespace App\Exports\Sales;

use App\Models\Sale;
use App\Models\SaleItem;
use App\Exports\Common\ExcelStyleHelper;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class SalesExecutiveDashboardSheet implements WithTitle, WithStyles
{
    public function title(): string
    {
        return 'Executive Dashboard';
    }

    public function styles(Worksheet $sheet)
    {
        ExcelStyleHelper::applyTitleBanner($sheet, 'A1:H1', 'MOSHEL ERP — SALES & REVENUE EXECUTIVE DASHBOARD', 'Generated ' . now()->format('d M Y H:i'));

        $totalSalesCount = Sale::count();
        $paidSales = Sale::where('payment_status', 'paid')->get();
        $totalRevenue = $paidSales->sum('payable_amount');
        $totalDiscounts = $paidSales->sum('discount_amount');
        $avgOrderValue = $paidSales->count() > 0 ? ($totalRevenue / $paidSales->count()) : 0;

        // In-Store vs Storefront
        $posRevenue = $paidSales->where('is_in_store', true)->sum('payable_amount');
        $storefrontRevenue = $paidSales->where('is_in_store', false)->sum('payable_amount');

        // Top Metrics Row
        $sheet->setCellValue('A3', 'Total Revenue (₦)');
        $sheet->setCellValue('A4', number_format($totalRevenue, 2));

        $sheet->setCellValue('C3', 'Total Paid Orders');
        $sheet->setCellValue('C4', number_format($paidSales->count()));

        $sheet->setCellValue('E3', 'Average Order Value (₦)');
        $sheet->setCellValue('E4', number_format($avgOrderValue, 2));

        $sheet->setCellValue('G3', 'Total Discounts Given (₦)');
        $sheet->setCellValue('G4', number_format($totalDiscounts, 2));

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

        // Section: Revenue by Channel
        $sheet->setCellValue('A7', 'REVENUE BY CHANNEL');
        $sheet->getStyle('A7')->getFont()->setBold(true)->setSize(11);

        $sheet->setCellValue('A8', 'Sales Channel');
        $sheet->setCellValue('B8', 'Orders Count');
        $sheet->setCellValue('C8', 'Revenue (₦)');
        $sheet->setCellValue('D8', 'Share of Total');
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A8:D8');

        $posOrders = $paidSales->where('is_in_store', true)->count();
        $storeOrders = $paidSales->where('is_in_store', false)->count();

        $sheet->setCellValue('A9', 'Point of Sale (In-Store)');
        $sheet->setCellValue('B9', $posOrders);
        $sheet->setCellValue('C9', $posRevenue);
        $sheet->setCellValue('D9', $totalRevenue > 0 ? round(($posRevenue / $totalRevenue) * 100, 1) . '%' : '0%');

        $sheet->setCellValue('A10', 'Online Storefront');
        $sheet->setCellValue('B10', $storeOrders);
        $sheet->setCellValue('C10', $storefrontRevenue);
        $sheet->setCellValue('D10', $totalRevenue > 0 ? round(($storefrontRevenue / $totalRevenue) * 100, 1) . '%' : '0%');

        // Section: Payment Methods Breakdown
        $sheet->setCellValue('F7', 'PAYMENT METHODS BREAKDOWN');
        $sheet->getStyle('F7')->getFont()->setBold(true)->setSize(11);

        $sheet->setCellValue('F8', 'Payment Method');
        $sheet->setCellValue('G8', 'Transactions');
        $sheet->setCellValue('H8', 'Amount (₦)');
        ExcelStyleHelper::applyHeaderStyle($sheet, 'F8:H8');

        $paymentGroups = $paidSales->groupBy(function ($s) {
            return strtoupper($s->payment_method ?: 'UNKNOWN');
        });

        $rowNum = 9;
        foreach ($paymentGroups as $method => $sales) {
            $sheet->setCellValue("F{$rowNum}", $method);
            $sheet->setCellValue("G{$rowNum}", $sales->count());
            $sheet->setCellValue("H{$rowNum}", $sales->sum('payable_amount'));
            $rowNum++;
        }

        // Auto-format currency
        $sheet->getStyle('C9:C10')->getNumberFormat()->setFormatCode('#,##0.00');
        if ($rowNum > 9) {
            $sheet->getStyle("H9:H" . ($rowNum - 1))->getNumberFormat()->setFormatCode('#,##0.00');
        }

        ExcelStyleHelper::autoSizeColumns($sheet, 'A', 'H');
        return [];
    }
}
