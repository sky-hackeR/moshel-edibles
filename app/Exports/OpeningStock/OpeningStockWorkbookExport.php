<?php

namespace App\Exports\OpeningStock;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class OpeningStockWorkbookExport implements WithMultipleSheets
{
    public function sheets(): array
    {
        return [
            'Instructions'            => new OpeningStockInstructionsSheet(),
            'Current Ledger Snapshot' => new OpeningStockSystemLedgerSheet(),
            'Data Entry'              => new OpeningStockDataEntrySheet(),
        ];
    }
}
