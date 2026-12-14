<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/** Masters are archived (is_active = false) instead of deleted, so past transactions keep their references. */
trait HasActiveStatus
{
    public function initializeHasActiveStatus(): void
    {
        $this->attributes['is_active'] ??= true;
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('is_active'), true);
    }

    /** Applies the list filter: "active" (default), "inactive" or "all". */
    public function scopeStatus(Builder $query, ?string $status): Builder
    {
        return match ($status ?? 'active') {
            'inactive' => $query->where($this->qualifyColumn('is_active'), false),
            'all' => $query,
            default => $query->where($this->qualifyColumn('is_active'), true),
        };
    }
}
