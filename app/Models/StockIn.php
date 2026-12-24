<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Model;

class StockIn extends Model
{
    use HasFactory, SoftDeletes;
    protected $fillable = [
        'reference',
        'source_document_reference',
        'source_document_key',
        'purchase_date',
        'supplier',
        'note',
        'created_by',
        'staff_id',
    ];

    public function items()
    {
        return $this->hasMany(StockInItem::class);
    }

    public function admin()
    {
        return $this->belongsTo(Admin::class, 'created_by');
    }

    public function staff()
    {
        return $this->belongsTo(Staff::class);
    }
}
