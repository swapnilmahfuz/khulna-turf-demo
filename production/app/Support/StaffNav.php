<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * The staff menu: one list used by the desktop sidebar, the phone "More" sheet and the bottom bar.
 * It only decides what to SHOW. Every page still checks the permission on the server (policies + middleware).
 */
final class StaffNav
{
    /** @return array<string, array<int, array{label:string,route:string,icon:string,active:array<int,string>}>> */
    public static function groups(User $u): array
    {
        $can = static fn (string $key): bool => Gate::forUser($u)->allows($key);
        $isStaffSide = in_array($u->role, ['owner', 'partner', 'staff'], true);

        $g = [
            'Workspace' => [
                ['Dashboard', 'dashboard', 'home', ['dashboard'], true],
                ['Bookings', 'calendar', 'calendar', ['calendar', 'bookings.create', 'bookings.show', 'bookings.receipt'], $can('booking.view')],
                ['Find booking', 'bookings.index', 'search', ['bookings.index'], $can('booking.view')],
                ['Verify QR', 'verify.form', 'qr', ['verify.*'], $can('qr.verify')],
                ['Shop (POS)', 'pos', 'bag', ['pos*'], $can('retail.checkout')],
                ['Online payments', 'online', 'globe', ['online*'], $isStaffSide],
            ],
            'Money' => [
                ['Products', 'products', 'box', ['products*'], $can('inventory.manage')],
                ['Expenses', 'expenses', 'receipt', ['expenses*'], $can('expense.add')],
                ['Daily cash', 'cash', 'cash', ['cash*'], $can('cash.count')],
                $can('reports.finance')
                    ? ['Reports', 'reports', 'chart', ['reports'], true]
                    : ['Daily report', 'reports.daily', 'chart', ['reports.daily'], $can('report.daily')],
            ],
            'Club' => [
                ['Maintenance', 'maintenance', 'wrench', ['maintenance*'], $can('maintenance.manage')],
                ['Scoreboard', 'scoreboard', 'trophy', ['scoreboard'], $can('scoreboard.control')],
                ['Feed', 'admin.news', 'news', ['admin.news*', 'admin.feed*'], $can('news.manage')],
                ['Live control', 'admin.live', 'video', ['admin.live*'], $can('streaming.manage')],
            ],
            'Admin' => [
                ['Staff', 'staff', 'users', ['staff*'], $can('staff.manage')],
                ['Prices', 'prices', 'tag', ['prices'], $can('prices.edit')],
                ['Offers', 'offers', 'tag', ['offers'], $can('prices.edit')],
                ['Audit', 'audit', 'shield', ['audit'], $can('audit.view')],
                ['Health', 'admin.health', 'pulse', ['admin.health'], $u->isOwnerLike()],
                ['Settings', 'settings', 'gear', ['settings'], $can('settings.manage')],
            ],
        ];

        $g['Help'] = [['Help & FAQ', 'help', 'help', ['help'], true]];

        $out = [];
        foreach ($g as $name => $items) {
            $rows = [];
            foreach ($items as [$label, $route, $icon, $active, $show]) {
                if ($show) {
                    $rows[] = ['label' => $label, 'route' => $route, 'icon' => $icon, 'active' => $active];
                }
            }
            if ($rows !== []) {
                $out[$name] = $rows;
            }
        }

        return $out;
    }

    /**
     * The bottom bar on phones: at most 4 big buttons, then "More" for everything else.
     * Order of importance: Home, Book, Verify QR, Shop, Money (Owner, 2026-12-03: Verify QR must be on the bar). Whoever lacks a permission simply does not get that button.
     *
     * @return array<int, array{label:string,route:string,icon:string,active:array<int,string>}>
     */
    public static function tabs(User $u): array
    {
        $can = static fn (string $key): bool => Gate::forUser($u)->allows($key);
        $money = $can('cash.count')
            ? ['Money', 'cash', 'cash', ['cash*', 'expenses*', 'reports*', 'products*']]
            : ($can('report.daily') ? ['Money', 'reports.daily', 'cash', ['cash*', 'expenses*', 'reports*', 'products*']] : null);

        $all = [
            ['Home', 'dashboard', 'home', ['dashboard'], true],
            ['Book', 'calendar', 'calendar', ['calendar', 'bookings.*'], $can('booking.view')],
            ['Verify', 'verify.form', 'qr', ['verify.*'], $can('qr.verify')],
            ['Shop', 'pos', 'bag', ['pos*'], $can('retail.checkout')],
            $money === null ? ['Money', '', 'cash', [], false] : [...$money, true],
        ];

        $tabs = [];
        foreach ($all as [$label, $route, $icon, $active, $show]) {
            if ($show && count($tabs) < 4) {
                $tabs[] = ['label' => $label, 'route' => $route, 'icon' => $icon, 'active' => $active];
            }
        }

        return $tabs;
    }
}
