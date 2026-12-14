<?php

namespace App\Models;

use App\Enums\CustomerType;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Concerns\HasActiveStatus;
use App\Support\CodeGenerator;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A purchasing party (stockist or chemist). */
class Customer extends Model
{
    use Auditable, BelongsToWorkspace, HasActiveStatus, HasFactory;

    public const CODE_PREFIX = 'CU';

    protected $fillable = [
        'code', 'type', 'firm_name', 'contact_person', 'phone', 'alt_phone', 'email',
        'address', 'city', 'pincode', 'territory_id', 'gstin', 'drug_licence_no', 'credit_days', 'notes',
    ];

    /** Visit statistics are maintained by the visits module and kept out of the change history. */
    protected array $auditExclude = ['last_visit_at', 'next_visit_date'];

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(Receipt::class);
    }

    public function visits(): HasMany
    {
        return $this->hasMany(Visit::class);
    }

    protected function casts(): array
    {
        return [
            'type' => CustomerType::class,
            'credit_days' => 'integer',
            'last_visit_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Customer $customer) {
            if (blank($customer->code)) {
                $customer->code = CodeGenerator::next(static::class, self::CODE_PREFIX, $customer->workspace_id);
            }
        });
    }

    public function territory(): BelongsTo
    {
        return $this->belongsTo(Territory::class);
    }

    /** Doctors who name this customer as their preferred stockist. */
    public function doctors(): HasMany
    {
        return $this->hasMany(Doctor::class, 'preferred_stockist_id');
    }

    public function displayName(): string
    {
        return $this->firm_name.' ('.$this->code.')';
    }
}
