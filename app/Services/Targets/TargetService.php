<?php

namespace App\Services\Targets;

use App\Models\Target;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TargetService
{
    /**
     * Creates or updates a month's target with its product lines. A product line left out is removed.
     *
     * @param  array{user_id: ?int, month: string, order_value: ?string, collection_value: ?string, meetings: ?int, notes: ?string}  $data
     * @param  list<array{product_id: int, qty: ?int, value: ?string}>  $products
     */
    public function save(User $by, ?Target $target, array $data, array $products): Target
    {
        $month = Carbon::parse($data['month'])->startOfMonth()->toDateString();

        return DB::transaction(function () use ($by, $target, $data, $products, $month) {
            $clash = Target::query()->whereDate('month', $month)
                ->when($data['user_id'] ?? null, fn ($q, $id) => $q->where('user_id', $id), fn ($q) => $q->whereNull('user_id'))
                ->when($target?->exists, fn ($q) => $q->whereKeyNot($target->id))
                ->lockForUpdate()->exists();
            if ($clash) {
                throw ValidationException::withMessages(['user_id' => 'A target for '.(isset($data['user_id']) && $data['user_id'] ? 'this executive' : 'the whole team').' already exists for '.Carbon::parse($month)->format('F Y').'. Edit that one instead.']);
            }

            $target ??= new Target;
            $target->fill(['month' => $month] + $data);
            if (! $target->exists) {
                $target->created_by = $by->id;
            }
            $target->save();

            $keep = [];
            foreach ($products as $line) {
                $target->products()->updateOrCreate(['product_id' => $line['product_id']], ['qty' => $line['qty'] ?? null, 'value' => $line['value'] ?? null]);
                $keep[] = $line['product_id'];
            }
            $target->products()->whereNotIn('product_id', $keep ?: [0])->delete();

            return $target->load('products');
        });
    }

    /**
     * Copies every target of one month into another, skipping executives who already have one there.
     *
     * @return int targets copied
     */
    public function copyMonth(User $by, Carbon $from, Carbon $to): int
    {
        return DB::transaction(function () use ($by, $from, $to) {
            $existing = Target::whereDate('month', $to->copy()->startOfMonth())->get(['user_id'])
                ->map(fn ($t) => $t->user_id ?? 0)->flip();
            $copied = 0;
            foreach (Target::whereDate('month', $from->copy()->startOfMonth())->with('products')->get() as $source) {
                if ($existing->has($source->user_id ?? 0) || ($source->user_id && ! User::whereKey($source->user_id)->where('is_active', true)->exists())) {
                    continue;
                }
                $copy = $source->replicate(['created_by']);
                $copy->month = $to->copy()->startOfMonth();
                $copy->created_by = $by->id;
                $copy->save();
                foreach ($source->products as $line) {
                    $copy->products()->create($line->only(['product_id', 'qty', 'value']));
                }
                $copied++;
            }

            return $copied;
        });
    }
}
