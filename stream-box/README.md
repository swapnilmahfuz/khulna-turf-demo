# Khulna Turf Stream Box

A small program for the **PC at the turf**. It takes the camera picture and sends it to **YouTube Live**, all day, by itself.
If the camera or the internet drops, it waits a little and connects again. You do not need to touch it.

```
Camera ──(cable/Wi-Fi, same network)──► Turf PC (this program + ffmpeg) ──(internet)──► YouTube Live
```

## What you need
- A turf PC that stays on: **Windows 10/11** (Linux / Raspberry Pi 5 also work, see "Advanced"). Plug it into the router with a **network cable** if you can.
- The camera on the same network, with its power on.
- A YouTube channel that can go live (YouTube asks you to verify the channel; the first time can take up to 24 hours).
- Internet **upload** speed: nothing to set. The program assumes up to 20 Mbps and uses **at most 45 %** of it (about 9 Mbps). If the internet gets slow, **it lowers the picture quality by itself** (5 steps, down to 720p) and the live keeps going; after about 10 quiet minutes it tries a better step again. A small note on the home page says when the quality was lowered. (Advanced: `UPLOAD_MBPS` in `.env` changes the assumed speed. With `MODE=copy` the picture is never changed.)

> **Camera first:** open `CAMERA-SETUP.html` (double-click, Bangla) and set up the camera in the EZVIZ app (turn RTSP on, 1080p, tracking off).

## Windows: install it like a normal program (recommended)
1. Download **KhulnaTurfStreamBox-Setup-<version>.exe** (GitHub -> Actions -> *Stream Box installer* -> latest run -> Artifacts, or from the Owner).
2. Double-click it and press *Next* / *Install*. It installs for your Windows user only (no administrator password) and **includes Node.js and ffmpeg: nothing is downloaded**.
   Windows may say *"Windows protected your PC"* because the installer is not code-signed yet: press **More info -> Run anyway**.
3. Open **Khulna Turf Stream Box** from the Start menu or the Desktop icon. It opens in its own window (no black window). Follow the steps in the left menu: Computer, Camera, Stream key, Test, then **Start live** on the Dashboard.
4. Closing the window does **not** stop the live: it keeps running in the background. Use **Stop** on the Dashboard, or Help -> Close everything.
5. Update: run the newer Setup.exe over the old one. Your settings (camera, key) stay. Remove: Windows Settings -> Apps -> Khulna Turf Stream Box.

## Windows: the zip way (no installer; everything is explained on screen, in Bangla)
1. Copy the whole `stream-box` folder to the PC, for example to `C:\KhulnaTurf\stream-box`.
2. **Double-click `START.bat`.**
   - First time only: it downloads two free programs (Node.js about 30 MB, ffmpeg about 200 MB; a few minutes; internet needed). Each download is checked against a fingerprint (SHA-256) before it is used.
   - A black window opens (**do not close it**: closing it stops the live) and the **control panel opens in the browser**.
3. Follow the big steps on the screen:
   1. **Computer** - green ticks for the video program and the internet.
   2. **Camera** - press *Find the camera*. It looks for the camera on the network by itself and tries the usual picture addresses. Type the camera password (the *Verification code* on the camera sticker). It shows the camera picture: *Is this your pitch?* Yes / No.
   3. **YouTube** - paste the stream key (YouTube Studio -> Create -> Go live -> Stream key).
   4. **Test** - green ticks for everything. Nothing goes live during the test.
4. On the home page press the big green **START live** button. When it says **Live is ON**, open YouTube Studio and press **Go live** (the program only makes YouTube *receive* the picture; people see it after you press Go live there).
5. Optional: switch on **start live by itself when the PC starts** (home page). Also turn on automatic sign-in (Win+R -> `netplwiz`) and stop the PC from sleeping, so after a power cut it comes back alone.

The panel needs no Bangla font on the PC: the font is inside the program. All words are Bangla with small English under them, and every result has a green tick or a red cross with a plain "what to do" text.
Double-clicking `START.bat` again while it runs just opens the panel again (it never starts a second stream).

**Where things are saved:** settings in `.env` (the panel writes it for you), logs in `state\logs`. The camera password and the YouTube key stay only in `.env` on this PC. The panel never shows them again and the browser never receives them.

**Panel safety:** the panel listens only inside the PC (127.0.0.1), not on the Wi-Fi/LAN. Every action needs a secret code that is new each time the program starts (the page gets it from the address `START.bat` opens), and other websites cannot use it.

## Advanced: command line, Linux, Raspberry Pi
Needs Node 18+ and ffmpeg (`winget install OpenJS.NodeJS.LTS` and `winget install Gyan.FFmpeg`, or `sudo apt install nodejs ffmpeg`).
```
node bin/khulna-stream.mjs              # panel + stream (add --no-open to not open the browser, --port 4455)
node bin/khulna-stream.mjs --no-panel   # stream only, no panel (headless / server)
node bin/khulna-stream.mjs --check      # test everything, does not go live
node bin/khulna-stream.mjs --dry-run    # print the exact ffmpeg command (secrets hidden)
node bin/khulna-stream.mjs --status     # what the running agent is doing
```
Without the panel: copy `.env.example` to `.env`, fill `CAMERA_URL` (`rtsp://admin:PASSWORD@192.168.1.64:554/H.264`; test it in VLC first), `YOUTUBE_STREAM_KEY` and `UPLOAD_MBPS`.
Linux auto-start: copy `linux/khulna-stream.service` to `/etc/systemd/system/`, edit the paths, then `sudo systemctl enable --now khulna-stream` (it uses `--no-panel`).
On Windows the panel's auto-start switch puts a small file `KhulnaTurfStream.vbs` in your Startup folder (`shell:startup`); delete it to turn auto-start off.

## What it does for you
| Situation | What the program does |
|---|---|
| Camera sends H.264 (most cameras) | Sends the picture **as it is**. Very light on the PC. |
| Camera sends H.265 or something else | Converts it to H.264 for YouTube (1080p30 at 6 Mbps, 1080p60 at about 9 Mbps). Bigger pictures are scaled to 1080p. |
| Camera has no sound | Adds a silent sound track (YouTube needs one). |
| Camera or internet drops | Waits 2, 5, 10, 20, 30, then 60 seconds, and tries again. |
| Picture freezes for 30 seconds | Restarts ffmpeg by itself. |
| PC too slow for converting | Warns you. Set `ENCODER=h264_nvenc` (NVIDIA), `h264_qsv` (Intel) or `h264_amf` (AMD), or set `MODE=copy`. |

## Looking at what it is doing
- The home page of the panel shows live / starting / problem, how long it has been live and the picture size. *Help -> Show the log* shows the log.
- `node bin/khulna-stream.mjs --status` shows the same from the command line.
- Log files are in the `state/logs` folder. Passwords and the stream key are hidden in them.
- Print the exact command it runs (secrets hidden): `node bin/khulna-stream.mjs --dry-run`.

## If something is wrong
| You see | Try |
|---|---|
| A red cross in the panel | Read the red box under it: it says in Bangla what to do. |
| `CAMERA_URL is missing` or similar | Run the panel steps again, or fix the line in `.env`. |
| `Could not reach the camera` | Is the camera on and on the same network? Does the address work in VLC? Is the password the verification code? |
| `cannot be reached` for the YouTube address | Check the internet. Check the firewall allows outgoing port 1935 (or 443 for `rtmps://`). |
| YouTube says *no data* or *keyframe frequency* | Set `MODE=transcode` in `.env`, or set the camera key-frame interval to 2 seconds. |
| Picture is choppy | Use a network cable, not Wi-Fi. Do not run a speed test while live. Lower `UPLOAD_MBPS` only if the line is really slower than you wrote. |

## Safety
The camera password and YouTube key live **only** in `.env` on this PC. They are never sent to the server and never shown in logs or on the website.

More: `docs/STREAM-BOX-TEST.md` (how to test without the real camera) and `docs/12-STREAMING.md`.
