<?php

namespace App\Models;

use App\Enums\CreditNoteStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CreditNote extends Model
{
    use Auditable, BelongsToWorkspace;

    protected $fillable = ['credit_note_number', 'invoice_id', 'sales_return_id', 'credit_date', 'amount', 'reason'];

    protected $attributes = ['status' => 'pending', 'lock_version' => 0];

    protected array $auditExclude = ['lock_version'];

    protected function casts(): array
    {
        return [
            'status' => CreditNoteStatus::class,
            'credit_date' => 'date',
            'amount' => 'decimal:2',
            'confirmed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'lock_version' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function salesReturn(): BelongsTo
    {
        return $this->belongsTo(SalesReturn::class);
    }
}
