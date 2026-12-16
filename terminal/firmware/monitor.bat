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
echo === Serieller Monitor (115200 Baud) ===
echo Terminal per USB anschliessen. Beim Start setzt der Monitor das Geraet zurueck,
echo die Boot-Zeilen erscheinen also gleich. Beenden mit Strg+C.
echo Alles wird zusaetzlich in eine Datei platformio-device-monitor-*.log geschrieben.
echo.
%PIO% device monitor -b 115200 --filter log2file --filter time
echo.
pause
