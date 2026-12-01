<?php

namespace App\Exceptions;

use RuntimeException;

class PinNotSetException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('The Owner has not set the void PIN yet.');
    }
}
