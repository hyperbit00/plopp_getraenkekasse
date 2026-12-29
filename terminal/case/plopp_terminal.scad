// Plopp-Terminal Gehäuse – ESP32-2432S028 ("CYD", 2,8") + Lesemodul (5 Varianten, oben im Auswahlfeld wählbar)
// Bambu Lab P2S, PLA/PETG, 0,2 mm Schicht. 6x M3-Einpressmutter (Einschmelzmutter) + 6x M3x12 Schraube.
// Alle Maße in Millimeter. In der OpenSCAD-Anpassung (Customizer) steht über jedem Wert eine Erklärung.

/* [1 Platinen-Konfiguration] */
// Welche Lesemodule sind eingebaut? Jede Version hat Platz für den Lautsprecher.
variante = "v5"; // [v1:Version 1 - PN532 Modul 3.3V, v2:Version 2 - RDM6300 Modul 5V mit Spannungsteiler, v3:Version 3 - PN532 und RDM6300 nebeneinander, v4:Version 4 - PN532 und RDM6300 gestapelt mit Trennwand, v5:Version 5 - F02DC-TTL Kombimodul]

/* [2 Welches Teil?] */
// Teil zum Anzeigen bzw. Exportieren (F6, dann STL). Gehäuse und Deckel einzeln drucken, beide mit der Außenseite auf das Druckbett.
teil = "alle"; // [alle:Vorschau zusammengebaut - nicht zum Drucken, gehaeuse:Gehäuse - Front mit Sichtfenster und Wänden, deckel:Deckel - Rückseite, trennwand:Trennwand - nur Version 4 (zwischen Spule und PN532), passprobe:Passprobe - 5 Minuten Druck für Lochbild und Fenster]

/* [3 Display-Platine – bitte mit dem Messschieber prüfen] */
// Länge der Display-Platine
platine_laenge = 87.0;
// Breite der Display-Platine
platine_breite = 50.0;
// Dicke der Platine (ohne Bauteile)
platine_dicke = 1.6;
// Abstand der Befestigungslöcher in Längsrichtung (Mitte zu Mitte)
loch_abstand_laenge = 79.0;
// Abstand der Befestigungslöcher in Querrichtung (Mitte zu Mitte)
loch_abstand_breite = 42.0;
// Höhe des Displays über der Platinen-Vorderseite (gemessen: 3,95 mm von Displayoberfläche bis Gehäuseoberseite = 2,4 Front + 0,3 Luft + 3,25)
display_hoehe = 3.25;
// Höhe der höchsten Bauteile auf der Platinen-Rückseite (ESP32, USB, SD-Slot, Stecker)
bauteile_hoehe = 6;

/* [4 Sichtfenster] */
// Länge des Fensters (sichtbare Display-Fläche ist 57,6 mm)
fenster_laenge = 59.6;
// Breite des Fensters (sichtbare Display-Fläche ist 43,2 mm)
fenster_breite = 45.0;
// Fenster in Längsrichtung verschieben (+ / -)
fenster_versatz_laenge = 2.2;
// Fenster in Querrichtung verschieben (+ / -)
fenster_versatz_breite = 0;

// Fase (45 Grad) außen um das Fenster: Tiefe in mm (0 = keine). Das Display wirkt eingelassen und sitzt näher an der Oberfläche; ohne Stützen druckbar.
einlass_tiefe = 1.4;

/* [5 USB-Ausschnitt] */
// Breite des USB-Ausschnitts (deckt USB-C und Micro-USB ab)
usb_breite = 30.0;
// USB-Ausschnitt in Querrichtung verschieben (+ / -)
usb_versatz = 0;
// Unterkante des Ausschnitts, bezogen auf die Platinen-Rückseite (negativ = tiefer)
usb_unterkante = -2.5;

/* [6 NFC-Modul PN532 - Versionen 1 3 4] */
// Länge des NFC-Moduls
nfc_laenge = 42.0;
// Breite des NFC-Moduls
nfc_breite = 40.0;
// Dicke der NFC-Platine
nfc_dicke = 1.2;
// Stifte im Deckel, die das NFC-Modul leicht an die Front drücken
nfc_andruckstifte = true;

/* [7 Schrauben und Einpressmuttern] */
// Loch für die M3-Einpressmutter (ggf. 4,0 bis 4,4 je nach Drucker)
mutter_durchmesser = 4.2;
// Tiefe des Lochs für die Einpressmutter
mutter_tiefe = 5.5;
// Durchgangsloch für die M3-Schraube im Deckel
schraube_durchmesser = 3.4;
// Senkung für den Schraubenkopf im Deckel
senkung_durchmesser = 6.2;

/* [8 Wände und Passung – nur ändern, wenn nötig] */
// Wandstärke seitlich
wand = 2.4;
// Dicke der Front (Wand vor dem Display)
front_dicke = 2.4;
// Dicke des Deckels
deckel_dicke = 3.2;
// Luft zwischen Display und Frontinnenseite. 0,8 mm statt 0,3: so drückt die Front nicht auf den Rand des Touch-Glases (sonst Fehleingaben, besonders bei fest angezogenen Schrauben)
luft_display = 0.8;
// Spiel zwischen Bauteilen und Gehäusewand (rundherum)
spiel = 0.4;
// Abstand zwischen Display-Platine und NFC-Modul
abstand_mitte = 3;
// Platz hinter dem NFC-Modul für die beiden Schraubsäulen
saeulen_zone = 9;
// Höhe der Aufnahme der beiden hinteren Schrauben im Deckel
deckel_dom_hoehe = 6.4;
// Höhe der Dichtfeder zwischen Gehäuse und Deckel
feder_hoehe = 1.5;
// Breite der Dichtfeder
feder_breite = 1.2;

/* [9 Lautsprecher (8 Ohm, am Anschluss SPEAK der Platine)] */
// Lautsprecher einbauen (verlängert das Gehäuse hinter dem NFC-Modul)
lautsprecher = true;
// Durchmesser des Lautsprechers
ls_d = 22.8;
// Dicke des Lautsprechers
ls_h = 6.6;
// Abstand zwischen NFC-Modul und Lautsprecher (Metall hinter der Antenne mindert die Reichweite)
ls_abstand_nfc = 6;
// Rand zwischen Lautsprecher und Gehäuseende
ls_rand = 4;
// Spiel rund um den Lautsprecher
ls_spiel = 0.3;

/* [10 RDM6300 - Versionen 2 3 4] */
// Dicke der Trennwand zwischen Spule und PN532 (Berührschutz der Antenne, gedruckt aus PLA/PETG)
trenn_d = 1.0;
// Abstand der Spule von der PN532-Kante zur Display-Platine (dort stehen die Lötstifte des PN532 nach vorn heraus)
rdm_stift_zone = 9.8;
// Spule: Länge entlang der Gehäusebreite, Breite entlang der Gehäuselänge, Dicke
rdm_spule_l = 46;
rdm_spule_b = 32;
rdm_spule_d = 3;
// Platine: lange Seite quer zum Gehäuse, kurze Seite entlang der Gehäuselänge, Bauhöhe
rdm_platine_l = 38.5;
rdm_platine_b = 19;
rdm_platine_h = 9;
// Abstand zwischen Lautsprecherzone und Spule
rdm_abstand = 2;
// Abstand zwischen Spule und Platine
rdm_zwischen = 3;
// Restzone hinter der Platine für die Schraubsäulen
rdm_ende = 11;

// RDM-Platine liegt mit der Beschriftung nach oben, die 5-polige Leiste zeigt zur Display-Seite
// Tiefe der Aussparung unter den Stiftleisten und Höhe der Stützen auf der Gegenseite
rdm_lot_tiefe = 1.4;

/* [11 Lötstifte PN532 - Versionen 1 3 4] */
// Aussparung im Boden unter den Lötstiften des NFC-Moduls
nfc_lotfrei = true;
// Tiefe der Aussparung
nfc_lot_tiefe = 1.2;

/* [12 F02DC-TTL Kombimodul - Version 5] */
// Länge der Platine (gemessen)
f02_laenge = 41.0;
// Breite der Platine (gemessen)
f02_breite = 22.0;
// Gesamthöhe mit Stecker (gemessen 4,1 mm plus 0,1 mm Spiel)
f02_dicke = 4.2;

/* [Hidden] */
$fn = 48;  eps = 0.01;

/* ---- Konstruktion (nicht verändern) ---- */
/* ---- Abgeleitete Größen aus der gewählten Variante ---- */
rdm = variante == "v2" || variante == "v3" || variante == "v4";               // RDM6300 eingebaut
nur_rdm = variante == "v2";                                                     // nur RDM6300: seine Spule liegt an der Stelle des NFC-Moduls
stapel = variante == "v4";                                                      // Spule unter dem PN532, mit Trennwand
NL = variante == "v5" ? f02_laenge : nur_rdm ? rdm_spule_b : nfc_laenge;       // Maße des Moduls hinter der Front (Länge, Breite, Dicke)
NB = variante == "v5" ? f02_breite : nur_rdm ? rdm_spule_l : nfc_breite;
ND = variante == "v5" ? f02_dicke  : nur_rdm ? rdm_spule_d : nfc_dicke;

cav = luft_display + display_hoehe + platine_dicke + bauteile_hoehe;
H   = front_dicke + cav;
zone = lautsprecher ? ls_abstand_nfc + ls_d + ls_rand : saeulen_zone;
L_alt = spiel + platine_laenge + spiel + abstand_mitte + NL + spiel + zone;
rdm_x0 = L_alt + rdm_abstand;                       // Beginn der Spule (nur Anordnung "hinten")
rdm_x1 = (stapel || nur_rdm) ? L_alt + rdm_abstand : rdm_x0 + rdm_spule_b + 2*spiel + rdm_zwischen;  // Beginn der Platine
rdm_zone = !rdm ? 0 : (stapel || nur_rdm) ? rdm_abstand + rdm_platine_b + 2*spiel + rdm_ende
                            : rdm_abstand + rdm_spule_b + 2*spiel + rdm_zwischen + rdm_platine_b + 2*spiel + rdm_ende;
L_in = L_alt + rdm_zone;
W_in = platine_breite + 2*spiel;
L_out = L_in + 2*wand;  W_out = W_in + 2*wand;
nfc_x = spiel + platine_laenge + spiel + abstand_mitte;
// Anordnung "stapel": Höhen von unten (Innenseite der Front) nach oben: Spule, Luft, Trennwand, Luft, PN532
sp_oben  = front_dicke + rdm_spule_d + 0.4;            // Oberkante der Spule (mit Spiel)
tw_unten = sp_oben;                                     // Trennwand liegt auf der Spule
tw_oben  = tw_unten + trenn_d + 0.1;
nfc_z    = stapel ? tw_oben : front_dicke;              // Unterkante (Antennenseite) des PN532
rdm_sp_x0 = nfc_x + rdm_stift_zone;                     // Beginn der Spule (Stapel)
sp_l = rdm_spule_l + 2*spiel;  sp_b = rdm_spule_b + 2*spiel;
nfc_y = (W_in - NB)/2;
hx0  = spiel + (platine_laenge - loch_abstand_laenge)/2;
hole_pts = [[hx0, W_in/2 - loch_abstand_breite/2], [hx0 + loch_abstand_laenge, W_in/2 - loch_abstand_breite/2],
            [hx0, W_in/2 + loch_abstand_breite/2], [hx0 + loch_abstand_laenge, W_in/2 + loch_abstand_breite/2]];
post_pts = rdm ? [[L_alt - 4.5, 4.5], [L_alt - 4.5, W_in - 4.5], [L_in - 4.5, 4.5], [L_in - 4.5, W_in - 4.5]]
               : [[L_in - 4.5, 4.5], [L_in - 4.5, W_in - 4.5]];
ls_x = nfc_x + NL + spiel + ls_abstand_nfc + ls_d/2;
ls_y = W_in/2;

module pn_clips() {
  clip_h = ND + 1.0;
  translate([0, 0, front_dicke - eps]) linear_extrude(clip_h + eps)
    intersection() {
      difference() {
        translate([nfc_x - 1.7, nfc_y - 1.7]) square([NL + 3.4, NB + 3.4]);
        translate([nfc_x - 0.3, nfc_y - 0.3]) square([NL + 0.6, NB + 0.6]);
      }
      union() {
        for (cx = [nfc_x - 2, nfc_x + NL - 6], cy = [nfc_y - 2, nfc_y + NB - 6])
          translate([cx, cy]) square(8);
      }
    }
}

module pn_konsolen() {   // Anordnung "stapel": PN532 und Trennwand werden von Konsolen an den Seitenwänden gehalten (über der Spule, 3 mm Überhang)
  yc = W_in/2;
  zb = sp_oben;  zt = nfc_z + ND + 1.0;
  ycol = yc - sp_l/2 - 0.4;                     // Säule neben der Spule (zwischen Wand und Spule)
  for (sy = [-1, 1], xs = [nfc_x - 2, nfc_x + NL - 6]) {
    yw = sy < 0 ? 0 : W_in;                      // Innenseite der Seitenwand
    ye = sy < 0 ? nfc_y - 0.3 : nfc_y + NB + 0.3;   // Kante des PN532 (+ Spiel)
    yS = yc + sy * (yc - ycol);                  // Säule endet hier
    translate([xs, min(yw, yS), front_dicke - eps]) cube([8, abs(yS - yw), zt - front_dicke + eps]);   // Säule bis oben
    translate([xs, min(yS, ye), zb]) cube([8, abs(ye - yS), zt - zb]);                                  // Konsole über der Spule
  }
}
module trennwand() {
  difference() {
    translate([0.1, 0.1, 0]) cube([NL - 0.2, NB - 0.2, trenn_d]);
    // Aussparung für die nach vorn stehenden Lötstifte des PN532
    translate([-1, 6, -1]) cube([rdm_stift_zone - 0.8 + 1, NB - 12, trenn_d + 2]);
  }
}

module rdm_halter() {   // Eckhalter AUSSEN um Spule und Platine des RDM6300 (wie beim PN532)
  yc = W_in/2;
  module tasche(x0, sx, sy, h) {
    y0 = yc - sy/2;
    translate([0, 0, front_dicke - eps]) linear_extrude(h + eps)
      intersection() {
        difference() {
          translate([x0 - 1.7, y0 - 1.7]) square([sx + 3.4, sy + 3.4]);
          translate([x0, y0]) square([sx, sy]);
        }
        union() for (cx = [x0 - 2, x0 + sx - 6], cy = [y0 - 2, y0 + sy - 6]) translate([cx, cy]) square(8);
      }
  }
  if (stapel) tasche(rdm_sp_x0, sp_b, sp_l, rdm_spule_d + 0.3);   // bleibt unter der Trennwand
  else if (!nur_rdm) tasche(rdm_x0, sp_b, sp_l, rdm_spule_d + 0.8);
  tasche(rdm_x1, rdm_platine_b + 2*spiel, rdm_platine_l + 2*spiel, 5);
}
module rdm_freiraum() {   // Mulde im Boden: die Platine steht auf den Kunststoffblöcken ihrer Stiftleisten
  px = rdm_platine_b + 2*spiel;  py = rdm_platine_l + 2*spiel;
  translate([rdm_x1, W_in/2 - py/2, front_dicke - rdm_lot_tiefe]) cube([px, py, rdm_lot_tiefe + eps]);
}

module nfc_mark() {   // flache Gravur der NFC-Zone auf der Außenseite
  mx = stapel ? (nfc_x + NL/2 + rdm_sp_x0 + sp_b/2)/2 : nfc_x + NL/2;  my = W_in/2;   // bei "stapel" zwischen beiden Antennen
  translate([mx, my, -eps]) {
    difference() { cylinder(d = 30, h = 0.4); translate([0, 0, -1]) cylinder(d = 28, h = 3); }
    cylinder(d = 6, h = 0.4);
  }
}

module front() {
  z_back = front_dicke + luft_display + display_hoehe + platine_dicke;
  difference() {
    union() {
      translate([-wand, -wand, 0]) cube([L_out, W_out, front_dicke]);
      difference() {
        translate([-wand, -wand, front_dicke - eps]) cube([L_out, W_out, cav + eps]);
        translate([0, 0, front_dicke - 2*eps]) cube([L_in, W_in, cav + 1]);
      }
      translate([0, 0, H - eps]) linear_extrude(feder_hoehe + eps)
        difference() {
          translate([-feder_breite, -feder_breite]) square([L_in + 2*feder_breite, W_in + 2*feder_breite]);
          square([L_in, W_in]);
        }
      for (p = hole_pts) translate([p[0], p[1], front_dicke - eps]) cylinder(d = 7.4, h = luft_display + display_hoehe + eps);
      for (p = post_pts) translate([p[0], p[1], front_dicke - eps]) cylinder(d = 7.4, h = cav - deckel_dom_hoehe + eps);
      if (stapel) pn_konsolen(); else pn_clips();
      if (rdm) rdm_halter();
      // Niederhalter für den Lautsprecher (drei Stifte auf den Rand des Lautsprechers)
      if (lautsprecher)
        for (a = [90, 210, 330]) translate([ls_x + (ls_d/2 - 1.0)*cos(a), ls_y + (ls_d/2 - 1.0)*sin(a), front_dicke - eps])
          cylinder(d = 3, h = cav - ls_h - 0.2 + eps);
    }
    // Sichtfenster
    translate([spiel + platine_laenge/2 + fenster_versatz_laenge - fenster_laenge/2, W_in/2 + fenster_versatz_breite - fenster_breite/2, -1]) cube([fenster_laenge, fenster_breite, front_dicke + 2]);
    // Senke als 45-Grad-Fase: Display wirkt eingelassen, druckbar ohne Stützen (Außenseite liegt auf dem Druckbett)
    if (einlass_tiefe > 0)
      hull() {
        translate([spiel + platine_laenge/2 + fenster_versatz_laenge - fenster_laenge/2, W_in/2 + fenster_versatz_breite - fenster_breite/2, einlass_tiefe])
          cube([fenster_laenge, fenster_breite, eps]);
        translate([spiel + platine_laenge/2 + fenster_versatz_laenge - fenster_laenge/2 - einlass_tiefe - 1, W_in/2 + fenster_versatz_breite - fenster_breite/2 - einlass_tiefe - 1, -1])
          cube([fenster_laenge + 2*(einlass_tiefe + 1), fenster_breite + 2*(einlass_tiefe + 1), eps]);
      }
    // Einpressmuttern
    for (p = hole_pts) translate([p[0], p[1], front_dicke + luft_display + display_hoehe - mutter_tiefe]) cylinder(d = mutter_durchmesser, h = mutter_tiefe + eps);
    for (p = post_pts) translate([p[0], p[1], front_dicke + cav - deckel_dom_hoehe - mutter_tiefe]) cylinder(d = mutter_durchmesser, h = mutter_tiefe + eps);
    // USB-Ausschnitt (nach oben offen, der Deckel schließt ihn)
    translate([-wand - 1, W_in/2 + usb_versatz - usb_breite/2, z_back + usb_unterkante])
      cube([wand + 1 + spiel + 0.5, usb_breite, H + feder_hoehe - (z_back + usb_unterkante) + 1]);
    nfc_mark();
    if (rdm) rdm_freiraum();
    // Freiraum im Boden für die Lötstifte des PN532 (Kante zur Display-Platine)
    if (nfc_lotfrei && !stapel && !nur_rdm && variante != "v5")
      translate([nfc_x - 0.3, nfc_y + 6, front_dicke - nfc_lot_tiefe]) cube([9.3, NB - 12, nfc_lot_tiefe + eps]);
  }
}

module lid() {
  difference() {
    union() {
      translate([-wand, -wand, 0]) cube([L_out, W_out, deckel_dicke]);
      for (p = hole_pts) translate([p[0], p[1], deckel_dicke - eps]) cylinder(d = 7, h = bauteile_hoehe + eps);
      for (p = post_pts) translate([p[0], p[1], deckel_dicke - eps]) cylinder(d = 7, h = deckel_dom_hoehe + eps);
      // Lautsprecher-Aufnahme: Ring mit Kabelausschnitt zum NFC-Modul hin
      if (lautsprecher)
        translate([ls_x, ls_y, deckel_dicke - eps]) difference() {
          cylinder(d = ls_d + 2*ls_spiel + 4.8, h = 4.0 + eps);
          translate([0, 0, -1]) cylinder(d = ls_d + 2*ls_spiel, h = 6);
          translate([-(ls_d/2 + 4), -3, -1]) cube([ls_d/2 + 4, 6, 6]);
        }
      if (nfc_andruckstifte)
        for (cx = [nfc_x + 2.5, nfc_x + NL - 2.5], cy = [nfc_y + 2.5, nfc_y + NB - 2.5])
          translate([cx, cy, deckel_dicke - eps]) cylinder(d = 3.6, h = cav - (nfc_z - front_dicke) - ND - 0.15 + eps);
    }
    translate([0, 0, deckel_dicke - 1.7]) linear_extrude(2)
      difference() {
        translate([-1.4, -1.4]) square([L_in + 2.8, W_in + 2.8]);
        translate([0.2, 0.2]) square([L_in - 0.4, W_in - 0.4]);
      }
    // Schallöffnungen unter dem Lautsprecher
    if (lautsprecher) translate([ls_x, ls_y, -1]) {
      cylinder(d = 3.2, h = deckel_dicke + 2);
      for (a = [0:60:300]) translate([5*cos(a), 5*sin(a), 0]) cylinder(d = 3, h = deckel_dicke + 2);
      for (a = [15:30:345]) translate([8.5*cos(a), 8.5*sin(a), 0]) cylinder(d = 2.4, h = deckel_dicke + 2);
    }
    for (p = concat(hole_pts, post_pts)) {
      translate([p[0], p[1], -1]) cylinder(d = schraube_durchmesser, h = deckel_dicke + deckel_dom_hoehe + 2);
      translate([p[0], p[1], -1]) cylinder(d = senkung_durchmesser, h = 1 + deckel_dicke - 0.8);
    }
  }
}

module test_plate() {
  hx = (platine_laenge - loch_abstand_laenge)/2;
  pts = [[hx, platine_breite/2 - loch_abstand_breite/2], [hx + loch_abstand_laenge, platine_breite/2 - loch_abstand_breite/2],
         [hx, platine_breite/2 + loch_abstand_breite/2], [hx + loch_abstand_laenge, platine_breite/2 + loch_abstand_breite/2]];
  difference() {
    translate([-4, -4, 0]) cube([platine_laenge + 8, platine_breite + 8, 1.6]);
    for (p = pts) translate([p[0], p[1], -1]) cylinder(d = 3.4, h = 4);
    translate([platine_laenge/2 + fenster_versatz_laenge - fenster_laenge/2, platine_breite/2 + fenster_versatz_breite - fenster_breite/2, -1]) cube([fenster_laenge, fenster_breite, 4]);
    // Umriss der Platine als Rille (0,8 mm breit, 0,4 mm tief)
    translate([0, 0, 1.2]) linear_extrude(1)
      difference() { translate([-0.4, -0.4]) square([platine_laenge + 0.8, platine_breite + 0.8]); square([platine_laenge, platine_breite]); }
  }
}

module assembly() {
  front();
  translate([0, 0, H + deckel_dicke]) mirror([0, 0, 1]) lid();
}

if (teil == "gehaeuse") front();
else if (teil == "deckel") lid();
else if (teil == "trennwand") trennwand();
else if (teil == "passprobe") test_plate();
else assembly();
