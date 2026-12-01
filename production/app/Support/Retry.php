<?php

namespace App\Support;

use App\Exceptions\BookingException;
use Illuminate\Database\QueryException;

/**
 * Parallel requests can make the database pick a deadlock victim, or collide on a unique key that the
 * winner just created. Neither is a business refusal: the whole unit of work is simply run again,
 * and the second run sees what the first one did.
 */
final class Retry
{
    public static function onConflict(callable $work, int $max = 6): mixed
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return $work();
            } catch (QueryException $e) {
                $code = $e->errorInfo[1] ?? 0;
                if (! in_array($code, [1213, 1205, 1062], true)) {
                    throw $e;
                }
                if ($attempt >= $max) {
                    throw new BookingException('BUSY', 'The system is busy. Please try again.', 503);
                }
                usleep(random_int(2000, 25000) * $attempt);
            }
        }
    }
}
