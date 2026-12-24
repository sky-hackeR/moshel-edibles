<?php

namespace App\Exports\Customers;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class CustomerWorkbookExport implements WithMultipleSheets
{
    public function sheets(): array
    {
        return [
            'Customer Snapshot' => new CustomerSnapshotDashboardSheet(),
        ];
    }
}
