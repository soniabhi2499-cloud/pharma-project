<?php

namespace App\Support;

use Illuminate\Support\Facades\Auth;

final class WorkspaceContext
{
    private static ?int $override = null;

    /** The workspace being worked in: the one set by runAs(), else the signed-in user's, else null. */
    public static function id(): ?int
    {
        return self::$override ?? Auth::user()?->workspace_id;
    }

    /**
     * Runs $callback scoped to one workspace, for work done without a signed-in user (console commands).
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function runAs(int $workspaceId, callable $callback): mixed
    {
        $previous = self::$override;
        self::$override = $workspaceId;

        try {
            return $callback();
        } finally {
            self::$override = $previous;
        }
    }
}
