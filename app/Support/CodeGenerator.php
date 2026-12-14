<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;

/** Generates the next free business code per workspace, e.g. DR-0001, DR-0002. */
final class CodeGenerator
{
    /** @param class-string<Model> $modelClass */
    public static function next(string $modelClass, string $prefix, int $workspaceId): string
    {
        $query = fn () => $modelClass::withoutGlobalScopes()->where('workspace_id', $workspaceId);

        $last = $query()
            ->where('code', 'like', $prefix.'-%')
            ->orderByRaw('LENGTH(code) DESC')
            ->orderByDesc('code')
            ->value('code');

        $number = 1;
        if ($last !== null && preg_match('/-(\d+)$/', $last, $m)) {
            $number = (int) $m[1] + 1;
        }

        do {
            $code = sprintf('%s-%04d', $prefix, $number++);
        } while ($query()->where('code', $code)->exists());

        return $code;
    }
}
