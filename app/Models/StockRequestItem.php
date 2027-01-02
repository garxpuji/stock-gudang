<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockRequestItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['product_id', 'unit_id', 'qty', 'notes'];

    protected function casts(): array
    {
        return ['qty' => 'decimal:2'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
