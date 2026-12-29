# Plopp – Getränkekasse und Terminal

Bierliste/Getränkekasse als Web-App (PHP + SQLite, installierbar als PWA) und dazu das **Plopp-Terminal**:
ein ESP32-Touch-Terminal mit NFC-/RFID-Leser, an dem Striche per Chip gebucht werden.

> Status: in Vorbereitung (privates Repo). Vor dem Veröffentlichen wird alles noch einmal geprüft.

## Aufbau

| Ordner | Inhalt |
|---|---|
| `getraenkekasse/` | Web-App (PHP 8, SQLite). Komplett auf einen Webspace hochladen. |
| `terminal/firmware/` | ESP32-Firmware (PlatformIO) |
| `terminal/case/` | 3D-Druck-Gehäuse: 5 Versionen in Unterordnern, Master-SCAD im Ordner |
| `terminal/API.md` | Schnittstelle Terminal ↔ Server |
| `docs/` | [Handbuch](docs/HANDBUCH.md), [technische Doku](docs/ENTWICKLUNG.md), [Änderungsprotokoll](docs/CHANGELOG.md), Bilder |

## Getränkekasse installieren

1. Ordner `getraenkekasse/` auf den Webspace hochladen (PHP 8 mit `pdo_sqlite`, HTTPS).
2. `config.example.php` als `config.php` kopieren, `canonical_url` eintragen.
3. `install.php` im Browser aufrufen und den ersten Admin anlegen. Danach `install.php` löschen.

Datenbank und Sicherungen liegen unter `data/` (per `.htaccess` gesperrt). Besser: `db_path` außerhalb des Web-Roots legen.

## Terminal bauen

1. Hardware: ESP32-2432S028 („CYD“), PN532 (UART-Modus) und optional RDM6300. Gehäuse aus `terminal/case/`.  Verkabelung mit Bildern: `docs/VERKABELUNG.html`.
2. `terminal/firmware/src/config.example.h` als `config.h` kopieren (macht `bauen.bat` automatisch).
3. Terminal flashen. Ohne WLAN-Daten öffnet es das Setup-WLAN „Plopp-Terminal-Setup“ (Passwort steht auf dem Display, Seite `http://192.168.4.1`). Dort WLAN eintragen.
4. In der Getränkekasse unter Server-Admin → Plopp-Terminal ein Terminal anlegen: Es erscheint ein **Kopplungscode** (15 Minuten gültig). Im Webinterface des Terminals unter „Mit Getränkekasse koppeln“ die Adresse der Getränkekasse und den Code eingeben. Der Geräteschlüssel wird dabei automatisch erzeugt und nur im Terminal gespeichert.
5. `bauen.bat`, dann `flashen.bat`.

## Eigener Plopp-Ton

Im Repo liegt ein selbst erzeugter Platzhalter-Ton (`getraenkekasse/assets/plopp.mp3`, frei nutzbar). Du kannst einen eigenen verwenden, ohne Repo-Dateien zu ändern:

1. Web-App: Eigene Datei als `getraenkekasse/assets/plopp-eigen.mp3` auf den Webspace legen. Sie hat Vorrang vor `plopp.mp3`, steht in der `.gitignore` und wird bei Updates nie überschrieben.
2. Terminal: `python terminal/tools/make_sample.py MeinPlopp.mp3` (braucht `ffmpeg`) erzeugt `plopp_sample_eigen.h` (ebenfalls in der `.gitignore`). Danach Firmware neu bauen.

Bitte nur Töne verwenden, deren Rechte du besitzt. Hinweis: Töne wie der „Flens-Plopp“ von der Webseite der Flensburger Brauerei sind nur für die private Nutzung erlaubt (Download: https://www.flens.de/flens-welt/downloads/toene/). Sie dürfen deshalb nicht in einem öffentlichen Repo liegen, aber jeder darf sie sich dort selbst für den privaten Gebrauch laden und nach obiger Anleitung einbinden.

## Sicherheit

`config.h`, `config.php`, Datenbanken und Schlüssel stehen in der `.gitignore` und dürfen nie eingecheckt werden.

## Lizenz

Eigener Code, Gehäuse und Dokumentation stehen unter der **[PolyForm Noncommercial License 1.0.0](LICENSE)**: Nutzen, Ändern und Weitergeben sind für **nicht kommerzielle** Zwecke erlaubt (u. a. privat, Vereine, Feuerwehren, Schulen, gemeinnützige Organisationen). Kommerzielle Nutzung ist nicht erlaubt. Das ist keine „Open-Source“-Lizenz im Sinne der OSI, sondern eine Lizenz mit offenem Quelltext.

Die Bibliotheken in `terminal/firmware/lib/` (Adafruit_PN532, MFRC522v2) behalten ihre eigenen Lizenzen (jeweils im Ordner). Weitere Bibliotheken lädt PlatformIO beim Bauen und sie gelten mit ihren Lizenzen.
