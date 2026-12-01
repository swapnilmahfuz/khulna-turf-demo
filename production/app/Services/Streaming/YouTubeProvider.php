<?php

namespace App\Services\Streaming;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/** YouTube Data API v3 + Google OAuth. Not testable against the real service here; the request shapes are tested with Http::fake. */
class YouTubeProvider implements StreamProvider
{
    private const API = 'https://www.googleapis.com/youtube/v3';

    public function configured(): bool
    {
        return (string) config('streaming.google.client_id') !== '' && (string) config('streaming.google.client_secret') !== '';
    }

    public function authUrl(string $state, string $redirectUri): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => config('streaming.google.client_id'), 'redirect_uri' => $redirectUri, 'response_type' => 'code',
            'scope' => 'https://www.googleapis.com/auth/youtube', 'access_type' => 'offline', 'prompt' => 'consent', 'state' => $state,
        ]);
    }

    public function exchangeCode(string $code, string $redirectUri): array
    {
        $res = Http::asForm()->timeout(20)->post('https://oauth2.googleapis.com/token', [
            'code' => $code, 'client_id' => config('streaming.google.client_id'), 'client_secret' => config('streaming.google.client_secret'),
            'redirect_uri' => $redirectUri, 'grant_type' => 'authorization_code',
        ]);
        $this->check($res, 'Google sign-in');
        $refresh = (string) $res->json('refresh_token');
        if ($refresh === '') {
            throw new \RuntimeException('Google did not give a long-lasting permission. Remove Khulna Turf from your Google account permissions and connect again.');
        }
        $ch = $this->http((string) $res->json('access_token'))->get(self::API.'/channels', ['part' => 'snippet', 'mine' => 'true']);
        $this->check($ch, 'YouTube channel');
        $item = $ch->json('items.0');
        if (! is_array($item)) {
            throw new \RuntimeException('This Google account has no YouTube channel.');
        }

        return ['refresh_token' => $refresh, 'channel_id' => (string) $item['id'], 'channel_title' => mb_substr((string) ($item['snippet']['title'] ?? ''), 0, 150)];
    }

    public function ensureStream(string $refreshToken, ?string $existing): string
    {
        if ($existing !== null && $existing !== '') {
            return $existing;
        }
        $res = $this->api($refreshToken)->post(self::API.'/liveStreams?part=snippet,cdn,contentDetails', [
            'snippet' => ['title' => 'Khulna Turf camera'],
            'cdn' => ['frameRate' => 'variable', 'ingestionType' => 'rtmp', 'resolution' => 'variable'],
            'contentDetails' => ['isReusable' => true],
        ]);
        $this->check($res, 'Create live stream');

        return (string) $res->json('id');
    }

    public function createBroadcast(string $refreshToken, string $title, string $startIso, string $streamId): string
    {
        $res = $this->api($refreshToken)->post(self::API.'/liveBroadcasts?part=snippet,status,contentDetails', [
            'snippet' => ['title' => $title, 'scheduledStartTime' => $startIso],
            'status' => ['privacyStatus' => 'unlisted', 'selfDeclaredMadeForKids' => false],
            'contentDetails' => ['enableEmbed' => true, 'enableAutoStart' => false, 'enableAutoStop' => false, 'monitorStream' => ['enableMonitorStream' => false]],
        ]);
        $this->check($res, 'Create broadcast');
        $id = (string) $res->json('id');
        $bind = $this->api($refreshToken)->post(self::API.'/liveBroadcasts/bind?'.http_build_query(['id' => $id, 'part' => 'id,contentDetails', 'streamId' => $streamId]));
        $this->check($bind, 'Bind broadcast');

        return $id;
    }

    public function goLive(string $refreshToken, string $broadcastId): void
    {
        $this->check($this->api($refreshToken)->post(self::API.'/liveBroadcasts/transition?'.http_build_query(['broadcastStatus' => 'live', 'id' => $broadcastId, 'part' => 'status'])), 'Go live');
    }

    public function end(string $refreshToken, string $broadcastId): void
    {
        $complete = $this->api($refreshToken)->post(self::API.'/liveBroadcasts/transition?'.http_build_query(['broadcastStatus' => 'complete', 'id' => $broadcastId, 'part' => 'status']));
        // already complete (or never went live) is fine: the important part is making it Private
        if (! $complete->successful() && ! str_contains((string) $complete->body(), 'redundantTransition') && ! str_contains((string) $complete->body(), 'invalidTransition')) {
            $this->check($complete, 'End broadcast');
        }
        $this->check($this->api($refreshToken)->put(self::API.'/liveBroadcasts?part=status', [
            'id' => $broadcastId, 'status' => ['privacyStatus' => 'private', 'selfDeclaredMadeForKids' => false],
        ]), 'Make broadcast private');
    }

    private function http(string $accessToken): PendingRequest
    {
        return Http::withToken($accessToken)->acceptJson()->timeout(20);
    }

    private function api(string $refreshToken): PendingRequest
    {
        $res = Http::asForm()->timeout(20)->post('https://oauth2.googleapis.com/token', [
            'client_id' => config('streaming.google.client_id'), 'client_secret' => config('streaming.google.client_secret'),
            'refresh_token' => $refreshToken, 'grant_type' => 'refresh_token',
        ]);
        $this->check($res, 'Google token refresh');

        return $this->http((string) $res->json('access_token'));
    }

    private function check($res, string $what): void
    {
        if (! $res->successful()) {
            $msg = (string) ($res->json('error.message') ?? $res->json('error_description') ?? $res->json('error') ?? $res->body());
            throw new \RuntimeException($what.' failed ('.$res->status().'): '.mb_substr($msg, 0, 300));
        }
    }
}
