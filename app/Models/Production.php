<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Production extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'product_id',
        'quantity',
        'batch_count',
        'expected_output_quantity',
        'actual_output_quantity',
        'waste_quantity',
        'yield_variance_quantity',
        'staff_id',
        'admin_id',
        'unit_cost',
        'total_cost',
        'selling_price',
        'expected_revenue',
        'profit',
        'notes',       
        'produced_at',
        'recipe_name_snapshot',
        'recipe_yield_quantity_snapshot',
        'product_unit_snapshot',
    ];

    protected $casts = [
        'quantity' => 'float',
        'batch_count' => 'float',
        'expected_output_quantity' => 'float',
        'actual_output_quantity' => 'float',
        'waste_quantity' => 'float',
        'yield_variance_quantity' => 'float',
        'recipe_yield_quantity_snapshot' => 'float',
        'produced_at' => 'datetime',
    ];

    public function getActualOutputQuantityAttribute($value): float
    {
        return $value !== null ? (float) $value : (float) $this->quantity;
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function items()
    {
        return $this->hasMany(ProductionItem::class);
    }

    public function staff()
    {
        return $this->belongsTo(Staff::class);
    }

    // Relationship to Admin
    public function admin()
    {
        return $this->belongsTo(Admin::class);
    }

    
}
