<?php

namespace Tests\Support;

use App\Services\Streaming\StreamProvider;

/** A recording stand-in for YouTube. $fail names the step that should throw once (or always when $failAlways). */
class FakeStreamProvider implements StreamProvider
{
    public array $calls = [];

    public ?string $fail = null;

    public bool $failAlways = false;

    private int $n = 0;

    public function configured(): bool
    {
        return true;
    }

    public function authUrl(string $state, string $redirectUri): string
    {
        return 'https://accounts.example/auth?state='.$state.'&redirect='.urlencode($redirectUri);
    }

    public function exchangeCode(string $code, string $redirectUri): array
    {
        $this->calls[] = ['exchange', $code];
        if ($code === 'bad') {
            throw new \RuntimeException('Google refused the code.');
        }

        return ['refresh_token' => 'refresh-secret-123', 'channel_id' => 'UC123', 'channel_title' => 'Khulna Turf Channel'];
    }

    public function ensureStream(string $refreshToken, ?string $existing): string
    {
        $this->calls[] = ['ensureStream', $existing];

        return $existing ?? 'stream-1';
    }

    public function createBroadcast(string $refreshToken, string $title, string $startIso, string $streamId): string
    {
        $this->step('create');
        $id = 'vid'.str_pad((string) ++$this->n, 8, '0', STR_PAD_LEFT);
        $this->calls[] = ['create', $id, $title];

        return $id;
    }

    public function goLive(string $refreshToken, string $broadcastId): void
    {
        $this->step('live');
        $this->calls[] = ['live', $broadcastId];
    }

    public function end(string $refreshToken, string $broadcastId): void
    {
        $this->step('end');
        $this->calls[] = ['end', $broadcastId];
    }

    public function names(string $what): array
    {
        return array_values(array_map(fn ($c) => $c[1], array_filter($this->calls, fn ($c) => $c[0] === $what)));
    }

    private function step(string $name): void
    {
        if ($this->fail === $name) {
            if (! $this->failAlways) {
                $this->fail = null;
            }
            throw new \RuntimeException("YouTube {$name} failed");
        }
    }
}
