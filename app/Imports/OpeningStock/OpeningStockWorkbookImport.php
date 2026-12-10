<?php

namespace App\Imports\OpeningStock;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\SkipsUnknownSheets;

class OpeningStockWorkbookImport implements WithMultipleSheets, SkipsUnknownSheets
{
    protected OpeningStockDataSheetImport $dataSheetImport;

    public function __construct()
    {
        $this->dataSheetImport = new OpeningStockDataSheetImport();
    }

    public function sheets(): array
    {
        return [
            'Data Entry' => $this->dataSheetImport,
            'Sheet1'     => $this->dataSheetImport,
            'Worksheet'  => $this->dataSheetImport,
        ];
    }

    public function onUnknownSheet($sheetName)
    {
        // Silently skip Instructions, Snapshot, etc.
    }

    public function getDataSheetImport(): OpeningStockDataSheetImport
    {
        return $this->dataSheetImport;
    }
}
