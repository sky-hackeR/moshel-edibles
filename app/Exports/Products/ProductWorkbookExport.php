<?php

namespace App\Exports\Products;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class ProductWorkbookExport implements WithMultipleSheets
{
    public function sheets(): array
    {
        return [
            'Instructions'     => new ProductInstructionsSheet(),
            'Live DB Snapshot' => new ProductSnapshotDashboardSheet(),
            'Data Entry'       => new ProductDataEntrySheet(),
        ];
    }
}
