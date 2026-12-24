<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Recipe extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'product_id',
        'standard_yield_quantity',
        'yield_confirmed_at',
        'note',
        'is_active'
    ];

    protected $casts = [
        'standard_yield_quantity' => 'float',
        'yield_confirmed_at' => 'datetime',
        'is_active' => 'boolean',
    ];

    public function items()
    {
        return $this->hasMany(RecipeItem::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
