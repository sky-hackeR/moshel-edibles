<?php

namespace App\Http\Controllers\Admin\ERP;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Maatwebsite\Excel\Validators\ValidationException as ExcelValidationException;
use App\Services\Excel\BulkImportDiffService;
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
use App\Imports\StockIn\StockInWorkbookImport;
use App\Imports\Recipes\RecipeWorkbookImport;
use App\Imports\OpeningStock\OpeningStockWorkbookImport;
use App\Imports\Customers\CustomerWorkbookImport;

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
        } catch (\Throwable $e) {
            @unlink($fullPath);
            alert()->error('Analysis Failed', 'Could not parse workbook: ' . $e->getMessage())->persistent('Close');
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

        return view('admin.erp.excel.preview', [
            'token'    => $token,
            'domain'   => $staged['domain'],
            'analysis' => $staged['analysis'],
        ]);
    }

    /**
     * Cancel and discard staged upload
     */
    public function cancel($token)
    {
        $staged = Cache::get('excel_staging_' . $token);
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
        $staged = Cache::get('excel_staging_' . $token);
        if (!$staged || !file_exists($staged['file_path'])) {
            alert()->error('Session Expired', 'This upload session has already been committed or expired.')->persistent('Close');
            return redirect()->route('home');
        }

        $domain   = $staged['domain'];
        $filePath = $staged['file_path'];
        $analysis = $staged['analysis'];
        $summary  = $analysis['summary'] ?? [];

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
                    Excel::import($import, $filePath);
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
                    $import = new StockInWorkbookImport();
                    Excel::import($import, $filePath);
                    break;
                case 'openingStock':
                    $import = new OpeningStockWorkbookImport();
                    Excel::import($import, $filePath);
                    break;
                case 'customers':
                    $import = new CustomerWorkbookImport();
                    Excel::import($import, $filePath);
                    break;
                default:
                    throw new \Exception("Unknown domain {$domain}");
            }

            // Cleanup staging file & cache
            @unlink($filePath);
            Cache::forget('excel_staging_' . $token);

            if ($domain === 'ingredients' && isset($import)) {
                $sheet = $import->getDataSheetImport();
                $msg = "Ingredients applied: {$sheet->createdCount} created, {$sheet->updatedCount} updated, {$sheet->deletedCount} deleted, {$sheet->unchangedCount} unchanged.";
                if (!empty($sheet->errorsList)) {
                    $msg .= " Warnings: " . implode('; ', array_slice($sheet->errorsList, 0, 3));
                }
            } else {
                $summary = $analysis['summary'];
                $msg = "Changes applied successfully: {$summary['update']} updated, {$summary['create']} created, {$summary['unchanged']} unchanged.";
            }
            alert()->success('Bulk Import Confirmed', $msg)->persistent('Close');
        } catch (ExcelValidationException $e) {
            $this->handleValidationException($e);
            return redirect()->route('admin.excel.preview', $token);
        } catch (\Throwable $e) {
            alert()->error('Import Failed', $e->getMessage())->persistent('Close');
            return redirect()->route('admin.excel.preview', $token);
        }

        return $this->redirectToDomainIndex($domain);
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
        return $this->stageAndPreview($request, 'customers');
    }
}
