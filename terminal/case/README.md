# Gehäuse
Dateien: `plopp_terminal.scad` (parametrisch), `plopp_front.stl`, `plopp_lid.stl`, `plopp_test.stl`.
- Material PLA/PETG, 0,2 mm, Außenseite auf das Druckbett, keine Stützen nötig (USB-Ausschnitt oben offen).
- 6x M3-Einpressmutter (4 an der Platine, 2 an den Pfosten am NFC-Ende), 6x M3x10-12 Schrauben.
- ZUERST `plopp_test.stl` drucken (5 Min.): Lochbild und Fenster gegen die echte Platine halten. Maße in OpenSCAD im Fenster „Anpassung“ ändern (Gruppen 2 bis 4: Platine, Sichtfenster, USB; über jedem Wert steht eine Erklärung). Mit dem Feld „teil“ wählst du Gehäuse, Deckel, Passprobe oder die zusammengebaute Vorschau, dann F6 und als STL exportieren.
- NFC: Das PN532-Modul liegt neben dem Display direkt hinter der Frontwand (Antennenseite nach vorn), ein Ring in der Front markiert die Zone. Lesereichweite 2-4 cm.
- Kollisionstest in OpenSCAD: Platine, Display und PN532 kollidieren nicht mit dem Gehäuse; die Niederhalter-Stifte im Deckel enden 0,15 mm über dem PN532. Die Maße selbst sind nicht gemessen, daher die Passprobe.
- Lautsprecher (8 Ohm, Ø 22,8 x 6,6 mm): `lautsprecher = true` in der SCAD-Datei (Standard). Das Gehäuse ist dadurch etwa 170 mm lang. Der Lautsprecher liegt hinter dem NFC-Modul im Deckel-Ring (Schallöffnungen im Deckel, Kabelausschnitt zum NFC-Modul hin), drei Stifte in der Front halten ihn von vorn. Anschluss: Stecker SPEAK auf der Platine (JST 1,25, 2 Pin, Polung egal). Front UND Deckel neu drucken.
