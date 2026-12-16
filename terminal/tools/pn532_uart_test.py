Schalter 1	Schalter 2	SCL	SDA
OFF	OFF	?	?
ON	OFF	?	?
OFF	ON	?	?
ON	ON	?	?#!/usr/bin/env python3
"""PN532 Modultest über UART (FTDI232): prüft, ob das Modul lebt, und liest optional einen Chip.

Aufruf:   python pn532_uart_test.py COM5
          python pn532_uart_test.py COM5 --loop   (FTDI-Selbsttest: TXD und RXD am FTDI verbinden)
Voraussetzung: pip install pyserial
Modul: beide Schalter auf 0 0 (UART/HSU), VCC=3,3 V, GND, TX/RX am FTDI gekreuzt.
"""
import sys, time

try:
    import serial
except ImportError:
    sys.exit("pyserial fehlt: erst  pip install pyserial  ausführen")


def frame(data: bytes) -> bytes:
    """PN532-Normalframe: 00 00 FF LEN LCS TFI(D4) DATA DCS 00"""
    body = bytes([0xD4]) + data
    ln = len(body)
    lcs = (-ln) & 0xFF
    dcs = (-sum(body)) & 0xFF
    return bytes([0x00, 0x00, 0xFF, ln, lcs]) + body + bytes([dcs, 0x00])


def read_all(ser, wait=0.4):
    time.sleep(wait)
    return ser.read(ser.in_waiting or 1) if ser.in_waiting else b""


def parse(buf: bytes):
    """Gibt (ack_gesehen, antwortdaten_oder_None) zurück."""
    ack = b"\x00\x00\xff\x00\xff\x00" in buf
    i = buf.find(b"\x00\x00\xff")
    resp = None
    while i >= 0 and i + 5 <= len(buf):
        ln, lcs = buf[i + 3], buf[i + 4]
        if ln not in (0, 0xFF) and ((ln + lcs) & 0xFF) == 0 and i + 5 + ln <= len(buf):
            body = buf[i + 5:i + 5 + ln]
            if body[:1] == b"\xd5":
                resp = body[1:]
        i = buf.find(b"\x00\x00\xff", i + 1)
    return ack, resp


def cmd(ser, data: bytes, wait=0.4):
    ser.reset_input_buffer()
    ser.write(frame(data))
    buf = read_all(ser, wait)
    return buf, parse(buf)


def main():
    if len(sys.argv) < 2:
        sys.exit(__doc__)
    ser = serial.Serial(sys.argv[1], 115200, timeout=0.3)
    if "--loop" in sys.argv:                           # FTDI-Selbsttest: TXD und RXD am FTDI mit einem Kabel verbinden, Modul abgesteckt
        ser.reset_input_buffer()
        ser.write(b"PLOPP-TEST")
        time.sleep(0.3)
        got = ser.read(64)
        print("Gesendet: PLOPP-TEST   Empfangen:", got or "(nichts)")
        print("FTDI IN ORDNUNG" if got == b"PLOPP-TEST" else "FTDI/COM-Port/Kabel stimmt nicht (TXD und RXD wirklich verbunden?)")
        return
    print("Wecke das Modul auf ...")
    ser.write(b"\x55\x55" + b"\x00" * 14)
    time.sleep(0.2)

    ok = False
    for versuch in range(1, 4):
        buf, (ack, resp) = cmd(ser, b"\x02")
        print(f"Versuch {versuch}: empfangen = {buf.hex(' ') or '(nichts)'}")
        if resp and resp[0] == 0x03 and len(resp) >= 5:
            print(f"\nMODUL LEBT: PN5{resp[1]:02x}  Firmware {resp[2]}.{resp[3]}  (Funktionen 0x{resp[4]:02x})")
            ok = True
            break
        ser.write(b"\x55\x55" + b"\x00" * 14)
        time.sleep(0.2)
    if not ok:
        print("\nKEINE ANTWORT. Tipps: TX und RX am FTDI tauschen, Schalter 0 0 prüfen, 3,3-V-Jumper am FTDI,")
        print("Masse verbunden? Modul bekommt 3,3 V an VCC?")
        return

    cmd(ser, b"\x14\x01\x14\x01")                      # SAMConfiguration (normal)
    print("\nChip auflegen (20 Sekunden lang) ...")
    t0 = time.time()
    while time.time() - t0 < 20:
        buf, (ack, resp) = cmd(ser, b"\x4a\x01\x00", wait=0.25)   # InListPassiveTarget, Typ A
        if resp and resp[0] == 0x4B and len(resp) >= 8 and resp[1] >= 1:
            nl = resp[6]                                    # 4B, Anzahl, Nr., SENS_RES(2), SEL_RES, UID-Länge, UID
            uid = resp[7:7 + nl]
            print("CHIP GELESEN: UID =", uid.hex().upper(), f"({nl} Byte)")
            print("Antenne und Modul sind in Ordnung.")
            return
    print("Kein Chip erkannt (Modul lebt aber). Chip flach und mittig auf die Antenne legen, nochmal probieren.")


if __name__ == "__main__":
    main()
