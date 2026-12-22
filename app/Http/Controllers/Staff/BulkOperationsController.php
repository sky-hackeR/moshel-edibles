<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class BulkOperationsController extends Controller
{
    public function index(Request $request)
    {
        $staff = $request->user('staff');
        $definitions = [
            'ingredients' => [
                'title' => 'Ingredients & Raw Materials',
                'subtitle' => 'Maintain ingredient records in a guided workbook.',
                'icon' => 'bx-leaf',
                'accent' => '#059669',
                'sheets' => ['Instructions & Rules' => 'Guidance and validations.', 'Data Entry' => 'Ingredient records to review before applying.'],
            ],
            'products' => [
                'title' => 'Products',
                'subtitle' => 'Prepare finished-product additions and updates.',
                'icon' => 'bx-package',
                'accent' => '#2563eb',
                'sheets' => ['Instructions & Rules' => 'Guidance and validations.', 'Data Entry' => 'Product records to review before applying.'],
            ],
            'recipes' => [
                'title' => 'Recipes',
                'subtitle' => 'Prepare recipe and ingredient quantity updates.',
                'icon' => 'bx-receipt',
                'accent' => '#7c3aed',
                'sheets' => ['Instructions & Rules' => 'Guidance and validations.', 'Data Entry' => 'Recipe records to review before applying.'],
            ],
            'stock-in' => [
                'title' => 'Stock-In Purchases',
                'subtitle' => 'Prepare supplier purchase and stock receipt records.',
                'icon' => 'bx-download',
                'accent' => '#d97706',
                'routeKey' => 'stockIn',
                'sheets' => ['Instructions & Rules' => 'Guidance and validations.', 'Data Entry' => 'Purchase records to review before applying.'],
            ],
            'customers' => [
                'title' => 'Customers',
                'subtitle' => 'Prepare customer record changes for review.',
                'icon' => 'bx-group',
                'accent' => '#db2777',
                'sheets' => ['Instructions & Rules' => 'Guidance and validations.', 'Data Entry' => 'Customer records to review before applying.'],
            ],
            'opening-stock' => [
                'title' => 'Opening Stock & Stock-Take',
                'subtitle' => 'Reconcile physical opening balances before applying them.',
                'icon' => 'bx-clipboard',
                'accent' => '#b45309',
                'routeKey' => 'openingStock',
                'sheets' => ['Instructions & Rules' => 'Guidance and validations.', 'Data Entry' => 'Opening stock records to review before applying.'],
            ],
        ];

        $domains = collect($definitions)->map(function (array $definition, string $domain) use ($staff) {
            $permissionDomain = $domain;
            $routeKey = $definition['routeKey'] ?? $domain;

            return array_merge($definition, [
                'domain' => $domain,
                'routeKey' => $routeKey,
                'canDownload' => $staff->hasPermission("bulk.{$permissionDomain}.download"),
                'canUpload' => $staff->hasPermission("bulk.{$permissionDomain}.upload")
                    && $staff->hasPermission("bulk.{$permissionDomain}.preview"),
                'canCommit' => $staff->hasPermission("bulk.{$permissionDomain}.commit"),
            ]);
        })->filter(fn (array $domain) => $domain['canDownload'] || $domain['canUpload'])->values();

        return view('staff.bulk.index', compact('domains'));
    }
}
