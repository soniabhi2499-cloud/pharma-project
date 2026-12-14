<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Str;

final class Audit
{
    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    public static function record(
        string $event,
        ?Model $subject = null,
        ?array $old = null,
        ?array $new = null,
        ?string $description = null,
        ?int $userId = null,
    ): AuditLog {
        $workspaceId = match (true) {
            $subject instanceof Workspace => $subject->getKey(),
            $subject !== null && $subject->getAttribute('workspace_id') !== null => $subject->getAttribute('workspace_id'),
            default => WorkspaceContext::id(),
        };

        $log = new AuditLog([
            'event' => $event,
            'old_values' => $old,
            'new_values' => $new,
            'description' => $description,
        ]);

        $log->workspace_id = $workspaceId;
        $log->user_id = $userId ?? Auth::id();

        if ($subject !== null) {
            $log->auditable()->associate($subject);
        }

        if (! app()->runningInConsole() || app()->runningUnitTests()) {
            $log->ip_address = Request::ip();
            $log->user_agent = Str::limit((string) Request::userAgent(), 250, '');
            $log->url = Str::limit(Request::fullUrl(), 500, '');
        }

        $log->save();

        return $log;
    }
}
