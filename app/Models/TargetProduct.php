<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TargetProduct extends Model
{
    protected $fillable = ['product_id', 'qty', 'value'];

    protected function casts(): array
    {
        return ['qty' => 'integer', 'value' => 'decimal:2'];
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(Target::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
