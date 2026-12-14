<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Gap-free document numbers per workspace and Indian financial year (April–March). */
final class DocumentNumber
{
    /** "26-27" for any date from 1 Apr 2026 to 31 Mar 2027. */
    public static function financialYear(Carbon $date): string
    {
        $start = $date->month >= 4 ? $date->year : $date->year - 1;

        return sprintf('%02d-%02d', $start % 100, ($start + 1) % 100);
    }

    /** Next number, e.g. SO/26-27/0001. Call inside the transaction that saves the document. */
    public static function next(int $workspaceId, string $type, string $prefix, Carbon $date): string
    {
        $period = self::financialYear($date);

        DB::table('document_sequences')->insertOrIgnore([
            'workspace_id' => $workspaceId, 'type' => $type, 'period' => $period,
            'last_number' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $row = DB::table('document_sequences')
            ->where(['workspace_id' => $workspaceId, 'type' => $type, 'period' => $period])
            ->lockForUpdate()
            ->first();

        $number = $row->last_number + 1;
        DB::table('document_sequences')->where('id', $row->id)->update(['last_number' => $number, 'updated_at' => now()]);

        return sprintf('%s/%s/%04d', $prefix, $period, $number);
    }
}
