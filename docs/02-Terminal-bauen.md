# Teil 2: Das Plopp-Terminal bauen

Das Terminal ist ein kleines Gerät mit Touchdisplay und Chip-Leser. Mitglieder halten ihren Chip (Schlüsselanhänger oder Karte) davor, und der Strich ist gebucht. Es zeigt außerdem eine Namensliste zum Antippen, den Freibier-Stand und einen QR-Code zur Bierliste.

![Fertiges Terminal](img/fotos/terminal-front.jpg)

Alle Teile der Anleitung: [1 Getränkekasse](01-Getraenkekasse-installieren.md) · [1b Bildanleitung](01a-Getraenkekasse-Bildanleitung.md) · **2 Terminal bauen** · [3 Terminal installieren](03-Terminal-installieren.md)

Das Terminal braucht eine laufende Getränkekasse (Teil 1) und WLAN am Aufstellort.

## Schritt 1: Welche Chips sollen gelesen werden?

Das ist die wichtigste Entscheidung, denn danach richten sich Modul und Gehäuse. Es gibt zwei Chip-Familien, die sich nicht untereinander lesen lassen:

| Familie | Aussehen | Was du dazu kennst |
|---|---|---|
| **13,56 MHz** | Karten und Schlüsselanhänger, meist blau oder weiß | „NFC“, Mifare Classic, Mifare Ultralight, NTAG |
| **125 kHz** | einfache Schlüsselanhänger und Karten | „ID-Chips“, EM4100 |

Frage dich: Welche Chips haben die Leute schon, oder welche kaufe ich neu? Neu gekaufte Chips sind fast immer 13,56 MHz (Mifare Classic). Alte Zutrittschips (Schlüsselanhänger) sind oft 125 kHz.

**Nicht geeignet** sind Handys und Karten, die bei jedem Lesen eine andere Kennung melden (zum Beispiel Bezahlkarten im Handy). Gelesen wird nur die **Kennung** des Chips (UID), nicht der Inhalt.

Ehrlicher Hinweis zur Sicherheit: Kennungen lassen sich mit passenden Geräten kopieren. Das Terminal ist für eine Vereins-Bierliste gedacht, nicht für Zutrittskontrolle oder Zahlungen.

### Welche Version baue ich?

Daran richten sich Modul und Gehäuse aus (Ordner in `terminal/case/`):

| Version | Liest | Module | Gehäuse | Wann sinnvoll |
|---|---|---|---|---|
| **5** | beide | 1 Kombimodul F02DC-TTL | `v5_f02dc_kombimodul/`, etwa 170 mm lang | **Empfehlung für den Neubau**, weil ein einziges Modul beide Chipsorten (13,56 MHz und 125 kHz) liest. Eine kleine Platine, nur 3 Leitungen, keine Widerstände. |
| **1** | nur 13,56 MHz | PN532 (rotes NFC-Modul V3) | `v1_pn532_3v3/`, etwa 171 mm | Wenn nur 13,56-MHz-Chips im Einsatz sind und du das Modul schon hast. |
| **2** | nur 125 kHz | RDM6300 mit Spule | `v2_rdm6300_5v/`, etwa 194 mm | Wenn nur alte 125-kHz-Chips im Einsatz sind. Braucht 5 V und einen Spannungsteiler. |
| **3** | beide | PN532 und RDM6300 nebeneinander | `v3_pn532_rdm6300_nebeneinander/`, etwa 239 mm | Beide Frequenzen, wenn du beide Module schon hast. Langes Gehäuse. |
| **4** | beide | PN532 und RDM6300, die Spule liegt vor dem PN532 | `v4_pn532_rdm6300_gestapelt/`, etwa 204 mm | Beide Frequenzen mit den Einzelmodulen, aber kompakter als Version 3. Mit Trennwand. |

Kurz: **Nur eine Frequenz** → Version 1 oder 2. **Beide Frequenzen** → **Version 5** (empfohlen: ein Modul liest beide Chipsorten, am einfachsten) oder 4 und 3, wenn du schon zwei Einzelmodule hast.

Stand der Erprobung: Die Elektronik aller Varianten ist am echten Gerät getestet (PN532, RDM6300 gestapelt, F02DC). Die Gehäuse der Versionen 2 und 3 sind gerechnet und auf Fehler geprüft, aber nicht gedruckt. Drucke bei jeder Version zuerst die Passprobe (siehe unten).

Die Firmware ist für alle Versionen **dieselbe**. Sie erkennt automatisch, welche Module angeschlossen sind.

![Alle bisher verwendeten Module im Überblick](img/fotos/uebersicht-alle-module.jpg)

Auf dem Foto von oben nach unten: RDM6300 mit Spule (125 kHz), PN532 mit Dupont-Stecker (13,56 MHz), die CYD-Platine und rechts daneben das F02DC-Kombimodul.

## Schritt 2: Teileliste

### Immer nötig

| Teil | Hinweis |
|---|---|
| **ESP32-2432S028 („CYD“)** | 2,8-Zoll-Touchdisplay mit eingebautem ESP32, 320 x 240 Pixel, Touch resistiv. Gibt es mit Micro-USB und USB-C. Bitte das Modell mit Display-Größe 2,8 Zoll nehmen. Oft liegt ein kurzes Kabel mit 4-poligem 1,25-mm-Stecker bei. |
| **USB-Datenkabel** | Zum Flashen **und** für den Strom. Ein reines Ladekabel funktioniert nicht zum Flashen. |
| **USB-Netzteil 5 V** | 1 A reicht. |
| **6 Einschmelzhülsen M3** | Gewindehülsen aus Messing zum Einschmelzen in Kunststoff („Heat-Set Inserts“). Loch im Gehäuse: 4,2 mm Durchmesser, 5,5 mm tief. Passend sind Hülsen mit etwa 4,6 mm Außendurchmesser und 5 bis 5,7 mm Länge. |
| **6 Schrauben M3 x 10 bis 12** | Zylinder- oder Linsenkopf, der Kopf versenkt sich in einer Senkung von 6,2 mm. |
| **Filament** | PLA oder PETG. |
| **Kabel** | Dupont-Litzen oder dünne Litze, für das Modul 3 bis 4 Leitungen. |
| **Werkzeug** | Lötkolben (zum Einschmelzen der Hülsen und zum Löten), kleiner Schraubendreher. |
| **Lautsprecher (optional)** | 8 Ohm, Ø 22 bis 23 mm, bis 6,6 mm dick, mit 2-poligem Stecker 1,25 mm (JST), passend zur Buchse „SPEAK“ der Platine. Das Gehäuse hat immer Platz dafür. Ohne Lautsprecher bleibt das Terminal stumm, alles andere geht. |
| **Chips** | Mifare Classic 1K Schlüsselanhänger (13,56 MHz) und/oder EM4100-Anhänger (125 kHz), je nach Version. |

### Zusätzlich je Version

| Version | Zusätzlich |
|---|---|
| 1 | **PN532 NFC-Modul V3** (rote Platine, mit DIP-Schaltern für I²C, SPI, UART). 4 Leitungen. |
| 2 | **RDM6300** mit Antennenspule, **ein Widerstand 1 kΩ und einer 2 kΩ** (zum Beispiel 1 kΩ und 2,2 kΩ gehen auch), 4 Leitungen. |
| 3 und 4 | PN532 **und** RDM6300 samt Widerständen wie oben. Version 4 zusätzlich die gedruckte Trennwand. |
| 5 | **F02DC-TTL-Kombimodul in der 3,3-V-Version** (Aufdruck „DC3-3VTTL-F02DC“, 13,56 MHz und 125 kHz, UART-TTL). 3 Leitungen. |

**Achtung beim F02DC:** Es gibt Varianten für 3,3 V und 5 V sowie mit Wiegand oder UART. Gebraucht wird **3,3 V UART TTL**. Eine 5-V-Version am 3,3-V-Anschluss geht nicht.

![F02DC-TTL: Rückseite mit Beschriftung](img/fotos/f02dc-rueckseite.jpg)

Die Platine ist 41 x 22 mm groß und mit Stecker 4,1 mm hoch.

## Schritt 3: Gehäuse drucken

Im Ordner `terminal/case/` gibt es für jede Version einen Ordner mit fertigen Dateien:

- `plopp_front.stl`: Gehäuse mit Sichtfenster
- `plopp_lid.stl`: Deckel
- Version 4 zusätzlich `plopp_trennwand.stl`
- `plopp_terminal_vN.scad`: dieselbe Konstruktion zum Anpassen

![Gehäuse Version 5 von innen](img/gehaeuse/v5.png)

**Druckeinstellungen:** PLA oder PETG, 0,2 mm Schichthöhe, Außenseite (Front) auf das Druckbett, keine Stützen nötig. Beim Gehäuse von Version 4 reichen die Brücken meist, sonst dünne Stützen nur an den Auflagen.

### Erst die Passprobe

Bevor du Stunden druckst: `terminal/case/plopp_test.stl` drucken (etwa 5 Minuten). Das ist ein kleines Plättchen mit Lochbild und Sichtfenster. Halte es an deine Platine. Passt es nicht, ändere Maße im Anpassungsfenster (siehe unten). Platinen unterscheiden sich leicht von Hersteller zu Hersteller.

### Maße anpassen (optional)

Die Datei `terminal/case/plopp_terminal.scad` ist die **Master-Datei**. Sie öffnest du in [OpenSCAD](https://openscad.org) (kostenlos) oder lädst sie in einen Online-Anpasser wie MakerWorld Parametric. Im Fenster „Anpassung“ gibt es zwei Auswahllisten:

1. **variante:** die Platinen-Konfiguration (Version 1 bis 5, mit den Modulnamen).
2. **teil:** was erzeugt wird: Vorschau zusammengebaut, Gehäuse, Deckel, Trennwand (nur Version 4) oder Passprobe.

Darunter stehen alle Maße in Gruppen (Display-Platine, Sichtfenster, USB, Module, Schrauben, Wände, Lautsprecher) mit einer Erklärung über jedem Wert. Nach einer Änderung F6 drücken und als STL exportieren. Die Einzel-SCAD in den Versionsordnern ist dieselbe Datei, nur mit festgelegter Version.

## Schritt 4: Einschmelzhülsen setzen

Die sechs Hülsen kommen in die Löcher von vier Ecken der Platine und zwei Säulen am Modulende der Front. So geht es:

1. Lötkolben auf etwa 200 bis 230 °C stellen (PLA) oder etwas höher (PETG). Spitze mit passendem Aufsatz oder die normale Spitze nehmen.
2. Hülse mit der Spitze aufnehmen und **senkrecht** über das Loch setzen.
3. Langsam und gerade eindrücken, bis die Hülse bündig mit der Oberfläche ist. Nicht kippen.
4. Kolben wegnehmen und ruhig abkühlen lassen, ohne die Hülse zu bewegen.
5. Zur Probe eine Schraube eindrehen. Sitzt die Hülse schief, noch einmal kurz erwärmen und gerade drücken.

Wird das Loch zu eng oder zu weit, ändere im Anpassungsfenster `mutter_durchmesser` (Standard 4,2 mm; je nach Drucker 4,0 bis 4,4 mm).

## Schritt 5: Verkabeln

Bevor du das Gehäuse schließt, verkabelst du die Module. Sicherheitshalber **ohne** angeschlossenes USB-Kabel verbinden.

### Die Anschlüsse der CYD-Platine

Auf der Platine sitzen kleine weiße Buchsen (1,25 mm Raster). Diese werden gebraucht:

| Buchse | Pins (in dieser Reihenfolge) | Wofür |
|---|---|---|
| **CN1** (4-polig, unten links) | 3V3, IO27, IO22, GND | Chip-Module (PN532 und F02DC), Spannung 3,3 V |
| **P3** (4-polig, darunter) | IO21, IO22, IO35, GND | RDM6300-Signal an **IO35** (nur Eingang) |
| **Serial** (4-polig, oben rechts) | VIN, TX, RX, GND | **5 V (VIN)** für den RDM6300, wenn du ihn nutzt |
| **SPEAK** (2-polig) | Lautsprecher, Polung egal | Lautsprecher |

![CN1 und P3 mit Beschriftung](img/fotos/cyd-stecker-cn1-p3.jpg) ![Serial-Buchse mit VIN, TX, RX, GND](img/fotos/cyd-stecker-serial.jpg)

Die Beschriftung der Pins steht gespiegelt neben den Buchsen. **Richte dich immer nach der Beschriftung, nicht nach den Kabelfarben.** Kabelfarben sind nicht genormt.

![Anschlüsse am CYD](img/fotos/cyd-anschluesse.jpg)

### Version 5: F02DC-TTL (3 Leitungen)

![F02DC anschließen](img/f02dc-uart.svg)

| F02DC (Stecker) | CYD CN1 | Kabelfarbe im Beispiel |
|---|---|---|
| VCC | 3V3 | rot |
| GND | GND | schwarz |
| D0 / TX | IO27 | grün |
| NC, D1 | nicht anschließen | |

![F02DC am CYD angeschlossen](img/fotos/f02dc-angeschlossen.jpg)

Hintergrund: Das Modul sendet die gelesene Kennung als kleines Datenpaket mit 9600 Baud (Start 02, Länge, Typ, Kennung, Prüfsumme, Ende 03). Typ 01 ist ein 13,56-MHz-Chip (die Kennung kommt rückwärts und wird von der Firmware gedreht, damit sie zum PN532 passt), Typ 02 ein 125-kHz-Chip. Das Modul piept selbst beim Lesen, das ist normal.

### Version 1, 3, 4: PN532 (UART-Modus)

![PN532 anschließen](img/pn532-uart.svg)

1. **DIP-Schalter beide auf 0** (UART). Das ist wichtig, sonst meldet sich das Modul nicht.
2. Vier Leitungen an die Pads/Stifte „VCC, GND, SDA, SCL“ der Platine anschließen. Im UART-Modus tragen die Pads SDA und SCL die Signale **TXD** und **RXD**.

| PN532 | CYD CN1 | Kabelfarbe im Beispiel |
|---|---|---|
| VCC | 3V3 | orange/rot |
| GND | GND | schwarz |
| SDA-Pad (TXD) | IO27 | blau |
| SCL-Pad (RXD) | IO22 | gelb/grün |

![PN532 mit angeschlossenem Stecker](img/fotos/pn532-uart-kabel.jpg)

Die weiße Antennenseite zeigt später **zur Front**. Das Modul wird 3,3-V-tauglich versorgt (3V3), nicht mit 5 V.

### Version 2, 3, 4: RDM6300 (125 kHz) mit Spannungsteiler

Das Modul läuft mit **5 V** und sendet mit **5 V** Pegel. Der ESP32 verträgt am Eingang nur 3,3 V. Darum kommt ein **Spannungsteiler** zwischen Modul und ESP32:

![RDM6300 anschließen](img/rdm6300-anschluss.svg)

| RDM6300 | Wohin |
|---|---|
| Pin 1 (TX) | über den Spannungsteiler an **IO35** (Buchse P3) |
| Pin 4 (GND) | GND |
| Pin 5 (+5 V) | **VIN** der Buchse „Serial“ (5 V vom USB) |
| P2 (2-polig) | Antennenspule |
| Pin 2, Pin 3, P3 | frei lassen |

Spannungsteiler: Vom Modul-TX **1 kΩ in Reihe** zum Abgriff, vom Abgriff **2 kΩ nach GND**; der Abgriff geht an IO35. Das Verhältnis 1 : 2 genügt (ein Wert von 1,5 kΩ statt 2 kΩ ergäbe 3,0 V, ein Wert von 2,2 kΩ etwa 3,4 V; beides geht).

Der Pin 1 liegt an dem Ende der Stiftleiste, das dem 3-poligen P3 des Moduls am nächsten ist.

![RDM6300 mit Spule](img/fotos/rdm6300-mit-spule.jpg)

### Lautsprecher

Den 2-poligen Stecker in die Buchse **SPEAK** stecken (Polung egal). Die Töne lassen sich in den Einstellungen abschalten.

## Schritt 6: Einbauen

![CYD im offenen Gehäuse](img/fotos/cyd-im-gehaeuse.jpg)

1. Das **Chip-Modul** an die Frontwand neben dem Display setzen, die **Antenne zur Front** (PN532: weiße Antennenseite; F02DC: die glatte Seite ohne Bauteile). Ein Ring in der Front zeigt, wo der Chip liegen soll. Die Lesereichweite beträgt etwa 2 bis 4 cm.
2. Bei **Version 4**: erst Spule in die Tasche, darüber die Trennwand, dann das PN532.
3. **Kabel** an die Buchsen stecken (siehe oben).
4. **Lautsprecher** in den Ring im Deckel; die drei Stifte der Front halten ihn.
5. **CYD-Platine** einsetzen: Display zeigt in das Sichtfenster, der USB-Anschluss liegt im Ausschnitt oben.
6. **Deckel** aufsetzen und mit den **sechs M3-Schrauben** festschrauben. Die kleinen Stifte im Deckel drücken die Platine und das Modul leicht an.

Vor dem endgültigen Schließen einmal Strom anschließen und testen (Teil 3).

## Welche Chips lesen die Module?

| Modul | Liest | Hinweise |
|---|---|---|
| PN532 | 13,56 MHz: Mifare Classic, Mifare Ultralight, NTAG (ISO 14443 A) | getestet mit Mifare Classic 1K (4-Byte-Kennung) |
| RDM6300 | 125 kHz: EM4100 | Kennung 10 Hexzeichen, zum Beispiel `36002CDF9F` |
| F02DC-TTL | beide | wie PN532 und RDM6300 zusammen; die Firmware gibt die Kennungen im selben Format aus wie die Einzelmodule |

**Getestet:** Ein Mifare-Classic-1K-Chip, der mit PN532 und RDM6300 zugeordnet wurde, wird am F02DC ohne Neuzuordnung erkannt und bucht normal. Bestehende 13,56-MHz-Chips bleiben also beim Umstieg auf Version 5 nutzbar. Bei 125-kHz-Chips ist das Kennungsformat gleich ausgelegt wie beim RDM6300, aber nicht mit einem Altchip einzeln geprüft.

Beim ersten Auflegen eines **unbekannten** Chips zeigt das Terminal „Chip unbekannt“, und die Kennung erscheint in der Getränkekasse. Dort ordnet der Kassenwart sie einer Person zu (Menü → Bekannte NFC-Chips oder Chip-Zuordnung). Eine Person kann mehrere Chips haben, ein Chip auch mehrere Personen (zum Beispiel Vereins-Chip).

**Weiter mit** [Teil 3: Terminal installieren und einrichten](03-Terminal-installieren.md).
