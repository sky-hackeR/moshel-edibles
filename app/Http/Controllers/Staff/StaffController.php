<?php

namespace App\Http\Controllers\Staff;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Hash;
use App\Http\Requests;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\DB;


use App\Models\SiteInfo as Setting;
use App\Models\Admin;
use App\Models\Staff;
use App\Models\Unit;
use App\Models\Ingredient;
use App\Models\Inventory;
use App\Models\StockIn;
use App\Models\StockInItem;
use App\Models\Recipe;
use App\Models\RecipeItem;
use App\Models\Product;
use App\Models\Production;
use App\Models\ProductionItem;
use App\Models\Sale;
use App\Models\SaleItem;

use SweetAlert;
use Alert;
use Log;
use Carbon\Carbon;

class StaffController extends Controller
{
    //
    public function index(){
        $today = Carbon::today();
        $staff = Auth::guard('staff')->user();
        $staffId = $staff->id;
        $canUsePos = $staff->hasPermission('pos.access');
        $canViewSales = $staff->hasAnyPermission(['sales.view.own', 'sales.view.team', 'sales.view.all']);
        $canViewStoreSales = $staff->hasAnyPermission(['sales.view.team', 'sales.view.all']);
        $canViewProduction = $staff->hasAnyPermission(['production.history.own', 'production.history.team', 'production.history.all']);
        $canCreateProduction = $staff->hasPermission('production.create');
        $canViewStoreProduction = $staff->hasAnyPermission(['production.history.team', 'production.history.all']);
        $canViewInventory = $staff->hasAnyPermission(['inventory.availability.view', 'inventory.view']);

        $myProductionCount = $canViewProduction ? Production::where('staff_id', $staffId)
            ->whereDate('produced_at', $today)
            ->count() : 0;

        $mySalesCount = $canViewSales ? Sale::where('user_id', $staffId)
            ->where('user_type', 'staff')
            ->whereDate('created_at', $today)
            ->count() : 0;

        $mySalesTotal = $canViewSales ? Sale::where('user_id', $staffId)
            ->where('user_type', 'staff')
            ->whereDate('created_at', $today)
            ->sum('payable_amount') : 0;

        $salesTrendDays = collect(range(6, 0))->map(function ($daysAgo) use ($today) {
            return $today->copy()->subDays($daysAgo);
        });
        $mySalesTrendLabels = $salesTrendDays->map(function ($date) use ($today) {
            return $date->isSameDay($today) ? 'Today' : $date->format('D');
        })->values();
        $mySalesTrendValues = collect(array_fill(0, $salesTrendDays->count(), 0));

        if ($canViewSales) {
            $salesByDate = Sale::where('user_id', $staffId)
                ->where('user_type', 'staff')
                ->whereBetween('created_at', [
                    $salesTrendDays->first()->copy()->startOfDay(),
                    $today->copy()->endOfDay(),
                ])
                ->get(['created_at', 'payable_amount'])
                ->groupBy(function ($sale) {
                    return $sale->created_at->toDateString();
                })
                ->map(function ($sales) {
                    return (float) $sales->sum('payable_amount');
                });

            $mySalesTrendValues = $salesTrendDays->map(function ($date) use ($salesByDate) {
                return $salesByDate->get($date->toDateString(), 0);
            })->values();
        }

        $overallProductionCount = 0;
        if ($canViewStoreProduction) {
            $productionQuery = Production::whereDate('produced_at', $today);
            if (!$staff->hasPermission('production.history.all')) {
                $productionQuery->whereNotNull('staff_id');
            }
            $overallProductionCount = $productionQuery->count();
        }

        $overallSalesCount = 0;
        $overallSalesTotal = 0;
        if ($canViewStoreSales) {
            $salesQuery = Sale::whereDate('created_at', $today);
            if (!$staff->hasPermission('sales.view.all')) {
                $salesQuery->where('user_type', 'staff');
            }
            $overallSalesCount = $salesQuery->count();
            $overallSalesTotal = $salesQuery->sum('payable_amount');
        }

        $lowStockCount = $canViewInventory ? Inventory::with(['ingredient.baseUnit'])
            ->get()
            ->filter(function($inventory) {
                $ingredient = $inventory->ingredient;
                if (!$ingredient) return false;

                return $inventory->quantity <= $ingredient->effective_reorder_level;
            })->count() : 0;

        $recentProductions = $canViewProduction ? Production::with('product')
            ->where('staff_id', $staffId)
            ->whereDate('produced_at', $today)
            ->latest()
            ->take(5)
            ->get() : collect();

        $myUnitsProducedToday = $canViewProduction ? (float) Production::where('staff_id', $staffId)
            ->whereDate('produced_at', $today)
            ->sum('quantity') : 0;

        $myRecentSales = $canViewSales ? Sale::where('user_id', $staffId)
            ->where('user_type', 'staff')
            ->whereDate('created_at', $today)
            ->with(['items.product'])
            ->latest()
            ->take(6)
            ->get() : collect();

        $myPaymentBreakdown = $canViewSales ? Sale::where('user_id', $staffId)
            ->where('user_type', 'staff')
            ->whereDate('created_at', $today)
            ->select('payment_method', DB::raw('SUM(payable_amount) as total'), DB::raw('count(*) as count'))
            ->groupBy('payment_method')
            ->get() : collect();

        $lowStockIngredients = $canViewInventory ? Inventory::with(['ingredient.baseUnit'])
            ->get()
            ->filter(function($inventory) {
                $ingredient = $inventory->ingredient;
                return $ingredient && $inventory->quantity <= $ingredient->effective_reorder_level;
            })
            ->take(4)
            ->values() : collect();

        $availableProducts = $canUsePos ? Product::where('is_active', true)
            ->where('stock_on_hand', '>', 0)
            ->orderBy('stock_on_hand', 'desc')
            ->take(5)
            ->get() : collect();

        $outOfStockProductsCount = $canUsePos ? Product::where('is_active', true)
            ->where('stock_on_hand', '<=', 0)
            ->count() : 0;

        return view('staff.dashboard.index', [
            'myProductionCount'       => $myProductionCount,
            'myUnitsProducedToday'    => $myUnitsProducedToday,
            'mySalesCount'            => $mySalesCount,
            'mySalesTotal'            => $mySalesTotal,
            'mySalesTrendLabels'      => $mySalesTrendLabels,
            'mySalesTrendValues'      => $mySalesTrendValues,
            'overallProductionCount'  => $overallProductionCount,
            'overallSalesCount'       => $overallSalesCount,
            'overallSalesTotal'       => $overallSalesTotal,
            'lowStockCount'           => $lowStockCount,
            'recentProductions'       => $recentProductions,
            'myRecentSales'           => $myRecentSales,
            'myPaymentBreakdown'      => $myPaymentBreakdown,
            'lowStockIngredients'     => $lowStockIngredients,
            'availableProducts'       => $availableProducts,
            'outOfStockProductsCount' => $outOfStockProductsCount,
            'canUsePos'               => $canUsePos,
            'canViewSales'            => $canViewSales,
            'canViewStoreSales'       => $canViewStoreSales,
            'canViewProduction'       => $canViewProduction,
            'canCreateProduction'     => $canCreateProduction,
            'canViewStoreProduction'  => $canViewStoreProduction,
            'canViewInventory'        => $canViewInventory,
        ]);
    }
    
    

    public function profile()
    {
        $staff = Auth::guard('staff')->user() ?? Auth::user();

        $staff->load(['roles.permissions', 'directPermissions']);
        $staffPermissions = $staff->effectivePermissions()
            ->sortBy([
                ['group_name', 'asc'],
                ['label', 'asc'],
            ])
            ->values();

        return view('staff.users.profile', [
            'staff' => $staff,
            'staffRoles' => $staff->roles->sortBy('name')->values(),
            'staffPermissionsByGroup' => $staffPermissions->groupBy('group_name'),
            'staffPermissionSources' => $staff->permissionSources(),
            'staffPermissionCount' => $staffPermissions->count(),
        ]);
    }

    public function updateProfile(Request $request)
    {
        $staff = Auth::guard('staff')->user() ?? Auth::user();
        
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:staff,email,' . $staff->id,
        ]);

        $staff->update([
            'name' => $request->name,
            'email' => $request->email,
        ]);

        return back()->with('success', 'Profile updated successfully!');
    }

    public function updatePassword(Request $request)
    {
        $staff = Auth::guard('staff')->user() ?? Auth::user();

        $request->validate([
            'current_password' => 'required',
            'new_password' => 'required|min:8|confirmed',
        ]);

        if (!Hash::check($request->current_password, $staff->password)) {
            return back()->withErrors(['current_password' => 'Current password does not match.']);
        }

        $staff->update([
            'password' => Hash::make($request->new_password)
        ]);

        return back()->with('success', 'Password updated successfully!');
    }

}
