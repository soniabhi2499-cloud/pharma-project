<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrderLine extends Model
{
    protected $guarded = ['id', 'order_id'];

    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'free_qty' => 'integer',
            'cancelled_qty' => 'integer',
            'cancelled_free_qty' => 'integer',
            'dispatched_qty' => 'integer',
            'dispatched_free_qty' => 'integer',
            'billed_qty' => 'integer',
            'billed_free_qty' => 'integer',
            'returned_qty' => 'integer',
            'returned_free_qty' => 'integer',
            'replacement_qty' => 'integer',
            'replacement_free_qty' => 'integer',
            'mrp' => 'decimal:2',
            'rate' => 'decimal:2',
            'discount_percent' => 'decimal:2',
            'gross_amount' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'taxable_amount' => 'decimal:2',
            'gst_rate' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'line_total' => 'decimal:2',
            'net_amount' => 'decimal:2',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function cancellations(): HasMany
    {
        return $this->hasMany(OrderLineCancellation::class);
    }

    public function dispatchLines(): HasMany
    {
        return $this->hasMany(DispatchLine::class);
    }

    /**
     * Ordered − cancelled − dispatched, plus returned quantity that will be replaced.
     * (Spec: pending = ordered − cancelled − net fulfilled; returns reopen only when replacement is agreed.)
     */
    public function pendingQty(): int
    {
        return $this->qty - $this->cancelled_qty - $this->dispatched_qty + $this->replacement_qty;
    }

    public function pendingFreeQty(): int
    {
        return $this->free_qty - $this->cancelled_free_qty - $this->dispatched_free_qty + $this->replacement_free_qty;
    }

    public function isFulfilled(): bool
    {
        return $this->pendingQty() === 0 && $this->pendingFreeQty() === 0;
    }

    /** Quantity that may still be invoiced: ordered − cancelled − already billed (+ replacements). */
    public function unbilledQty(): int
    {
        return max(0, $this->qty - $this->cancelled_qty + $this->replacement_qty - $this->billed_qty);
    }

    public function unbilledFreeQty(): int
    {
        return max(0, $this->free_qty - $this->cancelled_free_qty + $this->replacement_free_qty - $this->billed_free_qty);
    }

    /** Dispatched and not yet returned: what the customer can still send back. */
    public function returnableQty(): int
    {
        return $this->dispatched_qty - $this->returned_qty;
    }

    public function returnableFreeQty(): int
    {
        return $this->dispatched_free_qty - $this->returned_free_qty;
    }

    /** Value of the given quantity at this line's booked price (incl. GST). */
    public function valueOf(int $qty): string
    {
        return \App\Support\Money::proportion((string) $this->line_total, $qty, $this->qty);
    }
}
