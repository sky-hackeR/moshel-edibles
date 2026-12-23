<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        $units = [
            'pc' => 'Piece', 'pcs' => 'Piece', 'piece' => 'Piece', 'pieces' => 'Piece',
            'unit' => 'Unit', 'units' => 'Unit', 'item' => 'Item', 'items' => 'Item',
            'loaf' => 'Loaf', 'loaves' => 'Loaf', 'cake' => 'Cake', 'cakes' => 'Cake',
            'roll' => 'Roll', 'rolls' => 'Roll', 'slice' => 'Slice', 'slices' => 'Slice',
            'box' => 'Box', 'boxes' => 'Box', 'pack' => 'Pack', 'packs' => 'Pack',
            'bag' => 'Bag', 'bags' => 'Bag', 'bottle' => 'Bottle', 'bottles' => 'Bottle',
            'jar' => 'Jar', 'jars' => 'Jar', 'tray' => 'Tray', 'trays' => 'Tray',
            'carton' => 'Carton', 'cartons' => 'Carton', 'bar' => 'Bar', 'bars' => 'Bar',
            'cup' => 'Cup', 'cups' => 'Cup', 'tin' => 'Tin', 'tins' => 'Tin',
            'sachet' => 'Sachet', 'sachets' => 'Sachet', 'plate' => 'Plate', 'plates' => 'Plate',
            'bundle' => 'Bundle', 'bundles' => 'Bundle',
        ];

        DB::table('products')->orderBy('id')->each(function ($product) use ($units) {
            $raw = trim((string) $product->sales_unit);
            $key = strtolower(preg_replace('/\s+/', ' ', $raw));
            $normalised = $units[$key] ?? ($raw === '' ? 'Unit' : Str::title(Str::singular($raw)));

            if ($normalised !== $product->sales_unit) {
                DB::table('products')->where('id', $product->id)->update([
                    'sales_unit' => $normalised,
                    'updated_at' => now(),
                ]);
            }
        });
    }

    public function down(): void
    {
        // Normalising labels is intentionally non-destructive.
    }
};
