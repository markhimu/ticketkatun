@echo off
rem TicketKatun website -> Cloudflare. Double-click this file.
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0deploy.ps1"
echo.
pause
