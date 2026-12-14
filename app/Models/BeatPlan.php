<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BeatPlan extends Model
{
    use BelongsToWorkspace, HasFactory;

    protected $fillable = ['user_id', 'plan_date', 'territory_id', 'notes'];

    protected function casts(): array
    {
        return ['plan_date' => 'date'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function territory(): BelongsTo
    {
        return $this->belongsTo(Territory::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(BeatPlanItem::class)->orderBy('sequence');
    }
}
