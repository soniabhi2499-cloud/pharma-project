<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    use Auditable, BelongsToWorkspace, HasFactory;

    protected $fillable = ['customer_id', 'doctor_id', 'visit_id', 'order_date', 'expected_dispatch_date', 'remarks'];

    protected $attributes = ['status' => 'draft', 'lock_version' => 0];

    /** Totals and status move with the lines and have their own timeline, so they stay out of the field history. */
    protected array $auditExclude = [
        'gross_total', 'discount_total', 'taxable_total', 'tax_total', 'grand_total', 'cancelled_total', 'net_total',
        'lock_version', 'confirmed_at', 'cancelled_at', 'delivered_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'order_date' => 'date',
            'expected_dispatch_date' => 'date',
            'gross_total' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'taxable_total' => 'decimal:2',
            'tax_total' => 'decimal:2',
            'grand_total' => 'decimal:2',
            'cancelled_total' => 'decimal:2',
            'net_total' => 'decimal:2',
            'confirmed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'delivered_at' => 'datetime',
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

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(OrderLine::class)->orderBy('sequence');
    }

    public function events(): HasMany
    {
        return $this->hasMany(OrderEvent::class)->orderBy('created_at')->orderBy('id');
    }

    public function dispatches(): HasMany
    {
        return $this->hasMany(Dispatch::class)->orderBy('dispatch_date')->orderBy('id');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class)->orderBy('invoice_date')->orderBy('id');
    }

    public function returns(): HasMany
    {
        return $this->hasMany(SalesReturn::class)->orderBy('return_date')->orderBy('id');
    }

    public function isDraft(): bool
    {
        return $this->status === OrderStatus::Draft;
    }

    /** "SO/26-27/0001", or "Draft #12" before confirmation. */
    public function reference(): string
    {
        return $this->order_number ?? 'Draft #'.$this->id;
    }

    public function isDispatchOverdue(): bool
    {
        return $this->status->isOpen() && $this->expected_dispatch_date?->lt(today());
    }
}
