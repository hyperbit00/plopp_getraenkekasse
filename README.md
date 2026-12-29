# Plopp – Getränkekasse und Terminal

Bierliste/Getränkekasse als Web-App (PHP + SQLite, installierbar als PWA) und dazu das **Plopp-Terminal**:
ein ESP32-Touch-Terminal mit NFC-/RFID-Leser (13,56 MHz und 125 kHz), an dem Striche per Chip gebucht werden. Das Terminal ist optional.

![Plopp-Terminal](docs/img/fotos/terminal-front.jpg)

## Zwei Teile, ein Projekt

| Teil | Was es ist | Pflicht? |
|---|---|---|
| **Plopp-Getränkekasse** | Bierliste als Web-App (PHP + SQLite, installierbar als PWA): Striche, Verlauf, Kassenwart, Abrechnung, Freibier, Sicherungen, Updates per Klick. | **Ja.** Das ist die eigentliche Bierliste und läuft allein auf einem normalen Webspace. |
| **Plopp-Terminal** | ESP32 mit Touchdisplay und Chip-Leser (3D-gedrucktes Gehäuse): Chip auflegen, Strich ist gebucht. | **Nein.** Rein optional, für den Betrieb der Getränkekasse nicht erforderlich. Man kann es jederzeit später nachrüsten. |

Du kannst also zuerst nur die Getränkekasse installieren und das Terminal später (oder nie) bauen.

## Welche Platinen und Module werden gebraucht?

Die Getränkekasse braucht keine Hardware. Für das **Terminal** brauchst du immer die Display-Platine **ESP32-2432S028 („CYD“, 2,8 Zoll Touch)** und dazu je nach Chip-Art ein Lesemodul:

| Version | Chips | Lesemodul | Aufwand |
|---|---|---|---|
| **5 (empfohlen)** | **13,56 MHz und 125 kHz** | **F02DC-TTL** (3,3-V-Version), ein Modul für beide Chipsorten | 3 Leitungen, keine Widerstände, kleinstes Gehäuse (170 mm) |
| 1 | nur 13,56 MHz (Mifare, NFC) | PN532 (V3, rot) im UART-Modus | 4 Leitungen |
| 2 | nur 125 kHz (EM4100) | RDM6300 mit Spule | 5 V und Spannungsteiler (zwei Widerstände) |
| 3 | beide | PN532 und RDM6300 nebeneinander | zwei Module, langes Gehäuse (239 mm) |
| 4 | beide | PN532 und RDM6300 gestapelt, mit Trennwand | zwei Module, kompakter als Version 3 (204 mm) |

**Warum Version 5?** Das F02DC liest beide Chipsorten mit einer einzigen kleinen Platine und braucht nur drei Leitungen. Die Versionen 1 bis 4 gibt es für alle, die schon PN532 oder RDM6300 besitzen oder nur eine Chipsorte brauchen. Die Firmware ist für alle Versionen dieselbe und erkennt die angeschlossenen Module selbst. Alle Teile (auch Einschmelzhülsen, Schrauben, Lautsprecher) stehen in [Teil 2 der Anleitung](docs/02-Terminal-bauen.md).

## Anleitung zum Nachbauen

Die Anleitung ist für Einsteiger geschrieben und führt von der Installation bis zum fertigen Terminal:

1. [**Getränkekasse installieren und benutzen**](docs/01-Getraenkekasse-installieren.md): Webspace, Installation, erste Schritte, Funktionen
   - [**Bildanleitung mit Screenshots**](docs/01a-Getraenkekasse-Bildanleitung.md): jede Seite und jede Einstellung der Getränkekasse erklärt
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
