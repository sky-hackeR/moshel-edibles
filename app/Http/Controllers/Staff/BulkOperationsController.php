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
                'title' => 'Historic Stock-In Migration',
                'subtitle' => 'Migrate verified historic supplier invoices; use Stock In for daily purchases.',
                'icon' => 'bx-download',
                'accent' => '#d97706',
                'routeKey' => 'stockIn',
                'uploadAcknowledgement' => ['field' => 'historic_migration_confirmation', 'label' => 'I confirm these are verified historic supplier invoices.'],
                'sheets' => ['Instructions & Rules' => 'Guidance and validations.', 'Data Entry' => 'Purchase records to review before applying.'],
            ],
            'customers' => [
                'title' => 'Customers',
                'subtitle' => 'Download the registered online customer list.',
                'icon' => 'bx-group',
                'accent' => '#db2777',
                'sheets' => ['Customer Snapshot' => 'Registered customer account details.'],
            ],
            'opening-stock' => [
                'title' => 'Opening Stock & Formal Count',
                'subtitle' => 'Use for onboarding balances or completed formal physical counts.',
                'icon' => 'bx-clipboard',
                'accent' => '#b45309',
                'routeKey' => 'openingStock',
                'uploadAcknowledgement' => ['field' => 'formal_stock_count_confirmation', 'label' => 'I confirm this is an onboarding balance or a completed formal physical count.'],
                'sheets' => ['Instructions & Rules' => 'Guidance and validations.', 'Products - Stock Count' => 'Count finished products.', 'Ingredients - Stock Count' => 'Count ingredients in their base units.'],
            ],
        ];

        $domains = collect($definitions)->map(function (array $definition, string $domain) use ($staff) {
            $permissionDomain = $domain;
            $routeKey = $definition['routeKey'] ?? $domain;

            return array_merge($definition, [
                'domain' => $domain,
                'routeKey' => $routeKey,
                'canDownload' => $staff->hasPermission("bulk.{$permissionDomain}.download"),
                'canUpload' => $domain !== 'customers' && $staff->hasPermission("bulk.{$permissionDomain}.upload")
                    && $staff->hasPermission("bulk.{$permissionDomain}.preview"),
                'canCommit' => $domain !== 'customers' && $staff->hasPermission("bulk.{$permissionDomain}.commit"),
            ]);
        })->filter(fn (array $domain) => $domain['canDownload'] || $domain['canUpload'])->values();

        return view('staff.bulk.index', compact('domains'));
    }
}
