<?php

namespace App\Services\Streaming;

/**
 * Everything the server needs from a live-video service (docs/12 §2: swappable). YouTube is the only real one.
 * Methods throw \RuntimeException on any failure; the caller records the message and retries.
 */
interface StreamProvider
{
    public function configured(): bool;

    public function authUrl(string $state, string $redirectUri): string;

    /** @return array{refresh_token:string,channel_id:string,channel_title:string} */
    public function exchangeCode(string $code, string $redirectUri): array;

    /** The one persistent ingest stream; returns its id (creates it when $existing is null). */
    public function ensureStream(string $refreshToken, ?string $existing): string;

    /** Creates an UNLISTED broadcast bound to the stream; returns the broadcast (video) id. */
    public function createBroadcast(string $refreshToken, string $title, string $startIso, string $streamId): string;

    public function goLive(string $refreshToken, string $broadcastId): void;

    /** Ends the broadcast and sets it to Private so a copied link stops working. */
    public function end(string $refreshToken, string $broadcastId): void;
}
