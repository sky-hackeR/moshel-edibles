<?php

namespace App\Exports\Customers;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class CustomerWorkbookExport implements WithMultipleSheets
{
    public function sheets(): array
    {
        return [
            'Instructions'      => new CustomerInstructionsSheet(),
            'Customer Snapshot' => new CustomerSnapshotDashboardSheet(),
            'Data Entry'        => new CustomerDataEntrySheet(),
        ];
    }
}
