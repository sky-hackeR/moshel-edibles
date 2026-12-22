<?php

namespace App\Services\POS;

use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Services\Idempotency\IdempotencyService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PosSaleService
{
    public function process(Request $request, $user, string $userType, IdempotencyService $idempotency): array
    {
        $record = $idempotency->claim($request, "pos:{$userType}:{$user->id}");
        if ($record->status === 'completed') {
            return [Sale::findOrFail($record->resource_id), true];
        }

        try {
            $sale = DB::transaction(function () use ($request, $user, $userType, $record, $idempotency) {
                $quantities = collect($request->input('cart_items', []))
                    ->groupBy('product_id')
                    ->map(fn ($items) => (float) $items->sum('quantity'));
                $productIds = $quantities->keys()->map(fn ($id) => (int) $id)->sort()->values();
                $products = Product::whereIn('id', $productIds)
                    ->where('is_active', true)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                if ($products->count() !== $productIds->count()) {
                    throw new \RuntimeException('One or more products are unavailable.');
                }

                $subtotal = 0.0;
                foreach ($productIds as $productId) {
                    $quantity = $quantities[$productId];
                    $product = $products[$productId];
                    if ($quantity <= 0 || (float) $product->stock_on_hand < $quantity) {
                        throw new \RuntimeException("Insufficient stock for {$product->name}.");
                    }
                    $subtotal += (float) $product->selling_price * $quantity;
                }

                $discount = max(0, (float) $request->input('discount_amount', 0));
                if ($discount > $subtotal) {
                    throw new \RuntimeException('Discount cannot exceed the sale total.');
                }

                $sale = Sale::create([
                    'reference_no' => 'REC-' . strtoupper(Str::random(12)),
                    'user_id' => $user->id,
                    'user_type' => $userType,
                    'total_amount' => $subtotal,
                    'discount_amount' => $discount,
                    'payable_amount' => $subtotal - $discount,
                    'payment_method' => $request->input('payment_method'),
                    'order_status' => 'completed',
                    'payment_status' => 'paid',
                    'paid_at' => now(),
                    'inventory_deducted_at' => now(),
                    'notes' => $request->input('notes'),
                ]);

                foreach ($productIds as $productId) {
                    $product = $products[$productId];
                    $quantity = $quantities[$productId];
                    $price = (float) $product->selling_price;
                    $product->decrement('stock_on_hand', $quantity);
                    SaleItem::create([
                        'sale_id' => $sale->id,
                        'product_id' => $product->id,
                        'quantity' => $quantity,
                        'unit_price' => $price,
                        'subtotal' => $price * $quantity,
                    ]);
                }

                $idempotency->complete($record, $sale->id, ['reference_no' => $sale->reference_no]);
                return $sale;
            }, 3);
        } catch (\Throwable $e) {
            $idempotency->fail($record);
            throw $e;
        }

        return [$sale, false];
    }
}
