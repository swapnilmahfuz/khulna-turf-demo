<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A slot kept for a customer without any payment (R48). */
class SlotReservation extends Model
{
    protected $table = 'slot_reservations';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['slot_date' => 'date:Y-m-d', 'slot_no' => 'integer', 'reserved_at' => 'datetime', 'released_at' => 'datetime'];
    }
}
