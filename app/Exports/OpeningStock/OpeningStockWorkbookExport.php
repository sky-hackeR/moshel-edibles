<?php

namespace App\Exports\OpeningStock;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class OpeningStockWorkbookExport implements WithMultipleSheets
{
    public function sheets(): array
    {
        return [
            'Instructions'               => new OpeningStockCountGuideSheet(),
            'Products - Stock Count'     => new OpeningStockProductCountSheet(),
            'Ingredients - Stock Count'  => new OpeningStockIngredientCountSheet(),
        ];
    }
}
