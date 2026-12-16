@echo off
chcp 65001 >nul
echo === PlatformIO installieren (einmalig) ===
where py >nul 2>&1 || where python >nul 2>&1
if errorlevel 1 (
 echo Python fehlt. Bitte von https://www.python.org/downloads/ installieren, dabei "Add python.exe to PATH" ankreuzen, dann dieses Skript erneut starten.
 pause
 exit /b 1)
where py >nul 2>&1 && (py -m pip install -U platformio) || (python -m pip install -U platformio)
if errorlevel 1 (echo FEHLER bei der Installation. Meldung bitte an Claude schicken.
 pause
 exit /b 1)
echo.
echo Fertig. Jetzt bauen.bat starten.
pause
