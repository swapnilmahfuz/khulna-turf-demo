<?php

namespace App\Support;

/**
 * Every permission key and who has it by default, copied from docs/06-PERMISSIONS.md.
 * [label, owner, staff, pos_operator]   true = allowed by default, 'pin' = allowed but also needs the void PIN, false = not allowed.
 * "⚙ off by default, Owner can grant" rows are false for staff here; the Owner grants them per user (user_permissions).
 * The Owner always has everything (the PermissionService never asks the tables for an Owner).
 */
final class Capabilities
{
    public const ALL = [
        'booking.view' => ['View booking calendar', true, true, false],
        'booking.create' => ['Create hold / confirm booking (Staff: up to 60 days ahead)', true, true, false],
        'booking.book_far' => ['Book more than 60 days ahead', true, false, false],
        'booking.discount' => ['Give a discount (total stays above 0)', true, true, false],
        'booking.collect' => ['Collect a booking payment', true, true, false],
        'booking.late' => ['Record a "Paid later" booking for a slot that has already ended (last 7 days; Staff must write the reason)', true, true, false],
        'booking.refund' => ['Refund a booking (only inside its void, once, any amount up to paid)', true, true, false],
        'booking.void' => ['Void a booking (needs the void PIN for Owner and Staff, R18)', 'pin', 'pin', false],
        'receipt.print' => ['Print / reprint a receipt', true, true, false],
        'entry.authorize' => ['Authorize entry', true, true, false],
        'qr.full' => ['QR page with full details', true, true, false],
        'qr.verify' => ['Verify QR menu option (R30)', true, true, false],
        'prices.edit' => ['Edit slot prices and manage Offers', true, false, false],
        'maintenance.manage' => ['Maintenance block / release', true, false, false],
        'retail.checkout' => ['Retail checkout', true, true, true],
        'retail.history' => ['Retail receipt / own sales history', true, true, true],
        'inventory.manage' => ['Products: create / edit / stock adjust', true, false, false],
        'retail.refund' => ['Retail refund', true, 'pin', false],
        'expense.add' => ['Add expense', true, true, false],
        'expense.void' => ['Void expense', true, 'pin', false],
        'cash.count' => ['Cash count', true, true, false],
        'cash.adjust' => ['Cash removed / added (with reason)', true, true, false],
        'cash.opening' => ['Override opening cash', true, true, false],
        'report.daily' => ['Generate / view the daily report', true, true, false],
        'reports.finance' => ['Full financial reports + CSV', true, false, false],
        'scoreboard.control' => ['Scoreboard control', true, true, false],
        'scoreboard.view' => ['Scoreboard TV view', true, true, false],
        'streaming.manage' => ['Camera live on/off, connect YouTube', true, false, false],
        'live.public_toggle' => ['Toggle Public Live', true, false, false],
        'news.manage' => ['Write / edit / hide news, stories and offer banners', true, false, false],
        'watch.reprint' => ['Reprint receipt with watch login', true, true, false],
        'staff.manage' => ['Staff management', true, false, false],
        'settings.manage' => ['Settings', true, false, false],
        'audit.view' => ['Audit history', true, false, false],
        'pin.set' => ['Set / change the void PIN', true, false, false],
    ];

    /** The screen groups for the tick lists (staff page). */
    public static function groupOf(string $key): string
    {
        return match (true) {
            str_starts_with($key, 'booking.'), in_array($key, ['receipt.print', 'entry.authorize', 'qr.full', 'qr.verify', 'watch.reprint'], true) => 'Bookings and the gate',
            str_starts_with($key, 'retail.'), $key === 'inventory.manage' => 'Shop',
            str_starts_with($key, 'cash.'), str_starts_with($key, 'expense.'), $key === 'report.daily', $key === 'reports.finance' => 'Money and reports',
            in_array($key, ['prices.edit', 'maintenance.manage', 'scoreboard.control', 'scoreboard.view'], true) => 'Pitch and prices',
            in_array($key, ['streaming.manage', 'live.public_toggle', 'news.manage'], true) => 'Live and public site',
            default => 'Settings and history',
        };
    }

    /** @return array<int,string> */
    public static function keys(): array
    {
        return array_keys(self::ALL);
    }

    /** Does this role get the permission by default? ('pin' counts as yes: the PIN is a separate check.) */
    public static function roleHasByDefault(string $role, string $key): bool
    {
        $row = self::ALL[$key] ?? null;
        if ($row === null) {
            return false;
        }
        $v = match ($role) {
            'owner' => $row[1],
            'partner' => $key === 'pin.set' ? false : $row[1],   // R78: a Managing partner has what the Owner has, but cannot set the void PIN
            'staff' => $row[2],
            'pos_operator' => $row[3],
            default => false,
        };

        return $v === true || $v === 'pin';
    }

    /** Does using it also need the void PIN for this role? */
    public static function needsPin(string $role, string $key): bool
    {
        $row = self::ALL[$key] ?? null;
        if ($row === null) {
            return false;
        }

        return match ($role) {
            'owner', 'partner' => $row[1],
            'staff' => $row[2],
            'pos_operator' => $row[3],
            default => false,
        } === 'pin';
    }
}
