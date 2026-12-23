<?php

namespace App\Models;

use App\Exceptions\UserFacingException;
use App\Support\SalesUnit;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use HasFactory, SoftDeletes;
    protected $fillable = [
        'name',
        'slug',
        'is_active',
        'selling_price',
        'sales_unit',    
        'stock_on_hand',
    ];


    protected $casts = [
        'selling_price' => 'float',
        'is_active'     => 'boolean',
    ];

    public function setSalesUnitAttribute($value): void
    {
        $this->attributes['sales_unit'] = SalesUnit::singular($value);
    }

    public function getSalesUnitSingularAttribute(): string
    {
        return SalesUnit::singular($this->attributes['sales_unit'] ?? null);
    }

    public function getSalesUnitPluralAttribute(): string
    {
        return SalesUnit::plural($this->attributes['sales_unit'] ?? null);
    }

    public function salesUnitFor(float|int|string $quantity): string
    {
        return SalesUnit::forQuantity($this->attributes['sales_unit'] ?? null, $quantity);
    }

    public function recipe()
    {
        return $this->hasOne(Recipe::class);
    }

    public function productions()
    {
        return $this->hasMany(Production::class);
    }

    /**
     * Reduce stock when a sale occurs
     */
    public function reduceStock($quantity)
    {
        if ($this->stock_on_hand < $quantity) {
            throw new UserFacingException("There is not enough {$this->name} in stock for this action.");
        }

        $this->decrement('stock_on_hand', $quantity);
    }

    /**
     * Increase stock (useful for returns or production)
     */
    public function addStock($quantity)
    {
        $this->increment('stock_on_hand', $quantity);
    }

    /**
     * Check if product is low on stock (Scalability: for future alerts)
     */
    public function isLowStock($threshold = 10)
    {
        return $this->stock_on_hand <= $threshold;
    }

    /**
     * Linking the ERP part to the Store Front
     */
    public function storeProduct()
    {
        return $this->hasOne(StoreProduct::class);
    }

    /**
     * Storefront images linked through storeProduct.
     */
    public function images()
    {
        return $this->hasManyThrough(StoreProductImage::class, StoreProduct::class);
    }
}
