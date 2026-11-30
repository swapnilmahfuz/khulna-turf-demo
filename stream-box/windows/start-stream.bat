@echo off
rem Khulna Turf Stream Box - keeps the live stream running on this Windows PC.
rem If the program ever stops, it starts again after 10 seconds.
cd /d "%~dp0.."
title Khulna Turf Stream
:again
node bin\khulna-stream.mjs
echo.
echo The stream program stopped. Starting again in 10 seconds... (close this window to stop for good)
timeout /t 10 /nobreak >nul
goto again
