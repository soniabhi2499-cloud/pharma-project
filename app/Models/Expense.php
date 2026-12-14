<?php

namespace App\Models;

use App\Enums\ExpenseCategory;
use App\Enums\ExpenseStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Expense extends Model
{
    use Auditable, BelongsToWorkspace;

    protected $fillable = ['expense_date', 'category', 'description', 'from_place', 'to_place', 'km'];

    protected $attributes = ['status' => 'pending', 'lock_version' => 0];

    protected array $auditExclude = ['lock_version', 'bill_path'];

    protected function casts(): array
    {
        return [
            'expense_date' => 'date',
            'category' => ExpenseCategory::class,
            'status' => ExpenseStatus::class,
            'km' => 'decimal:1',
            'km_rate' => 'decimal:2',
            'amount' => 'decimal:2',
            'approved_amount' => 'decimal:2',
            'reviewed_at' => 'datetime',
            'lock_version' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function isPending(): bool
    {
        return $this->status === ExpenseStatus::Pending;
    }

    /** "Indore → Dewas", or null when no places were given. */
    public function route(): ?string
    {
        return $this->from_place || $this->to_place ? trim(($this->from_place ?? '').' → '.($this->to_place ?? ''), ' →') : null;
    }
}
