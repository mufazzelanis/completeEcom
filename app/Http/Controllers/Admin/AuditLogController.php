<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    public function index(Request $request)
    {
        $query = AuditLog::with('user')->latest();

        if ($request->filled('action')) {
            $query->where('action', $request->action);
        }

        if ($request->filled('user_id')) {
            $query->where('user_id', $request->user_id);
        }

        if ($request->filled('search')) {
            $query->where('description', 'like', '%' . $request->search . '%');
        }

        if ($request->filled('from')) {
            $query->where('created_at', '>=', from_site_time($request->from));
        }

        if ($request->filled('to')) {
            $query->where('created_at', '<=', from_site_time($request->to, true));
        }

        $logs = $query->paginate(50)->withQueryString();

        $actions = AuditLog::distinct()->orderBy('action')->pluck('action');
        $logUsers = User::whereIn('id', AuditLog::distinct()->pluck('user_id')->filter())->orderBy('name')->get();

        return view('admin.audit-logs.index', compact('logs', 'actions', 'logUsers'));
    }
}
