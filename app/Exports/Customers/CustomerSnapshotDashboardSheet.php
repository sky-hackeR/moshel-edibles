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
        ExcelStyleHelper::applyTitleBanner($sheet, 'A1:F1', 'MOSHEL ERP — CUSTOMER DATABASE SNAPSHOT', 'As of ' . now()->format('d M Y H:i'));

        $totalCustomers = Customer::count();
        $verifiedCount = Customer::whereNotNull('email_verified_at')->count();
        $activeCount = Customer::where('status', 'active')->count();

        $sheet->setCellValue('A3', 'Total Customers');
        $sheet->setCellValue('A4', $totalCustomers);
        $sheet->setCellValue('C3', 'Verified Emails');
        $sheet->setCellValue('C4', $verifiedCount);
        $sheet->setCellValue('E3', 'Active Status');
        $sheet->setCellValue('E4', $activeCount);

        foreach (['A', 'C', 'E'] as $col) {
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

        $headers = [
            'Customer ID',
            'Name',
            'Email Address',
            'Phone',
            'Status',
            'Registered Date',
        ];

        $sheet->fromArray($headers, null, 'A6');
        ExcelStyleHelper::applyHeaderStyle($sheet, 'A6:F6');

        $customers = Customer::latest('created_at')->get();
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

        ExcelStyleHelper::autoSizeColumns($sheet, 'A', 'F');
        return [];
    }
}
