@echo off
rem Khulna Turf Stream Box - double-click this file. Opens the control panel in your browser.
rem First time only: it downloads Node.js and ffmpeg by itself (needs internet, a few minutes).
rem If the program stops by accident it starts again after 10 seconds. Closing this window stops the live.
setlocal
cd /d "%~dp0"
title Khulna Turf Stream Box - do not close this window
set "ARGS="
if /i "%~1"=="auto" set "ARGS=--auto"

set "NODE=node"
if exist "tools\node\node.exe" set "NODE=%~dp0tools\node\node.exe"

set "NEED="
if not exist "tools\node\node.exe" ( where node >nul 2>nul || set "NEED=1" )
if not exist "tools\ffmpeg\bin\ffmpeg.exe" ( where ffmpeg >nul 2>nul || set "NEED=1" )
if defined NEED (
  echo.
  echo First time: getting the programs this needs. Please wait, do not close this window.
  powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0tools\get-tools.ps1"
  if errorlevel 1 (
    echo.
    echo Could not download. Check the internet, then double-click START.bat again.
    pause
    exit /b 1
  )
  if exist "tools\node\node.exe" set "NODE=%~dp0tools\node\node.exe"
)

"%NODE%" -e "process.exit(parseInt(process.versions.node)>=18?0:1)" >nul 2>nul
if errorlevel 1 (
  echo.
  echo The Node.js on this PC is too old ^(need version 18 or newer^). Ask the Owner for help.
  pause
  exit /b 1
)

:run
"%NODE%" bin\khulna-stream.mjs %ARGS%
if errorlevel 1 (
  echo.
  echo The program stopped by accident. Starting again in 10 seconds... ^(close this window to stop for good^)
  timeout /t 10 /nobreak >nul
  goto run
)
endlocal
