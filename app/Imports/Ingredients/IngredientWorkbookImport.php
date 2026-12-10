<?php

namespace App\Imports\Ingredients;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\SkipsUnknownSheets;

class IngredientWorkbookImport implements WithMultipleSheets, SkipsUnknownSheets
{
    protected IngredientDataSheetImport $dataSheetImport;

    public function __construct()
    {
        $this->dataSheetImport = new IngredientDataSheetImport();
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

    public function getDataSheetImport(): IngredientDataSheetImport
    {
        return $this->dataSheetImport;
    }
}
