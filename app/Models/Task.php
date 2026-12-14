<?php

namespace App\Models;

use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Task extends Model
{
    use Auditable, BelongsToWorkspace;

    protected $fillable = ['type', 'title', 'notes', 'assigned_to', 'due_date', 'source_type', 'source_id'];

    protected $attributes = ['status' => 'open'];

    protected array $auditExclude = ['dedupe_key'];

    protected function casts(): array
    {
        return [
            'type' => TaskType::class,
            'status' => TaskStatus::class,
            'due_date' => 'date',
            'remind_on' => 'date',
            'completed_at' => 'datetime',
        ];
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function completer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    public function isSystem(): bool
    {
        return $this->type !== TaskType::Custom;
    }

    /** Short label for the linked record, e.g. a contact name or document number. */
    public function sourceLabel(): ?string
    {
        return match (true) {
            $this->source instanceof Doctor => $this->source->name,
            $this->source instanceof Customer => $this->source->firm_name,
            $this->source instanceof Order => 'Order '.$this->source->reference(),
            $this->source instanceof Dispatch => 'Dispatch '.$this->source->dispatch_number,
            $this->source instanceof Invoice => 'Invoice '.$this->source->invoice_number,
            default => null,
        };
    }

    public function sourceUrl(): ?string
    {
        return match (true) {
            $this->source instanceof Doctor => route('doctors.show', $this->source),
            $this->source instanceof Customer => route('customers.show', $this->source),
            $this->source instanceof Order => route('orders.show', $this->source),
            $this->source instanceof Dispatch => route('dispatches.show', $this->source),
            $this->source instanceof Invoice => route('invoices.show', $this->source),
            default => null,
        };
    }

    public function isOverdue(): bool
    {
        return $this->status->isPending() && $this->remind_on->lt(today());
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->whereIn('status', TaskStatus::pendingValues());
    }

    /** Open or snoozed tasks whose reminder date has come. */
    public function scopeDue(Builder $query, $on = null): Builder
    {
        return $query->pending()->whereDate('remind_on', '<=', $on ?? today());
    }

    /** Tasks for this user: assigned to them, or to nobody in particular. */
    public function scopeFor(Builder $query, User $user): Builder
    {
        return $query->where(fn ($q) => $q->whereNull('assigned_to')->orWhere('assigned_to', $user->id));
    }
}
