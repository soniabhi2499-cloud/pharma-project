<?php

namespace App\Models;

use App\Enums\VisitOutcome;
use App\Enums\VisitPurpose;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Concerns\HasContact;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Visit extends Model
{
    use Auditable, BelongsToWorkspace, HasContact, HasFactory;

    protected $fillable = [
        'visited_at', 'purpose', 'outcome', 'notes', 'next_follow_up_date',
        'latitude', 'longitude', 'location_accuracy',
    ];

    /** @var list<string> */
    protected array $auditExclude = ['follow_up_closed_at', 'follow_up_closed_by_visit_id'];

    protected function casts(): array
    {
        return [
            'visited_at' => 'datetime',
            'purpose' => VisitPurpose::class,
            'outcome' => VisitOutcome::class,
            'is_successful' => 'boolean',
            'next_follow_up_date' => 'date',
            'follow_up_closed_at' => 'datetime',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'location_accuracy' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'visit_products')
            ->withPivot(['samples_qty', 'interest', 'demand_qty'])
            ->withTimestamps();
    }

    public function planItem(): HasOne
    {
        return $this->hasOne(BeatPlanItem::class);
    }

    public function closedByVisit(): BelongsTo
    {
        return $this->belongsTo(self::class, 'follow_up_closed_by_visit_id');
    }

    /** Visits with a follow-up date that has not been dealt with yet. */
    public function scopeOpenFollowUps(Builder $query): Builder
    {
        return $query->whereNotNull('next_follow_up_date')->whereNull('follow_up_closed_at');
    }

    public function hasOpenFollowUp(): bool
    {
        return $this->next_follow_up_date !== null && $this->follow_up_closed_at === null;
    }

    public function mapsUrl(): ?string
    {
        return $this->latitude !== null && $this->longitude !== null
            ? "https://www.google.com/maps/search/?api=1&query={$this->latitude},{$this->longitude}"
            : null;
    }
}
