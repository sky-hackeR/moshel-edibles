<?php

namespace App\Imports\Products;

use App\Models\Product;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithValidation;

class ProductDataSheetImport implements ToCollection, WithHeadingRow, WithValidation
{
    public int $createdCount = 0;
    public int $updatedCount = 0;
    public int $skippedCount = 0;
    public array $errorsList = [];

    public function rules(): array
    {
        return [
            '*.product_name'  => 'required|string|max:190',
            '*.sales_unit'    => 'required|string|max:50',
            '*.selling_price' => 'required|numeric|min:0',
            '*.is_active'     => 'nullable',
        ];
    }

    public function collection(Collection $rows)
    {
        DB::transaction(function () use ($rows) {
            foreach ($rows as $index => $row) {
                $name = trim($row['product_name'] ?? '');
                if (empty($name)) {
                    $this->skippedCount++;
                    continue;
                }

                $salesUnit = trim($row['sales_unit'] ?? 'Pcs');
                $price = (float) ($row['selling_price'] ?? 0);
                $id = !empty($row['id']) ? (int) $row['id'] : null;

                $rawActive = $row['is_active'] ?? 1;
                $isActive = in_array(strtolower((string) $rawActive), ['1', 'true', 'yes', 'y', 'active'], true);

                $product = null;
                if ($id) {
                    $product = Product::find($id);
                }

                if ($product) {
                    $product->update([
                        'name'          => $name,
                        'slug'          => Str::slug($name),
                        'sales_unit'    => $salesUnit,
                        'selling_price' => $price,
                        'is_active'     => $isActive,
                    ]);
                    $this->updatedCount++;
                } else {
                    Product::create([
                        'name'          => $name,
                        'slug'          => Str::slug($name),
                        'sales_unit'    => $salesUnit,
                        'selling_price' => $price,
                        'is_active'     => $isActive,
                        'stock_on_hand' => 0,
                    ]);
                    $this->createdCount++;
                }
            }
        });
    }
}
