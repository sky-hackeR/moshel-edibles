<?php

namespace App\Exports\Sales;

use App\Models\Sale;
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
        ExcelStyleHelper::setTabColor($sheet, ExcelStyleHelper::TAB_ANALYTICS);
        ExcelStyleHelper::applyTitleBanner($sheet, 'A1:H1', 'MOSHEL ERP — SALES & REVENUE EXECUTIVE SUMMARY', 'Generated ' . now()->format('d M Y H:i'));

        $paidSales      = Sale::where('payment_status', 'paid')->get();
        $totalRevenue   = $paidSales->sum('payable_amount');
        $totalDiscounts = $paidSales->sum('discount_amount');
        $avgOrderValue  = $paidSales->count() > 0 ? ($totalRevenue / $paidSales->count()) : 0;

        $posRevenue        = $paidSales->where('is_in_store', true)->sum('payable_amount');
        $storefrontRevenue = $paidSales->where('is_in_store', false)->sum('payable_amount');

        ExcelStyleHelper::applyKpiCard($sheet, 'A', 'B', 3, 4, 'Gross Paid Revenue', '₦' . number_format($totalRevenue, 2), ExcelStyleHelper::COLOR_ACCENT_GREEN);
        ExcelStyleHelper::applyKpiCard($sheet, 'C', 'D', 3, 4, 'Settled Orders', number_format($paidSales->count()), ExcelStyleHelper::COLOR_PRIMARY_NAVY);
        ExcelStyleHelper::applyKpiCard($sheet, 'E', 'F', 3, 4, 'Average Order Value', '₦' . number_format($avgOrderValue, 2), ExcelStyleHelper::COLOR_ACCENT_BLUE);
        ExcelStyleHelper::applyKpiCard($sheet, 'G', 'H', 3, 4, 'Total Discounts', '₦' . number_format($totalDiscounts, 2), ExcelStyleHelper::COLOR_ACCENT_AMBER);

        // Section 1: Revenue by Channel
        ExcelStyleHelper::applySectionHeader($sheet, 'A6:D6', 'REVENUE BY SALES CHANNEL');

        $sheet->fromArray(['Sales Channel', 'Orders', 'Revenue (₦)', 'Share'], null, 'A7');
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A7:D7');

        $posOrders   = $paidSales->where('is_in_store', true)->count();
        $storeOrders = $paidSales->where('is_in_store', false)->count();

        $sheet->setCellValue('A8', 'Point of Sale (In-Store)');
        $sheet->setCellValue('B8', $posOrders);
        $sheet->setCellValue('C8', $posRevenue);
        $sheet->setCellValue('D8', $totalRevenue > 0 ? round(($posRevenue / $totalRevenue) * 100, 1) . '%' : '0%');

        $sheet->setCellValue('A9', 'Online Storefront');
        $sheet->setCellValue('B9', $storeOrders);
        $sheet->setCellValue('C9', $storefrontRevenue);
        $sheet->setCellValue('D9', $totalRevenue > 0 ? round(($storefrontRevenue / $totalRevenue) * 100, 1) . '%' : '0%');

        ExcelStyleHelper::applyDataTableStyle($sheet, 8, 9, 'A', 'D', true);
        ExcelStyleHelper::applyNumberFormat($sheet, 'B8:B9', 0);
        ExcelStyleHelper::applyCurrencyFormat($sheet, 'C8:C9');
        $sheet->getStyle('D8:D9')->getAlignment()->setHorizontal('right');

        // Section 2: Payment Methods Breakdown
        ExcelStyleHelper::applySectionHeader($sheet, 'F6:H6', 'PAYMENT METHODS BREAKDOWN');

        $sheet->fromArray(['Payment Method', 'Transactions', 'Amount (₦)'], null, 'F7');
        ExcelStyleHelper::applyHeaderStyle($sheet, 'F7:H7');

        $paymentGroups = $paidSales->groupBy(function ($s) {
            return strtoupper($s->payment_method ?: 'UNKNOWN');
        });

        $rowNum = 8;
        foreach ($paymentGroups as $method => $sales) {
            $sheet->setCellValue("F{$rowNum}", $method);
            $sheet->setCellValue("G{$rowNum}", $sales->count());
            $sheet->setCellValue("H{$rowNum}", $sales->sum('payable_amount'));
            $rowNum++;
        }

        if ($rowNum > 8) {
            $lastPayRow = $rowNum - 1;
            ExcelStyleHelper::applyDataTableStyle($sheet, 8, $lastPayRow, 'F', 'H', true);
            ExcelStyleHelper::applyNumberFormat($sheet, "G8:G{$lastPayRow}", 0);
            ExcelStyleHelper::applyCurrencyFormat($sheet, "H8:H{$lastPayRow}");
        }

        ExcelStyleHelper::autoSizeColumns($sheet, 'A', 'H');
        $sheet->getColumnDimension('E')->setWidth(4);
        ExcelStyleHelper::configurePrintSetup($sheet, true);
        $sheet->getProtection()->setSheet(true);

        return [];
    }
}
