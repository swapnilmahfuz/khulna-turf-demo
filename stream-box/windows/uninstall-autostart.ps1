# Removes the automatic start. Run: powershell -ExecutionPolicy Bypass -File .\windows\uninstall-autostart.ps1
Stop-ScheduledTask -TaskName 'Khulna Turf Stream' -ErrorAction SilentlyContinue
Unregister-ScheduledTask -TaskName 'Khulna Turf Stream' -Confirm:$false -ErrorAction SilentlyContinue
Write-Host "Removed. (If the stream is running now, close its window.)"
