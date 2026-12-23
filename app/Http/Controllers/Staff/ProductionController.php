<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

// Models
use App\Models\Admin;
use App\Models\Product;
use App\Models\Production;
use App\Models\Inventory;

// Mailables
use App\Mail\Production\BatchCompleted;
use App\Mail\Production\InsufficientStock;
use App\Exceptions\UserFacingException;
use App\Exceptions\ProductionStockUnavailableException;
use App\Exceptions\IdempotencyConflictException;
use App\Exceptions\IdempotencyPayloadMismatchException;
use App\Services\Idempotency\IdempotencyService;
use App\Services\Production\ProductionBatchService;
use App\Support\UserFacingError;
use Illuminate\Support\Str;

class ProductionController extends Controller
{
    /**
     * Show the staff production form
     */
    public function production() {
        $products = Product::with([
            'recipe.items.ingredient.baseUnit',
            'recipe.items.unit',
        ])->where('is_active', true)->get();

        $inventories = Inventory::with('ingredient.baseUnit')->get()->keyBy('ingredient_id');

        $productionMatrix = $products->mapWithKeys(function ($product) use ($inventories) {
            $recipe = $product->recipe;
            $items = [];
            $hasRecipe = $recipe && $recipe->items->isNotEmpty();
            $hasConfirmedYield = $hasRecipe
                && (float) $recipe->standard_yield_quantity > 0
                && $recipe->yield_confirmed_at !== null;

            if ($hasRecipe) {
                foreach ($recipe->items as $item) {
                    $baseQtyPerBatch = (float) $item->base_quantity;
                    $inv = $inventories->get($item->ingredient_id);
                    $stockAvailable = $inv ? (float) $inv->quantity : 0.0;
                    $avgCost = $inv ? (float) $inv->average_cost : 0.0;
                    $baseSymbol = $item->ingredient->baseUnit->symbol ?? ($item->unit->symbol ?? 'units');

                    $items[] = [
                        'ingredient_id' => $item->ingredient_id,
                        'name' => $item->ingredient->name ?? 'Unknown Ingredient',
                        'recipe_qty' => (float) $item->quantity,
                        'recipe_unit' => $item->unit->symbol ?? '',
                        'base_qty_per_batch' => $baseQtyPerBatch,
                        'base_unit' => $baseSymbol,
                        'stock_available' => (float) $stockAvailable,
                        'average_cost' => (float) $avgCost,
                    ];
                }
            }

            return [$product->id => [
                'id' => $product->id,
                'name' => $product->name,
                'sales_unit_singular' => $product->sales_unit_singular,
                'sales_unit_plural' => $product->sales_unit_plural,
                'selling_price' => (float) ($product->selling_price ?? 0),
                'stock_on_hand' => (float) ($product->stock_on_hand ?? 0),
                'has_recipe' => $hasRecipe,
                'has_confirmed_yield' => $hasConfirmedYield,
                'standard_yield_quantity' => $hasConfirmedYield ? (float) $recipe->standard_yield_quantity : null,
                'items' => $items,
            ]];
        });

        $stats = [
            'today_production' => Production::where('staff_id', Auth::guard('staff')->id())
                                        ->whereDate('created_at', today())
                                        ->count()
        ];

        return view('staff.production.index', [
            'products' => $products,
            'stats' => $stats,
            'productionMatrix' => $productionMatrix,
            'productionIdempotencyKey' => (string) Str::uuid(),
        ]);
    }

    public function liveInventoryStatus() {
        $staff = Auth::guard('staff')->user();
        $columns = ['ingredient_id', 'quantity'];
        if ($staff->hasPermission('inventory.cost.view')) {
            $columns[] = 'average_cost';
        }

        $inventories = Inventory::select($columns)->get()->keyBy('ingredient_id');
        return response()->json([
            'status' => 'success',
            'timestamp' => now()->format('h:i:s A'),
            'inventories' => $inventories,
        ]);
    }

    /**
     * Show production history to staff
     */
    public function productionHistory() {
        $staff = Auth::guard('staff')->user();
        $history = Production::with(['product', 'items.ingredient']);

        if ($staff->hasPermission('production.history.all')) {
            // Full history is intentionally available only by an explicit grant.
        } elseif ($staff->hasPermission('production.history.team')) {
            $history->whereNotNull('staff_id');
        } else {
            $history->where('staff_id', $staff->id);
        }

        $history = $history
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc')
            ->get();

        return view('staff.production.history', [
            'history' => $history,
        ]);
    }

    /**
     * Record new production batch (Staff Version)
     */
    public function recordProduction(
        Request $request,
        ProductionBatchService $productionBatches,
        IdempotencyService $idempotency,
    ) {
        if (!$request->filled('idempotency_key')) {
            $request->merge(['idempotency_key' => (string) Str::uuid()]);
        }

        $validator = Validator::make($request->all(), [
            'product_id' => 'required|exists:products,id',
            'batch_count' => ['required', 'numeric', 'min:0.001', function ($attribute, $value, $fail) {
                if (abs((float) $value - round((float) $value, 3)) > 0.0000001) {
                    $fail('Planned batches may use at most three decimal places.');
                }
            }],
            'actual_output_quantity' => ['required', 'numeric', 'min:0.01', function ($attribute, $value, $fail) {
                if (abs((float) $value - round((float) $value, 2)) > 0.0000001) {
                    $fail('Actual good output may use at most two decimal places.');
                }
            }],
            'notes'      => 'nullable|string',
            'produced_at'=> 'nullable|date',
            'idempotency_key' => 'required|string|max:191',
        ]);

        if ($validator->fails()) {
            alert()->error('Production Details Need Attention', 'Please choose a product and enter positive planned batches and actual good output.')->persistent('Close');
            return redirect()->back()->withInput();
        }

        try {
            [$production, $replayed] = $productionBatches->record(
                $request,
                Auth::guard('staff')->user(),
                'staff',
                $idempotency,
            );

            $production->load('product');
            if ($replayed) {
                alert()->info('Production Already Recorded', 'This batch was already recorded, so no ingredients or finished stock were changed again.')->persistent('Close');
                return redirect()->back();
            }

            $this->notifyProductionSuccess($production);

            $output = rtrim(rtrim(number_format($production->actual_output_quantity, 3, '.', ''), '0'), '.');
            $unit = $production->product->salesUnitFor($production->actual_output_quantity);
            alert()->success('Production Recorded', "Recorded {$production->batch_count} planned batch(es) and {$output} {$unit} of good output. Stock has been updated.")->persistent('Close');
            return redirect()->back();

        } catch (ProductionStockUnavailableException $e) {
            $product = Product::find($request->product_id);
            if ($product) {
                $this->notifyStockFailure($product, $e->ingredientName, $e->requiredQuantity);
            }
            UserFacingError::log($e, 'Staff production blocked by stock', ['product_id' => $request->product_id]);
            alert()->error('Production Not Recorded', $e->getMessage())->persistent('Close');
            return redirect()->back()->withInput();
        } catch (IdempotencyConflictException|IdempotencyPayloadMismatchException $e) {
            UserFacingError::log($e, 'Staff production duplicate request prevented', ['product_id' => $request->product_id]);
            alert()->info('Production Is Still Being Confirmed', 'We are already checking this batch. Please wait a moment before trying again.')->persistent('Close');
            return redirect()->back()->withInput();
        } catch (UserFacingException $e) {
            UserFacingError::log($e, 'Staff production was blocked', ['product_id' => $request->product_id]);
            alert()->error('Production Not Recorded', $e->getMessage())->persistent('Close');
            return redirect()->back();
        } catch (\Throwable $e) {
            UserFacingError::log($e, 'Staff production failed unexpectedly', ['product_id' => $request->product_id]);
            alert()->error('Production Not Recorded', 'We could not record this production batch. No stock change has been confirmed. Please try again.')->persistent('Close');
            return redirect()->back();
        }
    }

    /**
     * Notify Admins of successful production completion via single SMTP envelope
     */
    private function notifyProductionSuccess($production) {
        try {
            $adminEmails = Admin::pluck('email')->filter()->unique()->values()->all();
            if (empty($adminEmails)) return;

            $mailable = new BatchCompleted($production);
            $primary = array_shift($adminEmails);

            $mail = Mail::to($primary);
            if (!empty($adminEmails)) {
                $mail->bcc($adminEmails);
            }
            $mail->send($mailable);
        } catch (\Throwable $e) {
            Log::error("Staff Production Success Mail failed: " . $e->getMessage());
        }
    }

    /**
     * Notify Admins when production is blocked by raw material shortage
     */
    private function notifyStockFailure($product, $ingredientName, $needed) {
        try {
            $adminEmails = Admin::pluck('email')->filter()->unique()->values()->all();
            if (empty($adminEmails)) return;

            $mailable = new InsufficientStock($product, $ingredientName, $needed);
            $primary = array_shift($adminEmails);

            $mail = Mail::to($primary);
            if (!empty($adminEmails)) {
                $mail->bcc($adminEmails);
            }
            $mail->send($mailable);
        } catch (\Throwable $e) {
            Log::error("Staff Production Failure Mail failed: " . $e->getMessage());
        }
    }
}
