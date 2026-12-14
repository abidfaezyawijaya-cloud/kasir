@echo off
title KasirPOS Server - http://localhost:8000
echo Menjalankan server PHP di http://localhost:8000 ...
echo Pastikan MySQL di Laragon sudah menyala.
echo Tekan Ctrl+C untuk menghentikan server.
echo.
C:\laragon\bin\php\php-8.3.33-Win32-vs16-x64\php.exe -S localhost:8000 -t "%~dp0"
pause
