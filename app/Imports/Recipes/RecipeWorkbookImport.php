<?php

namespace App\Imports\Recipes;

use App\Services\Excel\RecipeWorkbookReader;

class RecipeWorkbookImport
{
    protected RecipeDataSheetImport $dataSheetImport;

    public function __construct()
    {
        $this->dataSheetImport = new RecipeDataSheetImport();
    }

    public function importFile(string $filePath): void
    {
        $rows = app(RecipeWorkbookReader::class)->read($filePath);
        $this->dataSheetImport->apply(collect($rows));
    }

    public function getDataSheetImport(): RecipeDataSheetImport
    {
        return $this->dataSheetImport;
    }
}
