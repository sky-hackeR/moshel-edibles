<?php

namespace App\Http\Controllers\Admin\ERP;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use Maatwebsite\Excel\Validators\ValidationException as ExcelValidationException;
use App\Exceptions\UserFacingException;
use App\Services\Excel\BulkImportDiffService;
use App\Services\Excel\OpeningStockWorkbookService;
use App\Services\Excel\HistoricStockInWorkbookService;
use App\Support\UserFacingError;
use Alert;

// Exports
use App\Exports\Ingredients\IngredientWorkbookExport;
use App\Exports\Products\ProductWorkbookExport;
use App\Exports\StockIn\StockInWorkbookExport;
use App\Exports\Recipes\RecipeWorkbookExport;
use App\Exports\OpeningStock\OpeningStockWorkbookExport;
use App\Exports\Sales\SalesAnalyticsWorkbookExport;
use App\Exports\Customers\CustomerWorkbookExport;

// Imports
use App\Imports\Ingredients\IngredientWorkbookImport;
use App\Imports\Products\ProductWorkbookImport;
use App\Imports\Recipes\RecipeWorkbookImport;

class ExcelBulkController extends Controller
{
    private function handleValidationException(ExcelValidationException $e)
    {
        $messages = [];
        foreach ($e->failures() as $failure) {
            $messages[] = "Row {$failure->row()} ({$failure->attribute()}): " . implode(', ', $failure->errors());
        }
        $errorSummary = implode('; ', array_slice($messages, 0, 4));
        alert()->error('Validation Error', $errorSummary)->persistent('Close');
    }

    /**
     * Staging helper: saves file, computes diff, stores in cache, redirects to preview
     */
    protected function stageAndPreview(Request $request, string $domain)
    {
        $validator = Validator::make($request->all(), [
            'excel_file' => 'required|file|mimes:xlsx,xls,csv|max:10240',
        ]);

        if ($validator->fails()) {
            alert()->error('Upload Error', $validator->messages()->first())->persistent('Close');
            return redirect()->back();
        }

        $file = $request->file('excel_file');
        $originalFilename = $file->getClientOriginalName();
        $token = Str::random(32);
        $fileName = $token . '.' . ($file->getClientOriginalExtension() ?: 'xlsx');
        $storedPath = $file->storeAs('excel_staging', $fileName);
        $fullPath = storage_path('app/' . $storedPath);

        try {
            $diffService = new BulkImportDiffService();
            $analysis = $diffService->analyze($domain, $fullPath, $originalFilename);

            Cache::put('excel_staging_' . $token, [
                'token'             => $token,
                'domain'            => $domain,
                'file_path'         => $fullPath,
                'original_filename' => $originalFilename,
                'analysis'          => $analysis,
            ], now()->addHours(2));

            return redirect()->route('admin.excel.preview', $token);
        } catch (UserFacingException $e) {
            @unlink($fullPath);
            UserFacingError::log($e, 'Workbook upload needs correction', ['domain' => $domain]);
            alert()->error('Workbook Needs Attention', $e->getMessage())->persistent('Close');
            return redirect()->back();
        } catch (\Throwable $e) {
            @unlink($fullPath);
            UserFacingError::log($e, 'Workbook upload analysis failed', ['domain' => $domain]);
            alert()->error('Workbook Could Not Be Read', 'We could not read this workbook. Download a fresh template, check the file, and try again.')->persistent('Close');
            return redirect()->back();
        }
    }

    /**
     * Show interactive dry-run preview screen
     */
    public function preview($token)
    {
        $staged = Cache::get('excel_staging_' . $token);
        if (!$staged || !file_exists($staged['file_path'])) {
            alert()->warning('Session Expired', 'The import preview session has expired. Please upload your workbook again.')->persistent('Close');
            return redirect()->route('home');
        }

        if ($forbidden = $this->forbiddenForStagedDomain(request(), $staged['domain'], 'preview')) {
            return $forbidden;
        }

        $units = $staged['domain'] === 'ingredients'
            ? \App\Models\Unit::active()->orderBy('symbol')->get(['id', 'name', 'symbol'])
            : collect();

        return view('admin.erp.excel.preview', [
            'token'    => $token,
            'domain'   => $staged['domain'],
            'analysis' => $staged['analysis'],
            'units'    => $units,
            'canCommit' => $this->canUseStagedDomain(request(), $staged['domain'], 'commit'),
        ]);
    }

    /**
     * Update a single row inside the staged workbook and re-run dry-run analysis
     */
    public function updateRow(Request $request, $token)
    {
        $staged = Cache::get('excel_staging_' . $token);
        if (!$staged || !file_exists($staged['file_path'])) {
            alert()->warning('Session Expired', 'The import preview session has expired. Please upload your workbook again.')->persistent('Close');
            return redirect()->route('home');
        }

        if ($forbidden = $this->forbiddenForStagedDomain($request, $staged['domain'], 'preview')) {
            return $forbidden;
        }

        $domain   = $staged['domain'];
        $filePath = $staged['file_path'];
        if (!in_array($domain, ['ingredients', 'products'], true)) {
            alert()->warning('Not Supported', 'Inline row editing is not enabled for this workbook type.')->persistent('Close');
            return redirect()->route('admin.excel.preview', $token);
        }

        $excelRow = (int) $request->input('excel_row', 0);
        if ($excelRow < 2) {
            alert()->error('Invalid Row', 'Please select a valid data row to edit.')->persistent('Close');
            return redirect()->route('admin.excel.preview', $token);
        }

        try {
            $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($filePath);
            $sheet = $spreadsheet->getSheetByName('Data Entry')
                ?? $spreadsheet->getSheetByName('Sheet1')
                ?? $spreadsheet->getSheet(0);

            // Map slugged header names from Row 1 to column letters
            $highestCol = $sheet->getHighestColumn();
            $headerCells = $sheet->rangeToArray("A1:{$highestCol}1", null, true, false, true)[1] ?? [];
            $colByKey = [];
            foreach ($headerCells as $colLetter => $headerVal) {
                $slug = Str::slug(trim((string) $headerVal), '_');
                if ($slug !== '') {
                    $colByKey[$slug] = $colLetter;
                }
            }

            $clearRow = $request->input('clear_row') === '1';

            if ($domain === 'ingredients') {
                $fieldMap = $clearRow
                    ? ['action' => '', 'ingredient_name' => '', 'base_unit' => '', 'base_unit_symbol' => '', 'reorder_level' => '', 'status' => '', 'is_active' => '', 'internal_id' => '', 'id' => '']
                    : [
                        'action'           => strtoupper(trim((string) $request->input('action', ''))),
                        'ingredient_name'  => trim((string) $request->input('name', '')),
                        'base_unit'        => trim((string) $request->input('unit', '')),
                        'base_unit_symbol' => trim((string) $request->input('unit', '')),
                        'reorder_level'    => trim((string) $request->input('numeric_value', '')),
                        'status'           => trim((string) $request->input('status', 'Active')),
                        'is_active'        => trim((string) $request->input('status', 'Active')) === 'Inactive' ? 0 : 1,
                    ];
            } else {
                $fieldMap = $clearRow
                    ? ['action' => '', 'product_name' => '', 'sales_unit' => '', 'selling_price' => '', 'selling_price_n' => '', 'status' => '', 'is_active' => '', 'internal_id' => '', 'id' => '']
                    : [
                        'action'          => strtoupper(trim((string) $request->input('action', ''))),
                        'product_name'    => trim((string) $request->input('name', '')),
                        'sales_unit'      => trim((string) $request->input('unit', '')),
                        'selling_price'   => preg_replace('/[₦,\s]/u', '', trim((string) $request->input('numeric_value', '0'))),
                        'selling_price_n' => preg_replace('/[₦,\s]/u', '', trim((string) $request->input('numeric_value', '0'))),
                        'status'          => trim((string) $request->input('status', 'Active')),
                        'is_active'       => trim((string) $request->input('status', 'Active')) === 'Inactive' ? 0 : 1,
                    ];
            }

            foreach ($fieldMap as $key => $value) {
                if (isset($colByKey[$key])) {
                    $col = $colByKey[$key];
                    if ($key === 'selling_price' || $key === 'selling_price_n' || ($key === 'reorder_level' && $value !== '')) {
                        $sheet->setCellValue("{$col}{$excelRow}", is_numeric($value) ? (float) $value : $value);
                    } else {
                        $sheet->setCellValue("{$col}{$excelRow}", $value);
                    }
                }
            }

            $writer = \PhpOffice\PhpSpreadsheet\IOFactory::createWriter($spreadsheet, 'Xlsx');
            $writer->save($filePath);

            $diffService = new BulkImportDiffService();
            $analysis = $diffService->analyze($domain, $filePath, $staged['original_filename']);

            Cache::put('excel_staging_' . $token, [
                'token'             => $token,
                'domain'            => $domain,
                'file_path'         => $filePath,
                'original_filename' => $staged['original_filename'],
                'analysis'          => $analysis,
            ], now()->addHours(2));

            $toastMsg = $clearRow ? "Row {$excelRow} removed from this upload." : "Row {$excelRow} updated and re-analyzed.";
            alert()->success('Preview Updated', $toastMsg);
        } catch (\Throwable $e) {
            UserFacingError::log($e, 'Workbook preview row update failed', ['domain' => $domain, 'excel_row' => $excelRow]);
            alert()->error('Preview Not Updated', 'We could not update that preview row. Please try again.')->persistent('Close');
        }

        return redirect()->route('admin.excel.preview', $token);
    }

    /**
     * Cancel and discard staged upload
     */
    public function cancel($token)
    {
        $staged = Cache::get('excel_staging_' . $token);
        if ($staged && ($forbidden = $this->forbiddenForStagedDomain(request(), $staged['domain'], 'preview'))) {
            return $forbidden;
        }

        if ($staged) {
            @unlink($staged['file_path']);
            Cache::forget('excel_staging_' . $token);
        }

        alert()->info('Upload Cancelled', 'The uploaded workbook was discarded. No changes were made to your records.');
        return $this->redirectToDomainIndex($staged['domain'] ?? 'home');
    }

    /**
     * Commit confirmed changes to the database
     */
    public function commit(Request $request, $token)
    {
        $lock = Cache::lock('excel-import-commit:' . $token, 600);
        if (!$lock->get()) {
            alert()->warning('Import In Progress', 'This workbook is already being committed. Please wait for it to finish.')->persistent('Close');
            return redirect()->route('admin.excel.preview', $token);
        }

        try {
        $staged = Cache::get('excel_staging_' . $token);
        if (!$staged || !file_exists($staged['file_path'])) {
            alert()->error('Session Expired', 'This upload session has already been committed or expired.')->persistent('Close');
            return redirect()->route('home');
        }

        if ($forbidden = $this->forbiddenForStagedDomain($request, $staged['domain'], 'commit')) {
            return $forbidden;
        }

        $domain   = $staged['domain'];
        $filePath = $staged['file_path'];
        $analysis = $staged['analysis'];
        $summary  = $analysis['summary'] ?? [];

        if ($domain === 'customers') {
            alert()->warning('Customer Import Unavailable', 'Customer workbooks are available for download only.')->persistent('Close');
            return redirect()->route('customers');
        }
        if (in_array($domain, ['stockIn', 'openingStock'], true) && ($analysis['stock_workbook_version'] ?? null) !== 1) {
            alert()->warning('Fresh Workbook Required', 'This preview was created using an older workbook. Please download a fresh workbook and review it again.')->persistent('Close');
            return redirect()->route($domain === 'stockIn' ? 'stockIn' : 'openingStock');
        }

        // Server-side enforcement: block commit if preview detected blocking errors
        $blockingErrorCount = (int) ($summary['error'] ?? 0) + (int) ($summary['delete_blocked'] ?? 0);
        if ($blockingErrorCount > 0) {
            alert()->error('Commit Blocked', "Cannot commit while {$blockingErrorCount} blocking error(s) exist. Fix the errors in Excel and re-upload.")->persistent('Close');
            return redirect()->route('admin.excel.preview', $token);
        }

        // Server-side enforcement: require explicit deletion confirmation if eligible deletions exist
        $deleteEligibleCount = (int) ($summary['delete_eligible'] ?? 0);
        if ($deleteEligibleCount > 0 && $request->input('confirm_deletions') !== '1') {
            alert()->warning('Deletion Confirmation Required', "Please explicitly confirm the {$deleteEligibleCount} deletion(s) before committing.")->persistent('Close');
            return redirect()->route('admin.excel.preview', $token);
        }

        try {
            switch ($domain) {
                case 'recipes':
                    $import = new RecipeWorkbookImport();
                    $import->importFile($filePath);
                    break;
                case 'ingredients':
                    $import = new IngredientWorkbookImport();
                    Excel::import($import, $filePath);
                    break;
                case 'products':
                    $import = new ProductWorkbookImport();
                    Excel::import($import, $filePath);
                    break;
                case 'stockIn':
                    app(HistoricStockInWorkbookService::class)->apply($analysis, $request->user('admin')?->id, $request->user('staff')?->id);
                    break;
                case 'openingStock':
                    app(OpeningStockWorkbookService::class)->apply($analysis, $request->user('admin')?->id, $request->user('staff')?->id);
                    break;
                default:
                    throw new \Exception("Unknown domain {$domain}");
            }

            // Cleanup staging file & cache
            @unlink($filePath);
            Cache::forget('excel_staging_' . $token);

            if (in_array($domain, ['ingredients', 'products'], true) && isset($import)) {
                $sheet = $import->getDataSheetImport();
                $label = $domain === 'ingredients' ? 'Ingredients' : 'Products';
                $restoredSegment = ($sheet->restoredCount ?? 0) > 0 ? ", {$sheet->restoredCount} restored" : '';
                $msg = "{$label} applied: {$sheet->createdCount} created, {$sheet->updatedCount} updated{$restoredSegment}, {$sheet->deletedCount} deleted, {$sheet->unchangedCount} unchanged.";
                if (!empty($sheet->errorsList)) {
                    $msg .= " Warnings: " . implode('; ', array_slice($sheet->errorsList, 0, 3));
                }
            } elseif ($domain === 'recipes' && isset($import)) {
                $sheet = $import->getDataSheetImport();
                $msg = "Recipes applied: {$sheet->recipesCreated} created, {$sheet->recipesUpdated} updated, {$sheet->recipesRestored} restored, {$sheet->recipesUnchanged} unchanged. {$sheet->itemsConfigured} formula line(s) configured.";
            } else {
                $summary = $analysis['summary'];
                $msg = "Changes applied successfully: {$summary['update']} updated, {$summary['create']} created, {$summary['unchanged']} unchanged.";
            }
            alert()->success('Bulk Import Confirmed', $msg)->persistent('Close');
        } catch (ExcelValidationException $e) {
            $this->handleValidationException($e);
            return redirect()->route('admin.excel.preview', $token);
        } catch (ValidationException $e) {
            $messages = collect($e->errors())->flatten()->take(4)->implode('; ');
            alert()->error('Workbook Validation Failed', $messages)->persistent('Close');
            return redirect()->route('admin.excel.preview', $token);
        } catch (UserFacingException $e) {
            UserFacingError::log($e, 'Workbook import needs correction', ['domain' => $domain]);
            alert()->error('Workbook Needs Attention', $e->getMessage())->persistent('Close');
            return redirect()->route('admin.excel.preview', $token);
        } catch (\Throwable $e) {
            UserFacingError::log($e, 'Workbook import failed', ['domain' => $domain]);
            alert()->error('Import Not Applied', 'We could not apply this workbook. No changes were saved. Check the preview and try again.')->persistent('Close');
            return redirect()->route('admin.excel.preview', $token);
        }

        return $this->redirectToDomainIndex($domain);
        } finally {
            $lock->release();
        }
    }

    protected function redirectToDomainIndex(string $domain)
    {
        $routes = [
            'recipes'      => 'recipes',
            'ingredients'  => 'ingredients',
            'products'     => 'products',
            'stockIn'      => 'stockIn',
            'openingStock' => 'openingStock',
            'customers'    => 'customers',
        ];

        $route = $routes[$domain] ?? 'home';
        return redirect()->route($route);
    }

    /**
     * Preview tokens are shared route shapes, so the permission check must use
     * the staged workbook's domain rather than only the URL. This prevents a
     * staff member who can upload one workbook type from opening or committing
     * someone else's type by guessing a token.
     */
    private function forbiddenForStagedDomain(Request $request, string $domain, string $ability)
    {
        if ($this->canUseStagedDomain($request, $domain, $ability)) {
            return null;
        }

        $staff = $request->user('staff');
        $permissionDomain = $this->bulkPermissionDomain($domain);

        return response()->view('staff.errors.forbidden', [
            'staff' => $staff,
            'requiredPermissions' => ["bulk.{$permissionDomain}.{$ability}"],
        ], 403);
    }

    private function canUseStagedDomain(Request $request, string $domain, string $ability): bool
    {
        if ($request->user('admin')) {
            return true;
        }

        return (bool) ($request->user('staff')?->hasPermission('bulk.' . $this->bulkPermissionDomain($domain) . '.' . $ability));
    }

    private function bulkPermissionDomain(string $domain): string
    {
        return [
            'stockIn' => 'stock-in',
            'openingStock' => 'opening-stock',
        ][$domain] ?? $domain;
    }

    // ==========================================
    // 1. INGREDIENTS
    // ==========================================
    public function downloadIngredients()
    {
        $filename = 'moshel_ingredients_workbook_' . date('Y_m_d_His') . '.xlsx';
        return Excel::download(new IngredientWorkbookExport(), $filename);
    }

    public function uploadIngredients(Request $request)
    {
        return $this->stageAndPreview($request, 'ingredients');
    }

    // ==========================================
    // 2. PRODUCTS
    // ==========================================
    public function downloadProducts()
    {
        $filename = 'moshel_products_workbook_' . date('Y_m_d_His') . '.xlsx';
        return Excel::download(new ProductWorkbookExport(), $filename);
    }

    public function uploadProducts(Request $request)
    {
        return $this->stageAndPreview($request, 'products');
    }

    // ==========================================
    // 3. STOCK IN & PURCHASES
    // ==========================================
    public function downloadStockIn()
    {
        $filename = 'moshel_stock_in_workbook_' . date('Y_m_d_His') . '.xlsx';
        return Excel::download(new StockInWorkbookExport(), $filename);
    }

    public function uploadStockIn(Request $request)
    {
        if (!$request->boolean('historic_migration_confirmation')) {
            alert()->warning('Confirmation Required', 'Bulk Stock-In is reserved for historic purchase migration. Please confirm that this workbook is not a new daily purchase before uploading.')->persistent('Close');
            return redirect()->back();
        }

        return $this->stageAndPreview($request, 'stockIn');
    }

    // ==========================================
    // 4. RECIPES (BOM)
    // ==========================================
    public function downloadRecipes()
    {
        $filename = 'moshel_recipes_bom_workbook_' . date('Y_m_d_His') . '.xlsx';
        return Excel::download(new RecipeWorkbookExport(), $filename);
    }

    public function uploadRecipes(Request $request)
    {
        return $this->stageAndPreview($request, 'recipes');
    }

    // ==========================================
    // 5. OPENING STOCK & PHYSICAL AUDIT
    // ==========================================
    public function downloadOpeningStock()
    {
        $filename = 'moshel_opening_stock_audit_workbook_' . date('Y_m_d_His') . '.xlsx';
        return Excel::download(new OpeningStockWorkbookExport(), $filename);
    }

    public function uploadOpeningStock(Request $request)
    {
        if (!$request->boolean('formal_stock_count_confirmation')) {
            alert()->warning('Confirmation Required', 'Opening Stock workbooks are only for onboarding balances or a completed formal physical stock count. Please confirm this before uploading.')->persistent('Close');
            return redirect()->back();
        }

        return $this->stageAndPreview($request, 'openingStock');
    }

    // ==========================================
    // 6. SALES & POS ANALYTICS
    // ==========================================
    public function downloadSalesAnalytics()
    {
        $filename = 'moshel_sales_executive_analytics_' . date('Y_m_d_His') . '.xlsx';
        return Excel::download(new SalesAnalyticsWorkbookExport(), $filename);
    }

    // ==========================================
    // 7. CUSTOMERS
    // ==========================================
    public function downloadCustomers()
    {
        $filename = 'moshel_customers_workbook_' . date('Y_m_d_His') . '.xlsx';
        return Excel::download(new CustomerWorkbookExport(), $filename);
    }

    public function uploadCustomers(Request $request)
    {
        abort(403, 'Customer workbooks are available for download only.');
    }
}
