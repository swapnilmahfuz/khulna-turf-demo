<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** An exception price for one date and slot (an event, Eid...). A row with a NULL price removes the exception; the newest row wins. */
class DateSlotPrice extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['price_date' => 'date', 'price' => 'integer'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Price rows are never edited: insert a new row.'));
        static::deleting(fn () => throw new LogicException('Price rows are never deleted.'));
    }
}
