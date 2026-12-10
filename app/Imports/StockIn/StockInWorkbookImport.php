<?php

namespace App\Imports\StockIn;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\SkipsUnknownSheets;

class StockInWorkbookImport implements WithMultipleSheets, SkipsUnknownSheets
{
    protected StockInDataSheetImport $dataSheetImport;

    public function __construct()
    {
        $this->dataSheetImport = new StockInDataSheetImport();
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
        // Silently skip Instructions, Snapshot, References, etc.
    }

    public function getDataSheetImport(): StockInDataSheetImport
    {
        return $this->dataSheetImport;
    }
}
