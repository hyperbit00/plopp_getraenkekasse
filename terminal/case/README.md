# Gehäuse (5 Versionen)
Alle Versionen haben Platz für den Lautsprecher (8 Ohm, Ø 22,8 mm).

| Ordner | Version | Länge |
|---|---|---|
| `v1_pn532_3v3/` | 1: PN532-Modul (3,3 V, 13,56 MHz) | etwa 171 mm |
| `v2_rdm6300_5v/` | 2: RDM6300-Modul (5 V, 125 kHz) mit Spannungsteiler | etwa 194 mm |
| `v3_pn532_rdm6300_nebeneinander/` | 3: beide Module nebeneinander | etwa 239 mm |
| `v4_pn532_rdm6300_gestapelt/` | 4: beide Module, Spule des RDM6300 unter dem PN532 mit Trennwand | etwa 204 mm |
| `v5_f02dc_kombimodul/` | 5: nur das F02DC-TTL-Kombimodul (13,56 MHz und 125 kHz auf einer Platine) | etwa 170 mm |

In jedem Ordner liegen `plopp_front.stl` (Gehäuse), `plopp_lid.stl` (Deckel) und eine eigene SCAD-Datei `plopp_terminal_vN.scad`, die nur diese Version anpasst (bei Version 4 zusätzlich `plopp_trennwand.stl`).
Im Hauptordner liegt `plopp_terminal.scad` als **Master**: Dort wählst du im Feld „variante“ (Auswahlliste) die Platinenkonfiguration und im Feld „teil“ (Auswahlliste), was angezeigt oder als STL exportiert wird. Die Version-SCADs sind eigenständige Einzeldateien und lassen sich auch in MakerWorld hochladen. `plopp_test.stl` ist die Passprobe (Lochbild und Fenster, für alle Versionen gleich).

Die Dateien in den Unterordnern werden aus dem Master erzeugt: `python3 tools/build_varianten.py` (braucht OpenSCAD; optional Versionen angeben, z. B. `v4`). Nach jeder Änderung am Master neu ausführen.

## Gemeinsame Hinweise
- Material PLA/PETG, 0,2 mm, Außenseite auf das Druckbett, keine Stützen nötig (USB-Ausschnitt oben offen).
- 6x M3-Einpressmutter (4 an der Platine, 2 an den Pfosten am NFC-Ende), 6x M3x10-12 Schrauben.
- ZUERST `plopp_test.stl` (Passprobe) drucken (5 Min.): Lochbild und Fenster gegen die echte Platine halten. Maße in OpenSCAD im Fenster „Anpassung“ ändern (Gruppen 2 bis 4: Platine, Sichtfenster, USB; über jedem Wert steht eine Erklärung). Mit dem Feld „teil“ wählst du Gehäuse, Deckel, Passprobe oder die zusammengebaute Vorschau, dann F6 und als STL exportieren.
- NFC: Das PN532-Modul liegt neben dem Display direkt hinter der Frontwand (Antennenseite nach vorn), ein Ring in der Front markiert die Zone. Lesereichweite 2-4 cm.
- Kollisionstest in OpenSCAD: Platine, Display und PN532 kollidieren nicht mit dem Gehäuse; die Niederhalter-Stifte im Deckel enden 0,15 mm über dem PN532. Die Maße selbst sind nicht gemessen, daher die Passprobe.
- Lautsprecher (8 Ohm, Ø 22,8 x 6,6 mm): `lautsprecher = true` in der SCAD-Datei (Standard). Das Gehäuse ist dadurch etwa 170 mm lang. Der Lautsprecher liegt hinter dem NFC-Modul im Deckel-Ring (Schallöffnungen im Deckel, Kabelausschnitt zum NFC-Modul hin), drei Stifte in der Front halten ihn von vorn. Anschluss: Stecker SPEAK auf der Platine (JST 1,25, 2 Pin, Polung egal). Front UND Deckel neu drucken.

## Version 4: RDM6300 gestapelt hinter der Front
Getestet: Der RDM6300 liest zuverlässig, wenn seine Spule zwischen Frontteil und PN532-Platine liegt.
- Reihenfolge von vorn: Front, Spule (in einer Tasche), Trennwand 1 mm, PN532 (Antenne nach vorn), Deckel. Die Trennwand schützt die Spule vor Berührung mit dem PN532. Sie hat eine Kerbe für die vorstehenden Lötstifte des PN532.
- Die Spule beginnt 9,8 mm hinter der PN532-Kante zum Display (`rdm_stift_zone`), weil dort die Stifte herausstehen.
- PN532 und Trennwand ruhen auf Konsolen an den Seitenwänden (3 mm Überhang über der Spule). Beim Druck reicht meist Brücken, sonst dünne Stützen nur an den Konsolen.
- Der Ring in der Front liegt mittig über beiden Antennen. Kollisionstest (Spule, PN532, Trennwand gegen Gehäuse und Deckel): 0 mm³.
- Druck: Front, Deckel und `plopp_trennwand.stl` (flach, 1 mm).

## Version 2: nur RDM6300
Die Spule des RDM6300 liegt direkt hinter der Front an der Stelle des NFC-Moduls, die Platine hinter dem Lautsprecher. Verdrahtung: `docs/VERKABELUNG.html`.

## Version 5: F02DC-TTL-Kombimodul
Platine 41 x 22 mm, Höhe mit Stecker 4,1 mm (gemessen, Gehäuse mit 4,2 mm). Sie liegt mit der flachen Seite (ohne Bauteile) an der Front, die Bauteile zeigen nach hinten.
- Anschluss: rot VCC an 3V3, schwarz GND, grün TXD (D0/TX) an IO27. 3,3-V-Version, kein Spannungsteiler.
- Telegramm (9600 Baud): `02 LEN CMD ID... XOR 03`, Beispiel `02 0A 02 36 00 2C DF 9F 52 03` (125 kHz, ID 36002CDF9F), `02 09 01 3A 18 A6 B9 35 03` (Mifare, ID rückwärts, B9A6183A).

Sinnvolle Rückfrage-Punkte vor dem Druck: Maße der Module nachmessen, vorher die Passprobe drucken. Die Gehäuse dieser Versionen sind nicht alle gedruckt getestet.
