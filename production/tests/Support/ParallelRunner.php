<?php

namespace Tests\Support;

/** Starts several PHP processes at the same moment against the same database and collects what each one printed. */
final class ParallelRunner
{
    /**
     * @param  array<int,array{0:string,1:array}>  $jobs  [action, parameters]
     * @return array<int,array> one decoded JSON result per job, in the same order
     */
    public static function run(array $jobs, float $lead = 1.5): array
    {
        $db = config('database.connections.'.config('database.default'));
        $env = array_merge(getenv(), [
            'APP_ENV' => 'testing', 'APP_KEY' => config('app.key'), 'DB_CONNECTION' => config('database.default'), 'DB_HOST' => $db['host'], 'DB_PORT' => (string) $db['port'],
            'DB_DATABASE' => $db['database'], 'DB_USERNAME' => $db['username'], 'DB_PASSWORD' => $db['password'], 'SMS_DRIVER' => 'log', 'PAYMENT_DRIVER' => 'fake',
            'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync', 'LOG_CHANNEL' => 'null', 'APP_TIMEZONE' => 'Asia/Dhaka',
        ]);
        $start = microtime(true) + $lead;
        $procs = [];
        foreach ($jobs as $i => [$action, $params]) {
            $params['start_at'] = $start;
            $cmd = [PHP_BINARY, __DIR__.'/race.php', $action, json_encode($params)];
            $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), $env);
            $procs[$i] = [$proc, $pipes];
        }
        $results = [];
        foreach ($procs as $i => [$proc, $pipes]) {
            $out = stream_get_contents($pipes[1]);
            $err = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($proc);
            $line = trim((string) collect(explode("\n", trim($out)))->last());
            $decoded = json_decode($line, true);
            $results[$i] = $decoded ?? ['ok' => false, 'code' => 'NO_OUTPUT', 'message' => trim($out.' '.$err)];
        }

        return $results;
    }
}
