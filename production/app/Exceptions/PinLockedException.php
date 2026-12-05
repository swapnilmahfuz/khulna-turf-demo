<?php

namespace App\Exceptions;

use Carbon\CarbonInterface;
use RuntimeException;

class PinLockedException extends RuntimeException
{
    public function __construct(public readonly CarbonInterface $until)
    {
        parent::__construct('Too many wrong PIN tries. Try again after '.$until->format('g:i a').'.');
    }
}
