# Gehäuse
Dateien: `plopp_terminal.scad` (parametrisch), `plopp_front.stl`, `plopp_lid.stl`, `plopp_trennwand.stl` (neu, nur mit RDM6300), `plopp_test.stl` (Passprobe, noch vom älteren Stand).
- Material PLA/PETG, 0,2 mm, Außenseite auf das Druckbett, keine Stützen nötig (USB-Ausschnitt oben offen).
- 6x M3-Einpressmutter (4 an der Platine, 2 an den Pfosten am NFC-Ende), 6x M3x10-12 Schrauben.
- ZUERST `plopp_test.stl` drucken (5 Min.): Lochbild und Fenster gegen die echte Platine halten. Maße in OpenSCAD im Fenster „Anpassung“ ändern (Gruppen 2 bis 4: Platine, Sichtfenster, USB; über jedem Wert steht eine Erklärung). Mit dem Feld „teil“ wählst du Gehäuse, Deckel, Passprobe oder die zusammengebaute Vorschau, dann F6 und als STL exportieren.
- NFC: Das PN532-Modul liegt neben dem Display direkt hinter der Frontwand (Antennenseite nach vorn), ein Ring in der Front markiert die Zone. Lesereichweite 2-4 cm.
- Kollisionstest in OpenSCAD: Platine, Display und PN532 kollidieren nicht mit dem Gehäuse; die Niederhalter-Stifte im Deckel enden 0,15 mm über dem PN532. Die Maße selbst sind nicht gemessen, daher die Passprobe.
- Lautsprecher (8 Ohm, Ø 22,8 x 6,6 mm): `lautsprecher = true` in der SCAD-Datei (Standard). Das Gehäuse ist dadurch etwa 170 mm lang. Der Lautsprecher liegt hinter dem NFC-Modul im Deckel-Ring (Schallöffnungen im Deckel, Kabelausschnitt zum NFC-Modul hin), drei Stifte in der Front halten ihn von vorn. Anschluss: Stecker SPEAK auf der Platine (JST 1,25, 2 Pin, Polung egal). Front UND Deckel neu drucken.

## RDM6300 (125 kHz) gestapelt hinter der Front (Standard, `rdm_anordnung = "stapel"`)
Getestet: Der RDM6300 liest zuverlässig, wenn seine Spule zwischen Frontteil und PN532-Platine liegt.
- Reihenfolge von vorn: Front, Spule (Ø/Dicke siehe SCAD, in einer Tasche), Trennwand 1 mm, PN532 (Antenne nach vorn), Deckel. Die Trennwand schützt die Spule vor Berührung mit dem PN532. Sie hat links eine Kerbe für die vorstehenden Lötstifte des PN532.
- Die Spule beginnt 9,8 mm hinter der PN532-Kante zum Display (`rdm_stift_zone`), weil dort die Stifte herausstehen.
- PN532 und Trennwand ruhen auf Konsolen an den Seitenwänden (3 mm Überhang über der Spule). Beim Druck reicht meist Brücken, sonst dünne Stützen nur an den Konsolen.
- Der Ring in der Front liegt mittig über beiden Antennen.
- Länge etwa 204 mm; die RDM6300-Platine selbst liegt hinten (x = 168 mm), die Spule wird über ihr 2-poliges Kabel (P2) verbunden.
- Druck: `plopp_front.stl`, `plopp_lid.stl`, `plopp_trennwand.stl` (Trennwand flach, 1 mm).
- Die alte Anordnung (eigenes Fach hinter dem Lautsprecher, etwa 68 mm länger) bleibt mit `rdm_anordnung = "hinten"` wählbar.
- Variante mit einer Platine (Aliexpress, Kombimodul) folgt als zweite Gehäuseversion, sobald die Platine da ist.
- Kollisionstest (Spule, PN532, Trennwand gegen Gehäuse und Deckel): 0 mm³ Überschneidung. Die Maße sind nicht gemessen, daher ruhig vorher die Passprobe drucken.
- Verkabelung: `docs/VERKABELUNG.html`.

## Variante Einzelplatine F02DC-TTL (13,56 MHz + 125 kHz auf einer Platine)
Platine 41 x 22 mm, Höhe mit Stecker 4,1 mm (gemessen). Sie liegt mit der flachen Seite (ohne Bauteile) an der Front, die Bauteile zeigen nach hinten.
- Dateien: `plopp_einzel_front.stl`, `plopp_einzel_lid.stl` (Länge etwa 170 mm, keine Trennwand nötig).
- Erzeugt mit: `openscad -D rdm=false -D nfc_laenge=41 -D nfc_breite=22 -D nfc_dicke=4.2 -D nfc_lotfrei=false` (je mit `teil=gehaeuse` und `teil=deckel`).
- Anschluss: rot VCC an 3V3, schwarz GND, grün TXD an IO27 (3,3-V-Version, kein Spannungsteiler).
- Die Firmware kann das Telegrammformat dieses Moduls noch nicht lesen (siehe Rohdaten-Test, folgt).
- Telegramm des Moduls (beobachtet, 9600 Baud): `02 LEN CMD TYP ID... XOR 03`, Beispiel `02 0A 02 36 00 2C DF 9F 52 03` (XOR ueber LEN bis letztes ID-Byte).
