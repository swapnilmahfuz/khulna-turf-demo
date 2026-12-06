<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Read-only audit history (Owner). There is no way to change or delete a row. Filter by person, kind of action, action text and dates (R56). */
class AuditController extends Controller
{
    /** The kinds of action the Owner can pick: label => action prefixes. "Hold for customer" is the reservation. */
    public const GROUPS = [
        'bookings' => ['Bookings', ['booking.']],
        'reserved' => ['Reserved / held slots', ['reservation.']],
        'online' => ['Online payments', ['online.']],
        'shop' => ['Shop and products', ['retail.', 'product.']],
        'money' => ['Cash, expenses, reports', ['cash.', 'expense.', 'report.']],
        'prices' => ['Prices', ['price.', 'slot.']],
        'maintenance' => ['Maintenance', ['maintenance.']],
        'people' => ['Staff and access', ['staff.', 'permission.', 'pin.', 'profile.']],
        'signin' => ['Sign-ins', ['auth.']],
        'public' => ['Feed, banners, live', ['feed.', 'news.', 'offer.', 'scoreboard.', 'stream_device.', 'youtube.']],
        'settings' => ['Settings and email', ['setting.', 'register.', 'sms.']],
    ];

    /** Plain words for the most common actions (anything else shows its code). */
    public const LABELS = [
        'booking.create' => 'Booking made', 'booking.payment' => 'Payment taken', 'booking.void' => 'Booking voided', 'booking.entry' => 'Entry authorized',
        'reservation.create' => 'Slot reserved (hold for customer)', 'reservation.release' => 'Reservation released', 'reservation.convert' => 'Reservation became a booking', 'reservation.expire' => 'Reservation expired',
        'online.checkout' => 'Online payment started', 'online.refund_due' => 'Online money to pay back', 'online.refund_done' => 'Online money paid back',
        'staff.create' => 'Person added', 'staff.update' => 'Person changed', 'staff.password_reset' => 'Password reset', 'permission.override' => 'Access changed',
        'auth.login' => 'Signed in', 'auth.login_failed' => 'Sign-in failed', 'price.change' => 'Price changed', 'setting.change' => 'Setting changed',
        'offer.create' => 'Banner added', 'offer.update' => 'Banner changed', 'offer.delete' => 'Banner deleted', 'register.email_sent' => 'Register email sent', 'register.email_failed' => 'Register email failed',
    ];

    public function index(Request $request): View
    {
        $re = '/^\d{4}-\d{2}-\d{2}$/';
        $q = DB::table('audit_logs')->leftJoin('users', 'users.id', '=', 'audit_logs.user_id')->orderByDesc('audit_logs.id');
        $like = fn (string $v) => str_replace(['%', '_'], ['\\%', '\\_'], $v).'%';
        if ($u = (int) $request->query('user')) {
            $q->where('audit_logs.user_id', $u);
        }
        $group = (string) $request->query('group');
        if (isset(self::GROUPS[$group])) {
            $q->where(function ($w) use ($group, $like) {
                foreach (self::GROUPS[$group][1] as $prefix) {
                    $w->orWhere('audit_logs.action', 'like', $like($prefix));
                }
            });
        } else {
            $group = '';
        }
        if ($a = trim((string) $request->query('action'))) {
            $q->where('audit_logs.action', 'like', $like(mb_substr($a, 0, 80)));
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
            'groups' => self::GROUPS, 'group' => $group, 'labels' => self::LABELS,
        ]);
    }
}
