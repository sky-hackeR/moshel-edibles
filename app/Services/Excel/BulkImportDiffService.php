<?php

namespace App\Services\Excel;

use App\Models\Customer;
use App\Models\Ingredient;
use App\Models\OpeningStock;
use App\Models\Product;
use App\Models\Recipe;
use App\Models\RecipeItem;
use App\Models\StockIn;
use App\Models\Unit;
use Carbon\Carbon;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;

class BulkImportDiffService
{
    public function analyze(string $domain, string $filePath, string $originalFilename): array
    {
        $rows = $this->readDataEntrySheet($filePath);

        $method = 'analyze' . ucfirst($domain);
        if (method_exists($this, $method)) {
            $analysis = $this->$method($rows);
        } else {
            $analysis = [
                'summary' => ['total' => 0, 'create' => 0, 'update' => 0, 'unchanged' => 0, 'error' => 0],
                'items'   => [],
            ];
        }

        $analysis['domain']   = $domain;
        $analysis['filename'] = $originalFilename;

        return $analysis;
    }

    /**
     * Read the rows from the 'Data Entry' sheet (or Sheet 0 / Sheet1)
     */
    protected function readDataEntrySheet(string $filePath): array
    {
        $spreadsheet = IOFactory::load($filePath);
        $sheet = $spreadsheet->getSheetByName('Data Entry');
        if (!$sheet) {
            $sheet = $spreadsheet->getSheetByName('Sheet1') ?? $spreadsheet->getSheet(0);
        }

        $rawRows = $sheet->toArray(null, true, true, true);
        if (empty($rawRows)) {
            return [];
        }

        // Extract header row
        $headerRow = array_shift($rawRows);
        $headers = [];
        foreach ($headerRow as $col => $name) {
            $cleaned = strtolower(trim((string) $name));
            if (!empty($cleaned)) {
                $headers[$col] = $cleaned;
            }
        }

        $formatted = [];
        foreach ($rawRows as $row) {
            $rowItem = [];
            $hasData = false;
            foreach ($headers as $col => $key) {
                $val = isset($row[$col]) ? trim((string) $row[$col]) : '';
                $rowItem[$key] = $val;
                if (!empty($val)) {
                    $hasData = true;
                }
            }
            if ($hasData) {
                $formatted[] = $rowItem;
            }
        }

        return $formatted;
    }

    // =========================================================================
    // 1. RECIPES DIFF ANALYSIS
    // =========================================================================
    protected function analyzeRecipes(array $rows): array
    {
        $productsByName = Product::all()->keyBy(function ($p) {
            return strtolower(trim($p->name));
        });
        $productsById = Product::all()->keyBy('id');

        $ingredientsByName = Ingredient::all()->keyBy(function ($i) {
            return strtolower(trim($i->name));
        });
        $ingredientsById = Ingredient::all()->keyBy('id');

        $unitsBySymbol = Unit::all()->keyBy(function ($u) {
            return strtolower(trim($u->symbol));
        });

        // Group rows by product
        $grouped = [];
        foreach ($rows as $index => $row) {
            $productKey = trim($row['product_name_or_id'] ?? '');
            if (empty($productKey)) {
                continue;
            }
            // Skip sample placeholder if unchanged
            if ($productKey === 'Family Loaf 800g' && trim($row['recipe_notes'] ?? '') === 'Base flour per loaf') {
                continue;
            }

            $product = is_numeric($productKey)
                ? $productsById->get((int) $productKey)
                : $productsByName->get(strtolower($productKey));

            $dbNote = trim((string)($product->recipe->note ?? ''));

            if (!isset($grouped[$productKey])) {
                $grouped[$productKey] = [
                    'recipe_name' => trim($row['recipe_name'] ?? ''),
                    'notes'       => trim($row['recipe_notes'] ?? ''),
                    'items'       => [],
                ];
            } else {
                $incomingNote = trim($row['recipe_notes'] ?? '');
                if (!empty($incomingNote) && $incomingNote !== $dbNote) {
                    $grouped[$productKey]['notes'] = $incomingNote;
                }

                $incomingName = trim($row['recipe_name'] ?? '');
                if (!empty($incomingName)) {
                    $grouped[$productKey]['recipe_name'] = $incomingName;
                }
            }

            $grouped[$productKey]['items'][] = [
                'ingredient_key' => trim($row['ingredient_name_or_id'] ?? ''),
                'unit_symbol'    => trim($row['unit_symbol'] ?? ''),
                'quantity'       => (float) ($row['quantity'] ?? 0),
            ];
        }

        $items = [];
        $summary = ['total' => 0, 'create' => 0, 'update' => 0, 'unchanged' => 0, 'error' => 0];

        foreach ($grouped as $productKey => $group) {
            $summary['total']++;

            $product = is_numeric($productKey)
                ? $productsById->get((int) $productKey)
                : $productsByName->get(strtolower($productKey));

            if (!$product) {
                $summary['error']++;
                $items[] = [
                    'identifier' => $productKey,
                    'action'     => 'error',
                    'error'      => "Product '{$productKey}' does not exist in the database.",
                    'diffs'      => [],
                    'details'    => 'Unknown product reference',
                ];
                continue;
            }

            $existingRecipe = Recipe::with('items.ingredient', 'items.unit')
                ->where('product_id', $product->id)
                ->first();

            $diffs = [];
            $action = 'unchanged';

            if (!$existingRecipe) {
                $action = 'create';
                $diffs[] = [
                    'field' => 'New Recipe Definition',
                    'old'   => 'None',
                    'new'   => $group['recipe_name'] ?: ($product->name . ' Recipe'),
                ];
                $diffs[] = [
                    'field' => 'Ingredients Count',
                    'old'   => '0',
                    'new'   => count($group['items']) . ' raw materials',
                ];
                if (!empty($group['notes'])) {
                    $diffs[] = [
                        'field' => 'Recipe Note',
                        'old'   => '-',
                        'new'   => $group['notes'],
                    ];
                }
                $summary['create']++;
            } else {
                // Check Recipe Name
                $newRecipeName = $group['recipe_name'] ?: $existingRecipe->name;
                if ($existingRecipe->name !== $newRecipeName) {
                    $diffs[] = [
                        'field' => 'Recipe Name',
                        'old'   => $existingRecipe->name,
                        'new'   => $newRecipeName,
                    ];
                }

                // Check Recipe Notes
                $oldNote = trim((string) $existingRecipe->note);
                $newNote = trim((string) $group['notes']);
                if ($oldNote !== $newNote) {
                    $diffs[] = [
                        'field' => 'Recipe Notes',
                        'old'   => $oldNote ?: '(Empty)',
                        'new'   => $newNote ?: '(Cleared)',
                    ];
                }

                // Compare Ingredients BOM items
                $oldItemsMap = [];
                foreach ($existingRecipe->items as $item) {
                    $ingName = $item->ingredient->name ?? $item->ingredient_id;
                    $symbol  = $item->unit->symbol ?? '';
                    $oldItemsMap[$ingName] = (float) $item->quantity . ' ' . $symbol;
                }

                $newItemsMap = [];
                foreach ($group['items'] as $item) {
                    $ingObj = is_numeric($item['ingredient_key'])
                        ? $ingredientsById->get((int) $item['ingredient_key'])
                        : $ingredientsByName->get(strtolower($item['ingredient_key']));
                    $name = $ingObj ? $ingObj->name : $item['ingredient_key'];
                    $newItemsMap[$name] = $item['quantity'] . ' ' . $item['unit_symbol'];
                }

                if ($oldItemsMap !== $newItemsMap) {
                    $diffs[] = [
                        'field' => 'Formula Ingredients (BOM)',
                        'old'   => count($oldItemsMap) . ' items: ' . implode(', ', array_map(fn($k, $v) => "$k ($v)", array_keys($oldItemsMap), $oldItemsMap)),
                        'new'   => count($newItemsMap) . ' items: ' . implode(', ', array_map(fn($k, $v) => "$k ($v)", array_keys($newItemsMap), $newItemsMap)),
                    ];
                }

                if (!empty($diffs)) {
                    $action = 'update';
                    $summary['update']++;
                } else {
                    $summary['unchanged']++;
                }
            }

            $items[] = [
                'identifier' => $product->name,
                'action'     => $action,
                'diffs'      => $diffs,
                'details'    => count($group['items']) . ' ingredient line(s)',
                'error'      => null,
            ];
        }

        return compact('summary', 'items');
    }

    // =========================================================================
    // 2. INGREDIENTS DIFF ANALYSIS
    // =========================================================================
    protected function analyzeIngredients(array $rows): array
    {
        $ingredientsByName = Ingredient::all()->keyBy(fn($i) => strtolower(trim($i->name)));
        $ingredientsById   = Ingredient::all()->keyBy('id');
        $unitsBySymbol     = Unit::all()->keyBy(fn($u) => strtolower(trim($u->symbol)));

        $items = [];
        $summary = ['total' => 0, 'create' => 0, 'update' => 0, 'unchanged' => 0, 'error' => 0];

        foreach ($rows as $row) {
            $name = trim($row['ingredient_name'] ?? '');
            if (empty($name)) {
                continue;
            }
            $summary['total']++;

            $id = !empty($row['id']) ? (int) $row['id'] : null;
            $symbol = strtolower(trim($row['base_unit_symbol'] ?? ''));
            $unit = $unitsBySymbol->get($symbol);
            if (!$unit) {
                $unit = Unit::whereRaw('LOWER(name) = ?', [$symbol])->first();
            }

            if (!$unit) {
                $summary['error']++;
                $items[] = [
                    'identifier' => $name,
                    'action'     => 'error',
                    'error'      => "Unit symbol '{$row['base_unit_symbol']}' not recognized in units table.",
                    'diffs'      => [],
                    'details'    => 'Invalid measurement unit',
                ];
                continue;
            }

            $reorder = isset($row['reorder_level']) && is_numeric($row['reorder_level']) ? (float) $row['reorder_level'] : null;
            $rawActive = $row['is_active'] ?? 1;
            $isActive = in_array(strtolower((string) $rawActive), ['1', 'true', 'yes', 'y', 'active'], true);

            $ingredient = $id ? $ingredientsById->get($id) : $ingredientsByName->get(strtolower($name));

            $diffs = [];
            $action = 'unchanged';

            if (!$ingredient) {
                $action = 'create';
                $diffs[] = ['field' => 'New Raw Material', 'old' => 'None', 'new' => $name];
                $diffs[] = ['field' => 'Base Unit', 'old' => '-', 'new' => $unit->symbol];
                if ($reorder !== null) {
                    $diffs[] = ['field' => 'Reorder Level', 'old' => '-', 'new' => $reorder];
                }
                $summary['create']++;
            } else {
                if ($ingredient->name !== $name) {
                    $diffs[] = ['field' => 'Name', 'old' => $ingredient->name, 'new' => $name];
                }
                if ($ingredient->base_unit_id !== $unit->id) {
                    $oldSymbol = $ingredient->baseUnit->symbol ?? 'N/A';
                    $diffs[] = ['field' => 'Base Unit', 'old' => $oldSymbol, 'new' => $unit->symbol];
                }
                $oldReorder = $ingredient->reorder_level !== null ? (float) $ingredient->reorder_level : null;
                if ($oldReorder !== $reorder) {
                    $diffs[] = ['field' => 'Reorder Level', 'old' => $oldReorder ?? '(None)', 'new' => $reorder ?? '(None)'];
                }
                if ($ingredient->is_active !== $isActive) {
                    $diffs[] = ['field' => 'Status', 'old' => $ingredient->is_active ? 'Active' : 'Inactive', 'new' => $isActive ? 'Active' : 'Inactive'];
                }

                if (!empty($diffs)) {
                    $action = 'update';
                    $summary['update']++;
                } else {
                    $summary['unchanged']++;
                }
            }

            $items[] = [
                'identifier' => $name,
                'action'     => $action,
                'diffs'      => $diffs,
                'details'    => "Base Unit: {$unit->symbol}",
                'error'      => null,
            ];
        }

        return compact('summary', 'items');
    }

    // =========================================================================
    // 3. PRODUCTS DIFF ANALYSIS
    // =========================================================================
    protected function analyzeProducts(array $rows): array
    {
        $productsByName = Product::all()->keyBy(fn($p) => strtolower(trim($p->name)));
        $productsById   = Product::all()->keyBy('id');

        $items = [];
        $summary = ['total' => 0, 'create' => 0, 'update' => 0, 'unchanged' => 0, 'error' => 0];

        foreach ($rows as $row) {
            $name = trim($row['product_name'] ?? '');
            if (empty($name)) {
                continue;
            }
            $summary['total']++;

            $id = !empty($row['id']) ? (int) $row['id'] : null;
            $salesUnit = trim($row['sales_unit'] ?? 'Pcs');
            $sellingPrice = (float) ($row['selling_price'] ?? 0);
            $rawActive = $row['is_active'] ?? 1;
            $isActive = in_array(strtolower((string) $rawActive), ['1', 'true', 'yes', 'y', 'active'], true);

            $product = $id ? $productsById->get($id) : $productsByName->get(strtolower($name));

            $diffs = [];
            $action = 'unchanged';

            if (!$product) {
                $action = 'create';
                $diffs[] = ['field' => 'New Product', 'old' => 'None', 'new' => $name];
                $diffs[] = ['field' => 'Selling Price', 'old' => '-', 'new' => '₦' . number_format($sellingPrice, 2)];
                $diffs[] = ['field' => 'Sales Unit', 'old' => '-', 'new' => $salesUnit];
                $summary['create']++;
            } else {
                if ($product->name !== $name) {
                    $diffs[] = ['field' => 'Product Name', 'old' => $product->name, 'new' => $name];
                }
                if ($product->sales_unit !== $salesUnit) {
                    $diffs[] = ['field' => 'Sales Unit', 'old' => $product->sales_unit, 'new' => $salesUnit];
                }
                if (abs((float)$product->selling_price - $sellingPrice) > 0.001) {
                    $diffs[] = ['field' => 'Selling Price', 'old' => '₦' . number_format($product->selling_price, 2), 'new' => '₦' . number_format($sellingPrice, 2)];
                }
                if ($product->is_active !== $isActive) {
                    $diffs[] = ['field' => 'Status', 'old' => $product->is_active ? 'Active' : 'Inactive', 'new' => $isActive ? 'Active' : 'Inactive'];
                }

                if (!empty($diffs)) {
                    $action = 'update';
                    $summary['update']++;
                } else {
                    $summary['unchanged']++;
                }
            }

            $items[] = [
                'identifier' => $name,
                'action'     => $action,
                'diffs'      => $diffs,
                'details'    => "Price: ₦" . number_format($sellingPrice, 2),
                'error'      => null,
            ];
        }

        return compact('summary', 'items');
    }

    // =========================================================================
    // 4. STOCK IN DIFF ANALYSIS
    // =========================================================================
    protected function analyzeStockIn(array $rows): array
    {
        $ingredientsByName = Ingredient::all()->keyBy(fn($i) => strtolower(trim($i->name)));
        $ingredientsById   = Ingredient::all()->keyBy('id');
        $unitsBySymbol     = Unit::all()->keyBy(fn($u) => strtolower(trim($u->symbol)));

        $items = [];
        $summary = ['total' => 0, 'create' => 0, 'update' => 0, 'unchanged' => 0, 'error' => 0];

        foreach ($rows as $row) {
            // Skip sample placeholder if unchanged
            if (isset($row['supplier']) && trim($row['supplier']) === 'Sample Supplier Ltd' && (float) ($row['total_price_ngn'] ?? 0) === 65000.0) {
                continue;
            }

            $ingKey = trim($row['ingredient_name_or_id'] ?? '');
            if (empty($ingKey)) {
                continue;
            }
            $summary['total']++;

            $ingredient = is_numeric($ingKey)
                ? $ingredientsById->get((int) $ingKey)
                : $ingredientsByName->get(strtolower($ingKey));

            if (!$ingredient) {
                $summary['error']++;
                $items[] = [
                    'identifier' => $ingKey,
                    'action'     => 'error',
                    'error'      => "Ingredient '{$ingKey}' not found in database.",
                    'diffs'      => [],
                    'details'    => 'Unknown raw material',
                ];
                continue;
            }

            $unitKey = strtolower(trim($row['unit_symbol'] ?? ''));
            $unit = $unitsBySymbol->get($unitKey);
            if (!$unit) {
                $summary['error']++;
                $items[] = [
                    'identifier' => $ingredient->name,
                    'action'     => 'error',
                    'error'      => "Unit '{$row['unit_symbol']}' not recognized.",
                    'diffs'      => [],
                    'details'    => 'Invalid purchase unit',
                ];
                continue;
            }

            $qty = (float) ($row['quantity'] ?? 0);
            $totalPrice = (float) ($row['total_price_ngn'] ?? 0);
            $supplier = trim($row['supplier'] ?? 'Supplier');
            $date = trim($row['purchase_date'] ?? now()->format('Y-m-d'));

            $baseQty = $unit->toBase($qty);
            $baseUnitSymbol = $ingredient->baseUnit->symbol ?? 'g';

            $summary['create']++;
            $items[] = [
                'identifier' => "Purchase: {$ingredient->name}",
                'action'     => 'create',
                'diffs'      => [
                    ['field' => 'Supplier', 'old' => '-', 'new' => $supplier],
                    ['field' => 'Purchase Quantity', 'old' => '-', 'new' => "{$qty} {$unit->symbol} (=" . number_format($baseQty, 2) . " {$baseUnitSymbol})"],
                    ['field' => 'Total Cost', 'old' => '-', 'new' => '₦' . number_format($totalPrice, 2)],
                    ['field' => 'Invoice Date', 'old' => '-', 'new' => $date],
                ],
                'details'    => "Will increment inventory by {$baseQty} {$baseUnitSymbol} and update weighted average cost.",
                'error'      => null,
            ];
        }

        return compact('summary', 'items');
    }

    // =========================================================================
    // 5. OPENING STOCK & AUDIT DIFF ANALYSIS
    // =========================================================================
    protected function analyzeOpeningStock(array $rows): array
    {
        $productsByName    = Product::all()->keyBy(fn($p) => strtolower(trim($p->name)));
        $productsById      = Product::all()->keyBy('id');
        $ingredientsByName = Ingredient::with(['baseUnit', 'inventory'])->get()->keyBy(fn($i) => strtolower(trim($i->name)));
        $ingredientsById   = Ingredient::with(['baseUnit', 'inventory'])->get()->keyBy('id');

        $items = [];
        $summary = ['total' => 0, 'create' => 0, 'update' => 0, 'unchanged' => 0, 'error' => 0];

        foreach ($rows as $row) {
            $type = strtolower(trim($row['item_type'] ?? ''));
            $itemKey = trim($row['item_name_or_id'] ?? '');

            if (empty($itemKey) || !in_array($type, ['product', 'ingredient'], true)) {
                continue;
            }
            $summary['total']++;

            $countedQty = (float) ($row['counted_physical_quantity'] ?? 0);
            $unitCost = isset($row['unit_cost_ngn']) && is_numeric($row['unit_cost_ngn']) ? (float) $row['unit_cost_ngn'] : null;

            if ($type === 'product') {
                $product = is_numeric($itemKey) ? $productsById->get((int) $itemKey) : $productsByName->get(strtolower($itemKey));
                if (!$product) {
                    $summary['error']++;
                    $items[] = [
                        'identifier' => "Product: {$itemKey}",
                        'action'     => 'error',
                        'error'      => "Product '{$itemKey}' not found.",
                        'diffs'      => [],
                        'details'    => 'Missing reference',
                    ];
                    continue;
                }

                $currentStock = (float) $product->stock_on_hand;
                $variance = $countedQty - $currentStock;
                $varianceStr = ($variance >= 0 ? '+' : '') . number_format($variance, 2);

                if (abs($variance) > 0.001) {
                    $summary['update']++;
                    $items[] = [
                        'identifier' => "Product: {$product->name}",
                        'action'     => 'update',
                        'diffs'      => [
                            ['field' => 'Stock Ledger Count', 'old' => number_format($currentStock, 2) . ' ' . $product->sales_unit, 'new' => number_format($countedQty, 2) . ' ' . $product->sales_unit . " ({$varianceStr})"],
                        ],
                        'details'    => "Physical count discrepancy detected: {$varianceStr} units adjustment.",
                        'error'      => null,
                    ];
                } else {
                    $summary['unchanged']++;
                    $items[] = [
                        'identifier' => "Product: {$product->name}",
                        'action'     => 'unchanged',
                        'diffs'      => [],
                        'details'    => 'Count exactly matches system ledger balance.',
                        'error'      => null,
                    ];
                }
            } elseif ($type === 'ingredient') {
                $ingredient = is_numeric($itemKey) ? $ingredientsById->get((int) $itemKey) : $ingredientsByName->get(strtolower($itemKey));
                if (!$ingredient) {
                    $summary['error']++;
                    $items[] = [
                        'identifier' => "Ingredient: {$itemKey}",
                        'action'     => 'error',
                        'error'      => "Ingredient '{$itemKey}' not found.",
                        'diffs'      => [],
                        'details'    => 'Missing reference',
                    ];
                    continue;
                }

                $currentStock = (float) ($ingredient->inventory->quantity ?? 0);
                $symbol = $ingredient->baseUnit->symbol ?? 'g';
                $variance = $countedQty - $currentStock;
                $varianceStr = ($variance >= 0 ? '+' : '') . number_format($variance, 2);

                $diffs = [];
                if (abs($variance) > 0.001) {
                    $diffs[] = ['field' => 'Inventory Count', 'old' => number_format($currentStock, 2) . " {$symbol}", 'new' => number_format($countedQty, 2) . " {$symbol} ({$varianceStr})"];
                }
                if ($unitCost !== null && abs((float)($ingredient->inventory->average_cost ?? 0) - $unitCost) > 0.01) {
                    $diffs[] = ['field' => 'Unit Cost', 'old' => '₦' . number_format($ingredient->inventory->average_cost ?? 0, 2), 'new' => '₦' . number_format($unitCost, 2)];
                }

                if (!empty($diffs)) {
                    $summary['update']++;
                    $items[] = [
                        'identifier' => "Ingredient: {$ingredient->name}",
                        'action'     => 'update',
                        'diffs'      => $diffs,
                        'details'    => "Physical inventory discrepancy: {$varianceStr} {$symbol}.",
                        'error'      => null,
                    ];
                } else {
                    $summary['unchanged']++;
                    $items[] = [
                        'identifier' => "Ingredient: {$ingredient->name}",
                        'action'     => 'unchanged',
                        'diffs'      => [],
                        'details'    => 'Inventory count matches current database balance.',
                        'error'      => null,
                    ];
                }
            }
        }

        return compact('summary', 'items');
    }

    // =========================================================================
    // 6. CUSTOMERS DIFF ANALYSIS
    // =========================================================================
    protected function analyzeCustomers(array $rows): array
    {
        $customersByEmail = Customer::all()->keyBy(fn($c) => strtolower(trim($c->email)));
        $customersById    = Customer::all()->keyBy('id');

        $items = [];
        $summary = ['total' => 0, 'create' => 0, 'update' => 0, 'unchanged' => 0, 'error' => 0];

        foreach ($rows as $row) {
            $email = strtolower(trim($row['email'] ?? ''));
            $name  = trim($row['name'] ?? '');
            if (empty($email) || empty($name)) {
                continue;
            }
            $summary['total']++;

            $id = !empty($row['id']) ? (int) $row['id'] : null;
            $phone = trim($row['phone'] ?? '');
            $address = trim($row['address'] ?? '');
            $status = strtolower(trim($row['status'] ?? 'active'));

            $customer = $id ? $customersById->get($id) : $customersByEmail->get($email);

            $diffs = [];
            $action = 'unchanged';

            if (!$customer) {
                $action = 'create';
                $diffs[] = ['field' => 'New Customer Account', 'old' => 'None', 'new' => "{$name} ({$email})"];
                if ($phone) $diffs[] = ['field' => 'Phone', 'old' => '-', 'new' => $phone];
                $summary['create']++;
            } else {
                if ($customer->name !== $name) {
                    $diffs[] = ['field' => 'Name', 'old' => $customer->name, 'new' => $name];
                }
                if ($phone && $customer->phone !== $phone) {
                    $diffs[] = ['field' => 'Phone', 'old' => $customer->phone ?: '(None)', 'new' => $phone];
                }
                if ($address && $customer->address !== $address) {
                    $diffs[] = ['field' => 'Address', 'old' => $customer->address ?: '(None)', 'new' => $address];
                }
                if ($customer->status !== $status) {
                    $diffs[] = ['field' => 'Account Status', 'old' => strtoupper($customer->status), 'new' => strtoupper($status)];
                }

                if (!empty($diffs)) {
                    $action = 'update';
                    $summary['update']++;
                } else {
                    $summary['unchanged']++;
                }
            }

            $items[] = [
                'identifier' => "{$name} ({$email})",
                'action'     => $action,
                'diffs'      => $diffs,
                'details'    => "Status: " . strtoupper($status),
                'error'      => null,
            ];
        }

        return compact('summary', 'items');
    }
}
