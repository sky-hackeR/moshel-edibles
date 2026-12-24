<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Keeps the sales unit stored on a product in a predictable singular form,
 * while giving every screen one reliable way to render a quantity.
 */
class SalesUnit
{
    private const CANONICAL = [
        'pc' => 'Piece',
        'pcs' => 'Piece',
        'piece' => 'Piece',
        'pieces' => 'Piece',
        'unit' => 'Unit',
        'units' => 'Unit',
        'item' => 'Item',
        'items' => 'Item',
        'loaf' => 'Loaf',
        'loaves' => 'Loaf',
        'cake' => 'Cake',
        'cakes' => 'Cake',
        'roll' => 'Roll',
        'rolls' => 'Roll',
        'slice' => 'Slice',
        'slices' => 'Slice',
        'box' => 'Box',
        'boxes' => 'Box',
        'pack' => 'Pack',
        'packs' => 'Pack',
        'bag' => 'Bag',
        'bags' => 'Bag',
        'bottle' => 'Bottle',
        'bottles' => 'Bottle',
        'jar' => 'Jar',
        'jars' => 'Jar',
        'tray' => 'Tray',
        'trays' => 'Tray',
        'carton' => 'Carton',
        'cartons' => 'Carton',
        'bar' => 'Bar',
        'bars' => 'Bar',
        'cup' => 'Cup',
        'cups' => 'Cup',
        'tin' => 'Tin',
        'tins' => 'Tin',
        'sachet' => 'Sachet',
        'sachets' => 'Sachet',
        'plate' => 'Plate',
        'plates' => 'Plate',
        'bundle' => 'Bundle',
        'bundles' => 'Bundle',
    ];

    private const PLURALS = [
        'Piece' => 'Pieces',
        'Unit' => 'Units',
        'Item' => 'Items',
        'Loaf' => 'Loaves',
        'Cake' => 'Cakes',
        'Roll' => 'Rolls',
        'Slice' => 'Slices',
        'Box' => 'Boxes',
        'Pack' => 'Packs',
        'Bag' => 'Bags',
        'Bottle' => 'Bottles',
        'Jar' => 'Jars',
        'Tray' => 'Trays',
        'Carton' => 'Cartons',
        'Bar' => 'Bars',
        'Cup' => 'Cups',
        'Tin' => 'Tins',
        'Sachet' => 'Sachets',
        'Plate' => 'Plates',
        'Bundle' => 'Bundles',
    ];

    public static function singular(?string $unit): string
    {
        $unit = trim((string) $unit);
        if ($unit === '') {
            return 'Unit';
        }

        $key = strtolower(preg_replace('/\s+/', ' ', $unit));

        if (isset(self::CANONICAL[$key])) {
            return self::CANONICAL[$key];
        }

        return Str::title(Str::singular($key));
    }

    public static function plural(?string $unit): string
    {
        $singular = self::singular($unit);

        if (isset(self::PLURALS[$singular])) {
            return self::PLURALS[$singular];
        }

        return Str::title(Str::plural($singular));
    }

    public static function forQuantity(?string $unit, float|int|string $quantity): string
    {
        return abs((float) $quantity - 1.0) < 0.000001
            ? self::singular($unit)
            : self::plural($unit);
    }
}
