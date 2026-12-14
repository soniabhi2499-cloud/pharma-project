<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditLogController extends Controller
{
    /** @var list<string> */
    private const EVENTS = ['created', 'updated', 'deleted', 'login', 'logout', 'password_reset', 'role_changed', 'products_mapped', 'imported', 'exported', 'follow_up_closed'];

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'event' => ['nullable', 'in:'.implode(',', self::EVENTS)],
            'type' => ['nullable', 'string', 'max:50'],
            'user_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        // AuditLog carries the workspace scope, so only this workspace's history is listed.
        $logs = AuditLog::query()
            ->with('user:id,name')
            ->when($filters['event'] ?? null, fn ($q, $v) => $q->where('event', $v))
            ->when($filters['type'] ?? null, fn ($q, $v) => $q->where('auditable_type', $v))
            ->when($filters['user_id'] ?? null, fn ($q, $v) => $q->where('user_id', $v))
            ->when($filters['from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', $v.' 00:00:00'))
            ->when($filters['to'] ?? null, fn ($q, $v) => $q->where('created_at', '<=', $v.' 23:59:59'))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('audit.index', [
            'logs' => $logs,
            'filters' => $filters,
            'events' => self::EVENTS,
            'types' => AuditLog::query()->distinct()->orderBy('auditable_type')->pluck('auditable_type')->filter()->values(),
            'users' => User::inWorkspace($request->user()->workspace_id)->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function show(AuditLog $auditLog): View
    {
        return view('audit.show', ['log' => $auditLog->load('user:id,name')]);
    }
}
