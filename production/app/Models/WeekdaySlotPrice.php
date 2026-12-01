<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Price history per weekday and slot: rows are inserted, never edited or deleted. */
class WeekdaySlotPrice extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['effective_from' => 'datetime', 'price' => 'integer'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Price rows are never edited: insert a new row.'));
        static::deleting(fn () => throw new LogicException('Price rows are never deleted.'));
    }
}
