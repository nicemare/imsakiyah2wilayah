@echo off
chcp 65001 > nul
title Imsyak Bot - WhatsApp Prayer Bot

echo.
echo ╔════════════════════════════════╗
echo ║   🕌  IMSYAK BOT STARTER       ║
echo ╚════════════════════════════════╝
echo.

:: Cek Node.js
where node >nul 2>&1
if %ERRORLEVEL% NEQ 0 (
    echo [ERROR] Node.js tidak ditemukan!
    echo Download di: https://nodejs.org
    pause
    exit /b 1
)

for /f "tokens=*" %%i in ('node -v') do set NODE_VER=%%i
echo [OK] Node.js: %NODE_VER%

:: Install dependencies jika belum ada
if not exist "bot\node_modules" (
    echo [INFO] Installing dependencies...
    cd bot
    npm install --production
    cd ..
    echo [OK] Dependencies terinstall
)

:: Buat direktori data
if not exist "data\auth" mkdir "data\auth"
if not exist "data\logs" mkdir "data\logs"

:: Buat file JSON default jika belum ada
if not exist "data\config.json" (
    echo {"prefix":"!","ownerNumber":"","autoReply":true,"broadcastDaily":false,"broadcastTime":"04:00","defaultCity":"1301","botName":"Imsyak Bot"} > "data\config.json"
)
if not exist "data\status.json" (
    echo {"status":"offline","timestamp":null} > "data\status.json"
)
if not exist "data\logs.json" (
    echo [] > "data\logs.json"
)
if not exist "data\groups.json" (
    echo [] > "data\groups.json"
)
if not exist "data\schedules.json" (
    echo [] > "data\schedules.json"
)

echo.
echo [INFO] Menjalankan bot...
echo [INFO] Scan QR Code di: http://localhost/imsyak/?page=qrcode
echo [INFO] Tekan Ctrl+C untuk menghentikan bot
echo.

node bot/index.js

pause
