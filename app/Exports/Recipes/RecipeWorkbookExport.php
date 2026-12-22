<?php

namespace App\Exports\Recipes;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class RecipeWorkbookExport implements WithMultipleSheets
{
    public function sheets(): array
    {
        return [
            'Instructions'          => new RecipeInstructionsSheet(),
            'Products Reference'    => new RecipeProductsLookupSheet(),
            'Ingredients Reference' => new RecipeIngredientsLookupSheet(),
            'Data Entry'            => new RecipeDataEntrySheet(),
        ];
    }
}
