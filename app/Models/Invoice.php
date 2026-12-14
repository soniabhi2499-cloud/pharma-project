<?php

namespace App\Models;

use App\Enums\DocumentStatus;
use App\Enums\PaymentState;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    use Auditable, BelongsToWorkspace;

    protected $fillable = ['invoice_number', 'customer_id', 'order_id', 'dispatch_id', 'invoice_date', 'credit_days', 'round_off', 'remarks'];

    protected $attributes = ['status' => 'active', 'lock_version' => 0, 'is_opening' => false];

    /** Totals and balances move with lines, credits and payments; each of those has its own record. */
    protected array $auditExclude = [
        'gross_total', 'discount_total', 'taxable_total', 'tax_total', 'total',
        'credited_amount', 'paid_amount', 'balance', 'lock_version',
    ];

    protected function casts(): array
    {
        return [
            'status' => DocumentStatus::class,
            'invoice_date' => 'date',
            'due_date' => 'date',
            'credit_days' => 'integer',
            'is_opening' => 'boolean',
            'gross_total' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'taxable_total' => 'decimal:2',
            'tax_total' => 'decimal:2',
            'round_off' => 'decimal:2',
            'total' => 'decimal:2',
            'credited_amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'balance' => 'decimal:2',
            'cancelled_at' => 'datetime',
            'lock_version' => 'integer',
        ];
    }

    /** Invoice numbers are compared trimmed, upper-case and with single spaces. */
    public static function normaliseNumber(?string $number): string
    {
        return strtoupper(preg_replace('/\s+/', ' ', trim((string) $number)));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function dispatch(): BelongsTo
    {
        return $this->belongsTo(Dispatch::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class)->orderBy('sequence');
    }

    public function creditNotes(): HasMany
    {
        return $this->hasMany(CreditNote::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(ReceiptAllocation::class)->orderBy('allocated_on')->orderBy('id');
    }

    public function returns(): HasMany
    {
        return $this->hasMany(SalesReturn::class);
    }

    public function isActive(): bool
    {
        return $this->status === DocumentStatus::Active;
    }

    public function paymentState(): ?PaymentState
    {
        if (! $this->isActive()) {
            return null;
        }
        if (bccomp((string) $this->balance, '0', 2) <= 0) {
            return PaymentState::Settled;
        }

        return $this->due_date->lt(today()) ? PaymentState::Overdue : PaymentState::NotDue;
    }

    public function overdueDays(): int
    {
        return $this->paymentState() === PaymentState::Overdue ? (int) $this->due_date->diffInDays(today()) : 0;
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', DocumentStatus::Active->value);
    }

    /** Active invoices with something still to collect. */
    public function scopeOutstanding(Builder $query): Builder
    {
        return $query->active()->where('balance', '>', 0);
    }

    public function scopeOverdue(Builder $query): Builder
    {
        return $query->outstanding()->whereDate('due_date', '<', today());
    }
}
