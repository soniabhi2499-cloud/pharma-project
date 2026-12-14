<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Target extends Model
{
    use Auditable, BelongsToWorkspace;

    protected $fillable = ['user_id', 'month', 'order_value', 'collection_value', 'meetings', 'notes'];

    protected function casts(): array
    {
        return [
            'month' => 'date',
            'order_value' => 'decimal:2',
            'collection_value' => 'decimal:2',
            'meetings' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(TargetProduct::class);
    }

    /** "Ravi Kumar", or "Whole team" for a target without an executive. */
    public function ownerName(): string
    {
        return $this->user?->name ?? 'Whole team';
    }
}
