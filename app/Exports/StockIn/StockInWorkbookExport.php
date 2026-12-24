<?php

namespace App\Exports\StockIn;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class StockInWorkbookExport implements WithMultipleSheets
{
    public function sheets(): array
    {
        return [
            'Instructions'          => new StockInMigrationGuideSheet(),
            'Ingredients Reference' => new StockInIngredientsLookupSheet(),
            'Purchase Units'        => new StockInUnitsLookupSheet(),
            'Data Entry'            => new StockInDataEntrySheet(),
        ];
    }
}
