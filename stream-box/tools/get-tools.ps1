# Khulna Turf Stream Box - first-time download of the two programs it needs (Windows only).
#   Node.js  (runs the Stream Box)   -> tools\node\node.exe
#   ffmpeg   (sends the video)       -> tools\ffmpeg\bin\ffmpeg.exe
# Only downloads what is missing. Every download is checked against a SHA-256 fingerprint before it is used.
# Needs internet. START.bat runs this by itself; nothing else to do.
$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'            # makes Invoke-WebRequest much faster
[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12

$root  = Split-Path -Parent $PSScriptRoot           # the stream-box folder
$tools = Join-Path $root 'tools'
$tmp   = Join-Path $tools '_download'

# Node.js: version and fingerprint are fixed here (fingerprint from https://nodejs.org/dist/v22.23.5/SHASUMS256.txt)
$nodeVersion = 'v22.23.5'
$nodeSha256  = '4a191082e9706866830379d577d2cc8a50c776fcd9436a8d061b063ed0d9a0e3'
$nodeUrl     = "https://nodejs.org/dist/$nodeVersion/node-$nodeVersion-win-x64.zip"
# ffmpeg: Windows build from github.com/BtbN/FFmpeg-Builds; its fingerprint list is published next to the file
$ffUrl       = 'https://github.com/BtbN/FFmpeg-Builds/releases/latest/download/ffmpeg-master-latest-win64-gpl.zip'
$ffSumsUrl   = 'https://github.com/BtbN/FFmpeg-Builds/releases/latest/download/checksums.sha256'

function Say($m) { Write-Host ''; Write-Host $m }
function Get-Verified($url, $file, $expected) {
    Invoke-WebRequest -UseBasicParsing -Uri $url -OutFile $file
    $got = (Get-FileHash -Algorithm SHA256 -Path $file).Hash.ToLower()
    if ($got -ne $expected.ToLower()) { Remove-Item $file -Force; throw "The downloaded file is damaged or not the right one (fingerprint mismatch). Try again." }
}

New-Item -ItemType Directory -Force -Path $tmp | Out-Null
try {
    # KT_BUNDLE=1 (the installer build) always puts its own copies in tools\, even if the PC already has Node or ffmpeg
    $bundle = ($env:KT_BUNDLE -eq '1')
    $haveNode = (Test-Path (Join-Path $tools 'node\node.exe'))
    if (-not $haveNode -and -not $bundle) {
        $nodeOnPath = Get-Command node -ErrorAction SilentlyContinue
        if ($nodeOnPath) { $haveNode = $true }
    }
    if (-not $haveNode) {
        Say 'Step 1 of 2: downloading Node.js (about 30 MB)...'
        $zip = Join-Path $tmp 'node.zip'
        Get-Verified $nodeUrl $zip $nodeSha256
        Expand-Archive -Path $zip -DestinationPath $tmp -Force
        $dest = Join-Path $tools 'node'
        if (Test-Path $dest) { Remove-Item $dest -Recurse -Force }
        Move-Item (Join-Path $tmp "node-$nodeVersion-win-x64") $dest
        Say 'Node.js is ready.'
    }

    $haveFf = (Test-Path (Join-Path $tools 'ffmpeg\bin\ffmpeg.exe'))
    if (-not $haveFf -and -not $bundle) { if (Get-Command ffmpeg -ErrorAction SilentlyContinue) { $haveFf = $true } }
    if (-not $haveFf) {
        Say 'Step 2 of 2: downloading ffmpeg (about 200 MB - this can take a few minutes, please wait)...'
        # Save the fingerprint list to a file and read it as text (GitHub sends it as raw bytes, so .Content is not text on Windows PowerShell 5)
        $sumsFile = Join-Path $tmp 'checksums.sha256'
        Invoke-WebRequest -UseBasicParsing -Uri $ffSumsUrl -OutFile $sumsFile
        $line = Get-Content -Path $sumsFile | Where-Object { $_ -match 'ffmpeg-master-latest-win64-gpl\.zip\s*$' } | Select-Object -First 1
        if (-not $line) { throw 'Could not find the ffmpeg fingerprint in the list. Try again later.' }
        $expected = ($line.Trim() -split '\s+')[0]
        if ($expected -notmatch '^[0-9a-fA-F]{64}$') { throw 'The ffmpeg fingerprint looks wrong. Try again later.' }
        $zip = Join-Path $tmp 'ffmpeg.zip'
        Get-Verified $ffUrl $zip $expected
        Expand-Archive -Path $zip -DestinationPath $tmp -Force
        $dest = Join-Path $tools 'ffmpeg'
        if (Test-Path $dest) { Remove-Item $dest -Recurse -Force }
        Move-Item (Join-Path $tmp 'ffmpeg-master-latest-win64-gpl') $dest
        Say 'ffmpeg is ready.'
    }
    Say 'All programs are ready.'
}
finally {
    if (Test-Path $tmp) { Remove-Item $tmp -Recurse -Force -ErrorAction SilentlyContinue }
}
