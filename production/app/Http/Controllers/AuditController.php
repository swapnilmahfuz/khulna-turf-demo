<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Read-only audit history (Owner). There is no way to change or delete a row. */
class AuditController extends Controller
{
    public function index(Request $request): View
    {
        $re = '/^\d{4}-\d{2}-\d{2}$/';
        $q = DB::table('audit_logs')->leftJoin('users', 'users.id', '=', 'audit_logs.user_id')->orderByDesc('audit_logs.id');
        if ($u = (int) $request->query('user')) {
            $q->where('audit_logs.user_id', $u);
        }
        if ($a = trim((string) $request->query('action'))) {
            $q->where('audit_logs.action', 'like', str_replace(['%', '_'], ['\\%', '\\_'], mb_substr($a, 0, 80)).'%');
        }
        if (preg_match($re, (string) $request->query('from'))) {
            $q->where('audit_logs.created_at', '>=', $request->query('from').' 00:00:00');
        }
        if (preg_match($re, (string) $request->query('to'))) {
            $q->where('audit_logs.created_at', '<=', $request->query('to').' 23:59:59');
        }

        return view('admin.audit', [
            'rows' => $q->paginate(50, ['audit_logs.*', 'users.name as user_name', 'users.role as user_role'])->withQueryString(),
            'users' => DB::table('users')->orderBy('name')->get(['id', 'name', 'role']),
        ]);
    }
}
