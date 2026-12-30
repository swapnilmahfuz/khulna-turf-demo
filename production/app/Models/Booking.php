<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Booking extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'slot_date' => 'date:Y-m-d', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'entry_authorized_at' => 'datetime', 'late_entry' => 'boolean',
            'total' => 'integer', 'paid_total' => 'integer', 'refunded_total' => 'integer', 'base_price' => 'integer',
            'discount_amount' => 'integer', 'offer_amount' => 'integer', 'discount_value' => 'integer', 'slot_no' => 'integer', 'receipt_print_count' => 'integer',
        ];
    }

    /** What the customer still owes. Voided bookings owe nothing. Derived, never stored. */
    public function getDueAttribute(): int
    {
        return $this->status === 'voided' ? 0 : max(0, $this->total - ($this->paid_total - $this->refunded_total));
    }

    public function isVoided(): bool
    {
        return $this->status === 'voided';
    }

    public function payments(): HasMany
    {
        return $this->hasMany(BookingPayment::class)->orderBy('id');
    }

    public function watch(): HasOne
    {
        return $this->hasOne(WatchCredential::class);
    }

    public function refund(): HasOne
    {
        return $this->hasOne(Refund::class, 'source_id')->where('source_type', 'booking');
    }
}
