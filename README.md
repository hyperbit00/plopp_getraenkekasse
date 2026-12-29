# Plopp – Getränkekasse und Terminal

Bierliste/Getränkekasse als Web-App (PHP + SQLite, installierbar als PWA) und dazu das **Plopp-Terminal**:
ein ESP32-Touch-Terminal mit NFC-/RFID-Leser, an dem Striche per Chip gebucht werden.

![Plopp-Terminal](docs/img/fotos/terminal-front.jpg)

## Anleitung zum Nachbauen

Die Anleitung ist für Einsteiger geschrieben und führt von der Installation bis zum fertigen Terminal:

1. [**Getränkekasse installieren und benutzen**](docs/01-Getraenkekasse-installieren.md): Webspace, Installation, erste Schritte, Funktionen
2. [**Terminal bauen**](docs/02-Terminal-bauen.md): welche Chips, welche Module und welches Gehäuse (5 Versionen), Teileliste mit Einschmelzhülsen und Schrauben, Verkabelung mit Pin-Belegung, Zusammenbau
3. [**Terminal installieren und einrichten**](docs/03-Terminal-installieren.md): Web-Flasher, Update oder Komplett, Kopplung, Chips zuordnen, Fehlersuche

Dazu: der **[Web-Flasher](https://hyperbit00.github.io/plopp_getraenkekasse/)** (Terminal-Programm direkt aus dem Browser aufspielen), die gesamte Anleitung als **[PDF](https://hyperbit00.github.io/plopp_getraenkekasse/Plopp-Anleitung.pdf)** und die [Verkabelungsbilder](docs/VERKABELUNG.html).

## Aufbau

| Ordner | Inhalt |
|---|---|
| `getraenkekasse/` | Web-App (PHP 8, SQLite). Komplett auf einen Webspace hochladen. |
| `terminal/firmware/` | ESP32-Firmware (PlatformIO) |
| `terminal/case/` | 3D-Druck-Gehäuse: 5 Versionen in Unterordnern, Master-SCAD im Ordner |
| `terminal/API.md` | Schnittstelle Terminal ↔ Server |
| `docs/` | Anleitung (Teil 1 bis 3), [Handbuch](docs/HANDBUCH.md), [technische Doku](docs/ENTWICKLUNG.md), [Änderungsprotokoll](docs/CHANGELOG.md), Bilder, Web-Flasher-Seite |

## Kurzfassung

**Getränkekasse:** `getraenkekasse.zip` aus dem [neuesten Release](https://github.com/hyperbit00/plopp_getraenkekasse/releases/latest) auf den Webspace laden (PHP 8 mit `pdo_sqlite`, HTTPS), `config.example.php` als `config.php` kopieren, `install.php` aufrufen und den ersten Admin anlegen, danach `install.php` löschen. Genaue Schritte: [Teil 1](docs/01-Getraenkekasse-installieren.md).

**Terminal:** Version wählen (Chips: 13,56 MHz, 125 kHz oder beide), Gehäuse aus `terminal/case/` drucken, Module nach [Teil 2](docs/02-Terminal-bauen.md) verkabeln, mit dem [Web-Flasher](https://hyperbit00.github.io/plopp_getraenkekasse/) aufspielen, WLAN eintragen und per Code mit der Getränkekasse koppeln ([Teil 3](docs/03-Terminal-installieren.md)).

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
