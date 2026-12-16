@echo off
chcp 65001 >nul
cd /d "%~dp0"
where pio >nul 2>&1 && (set "PIO=pio") || (set "PIO=py -m platformio")
if exist "%USERPROFILE%\.platformio\penv\Scripts\pio.exe" set PIO="%USERPROFILE%\.platformio\penv\Scripts\pio.exe"
%PIO% --version >nul 2>&1
if errorlevel 1 (
 echo PlatformIO ist noch nicht installiert. Bitte zuerst pio_installieren.bat ausfuehren.
 pause
 exit /b 1)
echo === Terminal per USB flashen (ESP32 per USB-Datenkabel anschliessen) ===
%PIO% run -t upload
if errorlevel 1 (echo.
 echo FEHLER. Tipp: anderes USB-Kabel, bei "Connecting..." die BOOT-Taste am Geraet halten.
 pause
 exit /b 1)
copy /y ".pio\build\plopp\firmware.bin" "..\firmware_update.bin" >nul
echo.
echo Fertig. Das Terminal startet neu.
pause
