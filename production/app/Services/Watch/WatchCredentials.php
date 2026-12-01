<?php

namespace App\Services\Watch;

use App\Models\Booking;
use App\Support\BusinessClock;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Watch ID + password for a booked viewer (docs/12 §4). Issued once, when the booking becomes fully paid; revoked on void.
 * The password is stored ENCRYPTED (so a receipt can be reprinted and an SMS sent), never in plain text.
 */
class WatchCredentials
{
    public function __construct(private BusinessClock $clock) {}

    /** @return array{watch_id:string,password:string} */
    public function issue(Booking $booking): array
    {
        $existing = DB::table('watch_credentials')->where('booking_id', $booking->id)->first();
        if ($existing !== null) {
            return ['watch_id' => $existing->watch_id, 'password' => Crypt::decryptString($existing->password_encrypted)];
        }
        $grace = (int) (DB::table('streaming_settings')->where('turf_id', $booking->turf_id)->value('watch_grace_minutes') ?? 10);
        $date = $booking->slot_date->format('Y-m-d');
        $from = $this->clock->slotStart($date, $booking->slot_no)->subMinutes($grace)->format('Y-m-d H:i:s');
        $until = $this->clock->slotEnd($date, $booking->slot_no)->addMinutes($grace)->format('Y-m-d H:i:s');
        $password = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        for ($i = 0; $i < 20; $i++) {
            $watchId = 'KT'.str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            if (! DB::table('watch_credentials')->where('watch_id', $watchId)->exists()) {
                break;
            }
        }
        DB::table('watch_credentials')->insert([
            'booking_id' => $booking->id, 'watch_id' => $watchId, 'password_encrypted' => Crypt::encryptString($password),
            'valid_from' => $from, 'valid_until' => $until, 'issued_at' => $this->clock->now()->format('Y-m-d H:i:s'), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return ['watch_id' => $watchId, 'password' => $password];
    }

    public function revoke(Booking $booking): void
    {
        DB::table('watch_credentials')->where('booking_id', $booking->id)->whereNull('revoked_at')
            ->update(['revoked_at' => $this->clock->now()->format('Y-m-d H:i:s'), 'updated_at' => now()]);
    }

    /** For the receipt and SMS: the login of a live (not revoked) credential, or null. */
    public function reveal(Booking $booking): ?array
    {
        $row = DB::table('watch_credentials')->where('booking_id', $booking->id)->whereNull('revoked_at')->first();

        return $row === null ? null : ['watch_id' => $row->watch_id, 'password' => Crypt::decryptString($row->password_encrypted), 'valid_from' => $row->valid_from, 'valid_until' => $row->valid_until];
    }
}
