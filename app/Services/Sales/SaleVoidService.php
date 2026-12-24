<?php

namespace App\Services\Sales;

use App\Exceptions\UserFacingException;
use App\Models\Product;
use App\Models\Sale;
use Illuminate\Support\Facades\DB;

class SaleVoidService
{
    public function void(int $saleId): Sale
    {
        return DB::transaction(function () use ($saleId) {
            $sale = Sale::withTrashed()->lockForUpdate()->findOrFail($saleId);

            if ($sale->trashed() || $sale->voided_at || $sale->user_type === 'customer') {
                throw new UserFacingException('This sale has already been voided or can no longer be voided.');
            }

            $items = DB::table('sale_items')
                ->where('sale_id', $sale->id)
                ->whereNull('deleted_at')
                ->orderBy('product_id')
                ->lockForUpdate()
                ->get();

            Product::withTrashed()
                ->whereIn('id', $items->pluck('product_id')->unique()->sort()->values())
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($items as $item) {
                DB::table('products')
                    ->where('id', $item->product_id)
                    ->increment('stock_on_hand', $item->quantity);
            }

            DB::table('sale_items')
                ->where('sale_id', $sale->id)
                ->update(['deleted_at' => now()]);

            $sale->update(['voided_at' => now()]);
            $sale->delete();

            return $sale;
        });
    }
}
