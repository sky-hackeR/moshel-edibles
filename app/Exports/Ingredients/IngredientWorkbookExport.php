<?php

namespace App\Exports\Ingredients;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class IngredientWorkbookExport implements WithMultipleSheets
{
    public function sheets(): array
    {
        return [
            'Instructions'     => new IngredientInstructionsSheet(),
            'Live DB Snapshot' => new IngredientSnapshotDashboardSheet(),
            'Data Entry'       => new IngredientDataEntrySheet(),
            'Units Reference'  => new IngredientUnitsReferenceSheet(),
        ];
    }
}
