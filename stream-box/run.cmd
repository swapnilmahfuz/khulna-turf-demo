@echo off
rem Khulna Turf Stream Box (installed program): runs the Stream Box and starts it again if it stops by accident.
rem Normally started hidden by "KhulnaTurfStreamBox.vbs" (Start Menu / Desktop icon). No black window.
setlocal
cd /d "%~dp0"
set "ARGS="
if /i "%~1"=="auto" set "ARGS=--auto"
:run
"%~dp0tools\node\node.exe" bin\khulna-stream.mjs %ARGS% >> "%~dp0state\agent.log" 2>&1
if errorlevel 1 (
  timeout /t 10 /nobreak >nul
  goto run
)
endlocal
