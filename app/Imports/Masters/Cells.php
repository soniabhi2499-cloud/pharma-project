<?php

namespace App\Imports\Masters;

/** Turns raw spreadsheet cell values into clean strings, lists, booleans and times. */
final class Cells
{
    /** @param array<string, mixed> $row */
    public static function str(array $row, string $key): ?string
    {
        $value = $row[$key] ?? null;

        if (is_float($value) && floor($value) === $value && abs($value) < 1e15) {
            $value = sprintf('%.0f', $value); // 9876543210.0 → "9876543210"
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /**
     * "A, B; C" → ['A', 'B', 'C']. Null when the cell is blank.
     *
     * @param  array<string, mixed>  $row
     * @return list<string>|null
     */
    public static function list(array $row, string $key): ?array
    {
        $value = self::str($row, $key);
        if ($value === null) {
            return null;
        }

        return array_values(array_filter(array_map('trim', preg_split('/[,;]/', $value))));
    }

    /** Yes/No, 1/0, true/false, active/inactive. Null when blank; the raw text when not recognised. */
    public static function bool(array $row, string $key): bool|string|null
    {
        $value = self::str($row, $key);
        if ($value === null) {
            return null;
        }

        return match (strtolower($value)) {
            'yes', 'y', '1', 'true', 'active' => true,
            'no', 'n', '0', 'false', 'inactive' => false,
            default => $value,
        };
    }

    /** Excel time fractions (0.4166…) and text like "10:00", "10 AM", "4:30 pm" → "HH:MM". */
    public static function time(array $row, string $key): ?string
    {
        $raw = $row[$key] ?? null;

        if (is_numeric($raw) && (float) $raw >= 0 && (float) $raw < 1) {
            return gmdate('H:i', (int) round((float) $raw * 86400));
        }

        $value = self::str($row, $key);
        if ($value === null) {
            return null;
        }

        $timestamp = strtotime($value);

        return $timestamp === false ? $value : date('H:i', $timestamp);
    }

    /** @param array<string, mixed> $row */
    /**
     * A date cell as Y-m-d: an Excel date, or text like 31-03-2026, 31/03/2026, 2026-03-31 or 31-Mar-2026
     * (day first, the Indian convention). Null when blank; false when it cannot be read.
     *
     * @param  array<string, mixed>  $row
     */
    public static function date(array $row, string $key): string|false|null
    {
        $raw = $row[$key] ?? null;
        if (is_int($raw) || is_float($raw)) {
            try {
                return \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($raw)->format('Y-m-d');
            } catch (\Throwable) {
                return false;
            }
        }

        $value = self::str($row, $key);
        if ($value === null) {
            return null;
        }
        foreach (['!d-m-Y', '!d/m/Y', '!Y-m-d', '!d.m.Y', '!d-M-Y', '!d M Y', '!d-m-y', '!d/m/y'] as $format) {
            $date = \DateTimeImmutable::createFromFormat($format, $value);
            $errors = \DateTimeImmutable::getLastErrors();
            if ($date && (! $errors || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                return $date->format('Y-m-d');
            }
        }

        return false;
    }

    public static function isBlankRow(array $row): bool
    {
        foreach ($row as $value) {
            if (trim((string) $value) !== '') {
                return false;
            }
        }

        return true;
    }
}
