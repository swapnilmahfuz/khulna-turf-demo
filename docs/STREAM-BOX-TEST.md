# Testing the Stream Box without the real camera

## 0. Owner test on the turf PC (Windows) - the real thing
Everything in the panel is in Bangla with big buttons. Do these in order and write down (or screenshot) anything that is red or confusing.

| # | Do this | You should see | If not |
|---|---|---|---|
| 1 | Copy the `stream-box` folder to the PC. Double-click `START.bat`. | A black window and, after a few minutes the first time, the panel in the browser. | Note what the black window says. |
| 2 | Step 1 (Computer) | Two green ticks. | Red box says what to do. |
| 3 | Step 2: press *Find the camera*, pick it, type the Verification code | The camera picture appears. Press *Yes*. | Wrong password gives a red Bangla message. If no camera is found, type its IP from the EZVIZ app. |
| 4 | Step 3: paste the YouTube key | A green tick and the last 4 letters of the key. | - |
| 5 | Step 4: *Run the test* | All green, *Everything is OK*. | The red line says which step to fix. |
| 6 | Home: press green **START live** | *Live is ON* in a few seconds. In YouTube Studio the preview shows the pitch. Press *Go live* there. | Note the red box on the home page. |
| 7 | Pull the camera's power cable for 30 seconds, plug it back | The panel shows it is trying again, then *Live is ON* again by itself. | - |
| 8 | Pull the internet cable for 1 minute, plug it back | Same: comes back by itself. | - |
| 8b | (optional) Slow the internet a lot for 5 minutes (for example a big download on another PC) | Live keeps going; after about 20 seconds the home page says the quality was lowered a little. When the internet is free again it improves by itself after ~10 minutes. | Tell us if the live stopped instead. |
| 9 | Home: switch on *start live by itself when the PC starts*, restart the PC | After sign-in the panel window is minimised and the live is ON again. | - |
| 10 | Leave it live for a few hours | Still *Live is ON*. | Send the log (Help -> Show the log). |

Please report: the camera model, whether step 3 found it by itself, the picture size shown on the home page, and anything that was confusing for the person using it.

## Without the real camera

Use these steps in order. Each step needs more real equipment than the one before. Steps 1 and 2 were run for real on 2026-11-30 (see the end); steps 3 to 5 need your hardware.

## 1. Automatic tests (no camera, no YouTube)
```
npm test
npm run test:e2e:stream     # the Bangla panel in a real browser, with a pretend camera
```
Runs the unit tests (settings, internet budget, ffmpeg commands, restart logic, server link, panel server and its safety checks, camera search, .env writing) **and** tests with the real ffmpeg: a video file stands in for the camera and an ffmpeg RTMP receiver stands in for YouTube. They cover:
- H.264 camera, no sound → sent as a copy with a silent AAC track added.
- H.264 camera with AAC sound → sound kept.
- Non-H.264 camera → converted to H.264, scaled, and kept within 45 % of `UPLOAD_MBPS`.
- The link to YouTube is cut in the middle of a live → the agent notices, waits, reconnects and goes live again.
- Camera unreachable → clear message, keeps trying, never shows the password.
- `--dry-run` and `--check` messages.
The ffmpeg tests are skipped automatically on a computer without ffmpeg.

## 2. By hand with a video file and a pretend YouTube
You need ffmpeg and any short H.264 video (`camera.mp4`).

Window 1: the pretend YouTube (waits for one connection and saves it):
```
ffmpeg -listen 1 -i rtmp://127.0.0.1:1935/live/test -c copy received.flv
```
Window 2: in the `stream-box` folder, create `.env`:
```
CAMERA_URL=C:\path\to\camera.mp4
OUTPUT_URL=rtmp://127.0.0.1:1935/live/test
UPLOAD_MBPS=20
```
then `node bin/khulna-stream.mjs --check` and `node bin/khulna-stream.mjs`. The program should print **LIVE** and `received.flv` should grow. (The video file loops, like a camera that never stops.)

## 3. With a pretend RTSP camera
Run a free RTSP server such as **MediaMTX** (`docker run --rm -p 8554:8554 bluenviron/mediamtx` or its Windows download), then send a file to it as if it were a camera:
```
ffmpeg -re -stream_loop -1 -i camera.mp4 -c copy -f rtsp -rtsp_transport tcp rtsp://127.0.0.1:8554/cam
```
Set `CAMERA_URL=rtsp://127.0.0.1:8554/cam` and repeat step 2. This tests the real RTSP path (the `-rtsp_transport tcp` and timeout options). **Not run yet.**

## 4. With the real camera and a private YouTube test
1. In YouTube Studio create a live stream with visibility **Private** (or Unlisted) and copy its stream key.
2. Put the real `CAMERA_URL` (test it in VLC first), the test key and your real `UPLOAD_MBPS` in `.env`.
3. `--check`, then start. In YouTube Studio the **Stream health** panel should turn green within about 30 seconds ("Excellent" or "Good").
4. Let it run for at least one hour. Watch Stream health for *low bitrate*, *keyframe frequency* or *dropped frames* warnings. If there are any, follow the "If something is wrong" table in `stream-box/README.md`.
5. Check the bitrate with `node bin/khulna-stream.mjs --status`. For a 1080p camera it should be a few Mbps, never above about 9 Mbps on a 20 Mbps line.

## 5. Failure drills (do these once on the real PC)
| Drill | What you should see |
|---|---|
| Pull the camera's power for 1 minute, plug it back | Program says it cannot reach the camera and retries; the picture returns by itself. |
| Pull the PC's network cable for 1 minute, plug it back | `ffmpeg stopped`, waiting 2 to 60 s, then **LIVE** again. YouTube shows a short gap. |
| End `ffmpeg.exe` in Task Manager | The agent restarts it within about 2 seconds. |
| Restart the PC (and later switch it off at the wall and on) | After sign-in the stream starts by itself (needs auto sign-in and the auto-start task). |
| Run a speed test while live | Picture may stutter. Do not do this during a booked match. |

## Results of the automatic checks
Run on 2026-11-30 with ffmpeg 6.1.1 on Linux: unit tests and real-ffmpeg tests passed (see the pull request). **Not tested:** a real EZVIZ camera, a real YouTube channel, Windows scripts (`windows/*.ps1`, `start-stream.bat`), hardware encoders (NVENC, QuickSync, AMF), the Raspberry Pi, and a multi-hour run.
