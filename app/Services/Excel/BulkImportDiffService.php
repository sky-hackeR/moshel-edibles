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
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;

class BulkImportDiffService
{
    public function analyze(string $domain, string $filePath, string $originalFilename): array
    {
        $rows = $this->readDataEntrySheet($filePath, $domain);

        $method = 'analyze' . ucfirst($domain);
        if (method_exists($this, $method)) {
            $analysis = $this->$method($rows);
        } else {
            $analysis = [
                'summary' => ['total' => 0, 'create' => 0, 'update' => 0, 'unchanged' => 0, 'error' => 0],
                'items'   => [],
            ];
        }

        // Attach original row values keyed by Excel row number so the preview can offer inline editing
        $rowsByExcelRow = [];
        foreach ($rows as $row) {
            if (!empty($row['_excel_row'])) {
                $rowsByExcelRow[(int) $row['_excel_row']] = $row;
            }
        }
        if (!empty($analysis['items']) && is_array($analysis['items'])) {
            foreach ($analysis['items'] as &$item) {
                $excelRow = $item['excel_row'] ?? null;
                if ($excelRow !== null && isset($rowsByExcelRow[(int) $excelRow])) {
                    $item['raw_row'] = $rowsByExcelRow[(int) $excelRow];
                }
            }
            unset($item);
        }

        $analysis['domain']   = $domain;
        $analysis['filename'] = $originalFilename;

        return $analysis;
    }

    /**
     * Read the rows from the 'Data Entry' sheet (or Sheet 0 / Sheet1) and validate workbook domain.
     */
    protected function readDataEntrySheet(string $filePath, ?string $expectedDomain = null): array
    {
        $spreadsheet = IOFactory::load($filePath);
        $sheet = $spreadsheet->getSheetByName('Data Entry');
        if (!$sheet) {
            $sheet = $spreadsheet->getSheetByName('Sheet1') ?? $spreadsheet->getSheet(0);
        }

        $rawRows = $sheet->toArray(null, true, true, true);
        if (empty($rawRows)) {
            if ($expectedDomain !== null) {
                $this->validateWorkbookDomain($expectedDomain, []);
            }
            return [];
        }

        // Extract header row while preserving original 1-based Excel row numbers for data rows
        $headerKey = array_key_first($rawRows);
        $headerRow = $rawRows[$headerKey];
        unset($rawRows[$headerKey]);

        $headers = [];
        foreach ($headerRow as $col => $name) {
            $cleaned = Str::slug(trim((string) $name), '_');
            if (!empty($cleaned)) {
                $headers[$col] = $cleaned;
            }
        }

        if ($expectedDomain !== null) {
            $this->validateWorkbookDomain($expectedDomain, array_values($headers));
        }

        $formatted = [];
        foreach ($rawRows as $excelRowNum => $row) {
            $rowItem = ['_excel_row' => (int) $excelRowNum];
            $hasData = false;
            foreach ($headers as $col => $key) {
                $val = isset($row[$col]) ? trim((string) $row[$col]) : '';
                $rowItem[$key] = $val;
                if ($val !== '') {
                    $hasData = true;
                }
            }
            if ($hasData) {
                $formatted[] = $rowItem;
            }
        }

        return $formatted;
    }

    /**
     * Prevent cross-domain workbook uploads (e.g., uploading a Products workbook into Ingredients).
     */
    protected function validateWorkbookDomain(string $expectedDomain, array $headerKeys): void
    {
        $signatures = [
            'ingredients' => [
                'label'    => 'Ingredients',
                'required' => ['ingredient_name'],
                'any_of'   => ['base_unit', 'base_unit_symbol'],
            ],
            'products' => [
                'label'    => 'Products',
                'required' => ['product_name'],
                'any_of'   => ['selling_price', 'selling_price_n'],
            ],
            'recipes' => [
                'label'    => 'Recipes',
                'required' => ['product_name_or_id', 'ingredient_name_or_id'],
                'any_of'   => [],
            ],
            'stockIn' => [
                'label'    => 'Stock-In',
                'required' => ['purchase_date', 'ingredient_name_or_id', 'total_price_ngn'],
                'any_of'   => [],
            ],
            'openingStock' => [
                'label'    => 'Opening Stock',
                'required' => ['item_type', 'item_name_or_id', 'counted_physical_quantity'],
                'any_of'   => [],
            ],
            'customers' => [
                'label'    => 'Customers',
                'required' => ['name'],
                'any_of'   => ['email', 'phone'],
            ],
        ];

        if (!isset($signatures[$expectedDomain])) {
            return;
        }

        $matchesSignature = function (array $sig) use ($headerKeys): bool {
            foreach ($sig['required'] as $col) {
                if (!in_array($col, $headerKeys, true)) {
                    return false;
                }
            }
            if (!empty($sig['any_of'])) {
                foreach ($sig['any_of'] as $col) {
                    if (in_array($col, $headerKeys, true)) {
                        return true;
                    }
                }
                return false;
            }
            return true;
        };

        if ($matchesSignature($signatures[$expectedDomain])) {
            return;
        }

        $expectedLabel = $signatures[$expectedDomain]['label'];

        foreach ($signatures as $otherDomain => $sig) {
            if ($otherDomain !== $expectedDomain && $matchesSignature($sig)) {
                throw new \RuntimeException(
                    "Wrong workbook uploaded: this file is a {$sig['label']} workbook, not a {$expectedLabel} workbook. Please upload the {$expectedLabel} workbook."
                );
            }
        }

        $reqList = implode(', ', $signatures[$expectedDomain]['required']);
        throw new \RuntimeException(
            "Invalid workbook format for {$expectedLabel}: required column(s) ({$reqList}) were not found on the Data Entry sheet. Please download and use a fresh {$expectedLabel} workbook."
        );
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
    // 2. INGREDIENTS DIFF ANALYSIS (PILOT: FUZZY DUPLICATE & UX ENGINE)
    // =========================================================================
    protected function analyzeIngredients(array $rows): array
    {
        $allIngredients = Ingredient::withTrashed()
            ->with(['baseUnit', 'inventory', 'recipeItems'])
            ->get();

        $activeIngredients = $allIngredients->whereNull('deleted_at');
        $ingredientsByName = $activeIngredients->keyBy(fn($i) => $this->normalizeIngredientName($i->name));
        $ingredientsById   = $allIngredients->keyBy('id');

        $unitsBySymbol = Unit::all()->keyBy(fn($u) => strtolower(trim($u->symbol)));
        $unitsByName   = Unit::all()->keyBy(fn($u) => strtolower(trim($u->name)));

        $items     = [];
        $summary   = [
            'total'           => 0,
            'create'          => 0,
            'update'          => 0,
            'restore'         => 0,
            'delete_eligible' => 0,
            'delete_blocked'  => 0,
            'unchanged'       => 0,
            'duplicate'       => 0,
            'omitted'         => 0,
            'error'           => 0,
        ];
        $seenDbIds = [];
        $evaluator = new IngredientDeletionEvaluator();

        // Pre-scan normalized names and internal IDs to detect in-sheet duplicates/conflicts
        $nameOccurrences = [];
        $idOccurrences   = [];
        foreach ($rows as $rowIndex => $row) {
            $excelRow = (int) ($row['_excel_row'] ?? ($rowIndex + 2));
            $rawName  = trim((string) ($row['ingredient_name'] ?? ''));
            $rawId    = trim((string) ($row['internal_id'] ?? $row['id'] ?? ''));

            if ($rawName !== '') {
                $norm = $this->normalizeIngredientName($rawName);
                if ($norm !== '') {
                    $nameOccurrences[$norm][] = $excelRow;
                }
            }
            if (is_numeric($rawId) && (int) $rawId > 0) {
                $idOccurrences[(int) $rawId][] = $excelRow;
            }
        }

        foreach ($rows as $rowIndex => $row) {
            $excelRow     = (int) ($row['_excel_row'] ?? ($rowIndex + 2));
            $rawAction    = strtoupper(trim((string) ($row['action'] ?? '')));
            $name         = trim((string) ($row['ingredient_name'] ?? ''));
            $rawUnit      = trim((string) ($row['base_unit'] ?? $row['base_unit_symbol'] ?? ''));
            $rawReorder   = str_replace(',', '', trim((string) ($row['reorder_level'] ?? '')));
            $rawStatus    = trim((string) ($row['status'] ?? $row['is_active'] ?? ''));
            $rawStockInfo = trim((string) ($row['current_stock_info'] ?? ''));
            $idRaw        = trim((string) ($row['internal_id'] ?? $row['id'] ?? ''));
            $id           = is_numeric($idRaw) && (int) $idRaw > 0 ? (int) $idRaw : null;

            // Skip completely blank rows
            if ($rawAction === '' && $name === '' && $rawUnit === '' && $rawReorder === '' && $rawStatus === '' && $rawStockInfo === '' && $id === null) {
                continue;
            }

            $summary['total']++;

            // Validate Action column if provided
            if (!in_array($rawAction, ['', 'NEW', 'UPDATE', 'DELETE', 'KEEP', 'RESTORE'], true)) {
                $summary['error']++;
                $items[] = [
                    'excel_row'  => $excelRow,
                    'identifier' => $name !== '' ? $name : "Row {$excelRow}",
                    'action'     => 'error',
                    'error'      => "Unsupported Action '{$rawAction}' in Action column. Allowed: NEW, UPDATE, DELETE, KEEP, RESTORE.",
                    'diffs'      => [],
                    'details'    => 'Correct the Action dropdown on Row ' . $excelRow,
                ];
                continue;
            }

            if ($name === '' && $rawAction !== 'DELETE') {
                $summary['error']++;
                $items[] = [
                    'excel_row'  => $excelRow,
                    'identifier' => "Row {$excelRow}",
                    'action'     => 'error',
                    'error'      => 'Ingredient Name is required.',
                    'diffs'      => [],
                    'details'    => "Missing name on Excel row {$excelRow}",
                ];
                continue;
            }

            // Check conflicting Internal IDs in sheet
            if ($id !== null && count($idOccurrences[$id] ?? []) > 1) {
                $otherIdRows = array_values(array_filter($idOccurrences[$id], fn($r) => $r !== $excelRow));
                $otherRowsStr = implode(', ', array_map(fn($r) => "Row {$r}", $otherIdRows));
                $summary['error']++;
                $items[] = [
                    'excel_row'  => $excelRow,
                    'identifier' => $name !== '' ? $name : "ID #{$id}",
                    'action'     => 'error',
                    'error'      => "Conflicting actions: Internal ID #{$id} appears on multiple rows ({$otherRowsStr}).",
                    'diffs'      => [],
                    'details'    => 'Remove or fix the duplicate row in your workbook.',
                ];
                continue;
            }

            // Validate Internal ID if present
            $normName   = $name !== '' ? $this->normalizeIngredientName($name) : '';
            $ingredient = null;
            if ($id !== null) {
                $ingredient = $ingredientsById->get($id);
                if (!$ingredient) {
                    $summary['error']++;
                    $items[] = [
                        'excel_row'  => $excelRow,
                        'identifier' => $name !== '' ? $name : "ID #{$id}",
                        'action'     => 'error',
                        'error'      => "Internal ID #{$id} no longer exists in the database.",
                        'diffs'      => [],
                        'details'    => 'Download a fresh workbook to sync IDs.',
                    ];
                    continue;
                }
                if ($ingredient->deleted_at !== null && $rawAction !== 'RESTORE') {
                    $summary['error']++;
                    $items[] = [
                        'excel_row'  => $excelRow,
                        'identifier' => $name !== '' ? $name : $ingredient->name,
                        'action'     => 'error',
                        'error'      => "Ingredient '{$ingredient->name}' (ID #{$id}) is archived/deleted. Set Action to RESTORE to unarchive it.",
                        'diffs'      => [],
                        'details'    => 'Record is archived/deleted',
                    ];
                    continue;
                }
                if ($ingredient->deleted_at === null) {
                    $seenDbIds[$ingredient->id] = true;
                }
            }

            // Handle explicit DELETE action
            if ($rawAction === 'DELETE') {
                if ($id === null) {
                    $summary['error']++;
                    $items[] = [
                        'excel_row'  => $excelRow,
                        'identifier' => $name !== '' ? $name : "Row {$excelRow}",
                        'action'     => 'error',
                        'error'      => 'Missing Internal ID for DELETE. Only existing records with a valid Internal ID can be deleted.',
                        'diffs'      => [],
                        'details'    => 'Download a fresh workbook or use KEEP/NEW instead.',
                    ];
                    continue;
                }

                $eval = $evaluator->evaluate($ingredient);
                $baseUnitSym = $ingredient->baseUnit->symbol ?? 'g';

                if ($eval['eligible']) {
                    $summary['delete_eligible']++;
                    $items[] = [
                        'excel_row'       => $excelRow,
                        'identifier'      => $ingredient->name,
                        'action'          => 'delete',
                        'dependency_info' => $eval,
                        'diffs'           => [
                            ['field' => 'Base Unit', 'old' => $baseUnitSym, 'new' => 'Soft-Delete'],
                            ['field' => 'Stock', 'old' => number_format($eval['stock_qty'], 2) . " {$baseUnitSym}", 'new' => 'No Inventory'],
                            ['field' => 'Recipes', 'old' => (string) $eval['recipe_count'], 'new' => 'None'],
                        ],
                        'details'         => 'Eligible for safe soft-deletion. No inventory, recipe, or historical dependencies.',
                        'error'           => null,
                    ];
                } else {
                    $summary['delete_blocked']++;
                    $items[] = [
                        'excel_row'       => $excelRow,
                        'identifier'      => $ingredient->name,
                        'action'          => 'delete_blocked',
                        'dependency_info' => $eval,
                        'diffs'           => [
                            ['field' => 'Base Unit', 'old' => $baseUnitSym, 'new' => 'Blocked'],
                            ['field' => 'Stock', 'old' => number_format($eval['stock_qty'], 2) . " {$baseUnitSym}", 'new' => $eval['has_inventory'] ? 'Has Ledger' : 'None'],
                            ['field' => 'Recipes', 'old' => (string) $eval['recipe_count'], 'new' => $eval['recipe_count'] > 0 ? 'In Use' : 'None'],
                        ],
                        'details'         => 'Deletion blocked — resolve dependencies or set Action to KEEP/Inactive instead.',
                        'error'           => 'Deletion blocked: ' . implode('; ', $eval['reasons']) . '.',
                    ];
                }
                continue;
            }

            // Validate Action vs Internal ID consistency for NEW / UPDATE / KEEP
            if ($rawAction === 'NEW' && $id !== null) {
                $summary['error']++;
                $items[] = [
                    'excel_row'  => $excelRow,
                    'identifier' => $name,
                    'action'     => 'error',
                    'error'      => "Conflicting Action 'NEW' on Row {$excelRow} which has Internal ID #{$id}. Use UPDATE, KEEP, or DELETE.",
                    'diffs'      => [],
                    'details'    => 'Change Action to UPDATE or KEEP.',
                ];
                continue;
            }

            if ($rawAction === 'UPDATE' && $id === null) {
                $summary['error']++;
                $items[] = [
                    'excel_row'  => $excelRow,
                    'identifier' => $name,
                    'action'     => 'error',
                    'error'      => "Missing Internal ID for UPDATE on Row {$excelRow}. Use Action 'NEW' for new ingredients or download a fresh workbook.",
                    'diffs'      => [],
                    'details'    => 'Cannot update without a valid internal record reference.',
                ];
                continue;
            }

            if ($rawAction === 'KEEP' && $id === null) {
                $summary['error']++;
                $items[] = [
                    'excel_row'  => $excelRow,
                    'identifier' => $name,
                    'action'     => 'error',
                    'error'      => "Action 'KEEP' on Row {$excelRow} has no Internal ID. Use Action 'NEW' to add a new ingredient.",
                    'diffs'      => [],
                    'details'    => 'Change Action to NEW.',
                ];
                continue;
            }

            if ($rawUnit === '') {
                $summary['error']++;
                $items[] = [
                    'excel_row'  => $excelRow,
                    'identifier' => $name,
                    'action'     => 'error',
                    'error'      => 'Base Unit is required.',
                    'diffs'      => [],
                    'details'    => 'Select a Base Unit from the dropdown on Row ' . $excelRow,
                ];
                continue;
            }

            $unitKey = strtolower($rawUnit);
            $unit    = $unitsBySymbol->get($unitKey) ?? $unitsByName->get($unitKey);

            if (!$unit) {
                $summary['error']++;
                $items[] = [
                    'excel_row'  => $excelRow,
                    'identifier' => $name,
                    'action'     => 'error',
                    'error'      => "Base Unit '{$rawUnit}' is not recognized in the system.",
                    'diffs'      => [],
                    'details'    => 'Select a valid Base Unit from Units Reference.',
                ];
                continue;
            }

            if ($rawReorder !== '' && (!is_numeric($rawReorder) || (float) $rawReorder < 0)) {
                $summary['error']++;
                $items[] = [
                    'excel_row'  => $excelRow,
                    'identifier' => $name,
                    'action'     => 'error',
                    'error'      => "Reorder Level '{$rawReorder}' must be a number >= 0.",
                    'diffs'      => [],
                    'details'    => 'Fix Reorder Level on Row ' . $excelRow,
                ];
                continue;
            }

            $reorder   = $rawReorder !== '' ? round((float) $rawReorder, 3) : null;
            $statusVal = $rawStatus !== '' ? $rawStatus : 'Active';
            $isActive  = in_array(strtolower($statusVal), ['1', 'true', 'yes', 'y', 'active'], true);

            // Fallback name match when no Internal ID (legacy/blank-action new-vs-existing)
            if ($ingredient === null) {
                $ingredient = $ingredientsByName->get($normName);
                if ($ingredient) {
                    $seenDbIds[$ingredient->id] = true;
                }
            }

            // In-sheet duplicate names are BLOCKING errors (highlight BOTH rows)
            $otherDuplicateRows = array_values(array_filter(
                $nameOccurrences[$normName] ?? [],
                fn($r) => $r !== $excelRow
            ));
            if (!empty($otherDuplicateRows)) {
                $otherRowsStr = implode(', ', array_map(fn($r) => "Row {$r}", $otherDuplicateRows));
                $summary['error']++;
                $items[] = [
                    'excel_row'  => $excelRow,
                    'identifier' => $name,
                    'action'     => 'error',
                    'error'      => "Duplicate ingredient name in sheet: '{$name}' also appears on {$otherRowsStr}.",
                    'diffs'      => [
                        ['field' => 'Excel Row', 'old' => '-', 'new' => "Row {$excelRow} (conflicts with {$otherRowsStr})"],
                    ],
                    'details'    => 'Resolve or remove the duplicate row in Excel before committing.',
                ];
                continue;
            }

            $diffs  = [];
            $action = 'unchanged';

            if (!$ingredient || $rawAction === 'RESTORE') {
                if ($rawAction === 'RESTORE') {
                    $trashedMatch = ($ingredient && $ingredient->deleted_at !== null)
                        ? $ingredient
                        : $allIngredients->first(fn($existing) => $existing->deleted_at !== null && $this->normalizeIngredientName($existing->name) === $normName);

                    if (!$trashedMatch) {
                        $activeMatch = $ingredient && $ingredient->deleted_at === null
                            ? $ingredient
                            : $ingredientsByName->get($normName);

                        $summary['error']++;
                        $items[] = [
                            'excel_row'  => $excelRow,
                            'identifier' => $name,
                            'action'     => 'error',
                            'error'      => $activeMatch
                                ? "Ingredient '{$activeMatch->name}' is already active (not archived). Change Action to UPDATE or KEEP."
                                : "No archived ingredient matching '{$name}' was found to restore. Change Action to NEW to create it.",
                            'diffs'      => [],
                            'details'    => $activeMatch ? 'Use UPDATE or KEEP for active records' : 'Use NEW for brand-new records',
                        ];
                        continue;
                    }

                    $deletedOn = $trashedMatch->deleted_at ? $trashedMatch->deleted_at->format('d M Y') : 'previously';
                    $diffs[] = ['field' => 'Archive State', 'old' => "Archived ({$deletedOn})", 'new' => 'Restored & Active'];
                    if ($trashedMatch->name !== $name) {
                        $diffs[] = ['field' => 'Ingredient Name', 'old' => $trashedMatch->name, 'new' => $name];
                    }
                    if ((int) $trashedMatch->base_unit_id !== (int) $unit->id) {
                        $diffs[] = ['field' => 'Base Unit', 'old' => $trashedMatch->baseUnit->symbol ?? 'N/A', 'new' => $unit->symbol];
                    }
                    $oldReorder = $trashedMatch->reorder_level !== null ? round((float) $trashedMatch->reorder_level, 3) : null;
                    if ($oldReorder !== $reorder) {
                        $diffs[] = ['field' => 'Reorder Level', 'old' => $oldReorder ?? '(Default)', 'new' => $reorder ?? '(Default)'];
                    }
                    $diffs[] = ['field' => 'Status', 'old' => 'Archived', 'new' => $isActive ? 'Active' : 'Inactive'];

                    $summary['restore']++;
                    $items[] = [
                        'excel_row'  => $excelRow,
                        'identifier' => $name,
                        'action'     => 'restore',
                        'diffs'      => $diffs,
                        'details'    => "Exact match with archived '{$trashedMatch->name}' (deleted {$deletedOn}). Will unarchive and apply these values.",
                        'error'      => null,
                    ];
                    continue;
                }

                $trashedExact = $allIngredients->first(function ($existing) use ($name, $normName) {
                    return $existing->deleted_at !== null
                        && ($this->normalizeIngredientName($existing->name) === $normName || strtolower(trim($existing->name)) === strtolower($name));
                });

                if ($trashedExact) {
                    $deletedOn = $trashedExact->deleted_at ? ' on ' . $trashedExact->deleted_at->format('d M Y') : '';
                    $summary['error']++;
                    $items[] = [
                        'excel_row'         => $excelRow,
                        'identifier'        => $name,
                        'action'            => 'error',
                        'error'             => "Archived match: '{$trashedExact->name}' was previously deleted{$deletedOn}. Click Edit and set Action to RESTORE to unarchive it, or rename this row.",
                        'diffs'             => [],
                        'potential_matches' => [[
                            'id'         => $trashedExact->id,
                            'name'       => $trashedExact->name,
                            'base_unit'  => $trashedExact->baseUnit->symbol ?? '-',
                            'stock'      => (float) ($trashedExact->inventory->quantity ?? 0),
                            'similarity' => 100,
                            'is_trashed' => true,
                            'reason'     => "Archived{$deletedOn} — use RESTORE",
                        ]],
                        'details'           => 'Set Action to RESTORE to unarchive this record.',
                    ];
                    continue;
                }

                $diffs[] = ['field' => 'New Ingredient', 'old' => '-', 'new' => $name];
                $diffs[] = ['field' => 'Base Unit', 'old' => '-', 'new' => $unit->symbol];
                if ($reorder !== null) {
                    $diffs[] = ['field' => 'Reorder Level', 'old' => '-', 'new' => $reorder];
                }
                $diffs[] = ['field' => 'Status', 'old' => '-', 'new' => $isActive ? 'Active' : 'Inactive'];

                $stockNotice = $rawStockInfo !== ''
                    ? "Note: '{$rawStockInfo}' in Current Stock (Info) is read-only and ignored; new ingredients start at 0 (use Stock-In or Opening Stock to add stock)."
                    : "New ingredient · Base Unit: {$unit->symbol} · Initial stock will be 0";

                // Check for fuzzy/similar matches against existing DB ingredients
                $potentialMatches = $this->findSimilarIngredients($name, $allIngredients);

                if (!empty($potentialMatches)) {
                    $action = 'duplicate';
                    $summary['duplicate']++;
                    $items[] = [
                        'excel_row'         => $excelRow,
                        'identifier'        => $name,
                        'action'            => 'duplicate',
                        'diffs'             => $diffs,
                        'potential_matches' => $potentialMatches,
                        'details'           => $rawStockInfo !== '' ? $stockNotice : 'Possible duplicate of an existing ingredient — review before confirming.',
                        'error'             => null,
                    ];
                    continue;
                }

                $action = 'create';
                $summary['create']++;
                $items[] = [
                    'excel_row'  => $excelRow,
                    'identifier' => $name,
                    'action'     => $action,
                    'diffs'      => $diffs,
                    'details'    => $stockNotice,
                    'error'      => null,
                ];
                continue;
            }

            // Existing ingredient: check for name collision if renamed (active or soft-deleted)
            $conflict = $ingredientsByName->get($normName)
                ?? $allIngredients->first(fn($i) => $i->deleted_at !== null && strtolower(trim($i->name)) === strtolower($name));
            if ($conflict && $conflict->id !== $ingredient->id) {
                $summary['error']++;
                $items[] = [
                    'identifier' => $name,
                    'action'     => 'error',
                    'error'      => "Cannot rename '{$ingredient->name}' to '{$name}' because another ingredient with that name already exists.",
                    'diffs'      => [],
                    'details'    => 'Name uniqueness conflict',
                ];
                continue;
            }

            if ($ingredient->name !== $name) {
                $diffs[] = ['field' => 'Ingredient Name', 'old' => $ingredient->name, 'new' => $name];
            }

            $unitImpactWarning = null;
            if ((int) $ingredient->base_unit_id !== (int) $unit->id) {
                $oldSymbol = $ingredient->baseUnit->symbol ?? 'N/A';
                $diffs[] = ['field' => 'Base Unit', 'old' => $oldSymbol, 'new' => $unit->symbol];

                $stockQty = (float) ($ingredient->inventory->quantity ?? 0);
                $recipeCount = $ingredient->recipeItems->count();
                if ($stockQty > 0 || $recipeCount > 0) {
                    $unitImpactWarning = "Caution: Base unit change affects {$stockQty} {$oldSymbol} in stock and {$recipeCount} recipe line(s).";
                }
            }

            $oldReorder = $ingredient->reorder_level !== null ? round((float) $ingredient->reorder_level, 3) : null;
            if ($oldReorder !== $reorder) {
                $diffs[] = ['field' => 'Reorder Level', 'old' => $oldReorder ?? '(Default)', 'new' => $reorder ?? '(Default)'];
            }

            if ((bool) $ingredient->is_active !== $isActive) {
                $diffs[] = ['field' => 'Status', 'old' => $ingredient->is_active ? 'Active' : 'Inactive', 'new' => $isActive ? 'Active' : 'Inactive'];
            }

            if (!empty($diffs)) {
                $action = 'update';
                $summary['update']++;
            } else {
                $summary['unchanged']++;
            }

            $stockInfo = number_format((float) ($ingredient->inventory->quantity ?? 0), 2) . ' ' . ($ingredient->baseUnit->symbol ?? $unit->symbol);

            $items[] = [
                'excel_row'  => $excelRow,
                'identifier' => $name,
                'action'     => $action,
                'diffs'      => $diffs,
                'details'    => $unitImpactWarning ?? "Base Unit: {$unit->symbol} · Stock preserved ({$stockInfo})",
                'error'      => null,
            ];
        }

        // Notify user about active DB ingredients that were removed/omitted from the uploaded sheet
        foreach ($activeIngredients as $dbIng) {
            if (!isset($seenDbIds[$dbIng->id])) {
                $summary['omitted']++;
                $stockQty = number_format((float) ($dbIng->inventory->quantity ?? 0), 2);
                $unitSym  = $dbIng->baseUnit->symbol ?? '';
                $items[] = [
                    'excel_row'  => null,
                    'identifier' => $dbIng->name,
                    'action'     => 'omitted',
                    'diffs'      => [
                        ['field' => 'Workbook Presence', 'old' => 'In Database', 'new' => 'Omitted from Sheet (Kept Untouched)'],
                    ],
                    'details'    => "Removed from Excel sheet — remains active in DB ({$stockQty} {$unitSym} in stock). Bulk upload never deletes ingredients.",
                    'error'      => null,
                ];
            }
        }

        return compact('summary', 'items');
    }

    protected function normalizeIngredientName(string $name): string
    {
        $clean = strtolower(trim($name));
        $clean = preg_replace('/[^a-z0-9\s]/', ' ', $clean);
        return preg_replace('/\s+/', ' ', trim($clean));
    }

    protected function findSimilarIngredients(string $inputName, $allIngredients): array
    {
        $normInput = $this->normalizeIngredientName($inputName);
        if ($normInput === '') {
            return [];
        }

        $matches = [];
        foreach ($allIngredients as $existing) {
            $normExisting = $this->normalizeIngredientName($existing->name);
            if ($normExisting === '') {
                continue;
            }

            // Exact match on normalized form (e.g. punctuation/casing difference)
            if ($normInput === $normExisting) {
                $matches[] = [
                    'id'         => $existing->id,
                    'name'       => $existing->name,
                    'base_unit'  => $existing->baseUnit->symbol ?? '-',
                    'stock'      => (float) ($existing->inventory->quantity ?? 0),
                    'similarity' => 100,
                    'is_trashed' => $existing->deleted_at !== null,
                    'reason'     => $existing->deleted_at ? 'Matches deleted ingredient' : 'Exact normalized name match',
                ];
                continue;
            }

            similar_text($normInput, $normExisting, $pct);
            $lev = levenshtein($normInput, $normExisting);
            $maxLen = max(strlen($normInput), strlen($normExisting));

            $isFuzzyMatch = ($pct >= 75.0)
                || ($maxLen >= 4 && $lev <= 2)
                || ($maxLen >= 8 && $lev <= 3);

            if ($isFuzzyMatch) {
                $matches[] = [
                    'id'         => $existing->id,
                    'name'       => $existing->name,
                    'base_unit'  => $existing->baseUnit->symbol ?? '-',
                    'stock'      => (float) ($existing->inventory->quantity ?? 0),
                    'similarity' => round($pct),
                    'is_trashed' => $existing->deleted_at !== null,
                    'reason'     => $existing->deleted_at ? 'Similar to deleted ingredient' : round($pct) . '% similar',
                ];
            }
        }

        usort($matches, fn($a, $b) => $b['similarity'] <=> $a['similarity']);
        return array_slice($matches, 0, 3);
    }

    // =========================================================================
    // 3. PRODUCTS DIFF ANALYSIS
    // =========================================================================
    protected function analyzeProducts(array $rows): array
    {
        $allProducts = Product::withTrashed()
            ->with(['recipe.items'])
            ->orderBy('name', 'asc')
            ->get();

        $activeProducts = $allProducts->whereNull('deleted_at');
        $productsByName = $activeProducts->keyBy(fn($p) => $this->normalizeIngredientName($p->name));
        $productsById   = $allProducts->keyBy('id');

        $items     = [];
        $summary   = [
            'total'           => 0,
            'create'          => 0,
            'update'          => 0,
            'restore'         => 0,
            'delete_eligible' => 0,
            'delete_blocked'  => 0,
            'unchanged'       => 0,
            'duplicate'       => 0,
            'omitted'         => 0,
            'error'           => 0,
        ];
        $seenDbIds = [];
        $evaluator = new ProductDeletionEvaluator();

        // Pre-scan normalized names and internal IDs to detect in-sheet duplicates/conflicts
        $nameOccurrences = [];
        $idOccurrences   = [];
        foreach ($rows as $rowIndex => $row) {
            $excelRow = (int) ($row['_excel_row'] ?? ($rowIndex + 2));
            $rawName  = trim((string) ($row['product_name'] ?? ''));
            $rawId    = trim((string) ($row['internal_id'] ?? $row['id'] ?? ''));

            if ($rawName !== '') {
                $norm = $this->normalizeIngredientName($rawName);
                if ($norm !== '') {
                    $nameOccurrences[$norm][] = $excelRow;
                }
            }
            if (is_numeric($rawId) && (int) $rawId > 0) {
                $idOccurrences[(int) $rawId][] = $excelRow;
            }
        }

        foreach ($rows as $rowIndex => $row) {
            $excelRow     = (int) ($row['_excel_row'] ?? ($rowIndex + 2));
            $rawAction    = strtoupper(trim((string) ($row['action'] ?? '')));
            $name         = trim((string) ($row['product_name'] ?? ''));
            $salesUnit    = trim((string) ($row['sales_unit'] ?? ''));
            $rawPrice     = preg_replace('/[₦,\s]/u', '', trim((string) ($row['selling_price'] ?? $row['selling_price_n'] ?? '')));
            $rawStatus    = trim((string) ($row['status'] ?? $row['is_active'] ?? ''));
            $rawStockInfo = trim((string) ($row['current_stock_info'] ?? ''));
            $idRaw        = trim((string) ($row['internal_id'] ?? $row['id'] ?? ''));
            $id           = is_numeric($idRaw) && (int) $idRaw > 0 ? (int) $idRaw : null;

            // Skip completely blank template rows
            if ($rawAction === '' && $name === '' && $salesUnit === '' && $rawPrice === '' && $rawStatus === '' && $rawStockInfo === '' && $id === null) {
                continue;
            }

            $summary['total']++;

            if (!in_array($rawAction, ['', 'NEW', 'UPDATE', 'DELETE', 'KEEP', 'RESTORE'], true)) {
                $summary['error']++;
                $items[] = [
                    'excel_row'  => $excelRow,
                    'identifier' => $name !== '' ? $name : "Row {$excelRow}",
                    'action'     => 'error',
                    'error'      => "Unsupported Action '{$rawAction}' in Action column. Allowed: NEW, UPDATE, DELETE, KEEP, RESTORE.",
                    'diffs'      => [],
                    'details'    => 'Correct the Action dropdown on Row ' . $excelRow,
                ];
                continue;
            }

            if ($name === '' && $rawAction !== 'DELETE') {
                $summary['error']++;
                $items[] = [
                    'excel_row'  => $excelRow,
                    'identifier' => "Row {$excelRow}",
                    'action'     => 'error',
                    'error'      => 'Product Name is required.',
                    'diffs'      => [],
                    'details'    => "Missing product name on Excel row {$excelRow}",
                ];
                continue;
            }

            // Check conflicting Internal IDs in sheet
            if ($id !== null && count($idOccurrences[$id] ?? []) > 1) {
                $otherIdRows  = array_values(array_filter($idOccurrences[$id], fn($r) => $r !== $excelRow));
                $otherRowsStr = implode(', ', array_map(fn($r) => "Row {$r}", $otherIdRows));
                $summary['error']++;
                $items[] = [
                    'excel_row'  => $excelRow,
                    'identifier' => $name !== '' ? $name : "ID #{$id}",
                    'action'     => 'error',
                    'error'      => "Conflicting actions: Internal ID #{$id} appears on multiple rows ({$otherRowsStr}).",
                    'diffs'      => [],
                    'details'    => 'Remove or fix the duplicate row in your workbook.',
                ];
                continue;
            }

            // Validate Internal ID if present
            $normName = $name !== '' ? $this->normalizeIngredientName($name) : '';
            $product  = null;
            if ($id !== null) {
                $product = $productsById->get($id);
                if (!$product) {
                    $summary['error']++;
                    $items[] = [
                        'excel_row'  => $excelRow,
                        'identifier' => $name !== '' ? $name : "ID #{$id}",
                        'action'     => 'error',
                        'error'      => "Internal ID #{$id} no longer exists in your records.",
                        'diffs'      => [],
                        'details'    => 'Download a fresh workbook to sync IDs.',
                    ];
                    continue;
                }
                if ($product->deleted_at !== null && $rawAction !== 'RESTORE') {
                    $summary['error']++;
                    $items[] = [
                        'excel_row'  => $excelRow,
                        'identifier' => $name !== '' ? $name : $product->name,
                        'action'     => 'error',
                        'error'      => "Product '{$product->name}' (ID #{$id}) is archived/deleted. Set Action to RESTORE to unarchive it.",
                        'diffs'      => [],
                        'details'    => 'Record is archived/deleted',
                    ];
                    continue;
                }
                if ($product->deleted_at === null) {
                    $seenDbIds[$product->id] = true;
                }
            }

            // Handle explicit DELETE action
            if ($rawAction === 'DELETE') {
                if ($id === null) {
                    $summary['error']++;
                    $items[] = [
                        'excel_row'  => $excelRow,
                        'identifier' => $name !== '' ? $name : "Row {$excelRow}",
                        'action'     => 'error',
                        'error'      => 'Missing Internal ID for DELETE. Only existing products with a valid Internal ID can be deleted.',
                        'diffs'      => [],
                        'details'    => 'Download a fresh workbook or use KEEP/NEW instead.',
                    ];
                    continue;
                }

                $eval = $evaluator->evaluate($product);
                $unit = $product->sales_unit ?? 'Pcs';

                if ($eval['eligible']) {
                    $summary['delete_eligible']++;
                    $items[] = [
                        'excel_row'       => $excelRow,
                        'identifier'      => $product->name,
                        'action'          => 'delete',
                        'dependency_info' => $eval,
                        'diffs'           => [
                            ['field' => 'Sales Unit', 'old' => $unit, 'new' => 'Remove'],
                            ['field' => 'Stock on Hand', 'old' => number_format($eval['stock_qty'], 0) . " {$unit}", 'new' => 'No Stock'],
                            ['field' => 'Recipe', 'old' => $eval['has_recipe'] ? 'Configured' : 'None', 'new' => 'None'],
                        ],
                        'details'         => 'Eligible for safe removal. No stock, recipe, storefront, or sales/production history.',
                        'error'           => null,
                    ];
                } else {
                    $summary['delete_blocked']++;
                    $items[] = [
                        'excel_row'       => $excelRow,
                        'identifier'      => $product->name,
                        'action'          => 'delete_blocked',
                        'dependency_info' => $eval,
                        'diffs'           => [
                            ['field' => 'Sales Unit', 'old' => $unit, 'new' => 'Blocked'],
                            ['field' => 'Stock on Hand', 'old' => number_format($eval['stock_qty'], 0) . " {$unit}", 'new' => $eval['stock_qty'] > 0 ? 'Has Stock' : 'None'],
                            ['field' => 'Recipe', 'old' => $eval['has_recipe'] ? 'Configured' : 'None', 'new' => $eval['has_recipe'] ? 'In Use' : 'None'],
                        ],
                        'details'         => 'Deletion blocked — resolve dependencies or set Action to KEEP/Inactive instead.',
                        'error'           => 'Deletion blocked: ' . implode('; ', $eval['reasons']) . '.',
                    ];
                }
                continue;
            }

            // Validate Action vs Internal ID consistency for NEW / UPDATE / KEEP
            if ($rawAction === 'NEW' && $id !== null) {
                $summary['error']++;
                $items[] = [
                    'excel_row'  => $excelRow,
                    'identifier' => $name,
                    'action'     => 'error',
                    'error'      => "Conflicting Action 'NEW' on Row {$excelRow} which has Internal ID #{$id}. Use UPDATE, KEEP, or DELETE.",
                    'diffs'      => [],
                    'details'    => 'Change Action to UPDATE or KEEP.',
                ];
                continue;
            }

            if ($rawAction === 'UPDATE' && $id === null) {
                $summary['error']++;
                $items[] = [
                    'excel_row'  => $excelRow,
                    'identifier' => $name,
                    'action'     => 'error',
                    'error'      => "Missing Internal ID for UPDATE on Row {$excelRow}. Use Action 'NEW' for new products or download a fresh workbook.",
                    'diffs'      => [],
                    'details'    => 'Cannot update without a valid internal record reference.',
                ];
                continue;
            }

            if ($rawAction === 'KEEP' && $id === null) {
                $summary['error']++;
                $items[] = [
                    'excel_row'  => $excelRow,
                    'identifier' => $name,
                    'action'     => 'error',
                    'error'      => "Action 'KEEP' on Row {$excelRow} has no Internal ID. Use Action 'NEW' to add a new product.",
                    'diffs'      => [],
                    'details'    => 'Change Action to NEW.',
                ];
                continue;
            }

            if (mb_strlen($name) > 190) {
                $summary['error']++;
                $items[] = [
                    'excel_row'  => $excelRow,
                    'identifier' => mb_substr($name, 0, 40) . '...',
                    'action'     => 'error',
                    'error'      => 'Product Name must not exceed 190 characters.',
                    'diffs'      => [],
                    'details'    => 'Shorten Product Name on Row ' . $excelRow,
                ];
                continue;
            }

            if ($salesUnit === '' || mb_strlen($salesUnit) > 20) {
                $summary['error']++;
                $items[] = [
                    'excel_row'  => $excelRow,
                    'identifier' => $name,
                    'action'     => 'error',
                    'error'      => $salesUnit === '' ? 'Sales Unit is required.' : 'Sales Unit must not exceed 20 characters.',
                    'diffs'      => [],
                    'details'    => 'Fix Sales Unit on Row ' . $excelRow,
                ];
                continue;
            }

            if ($rawPrice === '' || !is_numeric($rawPrice) || (float) $rawPrice < 0) {
                $summary['error']++;
                $items[] = [
                    'excel_row'  => $excelRow,
                    'identifier' => $name,
                    'action'     => 'error',
                    'error'      => "Selling Price '{$rawPrice}' must be a number >= 0.",
                    'diffs'      => [],
                    'details'    => 'Fix Selling Price on Row ' . $excelRow,
                ];
                continue;
            }

            $sellingPrice = round((float) $rawPrice, 2);
            $statusVal    = $rawStatus !== '' ? $rawStatus : 'Active';
            $isActive     = in_array(strtolower($statusVal), ['1', 'true', 'yes', 'y', 'active'], true);

            // Fallback name match when no Internal ID
            if ($product === null) {
                $product = $productsByName->get($normName);
                if ($product) {
                    $seenDbIds[$product->id] = true;
                }
            }

            // In-sheet duplicate names are BLOCKING errors (highlight BOTH rows)
            $otherDuplicateRows = array_values(array_filter(
                $nameOccurrences[$normName] ?? [],
                fn($r) => $r !== $excelRow
            ));
            if (!empty($otherDuplicateRows)) {
                $otherRowsStr = implode(', ', array_map(fn($r) => "Row {$r}", $otherDuplicateRows));
                $summary['error']++;
                $items[] = [
                    'excel_row'  => $excelRow,
                    'identifier' => $name,
                    'action'     => 'error',
                    'error'      => "Duplicate product name in sheet: '{$name}' also appears on {$otherRowsStr}.",
                    'diffs'      => [
                        ['field' => 'Excel Row', 'old' => '-', 'new' => "Row {$excelRow} (conflicts with {$otherRowsStr})"],
                    ],
                    'details'    => 'Resolve or remove the duplicate row in Excel before committing.',
                ];
                continue;
            }

            $diffs  = [];
            $action = 'unchanged';

            if (!$product || $rawAction === 'RESTORE') {
                if ($rawAction === 'RESTORE') {
                    $trashedMatch = ($product && $product->deleted_at !== null)
                        ? $product
                        : $allProducts->first(fn($existing) => $existing->deleted_at !== null && $this->normalizeIngredientName($existing->name) === $normName);

                    if (!$trashedMatch) {
                        $activeMatch = $product && $product->deleted_at === null
                            ? $product
                            : $productsByName->get($normName);

                        $summary['error']++;
                        $items[] = [
                            'excel_row'  => $excelRow,
                            'identifier' => $name,
                            'action'     => 'error',
                            'error'      => $activeMatch
                                ? "Product '{$activeMatch->name}' is already active (not archived). Change Action to UPDATE or KEEP."
                                : "No archived product matching '{$name}' was found to restore. Change Action to NEW to create it.",
                            'diffs'      => [],
                            'details'    => $activeMatch ? 'Use UPDATE or KEEP for active records' : 'Use NEW for brand-new records',
                        ];
                        continue;
                    }

                    $deletedOn = $trashedMatch->deleted_at ? $trashedMatch->deleted_at->format('d M Y') : 'previously';
                    $diffs[] = ['field' => 'Archive State', 'old' => "Archived ({$deletedOn})", 'new' => 'Restored & Active'];
                    if ($trashedMatch->name !== $name) {
                        $diffs[] = ['field' => 'Product Name', 'old' => $trashedMatch->name, 'new' => $name];
                    }
                    if ($trashedMatch->sales_unit !== $salesUnit) {
                        $diffs[] = ['field' => 'Sales Unit', 'old' => $trashedMatch->sales_unit, 'new' => $salesUnit];
                    }
                    if (abs((float) $trashedMatch->selling_price - $sellingPrice) > 0.001) {
                        $diffs[] = [
                            'field' => 'Selling Price',
                            'old'   => '₦' . number_format((float) $trashedMatch->selling_price, 2),
                            'new'   => '₦' . number_format($sellingPrice, 2),
                        ];
                    }
                    $diffs[] = ['field' => 'Status', 'old' => 'Archived', 'new' => $isActive ? 'Active' : 'Inactive'];

                    $summary['restore']++;
                    $items[] = [
                        'excel_row'  => $excelRow,
                        'identifier' => $name,
                        'action'     => 'restore',
                        'diffs'      => $diffs,
                        'details'    => "Exact match with archived '{$trashedMatch->name}' (deleted {$deletedOn}). Will unarchive and apply these values.",
                        'error'      => null,
                    ];
                    continue;
                }

                $trashedExact = $allProducts->first(function ($existing) use ($name, $normName) {
                    return $existing->deleted_at !== null
                        && ($this->normalizeIngredientName($existing->name) === $normName || strtolower(trim($existing->name)) === strtolower($name));
                });

                if ($trashedExact) {
                    $deletedOn = $trashedExact->deleted_at ? ' on ' . $trashedExact->deleted_at->format('d M Y') : '';
                    $summary['error']++;
                    $items[] = [
                        'excel_row'         => $excelRow,
                        'identifier'        => $name,
                        'action'            => 'error',
                        'error'             => "Archived match: '{$trashedExact->name}' was previously deleted{$deletedOn}. Click Edit and set Action to RESTORE to unarchive it, or rename this row.",
                        'diffs'             => [],
                        'potential_matches' => [[
                            'id'         => $trashedExact->id,
                            'name'       => $trashedExact->name,
                            'base_unit'  => $trashedExact->sales_unit ?? 'Pcs',
                            'stock'      => (float) ($trashedExact->stock_on_hand ?? 0),
                            'similarity' => 100,
                            'is_trashed' => true,
                            'reason'     => "Archived{$deletedOn} — use RESTORE",
                        ]],
                        'details'           => 'Set Action to RESTORE to unarchive this record.',
                    ];
                    continue;
                }

                $diffs[] = ['field' => 'New Product', 'old' => '-', 'new' => $name];
                $diffs[] = ['field' => 'Sales Unit', 'old' => '-', 'new' => $salesUnit];
                $diffs[] = ['field' => 'Selling Price', 'old' => '-', 'new' => '₦' . number_format($sellingPrice, 2)];
                $diffs[] = ['field' => 'Status', 'old' => '-', 'new' => $isActive ? 'Active' : 'Inactive'];

                $stockNotice = $rawStockInfo !== ''
                    ? "Note: '{$rawStockInfo}' in Current Stock (Info) is read-only and ignored; new products start at 0 stock (use Production or Opening Stock to add stock)."
                    : "New product · Unit: {$salesUnit} · Initial stock will be 0";

                $potentialMatches = $this->findSimilarProducts($name, $allProducts);
                if (!empty($potentialMatches)) {
                    $summary['duplicate']++;
                    $items[] = [
                        'excel_row'         => $excelRow,
                        'identifier'        => $name,
                        'action'            => 'duplicate',
                        'diffs'             => $diffs,
                        'potential_matches' => $potentialMatches,
                        'details'           => $rawStockInfo !== '' ? $stockNotice : 'Possible duplicate of an existing product — review before confirming.',
                        'error'             => null,
                    ];
                    continue;
                }

                $summary['create']++;
                $items[] = [
                    'excel_row'  => $excelRow,
                    'identifier' => $name,
                    'action'     => 'create',
                    'diffs'      => $diffs,
                    'details'    => $stockNotice,
                    'error'      => null,
                ];
                continue;
            }

            // Existing product: check for name collision if renamed (active or soft-deleted)
            $conflict = $productsByName->get($normName)
                ?? $allProducts->first(fn($p) => $p->deleted_at !== null && strtolower(trim($p->name)) === strtolower($name));
            if ($conflict && $conflict->id !== $product->id) {
                $summary['error']++;
                $items[] = [
                    'excel_row'  => $excelRow,
                    'identifier' => $name,
                    'action'     => 'error',
                    'error'      => "Cannot rename '{$product->name}' to '{$name}' because another product with that name already exists.",
                    'diffs'      => [],
                    'details'    => 'Name uniqueness conflict',
                ];
                continue;
            }

            if ($product->name !== $name) {
                $diffs[] = ['field' => 'Product Name', 'old' => $product->name, 'new' => $name];
            }
            if ($product->sales_unit !== $salesUnit) {
                $diffs[] = ['field' => 'Sales Unit', 'old' => $product->sales_unit, 'new' => $salesUnit];
            }
            if (abs((float) $product->selling_price - $sellingPrice) > 0.001) {
                $diffs[] = [
                    'field' => 'Selling Price',
                    'old'   => '₦' . number_format((float) $product->selling_price, 2),
                    'new'   => '₦' . number_format($sellingPrice, 2),
                ];
            }
            if ((bool) $product->is_active !== $isActive) {
                $diffs[] = [
                    'field' => 'Status',
                    'old'   => $product->is_active ? 'Active' : 'Inactive',
                    'new'   => $isActive ? 'Active' : 'Inactive',
                ];
            }

            if (!empty($diffs)) {
                $action = 'update';
                $summary['update']++;
            } else {
                $summary['unchanged']++;
            }

            $stockInfo = number_format((float) ($product->stock_on_hand ?? 0), 0) . ' ' . ($product->sales_unit ?? $salesUnit);

            $items[] = [
                'excel_row'  => $excelRow,
                'identifier' => $name,
                'action'     => $action,
                'diffs'      => $diffs,
                'details'    => "Price: ₦" . number_format($sellingPrice, 2) . " · Stock preserved ({$stockInfo})",
                'error'      => null,
            ];
        }

        // Notify user about active products omitted from the uploaded sheet
        foreach ($activeProducts as $dbProd) {
            if (!isset($seenDbIds[$dbProd->id])) {
                $summary['omitted']++;
                $stockQty = number_format((float) ($dbProd->stock_on_hand ?? 0), 0);
                $unitSym  = $dbProd->sales_unit ?? 'Pcs';
                $items[] = [
                    'excel_row'  => null,
                    'identifier' => $dbProd->name,
                    'action'     => 'omitted',
                    'diffs'      => [
                        ['field' => 'Workbook Presence', 'old' => 'In Catalogue', 'new' => 'Omitted from Sheet (Kept Untouched)'],
                    ],
                    'details'    => "Removed from Excel sheet — remains active in catalogue ({$stockQty} {$unitSym} in stock). Bulk upload never deletes products.",
                    'error'      => null,
                ];
            }
        }

        return compact('summary', 'items');
    }

    protected function findSimilarProducts(string $inputName, $allProducts): array
    {
        $normInput = $this->normalizeIngredientName($inputName);
        if ($normInput === '') {
            return [];
        }

        $matches = [];
        foreach ($allProducts as $existing) {
            $normExisting = $this->normalizeIngredientName($existing->name);
            if ($normExisting === '') {
                continue;
            }

            if ($normInput === $normExisting) {
                $matches[] = [
                    'id'         => $existing->id,
                    'name'       => $existing->name,
                    'base_unit'  => $existing->sales_unit ?? 'Pcs',
                    'stock'      => (float) ($existing->stock_on_hand ?? 0),
                    'similarity' => 100,
                    'is_trashed' => $existing->deleted_at !== null,
                    'reason'     => $existing->deleted_at ? 'Matches archived product' : 'Exact normalized name match',
                ];
                continue;
            }

            similar_text($normInput, $normExisting, $pct);
            $lev    = levenshtein($normInput, $normExisting);
            $maxLen = max(strlen($normInput), strlen($normExisting));

            $isFuzzyMatch = ($pct >= 75.0)
                || ($maxLen >= 4 && $lev <= 2)
                || ($maxLen >= 8 && $lev <= 3);

            if ($isFuzzyMatch) {
                $matches[] = [
                    'id'         => $existing->id,
                    'name'       => $existing->name,
                    'base_unit'  => $existing->sales_unit ?? 'Pcs',
                    'stock'      => (float) ($existing->stock_on_hand ?? 0),
                    'similarity' => round($pct),
                    'is_trashed' => $existing->deleted_at !== null,
                    'reason'     => $existing->deleted_at ? 'Similar to archived product' : round($pct) . '% similar',
                ];
            }
        }

        usort($matches, fn($a, $b) => $b['similarity'] <=> $a['similarity']);
        return array_slice($matches, 0, 3);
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
