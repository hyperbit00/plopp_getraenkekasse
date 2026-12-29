#!/usr/bin/env python3
"""Erzeugt aus der Master-Datei plopp_terminal.scad je Version einen Unterordner mit eigener SCAD-Datei und STL-Dateien.

Aufruf (im Ordner terminal/case):  python3 tools/build_varianten.py [v1 v2 ...]
Braucht OpenSCAD (Befehl "openscad"). Die SCAD je Version ist eigenstaendig (eine Datei, auch fuer MakerWorld geeignet)
und zeigt nur die Abschnitte, die fuer diese Version gelten.
"""
import re, subprocess, sys, pathlib

ROOT = pathlib.Path(__file__).resolve().parent.parent
MASTER = ROOT / "plopp_terminal.scad"

VARIANTEN = {
    "v1": ("v1_pn532_3v3",                     "Version 1 - PN532 Modul 3.3V",                         ["gehaeuse", "deckel"]),
    "v2": ("v2_rdm6300_5v",                    "Version 2 - RDM6300 Modul 5V mit Spannungsteiler",      ["gehaeuse", "deckel"]),
    "v3": ("v3_pn532_rdm6300_nebeneinander",   "Version 3 - PN532 und RDM6300 nebeneinander",           ["gehaeuse", "deckel"]),
    "v4": ("v4_pn532_rdm6300_gestapelt",       "Version 4 - PN532 und RDM6300 gestapelt mit Trennwand", ["gehaeuse", "deckel", "trennwand"]),
    "v5": ("v5_f02dc_kombimodul",              "Version 5 - F02DC-TTL Kombimodul",                      ["gehaeuse", "deckel"]),
}
STL_NAME = {"gehaeuse": "plopp_front.stl", "deckel": "plopp_lid.stl", "trennwand": "plopp_trennwand.stl"}
# Abschnitte, die nur fuer bestimmte Versionen gelten (Rest wird in der Version-SCAD ausgeblendet)
ABSCHNITT = [("[6 NFC-Modul PN532", {"v1", "v3", "v4"}), ("[10 RDM6300", {"v2", "v3", "v4"}),
             ("[11 Lötstifte PN532", {"v1", "v3", "v4"}), ("[12 F02DC-TTL", {"v5"})]


def version_scad(master: str, v: str, titel: str) -> str:
    s = master
    a = s.index("/* [1 Platinen-Konfiguration] */")
    b = s.index("/* [2 Welches Teil?] */")
    s = s[:a] + f'/* [Hidden] */\n// Diese Datei gilt nur fuer: {titel}\nvariante = "{v}";\n\n' + s[b:]
    for key, vers in ABSCHNITT:
        if v not in vers:
            s = re.sub(r"/\* " + re.escape(key) + r"[^\]]*\] \*/", "/* [Hidden] */", s, count=1)
    if v != "v4":
        s = re.sub(r", trennwand:[^,\]]*", "", s, count=1)
    return s.replace("5 Varianten, oben im Auswahlfeld wählbar", titel, 1)


def main():
    wahl = sys.argv[1:] or list(VARIANTEN)
    master = MASTER.read_text(encoding="utf-8")
    for v in wahl:
        ordner, titel, teile = VARIANTEN[v]
        d = ROOT / ordner
        d.mkdir(exist_ok=True)
        scad = d / f"plopp_terminal_{v}.scad"
        scad.write_text(version_scad(master, v, titel), encoding="utf-8")
        for t in teile:
            out = d / STL_NAME[t]
            subprocess.run(["openscad", "-o", str(out), "-D", f'teil="{t}"', str(scad)], check=True, capture_output=True)
            print(v, t, "->", out.relative_to(ROOT))


if __name__ == "__main__":
    main()
