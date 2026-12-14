<?php

namespace App\Models;

use App\Enums\DocumentStatus;
use App\Enums\ReturnReason;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Goods sent back by a customer. ("Return" is a reserved word in PHP.) */
class SalesReturn extends Model
{
    use Auditable, BelongsToWorkspace;

    protected $fillable = ['customer_id', 'invoice_id', 'order_id', 'return_date', 'reason', 'replacement', 'remarks'];

    protected $attributes = ['status' => 'active', 'replacement' => false, 'value' => 0];

    protected array $auditExclude = ['value'];

    protected function casts(): array
    {
        return [
            'status' => DocumentStatus::class,
            'reason' => ReturnReason::class,
            'return_date' => 'date',
            'replacement' => 'boolean',
            'value' => 'decimal:2',
            'cancelled_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(SalesReturnLine::class);
    }

    public function creditNotes(): HasMany
    {
        return $this->hasMany(CreditNote::class);
    }

    public function isActive(): bool
    {
        return $this->status === DocumentStatus::Active;
    }
}
