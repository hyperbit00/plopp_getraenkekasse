# Plopp-Terminal Firmware (ESP32-2432S028 + PN532)

## Erstes Flashen (einmal per USB, weil sich die Partitionstabelle für OTA ändert)
1. Optional `src/config.h`: Startwerte für WLAN, API-Adresse, Geräteschlüssel, Gerätename. Alles lässt sich später im Webinterface ändern.
2. PlatformIO: `pio run -t upload` (Board esp32dev, Partitionen `partitions.csv` mit zwei App-Slots für Updates).
3. Verdrahtung PN532 (I²C, DIP-Schalter auf I²C): VCC an 3V3, GND an GND, SDA an IO27, SCL an IO22 (Stecker „Erweiterung“ am CYD).
4. Erster Start: Touch-Kalibrierung (Kreuze antippen).

## Einrichten
- Ohne WLAN-Daten öffnet das Terminal das WLAN **Plopp-Terminal-Setup**. Das Passwort steht auf dem Display (Info). Dann `http://192.168.4.1` öffnen, mit diesem Passwort anmelden, WLAN, Adresse, Schlüssel und Namen eintragen. (Das Setup-WLAN öffnet sich auch, wenn das eingetragene WLAN 60 s nicht erreichbar ist.)
- Auf dem Server (Admin): In der Getränkekasse als Admin: Menü „Server-Admin → Plopp-Terminal“ → Gerät anlegen, Schlüssel kopieren, Admin-PIN setzen. Der Gerätename muss am Terminal exakt gleich sein.

## Webinterface (`http://<IP>` oder `http://plopp-<Name>.local`; IP steht unter Admin → Info)
- Anmeldung: „Mit Getränkekasse anmelden“ (Kassenwart/Admin, ein Klick zur Bestätigung, Passwörter laufen nicht über das Terminal) oder lokales Notfall-Passwort.
- Status, Einstellungen (WLAN, API, Schlüssel, Name, Notfall-Passwort), Neustart, Touch neu kalibrieren.
- **Firmware-Update:** `firmware.bin` hochladen (`.pio/build/plopp/firmware.bin`). Das Display zeigt den Fortschritt, danach startet das Terminal neu. Einstellungen und wartende Striche bleiben erhalten. Die Datei wird auf das Firmware-Kennzeichen geprüft, Einstellungen werden nicht gelöscht.

## Bedienung
Nutzer antippen → „+1 Bier“ bestätigen, oder Chip ranhalten (bucht sofort). Anzeige „+1 Strich“ und die offenen Striche; ist Freibier da, bucht die Getränkekasse ein Freibier und es steht „+1 Freibier“. Admin-Chip oder PIN öffnet das Admin-Menü: Strich stornieren, Freibier verwalten (aufstocken/beenden), offene Striche ansehen, NFC-Chip zuweisen. Offline werden Striche gespeichert und später gebucht, die Statuszeile zeigt „OFFLINE“ in Rot.

Hinweis: Die Firmware wurde in der Entwicklungsumgebung nicht kompiliert und nicht auf Hardware getestet.

## NFC-Test und Touch (seit Firmware 1.1.1)
- **NFC-Test:** Admin → „NFC-Test“, oder auf der Startseite das rote „NFC?“ oben antippen. Die Seite zeigt Pull-ups an SDA/SCL (Modul angeschlossen und mit Strom?), gefundene I2C-Adressen (PN532 = 0x24), ob SDA/SCL vertauscht sind, die PN532-Version und jede gelesene Chip-UID. Es wird nichts gebucht.
- **Touch:** Nach jedem Bildschirmwechsel nimmt das Terminal 250 ms lang keine Berührung an und wartet, bis der Finger weg ist. Tipps zählen erst, wenn der Finger 80 ms weg ist. Das verhindert Doppeltipps (Ergebnisanzeige verschwand sofort, Admin-Menü sprang zurück).
