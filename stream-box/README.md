# Khulna Turf Stream Box

A small program for the **PC at the turf**. It takes the camera picture and sends it to **YouTube Live**, all day, by itself.
If the camera or the internet drops, it waits a little and connects again. You do not need to touch it.

```
Camera ──(cable/Wi-Fi, same network)──► Turf PC (this program + ffmpeg) ──(internet)──► YouTube Live
```

## What you need
- A turf PC that stays on: Windows 10/11 (or Linux / Raspberry Pi 5). Plug it into the router with a **network cable** if you can.
- The camera on the same network, with **RTSP** switched on (see Step 3).
- A YouTube channel that can go live (YouTube asks you to verify the channel; the first time can take up to 24 hours).
- Internet **upload** speed. You said it is **more than 20 Mbps**, which is plenty. The program uses **at most 45 %** of the speed you write in `UPLOAD_MBPS`, so with 20 Mbps it will never send more than about 9 Mbps. That leaves room for everything else.

## Step 1: install two free programs (once)
Open **Terminal** (right-click the Start button) and run:
```
winget install OpenJS.NodeJS.LTS
winget install Gyan.FFmpeg
```
Close the terminal and open a new one. Check: `node -v` and `ffmpeg -version` both show a version.
(Linux / Raspberry Pi: `sudo apt install nodejs ffmpeg`.)

## Step 2: put this folder on the PC
Copy the whole `stream-box` folder to the PC, for example to `C:\khulna-stream-box`. Open Terminal inside that folder.

## Step 3: find the camera address
It looks like `rtsp://admin:PASSWORD@192.168.1.64:554/H.264`.
- In the EZVIZ app turn on the local/LAN stream (RTSP) for the camera. The password is the camera's **verification code** (the label on the camera). The camera's IP address is in the app or in your router's device list.
- The last part (`/H.264`) depends on the camera model. Test an address in **VLC** (Media → Open Network Stream) before using it. If VLC shows the picture, the program will too.

## Step 4: get the YouTube stream key
YouTube Studio → **Create → Go live** → **Stream** tab → copy the **Stream key**. Keep it secret: anyone with it can broadcast on your channel.

## Step 5: fill in the settings
Copy `.env.example` to a new file named `.env` and edit it with Notepad. Put in `CAMERA_URL`, `YOUTUBE_STREAM_KEY` and `UPLOAD_MBPS` (your real upload speed). Leave the rest as it is. **Never share the `.env` file and never put it on GitHub.**

## Step 6: test before going live
```
node bin/khulna-stream.mjs --check
```
You should see green ticks for ffmpeg, the camera and the YouTube address, and a plan such as *send the camera picture as it is*. Lines marked ✗ say what to fix. Nothing goes live during the check.

## Step 7: go live
```
node bin/khulna-stream.mjs
```
After a few seconds it prints **LIVE** and the picture appears in YouTube Studio. Stop with `Ctrl+C`.

**Important:** this program only makes YouTube *receive* the picture. For people to watch, the live event in YouTube Studio must be started too: open **Go live → Stream**, and when the preview shows your picture press **Go live**. (When you schedule a stream you can tick *Enable auto-start* and *Enable auto-stop* so YouTube does it for you. Screens may look a little different. The server part of this project, built later, will start and stop each match's broadcast by itself.)

## Step 8: make it start by itself (Windows)
```
powershell -ExecutionPolicy Bypass -File .\windows\install-autostart.ps1
```
Then turn on **automatic sign-in** (Win+R → `netplwiz`) and stop the PC from sleeping (the script prints the command). After a power cut the PC restarts, signs in, and the stream comes back.
Linux: copy `linux/khulna-stream.service` to `/etc/systemd/system/`, edit the paths, then `sudo systemctl enable --now khulna-stream`.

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
- `node bin/khulna-stream.mjs --status` shows the state (live / waiting), bitrate, restarts and the last problem.
- Log files are in the `state/logs` folder. Passwords and the stream key are hidden in them.
- Print the exact command it runs (secrets hidden): `node bin/khulna-stream.mjs --dry-run`.

## If something is wrong
| You see | Try |
|---|---|
| `CAMERA_URL is missing` or similar | Open `.env` and fix the line it names. |
| `Could not reach the camera` | Is the camera on and on the same network? Does the address work in VLC? Is the password the verification code? |
| `cannot be reached` for the YouTube address | Check the internet. Check the firewall allows outgoing port 1935 (or 443 for `rtmps://`). |
| YouTube says *no data* or *keyframe frequency* | Set `MODE=transcode` in `.env`, or set the camera key-frame interval to 2 seconds. |
| Picture is choppy | Use a network cable, not Wi-Fi. Do not run a speed test while live. Lower `UPLOAD_MBPS` only if the line is really slower than you wrote. |

## Safety
The camera password and YouTube key live **only** in `.env` on this PC. They are never sent to the server and never shown in logs or on the website.

More: `docs/STREAM-BOX-TEST.md` (how to test without the real camera) and `docs/12-STREAMING.md`.
