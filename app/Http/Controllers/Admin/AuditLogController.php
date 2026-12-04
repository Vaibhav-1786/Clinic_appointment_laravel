<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Admin audit log viewer (Phase 8). Read-only — nothing here can edit or delete a record, so the log cannot be tampered with through this screen. */
class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $f = $request->validate([
            'user_id' => 'nullable|integer',
            'role' => 'nullable|string|max:20',
            'action' => 'nullable|string|max:150',
            'clinic_id' => 'nullable|integer',
            'module' => 'nullable|string|max:50',
            'from' => 'nullable|date',
            'to' => 'nullable|date',
            'search' => 'nullable|string|max:200',
        ]);

        $logs = AuditLog::query()
            ->when(! empty($f['user_id']), fn ($q) => $q->where('user_id', $f['user_id']))
            ->when(! empty($f['role']), fn ($q) => $q->where('role', $f['role']))
            ->when(! empty($f['action']), fn ($q) => $q->where('action', 'like', '%'.$f['action'].'%'))
            ->when(! empty($f['clinic_id']), fn ($q) => $q->where('clinic_id', $f['clinic_id']))
            ->when(! empty($f['module']), fn ($q) => $q->where('module', $f['module']))
            ->when(! empty($f['from']), fn ($q) => $q->where('created_at', '>=', $f['from']))
            ->when(! empty($f['to']), fn ($q) => $q->where('created_at', '<=', $f['to'].' 23:59:59'))
            ->when(! empty($f['search']), fn ($q) => $q->where('description', 'like', '%'.$f['search'].'%'))
            ->orderByDesc('id')
            ->paginate(30)->withQueryString();

        // Never surface secrets/tokens even if a legacy row happened to contain one.
        $logs->getCollection()->transform(function (AuditLog $log) {
            $log->description = preg_replace('/(token|password|otp|secret)[=:]\S+/i', '$1=***', (string) $log->description);

            return $log;
        });

        return view('admin.audit.index', ['logs' => $logs, 'f' => $f]);
    }
}
