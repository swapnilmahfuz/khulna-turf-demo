# 12 — Live Streaming & Booked-Customer Viewing (client requirement, 2026-11-29)

This **replaces** the earlier simple rule ("operator starts YouTube Live externally, Owner pastes URL"). The client wants the system to start the broadcast itself from the EZVIZ camera, and wants each booked customer to watch only their own slot.

## 1. What the client gets

1. Owner presses **Start Camera Live** in the system. No OBS on the Owner's phone or PC.
2. The turf's EZVIZ camera feed goes to YouTube Live automatically.
3. For each booked slot, the system opens a **separate YouTube broadcast** and embeds it on the website.
4. The booking customer gets a **Watch ID + Password** once the booking is **fully paid**. They log in on the website and see only their own slot's live video.
5. When the slot ends, access closes and the system turns that YouTube broadcast to **Private**, so a copied link stops working too.
6. When Owner ticks **Public Live** in Settings, a public `/live` page shows the current broadcast to everyone. Untick → page shows "Not live right now".

## 2. Honest limits (agreed with client)

- **Private YouTube videos cannot be embedded** on another website. Booked-viewer broadcasts are therefore **Unlisted** while live.
- An embedded player always contains the YouTube video id. A technical viewer can find the link during the slot. The client accepts this. Mitigation: a new broadcast every slot, made Private as soon as the slot ends, so a leaked link only works for that one slot.
- A fully hidden stream would need a paid video service with signed links. That is not in release 1, but the design keeps a `StreamProvider` interface so it can be swapped later.
- Embedding an **Unlisted live** broadcast must be tested on the client's channel at the start of the streaming phase. Reports on this differ.

## 3. Architecture

```
EZVIZ camera ──RTSP (LAN)──► Turf Stream Box ──RTMP──► YouTube Live (one fixed stream key)
                                   ▲  polls every 10 s (HTTPS, device token)
                                   │
                     Khulna Turf server (cPanel, Laravel) ──YouTube Data API (OAuth)──► create / go-live / end / set Private
                                   │
                     Website: /watch (booked customers) · /live (public, if enabled)
```

**Why a Stream Box:** shared hosting cannot run a long-lived video process. A small always-on device at the turf (mini PC, Raspberry Pi 5 or old laptop) runs `ffmpeg` and a small agent script. The client has agreed to this.

### 3.1 Turf Stream Box (agent)
- Runs `ffmpeg -rtsp_transport tcp -i rtsp://CAMERA … -c:v copy (or re-encode) -f flv rtmp://a.rtmp.youtube.com/live2/KEY`.
- Agent polls `GET /api/device/commands` every 10 s with a device token. Commands: `start_feed`, `stop_feed`. Reports `heartbeat` (feed running, bitrate, last error).
- Auto-restarts ffmpeg if the camera or internet drops (waits 2, 5, 10, 20, 30, then 60 s) and when the picture freezes for 30 s. Starts on boot (Windows scheduled task or systemd).
- **Built in `stream-box/`** (Node 18+, no dependencies, Windows / Linux / Raspberry Pi; see `stream-box/README.md`). It first asks the camera what it sends (`ffprobe`): H.264 is sent **as it is** (`-c:v copy`, light on the PC); H.265 or anything else is converted to H.264 (default `libx264`, or `h264_nvenc` / `h264_qsv` / `h264_amf`) at the YouTube-recommended bitrate for the size and frame rate (1080p30 = 6 Mbps, 1080p60 = 9 Mbps), capped at 45 % of the upload speed; AAC sound is kept, other sound is converted, no sound gets a silent track (YouTube needs one). Live is detected from ffmpeg's output time (copy mode prints no frame counter) and a frozen picture is detected by output time that stops growing.
- **Control panel (R27):** `START.bat` opens a Bangla step-by-step page (computer check, camera search with picture, YouTube key, test, START/STOP, auto-start switch) so the person at the turf needs no technical knowledge. See `stream-box/README.md`.
- **Automatic quality (R28):** if the internet cannot keep up, the agent steps the picture quality down by itself (no speed question for the client) and tries a better step again after a quiet while.
- It also runs **standalone** (no server): `AUTO_START=true` and the feed starts when the PC starts. With `API_URL` set it follows the server's `start_feed` / `stop_feed` commands, resumes the last command after a reboot, and **never stops a running stream because the server cannot be reached**.
- Server contract the agent expects (to be confirmed when the server part is built): `GET /api/device/commands` → `{"commands":[{"id":1,"command":"start_feed"|"stop_feed"}]}` (the server marks them delivered); `POST /api/device/heartbeat` with `{feed_running, state, bitrate_kbps, speed, frame, restarts, uptime_s, mode, degraded, last_error, plan, agent_version, desired}`; header `Authorization: Bearer <device token>`.
- Camera RTSP password and YouTube stream key are kept **only on the box** (and the key in server `.env`), never in Git or shown on the website.
- Turf internet: the client confirmed **more than 20 Mbps upload** (R26). The agent uses at most 45 % of `UPLOAD_MBPS` (about 9 Mbps at 20 Mbps), which allows 1080p at 30 or 60 fps.

### 3.2 YouTube broadcasts (server, via YouTube Data API v3)
- Owner connects the YouTube channel once (**Connect YouTube** → Google OAuth). The refresh token is stored encrypted.
- One persistent YouTube **live stream** (ingest key) is created once. The box always sends to it.
- For each booked slot (and for public live when enabled), the server creates a **broadcast**, binds it to the persistent stream and transitions it to live. At slot end, it ends the broadcast and sets privacy to **Private**.
- The scheduler (cron every minute) drives this: it prepares the next broadcast ~5 min before the slot and closes it ~10 min after the slot ends.
- API quota and limits must be checked against the client's channel before launch.
- The channel must have live streaming enabled (YouTube requires a verified channel; first-time enabling can take up to 24 h).

## 4. Watch credentials

- Issued **automatically when the booking becomes fully paid** (due = 0), never before.
- Watch ID: `KT` + 6 digits (e.g. `KT482913`). Password: 6 random digits. Unique per booking.
- Stored with the password **encrypted** (not just hashed) so it can be reprinted on the receipt and sent by SMS. Login checks are rate-limited (5 tries / 15 min per Watch ID + IP).
- Valid window: **slot start − 10 min → slot end + 10 min** (DEFAULT, Owner can change in Settings).
- Outside the window the page shows "Your session starts at 18:00" or "Your session has ended".
- A voided booking revokes the credentials immediately. (A refund only happens during a void, R18, so it never changes due on a live booking.)
- The watch page uses a short-lived session cookie. It never shows customer name, mobile or amounts.

## 5. SMS rule change (approved)

Maximum **two** SMS per booking, both idempotent through the outbox:

| Event key | When | Content |
|---|---|---|
| `booking.confirmed:{id}` | Booking confirmed | Code, date, slot, paid, due. **If already fully paid:** also Watch ID + password + watch link (then no second SMS) |
| `booking.fully_paid:{id}` | First time due reaches 0 after confirmation | Code, date, slot, "Fully paid", Watch ID + password + watch link |

A voided booking never gets a new SMS. Staff reprint the receipt if the customer needs the login again (credentials unchanged).

Example (≤ 160 chars): `Khulna Turf KT-2911014 fully paid. Watch live 29 Nov 18:00-19:30 at kturf.bd/watch ID KT482913 Pass 551902`

## 6. Public Live

- Setting `public_live_enabled` (Owner only, audited).
- When on: a public broadcast runs whenever the camera feed is on. It is also Unlisted and is rotated every day.
- DEFAULT: when public live is on and a slot has no booking, the public page still shows live video.
- Booked-viewer broadcasts and the public broadcast are separate. Turning public live off never affects booked viewers.

## 7. New / changed tables

- **stream_devices**: `turf_id`, `name`, `token_hash`, `last_seen_at`, `status` JSON, `is_active`.
- **stream_device_commands**: `device_id`, `command`, `status` (pending/acked/done/failed), `created_by`, `acked_at`.
- **youtube_connections**: `turf_id`, `channel_id`, `channel_title`, `refresh_token` (encrypted), `stream_id`, `connected_by`.
- **stream_broadcasts**: `turf_id`, `type` (booking/public), `booking_id` NULL, `slot_date`, `slot_no` NULL, `youtube_broadcast_id`, `privacy` (unlisted/private), `state` (created/live/ended/failed), `opens_at`, `closes_at`, `last_error`.
- **watch_credentials**: `booking_id` UNIQUE, `watch_id` UNIQUE, `password_encrypted`, `valid_from`, `valid_until`, `revoked_at`, `issued_at`.
- **watch_logins**: `watch_credential_id`, `ip`, `user_agent`, `success`, `created_at`.
- `streaming_settings` gains: `public_live_enabled`, `watch_grace_minutes` (default 10).

## 8. New routes

| Method | Path | Who |
|---|---|---|
| GET/POST | `/live-control` | Owner: camera on/off, public live toggle, device status, YouTube connect |
| GET | `/youtube/connect`, `/youtube/callback` | Owner (OAuth) |
| GET | `/api/device/commands`, POST `/api/device/heartbeat` | Stream Box (device token) |
| GET/POST | `/watch` | Public: Watch ID + password login |
| GET | `/watch/session` | Logged-in viewer: embed or waiting/ended message |
| GET | `/api/watch/status` | Viewer polling (every 30 s): `{state, embed_url?, starts_in?}` |
| GET | `/live`, `/api/live` | Public only when `public_live_enabled` |

## 9. Tests to add

- Credentials are not issued while due > 0, are issued once at full payment, and are revoked on void.
- Exactly one `fully_paid` SMS, even with repeated payments and retries. No second SMS if fully paid at confirmation.
- Login works only inside the window; brute-force lockout works.
- A viewer of slot A can never receive slot B's embed URL.
- The scheduler creates, ends and makes Private the broadcasts on time (YouTube API mocked). An API failure is retried and shown to the Owner.
- Device commands require a valid device token. A stale device shows as "offline" on Live Control.
- The public page is hidden when the toggle is off.

## 10. Setup by the Owner (Phase 6b)

1. Google Cloud Console → new project → **APIs & Services → Library → YouTube Data API v3 → Enable**.
2. **OAuth consent screen**: External, add the channel owner's Google account as a test user (or publish it).
3. **Credentials → Create OAuth client ID → Web application**. Authorised redirect URI: `https://YOUR-DOMAIN/youtube/callback`.
4. Put the client ID and secret in the server `.env` as `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET` (never in Git).
5. In the app: **Live control → Connect YouTube** and approve with the channel's Google account.
6. **Live control → Add a Stream Box**; copy the token (shown once) into the Stream Box `.env` as `DEVICE_TOKEN`, with `API_URL=https://YOUR-DOMAIN`.
7. In YouTube Studio copy the persistent stream's key into the Stream Box (it is never stored on the server).
8. Real test: Camera on air → the box starts → a booked slot goes live at its start → the customer's Watch ID shows it → at slot end the video turns Private. See R35 and O23.

