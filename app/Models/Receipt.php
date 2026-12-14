<?php

namespace App\Models;

use App\Enums\PaymentMode;
use App\Enums\ReceiptStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Money collected from a customer. Allocated to invoices; any rest is an unapplied advance. */
class Receipt extends Model
{
    use Auditable, BelongsToWorkspace;

    protected $fillable = ['customer_id', 'receipt_date', 'amount', 'mode', 'reference', 'instrument_date', 'bank', 'notes'];

    protected $attributes = ['status' => 'active', 'lock_version' => 0, 'allocated_amount' => 0, 'unallocated_amount' => 0];

    protected array $auditExclude = ['allocated_amount', 'unallocated_amount', 'lock_version', 'idempotency_key'];

    protected function casts(): array
    {
        return [
            'mode' => PaymentMode::class,
            'status' => ReceiptStatus::class,
            'receipt_date' => 'date',
            'instrument_date' => 'date',
            'amount' => 'decimal:2',
            'allocated_amount' => 'decimal:2',
            'unallocated_amount' => 'decimal:2',
            'reversed_at' => 'datetime',
            'lock_version' => 'integer',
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

    public function allocations(): HasMany
    {
        return $this->hasMany(ReceiptAllocation::class)->orderBy('allocated_on')->orderBy('id');
    }

    public function isActive(): bool
    {
        return $this->status === ReceiptStatus::Active;
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', ReceiptStatus::Active->value);
    }
}
