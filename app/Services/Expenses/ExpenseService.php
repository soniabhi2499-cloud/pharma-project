<?php

namespace App\Services\Expenses;

use App\Enums\ExpenseCategory;
use App\Enums\ExpenseStatus;
use App\Models\Expense;
use App\Models\User;
use App\Support\Money;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Expense claims: an executive submits, an approver (expenses.approve) approves — possibly for less —
 * or rejects with a reason. Only a pending claim can be changed or withdrawn, and only by its owner.
 */
class ExpenseService
{
    public const DISK = 'local';

    /** @param  array<string, mixed>  $data  expense_date, category, description, from_place, to_place, km, amount */
    public function submit(User $user, array $data, ?UploadedFile $bill): Expense
    {
        $expense = new Expense;
        $expense->user_id = $user->id;
        $this->fill($expense, $user, $data);

        return DB::transaction(function () use ($expense, $bill) {
            $expense->save();
            $this->storeBill($expense, $bill);

            return $expense;
        });
    }

    public function update(Expense $expense, User $user, array $data, ?UploadedFile $bill, bool $removeBill, ?int $lockVersion): Expense
    {
        return DB::transaction(function () use ($expense, $user, $data, $bill, $removeBill, $lockVersion) {
            $expense = $this->lock($expense, $lockVersion);
            $this->assertEditable($expense, $user);

            $this->fill($expense, $user, $data);
            $expense->lock_version++;
            $expense->save();

            if ($bill || $removeBill) {
                $this->deleteBill($expense);
            }
            $this->storeBill($expense, $bill);

            return $expense;
        });
    }

    public function withdraw(Expense $expense, User $user, ?int $lockVersion): void
    {
        DB::transaction(function () use ($expense, $user, $lockVersion) {
            $expense = $this->lock($expense, $lockVersion);
            $this->assertEditable($expense, $user);
            $this->deleteBill($expense);
            $expense->delete();
        });
    }

    public function approve(Expense $expense, User $reviewer, ?string $approvedAmount, ?string $note, ?int $lockVersion): Expense
    {
        return DB::transaction(function () use ($expense, $reviewer, $approvedAmount, $note, $lockVersion) {
            $expense = $this->lock($expense, $lockVersion);
            $this->assertReviewable($expense, $reviewer);

            $approved = $approvedAmount === null || $approvedAmount === '' ? (string) $expense->amount : Money::round($approvedAmount);
            if (bccomp($approved, '0', 2) < 0 || bccomp($approved, (string) $expense->amount, 2) > 0) {
                throw ValidationException::withMessages(['approved_amount' => 'Approve between ₹0 and the claimed '.Money::inr($expense->amount).'.']);
            }
            if (bccomp($approved, (string) $expense->amount, 2) < 0 && blank($note)) {
                throw ValidationException::withMessages(['review_note' => 'Say why less than the claimed amount is approved.']);
            }

            return $this->review($expense, $reviewer, ExpenseStatus::Approved, $approved, $note);
        });
    }

    public function reject(Expense $expense, User $reviewer, string $note, ?int $lockVersion): Expense
    {
        return DB::transaction(function () use ($expense, $reviewer, $note, $lockVersion) {
            $expense = $this->lock($expense, $lockVersion);
            $this->assertReviewable($expense, $reviewer);

            return $this->review($expense, $reviewer, ExpenseStatus::Rejected, null, $note);
        });
    }

    /**
     * Approves several pending claims in full. Own claims and claims already reviewed are skipped.
     *
     * @param  list<int>  $ids
     * @return array{approved: int, skipped: int}
     */
    public function approveMany(array $ids, User $reviewer): array
    {
        $result = ['approved' => 0, 'skipped' => 0];
        foreach (Expense::whereIn('id', $ids)->get() as $expense) {
            try {
                $this->approve($expense, $reviewer, null, null, null);
                $result['approved']++;
            } catch (ValidationException) {
                $result['skipped']++;
            }
        }

        return $result;
    }

    /** km × the workspace rate for travel with kilometres when a rate is set; otherwise the amount entered. */
    private function fill(Expense $expense, User $user, array $data): void
    {
        $category = ExpenseCategory::from($data['category']);
        $km = isset($data['km']) && $data['km'] !== '' ? (string) $data['km'] : null;
        $rate = $user->loadMissing('workspace')->workspace->expense_km_rate;

        $expense->fill([
            'expense_date' => $data['expense_date'],
            'category' => $category,
            'description' => $data['description'] ?? null,
            'from_place' => $data['from_place'] ?? null,
            'to_place' => $data['to_place'] ?? null,
            'km' => $km,
        ]);

        if ($category === ExpenseCategory::Travel && $km !== null && $rate !== null && bccomp((string) $rate, '0', 2) > 0) {
            $expense->km_rate = $rate;
            $expense->amount = Money::round(Money::mul($km, (string) $rate));
        } else {
            if (! isset($data['amount']) || $data['amount'] === '' || bccomp((string) $data['amount'], '0', 2) <= 0) {
                throw ValidationException::withMessages(['amount' => 'Enter the amount spent.']);
            }
            $expense->km_rate = null;
            $expense->amount = Money::round((string) $data['amount']);
        }
    }

    private function review(Expense $expense, User $reviewer, ExpenseStatus $status, ?string $approved, ?string $note): Expense
    {
        $expense->status = $status;
        $expense->approved_amount = $approved;
        $expense->reviewed_by = $reviewer->id;
        $expense->reviewed_at = now();
        $expense->review_note = $note ?: null;
        $expense->lock_version++;
        $expense->save();

        return $expense;
    }

    private function lock(Expense $expense, ?int $lockVersion): Expense
    {
        $fresh = Expense::whereKey($expense->id)->lockForUpdate()->firstOrFail();
        if ($lockVersion !== null && $fresh->lock_version !== $lockVersion) {
            throw ValidationException::withMessages(['expense' => 'This expense was changed by someone else. Reload and try again.']);
        }

        return $fresh;
    }

    private function assertEditable(Expense $expense, User $user): void
    {
        if ($expense->user_id !== $user->id) {
            throw ValidationException::withMessages(['expense' => 'Only the person who submitted this expense can change it.']);
        }
        if (! $expense->isPending()) {
            throw ValidationException::withMessages(['expense' => 'This expense has been '.strtolower($expense->status->label()).' and can no longer be changed.']);
        }
    }

    private function assertReviewable(Expense $expense, User $reviewer): void
    {
        if ($expense->user_id === $reviewer->id) {
            throw ValidationException::withMessages(['expense' => 'You cannot approve or reject your own expense.']);
        }
        if (! $expense->isPending()) {
            throw ValidationException::withMessages(['expense' => 'This expense has already been '.strtolower($expense->status->label()).'.']);
        }
    }

    private function storeBill(Expense $expense, ?UploadedFile $bill): void
    {
        if (! $bill) {
            return;
        }
        $expense->bill_path = $bill->store('expenses/'.$expense->workspace_id, self::DISK);
        $expense->bill_name = mb_substr($bill->getClientOriginalName(), 0, 190);
        $expense->saveQuietly();
    }

    private function deleteBill(Expense $expense): void
    {
        if ($expense->bill_path) {
            Storage::disk(self::DISK)->delete($expense->bill_path);
            $expense->bill_path = null;
            $expense->bill_name = null;
            $expense->saveQuietly();
        }
    }
}
