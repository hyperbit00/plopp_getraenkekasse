#!/usr/bin/env python3
"""Erzeugt terminal/firmware/src/plopp_sample_eigen.h aus einer Audiodatei (z. B. eigener Plopp-Ton).
Die Datei steht in der .gitignore und hat in der Firmware Vorrang vor dem mitgelieferten Platzhalter plopp_sample.h.

Aufruf:  python make_sample.py MeinPlopp.mp3
Voraussetzung: ffmpeg im PATH. Ergebnis: mono, 8 Bit ohne Vorzeichen, 11025 Hz, max. 1 s.
"""
import subprocess, sys, pathlib
src = sys.argv[1]
out = pathlib.Path(__file__).resolve().parent.parent / "firmware" / "src" / "plopp_sample_eigen.h"
raw = subprocess.run(["ffmpeg", "-v", "error", "-i", src, "-t", "1.0", "-ac", "1", "-ar", "11025",
                      "-f", "u8", "-"], capture_output=True, check=True).stdout
with open(out, "w", encoding="utf-8", newline="\n") as f:
    f.write(f"// Plopp-Ton, erzeugt mit tools/make_sample.py aus {pathlib.Path(src).name}, mono, 8 Bit ohne Vorzeichen, 11025 Hz, {len(raw)} Samples\n")
    f.write("#pragma once\n#include <stdint.h>\n#define PLOPP_RATE 11025\n")
    f.write(f"#define PLOPP_LEN {len(raw)}\nstatic const uint8_t PLOPP_DATA[PLOPP_LEN] = {{\n")
    for i in range(0, len(raw), 24):
        f.write(", ".join(str(b) for b in raw[i:i+24]) + ",\n")
    f.write("};\n")
print("geschrieben:", out, len(raw), "Samples")
