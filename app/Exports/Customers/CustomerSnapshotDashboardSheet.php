<?php

namespace App\Exports\Customers;

use App\Models\Customer;
use App\Exports\Common\ExcelStyleHelper;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class CustomerSnapshotDashboardSheet implements WithTitle, WithStyles
{
    public function title(): string
    {
        return 'Customer Snapshot';
    }

    public function styles(Worksheet $sheet)
    {
        ExcelStyleHelper::setTabColor($sheet, ExcelStyleHelper::TAB_SNAPSHOT);
        ExcelStyleHelper::applyTitleBanner($sheet, 'A1:F1', 'MOSHEL ERP — CURRENT CUSTOMER REGISTER', 'As of ' . now()->format('d M Y H:i'));

        $totalCustomers = Customer::count();
        $verifiedCount  = Customer::whereNotNull('email_verified_at')->count();
        $activeCount    = Customer::where('status', 'active')->count();

        ExcelStyleHelper::applyKpiCard($sheet, 'A', 'B', 3, 4, 'Total Customers', $totalCustomers, ExcelStyleHelper::COLOR_PRIMARY_NAVY);
        ExcelStyleHelper::applyKpiCard($sheet, 'C', 'D', 3, 4, 'Verified Emails', $verifiedCount, ExcelStyleHelper::COLOR_ACCENT_BLUE);
        ExcelStyleHelper::applyKpiCard($sheet, 'E', 'F', 3, 4, 'Active Accounts', $activeCount, ExcelStyleHelper::COLOR_ACCENT_GREEN);

        $headers = [
            'Ref',
            'Name',
            'Email Address',
            'Phone',
            'Status',
            'Registered Date',
        ];

        $sheet->fromArray($headers, null, 'A6');
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A6:F6');

        $customers = Customer::latest('created_at')->latest('id')->get();
        $rowNum = 7;
        foreach ($customers as $c) {
            $sheet->setCellValue("A{$rowNum}", $c->id);
            $sheet->setCellValue("B{$rowNum}", $c->name);
            $sheet->setCellValue("C{$rowNum}", $c->email);
            $sheet->setCellValue("D{$rowNum}", $c->phone ?? '-');
            $sheet->setCellValue("E{$rowNum}", strtoupper($c->status ?? 'ACTIVE'));
            $sheet->setCellValue("F{$rowNum}", $c->created_at ? $c->created_at->format('Y-m-d') : '-');
            $rowNum++;
        }

        $lastRow = $rowNum - 1;
        if ($lastRow >= 7) {
            ExcelStyleHelper::applyDataTableStyle($sheet, 7, $lastRow, 'A', 'F', true);
            $sheet->getStyle("A7:A{$lastRow}")->getAlignment()->setHorizontal('center');
            $sheet->getStyle("E7:F{$lastRow}")->getAlignment()->setHorizontal('center');
        }

        $sheet->freezePane('A7');
        $sheet->setAutoFilter("A6:F" . max(7, $lastRow));
        ExcelStyleHelper::autoSizeColumns($sheet, 'A', 'F');
        ExcelStyleHelper::configurePrintSetup($sheet, true, 6);
        $sheet->getProtection()->setSheet(true);

        return [];
    }
}
