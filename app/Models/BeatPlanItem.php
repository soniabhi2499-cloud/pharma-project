<?php

namespace App\Models;

use App\Enums\PlanItemStatus;
use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Concerns\HasContact;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BeatPlanItem extends Model
{
    use BelongsToWorkspace, HasContact;

    protected $fillable = ['sequence', 'remarks'];

    protected $attributes = ['status' => 'planned'];

    protected function casts(): array
    {
        return [
            'status' => PlanItemStatus::class,
            'sequence' => 'integer',
            'rescheduled_to' => 'date',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(BeatPlan::class, 'beat_plan_id');
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }
}
