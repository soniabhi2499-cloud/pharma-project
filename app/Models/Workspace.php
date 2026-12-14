<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Workspace extends Model
{
    use Auditable, HasFactory;

    protected $fillable = [
        'name',
        'legal_name',
        'phone',
        'email',
        'address',
        'city',
        'state',
        'pincode',
        'order_prefix',
        'gstin',
        'drug_licence_no',
        'default_credit_days',
        'expense_km_rate',
    ];

    protected $attributes = [
        'is_active' => true,
        'default_credit_days' => 30,
        'currency' => 'INR',
        'order_prefix' => 'SO',
    ];

    protected function casts(): array
    {
        return [
            'default_credit_days' => 'integer',
            'expense_km_rate' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
