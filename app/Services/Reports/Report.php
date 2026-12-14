<?php

namespace App\Services\Reports;

use App\Support\Period;

/**
 * A report is built once into plain data, which the page renders and the Excel export writes
 * one sheet per table, so screen, print and Excel always show the same figures.
 *
 * Result shape:
 *   summary: list<array{label: string, value: string|int, hint?: string, tone?: string}>
 *   tables:  list<array{title: string, note?: string, columns: list<array{0: string, 1: string}>,
 *                       rows: list<list<mixed>>, totals?: list<mixed>|null, empty?: string}>
 * Column types: text, int, money, pct, date. A cell may be ['text' => …, 'url' => …] for a link.
 */
abstract class Report
{
    abstract public function title(): string;

    abstract public function description(): string;

    /** Validation rules for this report's own filters (period is handled for every report). */
    public function rules(): array
    {
        return [];
    }

    /**
     * Select filters shown above the report.
     *
     * @return list<array{name: string, label: string, options: array, placeholder?: string}>
     */
    public function filters(): array
    {
        return [];
    }

    /** Whether the period filter applies. Reports of current state still show it for their period tables. */
    public function usesPeriod(): bool
    {
        return true;
    }

    /** @return array{summary: list<array<string, mixed>>, tables: list<array<string, mixed>>} */
    abstract public function build(Period $period, array $filters): array;

    /** Link cell. */
    protected static function link(string $text, ?string $url): array|string
    {
        return $url ? ['text' => $text, 'url' => $url] : $text;
    }

    /** Whole-number percentage of part in total, or null when there is no total. */
    protected static function pct(int|float $part, int|float $total): ?float
    {
        return $total > 0 ? round($part * 100 / $total, 1) : null;
    }
}
