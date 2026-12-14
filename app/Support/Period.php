<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * A from–to date range picked with ?period=today|week|month|last_month|custom&from=&to=.
 * Used by the dashboard and every report so the filters behave the same everywhere.
 */
final class Period
{
    public const PRESETS = [
        'today' => 'Today',
        'week' => 'This week',
        'month' => 'This month',
        'last_month' => 'Last month',
        'fy' => 'This financial year',
        'custom' => 'Custom range',
    ];

    /** Longest custom range, so a report cannot be asked for decades of rows. */
    public const MAX_DAYS = 400;

    public function __construct(public readonly string $key, public readonly Carbon $from, public readonly Carbon $to) {}

    public static function fromRequest(Request $request, string $default = 'month'): self
    {
        $key = $request->query('period');
        $key = is_string($key) && isset(self::PRESETS[$key]) ? $key : $default;

        if ($key === 'custom') {
            $data = $request->validate([
                'from' => ['required', 'date'],
                'to' => ['required', 'date', 'after_or_equal:from'],
            ], ['from.required' => 'Choose a start date.', 'to.required' => 'Choose an end date.']);
            $from = Carbon::parse($data['from'])->startOfDay();
            $to = Carbon::parse($data['to'])->startOfDay();
            if ($from->diffInDays($to) > self::MAX_DAYS) {
                throw ValidationException::withMessages(['to' => 'Choose a range of at most '.self::MAX_DAYS.' days.']);
            }

            return new self($key, $from, $to);
        }

        return self::preset($key);
    }

    public static function preset(string $key): self
    {
        $today = today();

        return match ($key) {
            'today' => new self($key, $today->copy(), $today->copy()),
            'week' => new self($key, $today->copy()->startOfWeek(), $today->copy()),
            'last_month' => new self($key, $today->copy()->subMonthNoOverflow()->startOfMonth(), $today->copy()->subMonthNoOverflow()->endOfMonth()->startOfDay()),
            'fy' => new self($key, Carbon::create($today->month >= 4 ? $today->year : $today->year - 1, 4, 1), $today->copy()),
            default => new self('month', $today->copy()->startOfMonth(), $today->copy()),
        };
    }

    public function fromDate(): string
    {
        return $this->from->toDateString();
    }

    public function toDate(): string
    {
        return $this->to->toDateString();
    }

    /** The end date, but never after today: balances "as of" a future day are not known yet. */
    public function asOf(): Carbon
    {
        return $this->to->copy()->min(today());
    }

    /** Start and end timestamps for datetime columns such as visited_at. */
    public function between(): array
    {
        return [$this->fromDate().' 00:00:00', $this->toDate().' 23:59:59'];
    }

    public function days(): int
    {
        return (int) $this->from->diffInDays($this->to) + 1;
    }

    public function label(): string
    {
        if ($this->from->eq($this->to)) {
            return $this->from->format('d M Y');
        }

        return $this->from->format('d M Y').' – '.$this->to->format('d M Y');
    }

    /** Query string to pass the range on to a list page that filters with from/to. */
    public function query(array $extra = []): array
    {
        return ['from' => $this->fromDate(), 'to' => $this->toDate()] + $extra;
    }

    /** Query string to keep this same period on another dashboard or report link. */
    public function params(): array
    {
        return $this->key === 'custom' ? ['period' => 'custom', 'from' => $this->fromDate(), 'to' => $this->toDate()] : ['period' => $this->key];
    }
}
