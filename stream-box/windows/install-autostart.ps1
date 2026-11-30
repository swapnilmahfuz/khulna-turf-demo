# Makes the live stream start by itself whenever this Windows user signs in, and restart if it stops.
# Run it ONCE: right-click the Start button -> "Terminal" (or PowerShell), then:
#     powershell -ExecutionPolicy Bypass -File .\windows\install-autostart.ps1
$ErrorActionPreference = 'Stop'
$root = Split-Path $PSScriptRoot -Parent
$bat  = Join-Path $PSScriptRoot 'start-stream.bat'
if (-not (Test-Path (Join-Path $root '.env'))) { Write-Warning "There is no .env file yet in $root. Copy .env.example to .env and fill it in first." }
$action   = New-ScheduledTaskAction -Execute 'cmd.exe' -Argument "/c `"$bat`"" -WorkingDirectory $root
$trigger  = New-ScheduledTaskTrigger -AtLogOn -User $env:USERNAME
$settings = New-ScheduledTaskSettingsSet -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -StartWhenAvailable `
            -RestartCount 999 -RestartInterval (New-TimeSpan -Minutes 1) -ExecutionTimeLimit ([TimeSpan]::Zero) -MultipleInstances IgnoreNew
Register-ScheduledTask -TaskName 'Khulna Turf Stream' -Action $action -Trigger $trigger -Settings $settings `
    -Description 'Sends the turf camera to YouTube Live (Khulna Turf Stream Box)' -Force | Out-Null
Start-ScheduledTask -TaskName 'Khulna Turf Stream'
Write-Host "Done. 'Khulna Turf Stream' will start every time $env:USERNAME signs in."
Write-Host "Next: (1) turn on automatic sign-in (Win+R, type netplwiz) so it also starts after a power cut, (2) stop the PC from sleeping:"
Write-Host "      powercfg /change standby-timeout-ac 0 ; powercfg /change monitor-timeout-ac 0"
