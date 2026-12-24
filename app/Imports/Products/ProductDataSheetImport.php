<?php

namespace App\Imports\Products;

use App\Exceptions\UserFacingException;
use App\Models\Product;
use App\Services\Excel\ProductDeletionEvaluator;
use App\Support\SalesUnit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class ProductDataSheetImport implements ToCollection, WithHeadingRow
{
    public int $createdCount = 0;
    public int $updatedCount = 0;
    public int $restoredCount = 0;
    public int $deletedCount = 0;
    public int $unchangedCount = 0;
    public int $skippedCount = 0;
    public array $errorsList = [];

    public function collection(Collection $rows)
    {
        $evaluator = new ProductDeletionEvaluator();

        DB::transaction(function () use ($rows, $evaluator) {
            $seenNames      = [];
            $seenIds        = [];
            $blockingErrors = [];

            foreach ($rows as $index => $row) {
                $excelRow     = $index + 2;
                $rawAction    = strtoupper(trim((string) ($row['action'] ?? '')));
                $name         = trim((string) ($row['product_name'] ?? ''));
                $rawSalesUnit = trim((string) ($row['sales_unit'] ?? ''));
                $salesUnit    = $rawSalesUnit === '' ? '' : SalesUnit::singular($rawSalesUnit);
                $rawPrice     = preg_replace('/[₦,\s]/u', '', trim((string) ($row['selling_price'] ?? $row['selling_price_n'] ?? '')));
                $rawStatus    = trim((string) ($row['status'] ?? $row['is_active'] ?? ''));
                $rawStockInfo = trim((string) ($row['current_stock_info'] ?? ''));
                $idRaw        = trim((string) ($row['internal_id'] ?? $row['id'] ?? ''));
                $id           = is_numeric($idRaw) && (int) $idRaw > 0 ? (int) $idRaw : null;

                // Skip completely blank template rows
                if ($rawAction === '' && $name === '' && $salesUnit === '' && $rawPrice === '' && $rawStatus === '' && $rawStockInfo === '' && $id === null) {
                    $this->skippedCount++;
                    continue;
                }

                if (!in_array($rawAction, ['', 'NEW', 'UPDATE', 'DELETE', 'KEEP', 'RESTORE'], true)) {
                    $blockingErrors[] = "Row {$excelRow}: Unsupported Action '{$rawAction}'.";
                    continue;
                }

                if ($id !== null) {
                    if (isset($seenIds[$id])) {
                        $blockingErrors[] = "Row {$excelRow}: Conflicting duplicate Internal ID #{$id} (also on Row {$seenIds[$id]}).";
                        continue;
                    }
                    $seenIds[$id] = $excelRow;
                }

                // Handle explicit DELETE
                if ($rawAction === 'DELETE') {
                    if ($id === null) {
                        $blockingErrors[] = "Row {$excelRow}: Missing Internal ID for DELETE.";
                        continue;
                    }

                    $product = Product::withTrashed()->find($id);
                    if (!$product) {
                        $blockingErrors[] = "Row {$excelRow}: Internal ID #{$id} not found for deletion.";
                        continue;
                    }
                    if ($product->deleted_at !== null) {
                        $blockingErrors[] = "Row {$excelRow}: Product '{$product->name}' is already deleted.";
                        continue;
                    }

                    // Re-evaluate deletion dependencies against live records
                    $eval = $evaluator->evaluate($product);
                    if (!$eval['eligible']) {
                        $blockingErrors[] = "Row {$excelRow} ({$product->name}): Deletion blocked — " . implode('; ', $eval['reasons']) . '.';
                        continue;
                    }

                    $product->delete();
                    $this->deletedCount++;
                    continue;
                }

                // Validate non-delete rows
                $validator = Validator::make([
                    'product_name'  => $name,
                    'sales_unit'    => $salesUnit,
                    'selling_price' => $rawPrice,
                ], [
                    'product_name'  => 'required|string|max:190',
                    'sales_unit'    => 'required|string|max:20',
                    'selling_price' => 'required|numeric|min:0',
                ]);

                if ($validator->fails()) {
                    $blockingErrors[] = "Row {$excelRow}: " . $validator->errors()->first();
                    continue;
                }

                if ($rawAction === 'NEW' && $id !== null) {
                    $blockingErrors[] = "Row {$excelRow}: Action 'NEW' cannot be used with existing Internal ID #{$id}.";
                    continue;
                }
                if ($rawAction === 'UPDATE' && $id === null) {
                    $blockingErrors[] = "Row {$excelRow}: Missing Internal ID for UPDATE.";
                    continue;
                }
                if ($rawAction === 'KEEP' && $id === null) {
                    $blockingErrors[] = "Row {$excelRow}: Action 'KEEP' requires an existing Internal ID.";
                    continue;
                }

                // Guard against duplicate names within the same sheet
                $normName = preg_replace('/[^a-z0-9\s]/', ' ', strtolower($name));
                $normName = preg_replace('/\s+/', ' ', trim($normName));
                if (isset($seenNames[$normName])) {
                    $blockingErrors[] = "Row {$excelRow}: Duplicate product name '{$name}' (also on Row {$seenNames[$normName]}).";
                    continue;
                }
                $seenNames[$normName] = $excelRow;

                $sellingPrice = round((float) $rawPrice, 2);
                $statusVal    = $rawStatus !== '' ? $rawStatus : 'Active';
                $isActive     = in_array(strtolower($statusVal), ['1', 'true', 'yes', 'y', 'active'], true);
                $slug         = Str::slug($name);

                $product = null;
                if ($id !== null) {
                    $product = Product::withTrashed()->find($id);
                    if (!$product) {
                        $blockingErrors[] = "Row {$excelRow}: Internal ID #{$id} not found.";
                        continue;
                    }
                    if ($product->deleted_at !== null && $rawAction !== 'RESTORE') {
                        $blockingErrors[] = "Row {$excelRow}: Product '{$product->name}' is deleted and cannot be updated.";
                        continue;
                    }
                } elseif ($rawAction === 'RESTORE') {
                    $product = Product::onlyTrashed()
                        ->get()
                        ->first(function ($item) use ($normName, $name) {
                            $itemNorm = preg_replace('/\s+/', ' ', trim(preg_replace('/[^a-z0-9\s]/', ' ', strtolower($item->name))));
                            return $itemNorm === $normName || strtolower(trim($item->name)) === strtolower($name);
                        });
                } else {
                    $product = Product::whereRaw('LOWER(name) = ?', [strtolower($name)])
                        ->orWhere('slug', $slug)
                        ->first();
                }

                if ($rawAction === 'RESTORE') {
                    if (!$product || $product->deleted_at === null) {
                        $blockingErrors[] = "Row {$excelRow}: No archived product matching '{$name}' was found to restore.";
                        continue;
                    }

                    $conflict = Product::withTrashed()
                        ->where('id', '!=', $product->id)
                        ->where(function ($q) use ($name, $slug) {
                            $q->whereRaw('LOWER(name) = ?', [strtolower($name)])
                              ->orWhere('slug', $slug);
                        })
                        ->first();

                    if ($conflict) {
                        $blockingErrors[] = "Row {$excelRow}: Cannot restore '{$product->name}' as '{$name}' — another record already uses that name.";
                        continue;
                    }

                    $product->restore();
                    $product->update([
                        'name'          => $name,
                        'slug'          => $slug,
                        'sales_unit'    => $salesUnit,
                        'selling_price' => $sellingPrice,
                        'is_active'     => $isActive,
                    ]);

                    $this->restoredCount++;
                    continue;
                }

                if ($product) {
                    $conflict = Product::withTrashed()
                        ->where('id', '!=', $product->id)
                        ->where(function ($q) use ($name, $slug) {
                            $q->whereRaw('LOWER(name) = ?', [strtolower($name)])
                              ->orWhere('slug', $slug);
                        })
                        ->first();

                    if ($conflict) {
                        $blockingErrors[] = "Row {$excelRow}: Cannot rename '{$product->name}' to '{$name}' — another record already uses that name.";
                        continue;
                    }

                    $hasChanges = ($product->name !== $name)
                        || ($product->sales_unit !== $salesUnit)
                        || (abs((float) $product->selling_price - $sellingPrice) > 0.001)
                        || ((bool) $product->is_active !== $isActive);

                    if (!$hasChanges) {
                        $this->unchangedCount++;
                        continue;
                    }

                    $product->update([
                        'name'          => $name,
                        'slug'          => $slug,
                        'sales_unit'    => $salesUnit,
                        'selling_price' => $sellingPrice,
                        'is_active'     => $isActive,
                    ]);
                    $this->updatedCount++;
                } else {
                    $trashedExact = Product::withTrashed()
                        ->whereRaw('LOWER(name) = ?', [strtolower($name)])
                        ->first();

                    if ($trashedExact) {
                        $blockingErrors[] = "Row {$excelRow}: Product '{$trashedExact->name}' exists in archived records and cannot be recreated with the same exact name.";
                        continue;
                    }

                    if (Product::withTrashed()->where('slug', $slug)->exists()) {
                        $slug = $slug . '-' . Str::lower(Str::random(4));
                    }

                    Product::create([
                        'name'          => $name,
                        'slug'          => $slug,
                        'sales_unit'    => $salesUnit,
                        'selling_price' => $sellingPrice,
                        'is_active'     => $isActive,
                        'stock_on_hand' => 0,
                    ]);

                    $this->createdCount++;
                }
            }

            if (!empty($blockingErrors)) {
                $this->errorsList = $blockingErrors;
                throw new UserFacingException(implode(' | ', array_slice($blockingErrors, 0, 5)));
            }
        });
    }
}
