<?php

namespace App\Models;

use App\Enums\DispatchStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Dispatch extends Model
{
    use Auditable, BelongsToWorkspace;

    protected $fillable = ['dispatch_date', 'reference', 'transporter', 'tracking_number', 'expected_delivery_date', 'remarks'];

    protected $attributes = ['status' => 'in_transit', 'lock_version' => 0, 'value' => 0];

    protected array $auditExclude = ['lock_version', 'value'];

    protected function casts(): array
    {
        return [
            'status' => DispatchStatus::class,
            'dispatch_date' => 'date',
            'expected_delivery_date' => 'date',
            'delivered_on' => 'date',
            'reversed_at' => 'datetime',
            'value' => 'decimal:2',
            'lock_version' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(DispatchLine::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function isActive(): bool
    {
        return $this->status !== DispatchStatus::Reversed;
    }

    public function isDeliveryOverdue(): bool
    {
        return $this->status === DispatchStatus::InTransit && $this->expected_delivery_date?->lt(today());
    }

    public function scopeActive($query)
    {
        return $query->where('status', '!=', DispatchStatus::Reversed->value);
    }
}
