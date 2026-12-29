@echo off
chcp 65001 >nul
cd /d "%~dp0"
if not exist "src\config.h" (
 copy /y "src\config.example.h" "src\config.h" >nul
 echo Hinweis: src\config.h wurde aus config.example.h angelegt. Eigene Werte dort eintragen oder spaeter im Webinterface setzen.
)
where pio >nul 2>&1 && (set "PIO=pio") || (set "PIO=py -m platformio")
if exist "%USERPROFILE%\.platformio\penv\Scripts\pio.exe" set PIO="%USERPROFILE%\.platformio\penv\Scripts\pio.exe"
%PIO% --version >nul 2>&1
if errorlevel 1 (
 echo PlatformIO ist noch nicht installiert. Bitte zuerst pio_installieren.bat ausfuehren.
 pause
 exit /b 1)
echo === Firmware bauen (beim ersten Mal werden Toolchain und Bibliotheken geladen, das dauert einige Minuten) ===
%PIO% run
if errorlevel 1 (echo.
 echo FEHLER beim Bauen. Meldung bitte kopieren und im Projekt auf GitHub melden (Issues).
 pause
 exit /b 1)
copy /y ".pio\build\plopp\firmware.bin" "..\firmware_update.bin" >nul
echo.
echo Fertig. Datei fuer das Update ueber das Webinterface: terminal\firmware_update.bin
pause
