<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Turf extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** Release 1 has one turf; this is the one every screen uses. */
    public static function main(): self
    {
        return static::query()->where('is_active', true)->orderBy('id')->firstOrFail();
    }
}
