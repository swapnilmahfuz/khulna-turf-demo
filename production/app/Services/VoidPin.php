<?php

namespace App\Services;

use App\Exceptions\PinLockedException;
use App\Exceptions\PinNotSetException;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;

/**
 * The void PIN (R18): ONE separate 6-digit PIN set by the Owner, typed by both Staff and Owner for every void.
 * It is not the login password. It is checked every time (never remembered in the session).
 * Wrong tries are counted per person who types it: 5 wrong -> locked for 15 minutes.
 */
class VoidPin
{
    public const MAX_TRIES = 5;

    public const LOCK_MINUTES = 15;

    public function __construct(private Audit $audit) {}

    public function set(User $owner, string $pin): void
    {
        abort_unless($owner->role === 'owner' && $owner->is_active, 403, 'Only the Owner can set the void PIN.');
        if (! preg_match('/^\d{6}$/', $pin)) {
            throw new InvalidArgumentException('The PIN must be exactly 6 digits.');
        }
        DB::transaction(function () use ($owner, $pin) {
            $owner->forceFill(['pin_hash' => Hash::make($pin)])->save();
            // a new PIN clears every old lock so nobody is stuck behind the previous one
            User::query()->where('pin_failed_count', '>', 0)->orWhereNotNull('pin_locked_until')->update(['pin_failed_count' => 0, 'pin_locked_until' => null]);
            $this->audit->record('pin.set', $owner, null, null, $owner); // the PIN itself is never logged
        });
    }

    public function isSet(): bool
    {
        return User::query()->where('role', 'owner')->where('is_active', true)->whereNotNull('pin_hash')->exists();
    }

    /**
     * Check the PIN typed by $actor. Returns true/false; throws PinLockedException while locked, PinNotSetException if no PIN exists.
     */
    public function verify(User $actor, string $pin): bool
    {
        return DB::transaction(function () use ($actor, $pin) {
            $row = User::query()->lockForUpdate()->findOrFail($actor->id);
            $now = now();
            if ($row->pin_locked_until !== null) {
                if ($row->pin_locked_until->greaterThan($now)) {
                    throw new PinLockedException($row->pin_locked_until);
                }
                $row->forceFill(['pin_locked_until' => null, 'pin_failed_count' => 0])->save();
            }
            $hash = User::query()->where('role', 'owner')->where('is_active', true)->whereNotNull('pin_hash')->orderBy('id')->value('pin_hash');
            if ($hash === null) {
                throw new PinNotSetException;
            }
            if (preg_match('/^\d{6}$/', $pin) && Hash::check($pin, $hash)) {
                if ($row->pin_failed_count > 0) {
                    $row->forceFill(['pin_failed_count' => 0])->save();
                }

                return true;
            }
            $count = $row->pin_failed_count + 1;
            if ($count >= self::MAX_TRIES) {
                $until = $now->copy()->addMinutes(self::LOCK_MINUTES);
                $row->forceFill(['pin_failed_count' => 0, 'pin_locked_until' => $until])->save();
                $this->audit->record('pin.locked', $row, null, ['until' => $until->toDateTimeString()], $row);
            } else {
                $row->forceFill(['pin_failed_count' => $count])->save();
            }

            return false;
        });
    }
}
