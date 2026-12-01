<?php

namespace App\Imports\Customers;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\SkipsUnknownSheets;

class CustomerWorkbookImport implements WithMultipleSheets, SkipsUnknownSheets
{
    protected CustomerDataSheetImport $dataSheetImport;

    public function __construct()
    {
        $this->dataSheetImport = new CustomerDataSheetImport();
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

    public function getDataSheetImport(): CustomerDataSheetImport
    {
        return $this->dataSheetImport;
    }
}
