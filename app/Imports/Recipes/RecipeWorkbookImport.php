<?php

namespace App\Imports\Recipes;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\SkipsUnknownSheets;

class RecipeWorkbookImport implements WithMultipleSheets, SkipsUnknownSheets
{
    protected RecipeDataSheetImport $dataSheetImport;

    public function __construct()
    {
        $this->dataSheetImport = new RecipeDataSheetImport();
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
        // Silently skip Instructions, References, etc.
    }

    public function getDataSheetImport(): RecipeDataSheetImport
    {
        return $this->dataSheetImport;
    }
}
