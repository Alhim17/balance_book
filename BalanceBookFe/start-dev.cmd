@echo off
setlocal
set "BACKEND_DIR=%~dp0..\BalanceBookBe"
set "PORT=8000"

where php >nul 2>&1
if errorlevel 1 (
    echo PHP tidak ditemukan di PATH. Pastikan PHP/Laragon sudah tersedia.
    exit /b 1
)

netstat -ano -p tcp | findstr /R /C:":%PORT% .*LISTENING" >nul
if errorlevel 1 (
    echo Menyalakan Laravel di port %PORT%...
    powershell.exe -NoProfile -ExecutionPolicy Bypass -Command "$ErrorActionPreference='Stop'; $php=(Get-Command php -ErrorAction Stop).Source; $logs=Join-Path $env:BACKEND_DIR 'storage\logs'; New-Item -ItemType Directory -Path $logs -Force | Out-Null; Start-Process -FilePath $php -ArgumentList 'artisan serve --host=0.0.0.0 --port=%PORT%' -WorkingDirectory $env:BACKEND_DIR -WindowStyle Hidden -RedirectStandardOutput (Join-Path $logs 'usb-dev-server.out.log') -RedirectStandardError (Join-Path $logs 'usb-dev-server.err.log') | Out-Null"
    if errorlevel 1 exit /b 1
) else (
    echo Server sudah menggunakan port %PORT%.
)

powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0start-dev.ps1" %*
exit /b %ERRORLEVEL%
