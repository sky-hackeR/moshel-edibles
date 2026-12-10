<?php

namespace App\Exports\Sales;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class SalesAnalyticsWorkbookExport implements WithMultipleSheets
{
    public function sheets(): array
    {
        return [
            'Executive Dashboard' => new SalesExecutiveDashboardSheet(),
            'Sales Orders'        => new SalesOrdersSheet(),
            'Itemized Line Items' => new SalesItemizedBreakdownSheet(),
        ];
    }
}
