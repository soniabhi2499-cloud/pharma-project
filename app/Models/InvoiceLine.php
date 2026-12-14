<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceLine extends Model
{
    protected $guarded = ['id', 'invoice_id'];

    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'free_qty' => 'integer',
            'returned_qty' => 'integer',
            'returned_free_qty' => 'integer',
            'rate' => 'decimal:2',
            'discount_percent' => 'decimal:2',
            'gross_amount' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'taxable_amount' => 'decimal:2',
            'gst_rate' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'line_total' => 'decimal:2',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function orderLine(): BelongsTo
    {
        return $this->belongsTo(OrderLine::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function returnableQty(): int
    {
        return $this->qty - $this->returned_qty;
    }

    public function returnableFreeQty(): int
    {
        return $this->free_qty - $this->returned_free_qty;
    }
}
