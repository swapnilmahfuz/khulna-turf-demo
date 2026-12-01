<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Price history: rows are inserted, never edited or deleted (docs/05 §2). */
class SlotPrice extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['effective_from' => 'datetime', 'price' => 'integer'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Slot price rows are never edited: insert a new row.'));
        static::deleting(fn () => throw new LogicException('Slot price rows are never deleted.'));
    }
}
