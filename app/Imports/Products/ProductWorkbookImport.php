<?php

namespace App\Imports\Products;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\SkipsUnknownSheets;

class ProductWorkbookImport implements WithMultipleSheets, SkipsUnknownSheets
{
    protected ProductDataSheetImport $dataSheetImport;

    public function __construct()
    {
        $this->dataSheetImport = new ProductDataSheetImport();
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

    public function getDataSheetImport(): ProductDataSheetImport
    {
        return $this->dataSheetImport;
    }
}
