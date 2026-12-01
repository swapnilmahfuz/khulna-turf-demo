<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SlotHold extends Model
{
    protected $table = 'slot_holds';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['slot_date' => 'date:Y-m-d', 'expires_at' => 'datetime', 'slot_no' => 'integer'];
    }
}
