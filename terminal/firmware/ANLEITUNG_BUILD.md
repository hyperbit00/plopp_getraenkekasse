# Anleitung: Firmware bauen und aufs Terminal bringen

Diese Schritte gelten für Windows. Alle Skripte liegen in diesem Ordner (`terminal\firmware`) und werden per Doppelklick gestartet.

## Einmalig vorbereiten

1. **Python prüfen.** Falls Python fehlt, von https://www.python.org/downloads/ installieren und dabei "Add python.exe to PATH" ankreuzen.
2. **`pio_installieren.bat` starten.** Installiert PlatformIO (die Werkzeuge zum Bauen). Das Fenster mit "Fertig" bestätigen.
3. **Zugangsdaten eintragen** in `src\config.h`:
   - `TERMINAL_NAME`: Gerätename, genau wie in der Getränkekasse angelegt (Menü Server-Admin, Plopp-Terminal).
   - `TERMINAL_KEY`: der Geräteschlüssel, der dort nach dem Anlegen einmalig angezeigt wird.
   - WLAN-Name und Passwort sowie die Serveradresse, soweit dort abgefragt.
   (Alternativ später über das Webinterface des Terminals einstellen.)

## Firmware bauen

1. **`bauen.bat` starten.**
2. Beim ersten Mal werden Toolchain und Bibliotheken geladen. Das dauert einige Minuten, bitte warten.
3. Bei Erfolg steht "Fertig" im Fenster. Die fertige Datei liegt dann als `terminal\firmware_update.bin` im Ordner darüber.
4. Bei einem Fehler: Meldung kopieren oder fotografieren und im Projekt auf GitHub melden (Issues).

## Erstes Flashen per USB (zwingend nötig)

1. Das Terminal mit einem **USB-Datenkabel** (nicht nur Ladekabel) an den PC anschließen.
2. **`flashen.bat` starten.**
3. Meldet das Fenster "Connecting...", die **BOOT-Taste** am Gerät gedrückt halten, bis es weitergeht.
4. Bei Erfolg startet das Terminal neu.

Nur das erste Flashen muss per USB erfolgen, weil dabei die Partitionen für spätere Updates angelegt werden.

## Spätere Updates ohne Kabel

1. `bauen.bat` ausführen (erzeugt `terminal\firmware_update.bin`).
2. Das Webinterface des Terminals im Browser öffnen und anmelden.
3. Die Datei `firmware_update.bin` im Bereich Firmware-Update hochladen. Das Gerät startet danach selbst neu.

## Probleme

| Meldung | Lösung |
|---|---|
| "PlatformIO ist noch nicht installiert" | `pio_installieren.bat` ausführen |
| "Python fehlt" | Python installieren (siehe oben), Skript erneut starten |
| "Connecting..." hängt | BOOT-Taste halten, anderes USB-Kabel oder anderen USB-Anschluss probieren |
| Kein COM-Port gefunden | Treiber für den USB-Chip (CH340 oder CP210x) installieren |
| Fehler beim Bauen | Meldung im Projekt auf GitHub melden (Issues) |

## NFC-Test (wenn das Modul nicht erkannt wird)
Oben auf der Startseite steht rot "NFC?", solange das Modul nicht antwortet. Dieses "NFC?" antippen (oder im Admin-Menü "NFC-Test" wählen). Die Testseite zeigt:

| Anzeige | Bedeutung |
|---|---|
| Pull-up SDA/SCL "NEIN" | Modul ohne Strom oder Kabel lose (VCC an 3V3, GND, SDA an IO27, SCL an IO22) |
| "SDA und SCL vertauscht" | Die beiden Datenleitungen tauschen |
| "I2C-Adressen: keine" bei Pull-up ja | Schalter am Modul auf I2C stellen (SEL0 = 1, SEL1 = 0) |
| "I2C-Adressen: 0x24" und "PN532 bereit" | Modul läuft. Jetzt Chip auflegen, die UID erscheint in grün |

"Neu prüfen" startet die Prüfung erneut. Beim Test wird nichts gebucht.
