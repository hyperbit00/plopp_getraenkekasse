# Teil 3: Das Terminal installieren und einrichten

Wenn das Gehäuse fertig ist (oder du erst einmal nur die Platine auf dem Tisch testest), kommt die Software auf den ESP32. Eine neue CYD-Platine ist „nackt“: Sie hat noch kein Plopp-Programm. Das musst du **einmal per USB-Kabel** aufspielen. Alle späteren Updates gehen dann ohne Kabel.

Alle Teile der Anleitung: [1 Getränkekasse](01-Getraenkekasse-installieren.md) · [1b Bildanleitung](01a-Getraenkekasse-Bildanleitung.md) · [2 Terminal bauen](02-Terminal-bauen.md) · **3 Terminal installieren**

## Überblick in vier Schritten

1. **Programm aufspielen** (einmal per USB): am einfachsten mit dem Web-Flasher.
2. **Erster Start:** Touch kalibrieren, WLAN eintragen.
3. **Mit der Getränkekasse koppeln** (per Code, nichts abtippen).
4. **Chips zuordnen.**

## Was du brauchst

- Einen PC (Windows, Mac oder Linux) mit **Chrome oder Edge** für den Web-Flasher (Firefox und Safari können das nicht).
- Ein **USB-Datenkabel** (kein reines Ladekabel).
- Bei manchen Rechnern einen **Treiber** für den USB-Chip der Platine (CH340 oder CP210x). Erscheint beim Anstecken kein neuer COM-Anschluss, diesen Treiber installieren.
- Die laufende Getränkekasse aus Teil 1.

## Schritt 1: Programm aufspielen

### Weg A: Web-Flasher (empfohlen, ohne Installation)

Der Web-Flasher läuft im Browser. Du musst nichts installieren und nichts bauen.

1. Öffne den **Web-Flasher**: [https://hyperbit00.github.io/plopp_getraenkekasse/](https://hyperbit00.github.io/plopp_getraenkekasse/)
2. CYD-Platine mit dem USB-Datenkabel an den PC anschließen.
3. Auf **„Terminal installieren“** klicken und den **COM-Anschluss** der Platine auswählen (Name enthält meist „USB“, „CH340“ oder „CP210x“).
4. Die Frage „Gerät löschen?“ mit **ja** beantworten, wenn die Platine neu ist oder du ganz neu anfangen willst.
5. Warten, bis der Fortschritt 100 % zeigt. Das dauert ein bis zwei Minuten. Danach startet das Terminal neu.

Wenn „Connecting…“ hängt: Die **BOOT-Taste** auf der Platine gedrückt halten, während du den Vorgang startest, und loslassen, wenn es losgeht. Anderes Kabel oder anderen USB-Anschluss probieren.

Der Web-Flasher spielt immer die **Komplett-Datei** der neuesten Version auf. Sie enthält keine Zugangsdaten. Dein WLAN und die Kopplung trägst du danach ein (Schritt 2 und 3).

### Weg B: Selbst bauen mit PlatformIO (für Tüftler)

Das brauchst du nur, wenn du die Firmware ändern oder eigene Werte fest einbauen willst. Die Dateien liegen in `terminal/firmware/`. Es sind Windows-Skripte, die du per Doppelklick startest:

| Datei | Was sie macht |
|---|---|
| `pio_installieren.bat` | Einmalig: installiert PlatformIO (die Werkzeuge zum Bauen). Python muss installiert sein („Add python.exe to PATH“ ankreuzen). |
| `bauen.bat` | Baut die Firmware. Beim ersten Mal lädt es Toolchain und Bibliotheken, das dauert einige Minuten. Legt `src\config.h` aus der Vorlage an. Ergebnis: `terminal\firmware_update.bin`. |
| `flashen.bat` | Spielt die Firmware per USB auf die Platine. Bei „Connecting…“ BOOT-Taste halten. |
| `monitor.bat` | Zeigt die Textmeldungen des Terminals (zum Prüfen, zum Beispiel ob ein Chip erkannt wird). |

Ablauf: `pio_installieren.bat`, dann (optional) Werte in `src\config.h` eintragen (WLAN, Gerätename; alles ist später im Webinterface änderbar), dann `bauen.bat`, dann `flashen.bat`.

Wichtig: Die Datei `config.h` enthält persönliche Daten und darf **nie** in ein öffentliches Repository.

Die Variante mit „Komplett“ ist bei PlatformIO nicht nötig: `flashen.bat` schreibt bei der Erstinstallation Bootloader, Partitionen und Programm selbst.

## Der Unterschied: „Update“ oder „Komplett“

Auf der Release-Seite liegen zwei Firmware-Dateien. Sie sehen ähnlich aus, tun aber Verschiedenes:

| | `plopp-terminal-komplett.bin` | `plopp-terminal-update.bin` |
|---|---|---|
| **Inhalt** | Das **ganze Flash-Abbild**: Bootloader, Partitionstabelle und Programm | Nur das **Programm** |
| **Wofür** | **Erstinstallation** (nackte Platine) und „ganz neu anfangen“ | **Aktualisieren** eines schon laufenden Terminals |
| **Wie** | Über den **Web-Flasher** per USB-Kabel (ab Adresse 0) | Per **Webinterface des Terminals** (Datei hochladen) oder per Klick in der **Getränkekasse** („Firmware installieren“), ohne Kabel |
| **Einstellungen** | Gehen **verloren** (WLAN, Kopplung, Admin-Einstellungen). Danach ist das Terminal wieder wie neu. | Bleiben **erhalten**, ebenso wartende Striche |
| **Kabel nötig?** | ja | nein |

Faustregel: **Neue Platine oder Neuanfang → Komplett. Alles andere → Update.** Die Komplett-Datei lässt sich im Webinterface nicht als Update hochladen (sie wird abgelehnt). Die Update-Datei ersetzt keinen Bootloader und keine Partitionstabelle und ist darum auf einer neuen Platine allein nicht lauffähig.

Warum zwei Dateien? Auf einer neuen Platine müssen Bootloader und Partitionstabelle (zwei Programm-Plätze für Updates) erst angelegt werden. Danach genügt es, das Programm auszutauschen. So bleibt ein Update schnell und sicher: Schlägt es fehl, läuft die alte Firmware weiter.

### Update ohne Kabel

**Variante 1, per Klick aus der Getränkekasse (bequemste):** Menü → Server-Admin → Plopp-Terminal → beim Gerät **„Firmware installieren“**. Das Terminal holt sich die geprüfte Firmware von der Kasse, sobald niemand bedient und keine Striche offen sind, prüft sie und startet neu. Schlägt es fehl, bleibt die alte Firmware aktiv, der Grund steht beim Gerät.

**Variante 2, per Webinterface des Terminals:** Adresse des Terminals im Browser öffnen (steht auf dem Display unter Admin → Info, oder `http://plopp-<Name>.local`), anmelden, Firmware-Update, Datei **`plopp-terminal-update.bin`** auswählen. Das Display zeigt den Fortschritt, danach startet das Terminal neu. Die Datei laden: [Releases](https://github.com/hyperbit00/plopp_getraenkekasse/releases/latest).

## Schritt 2: Erster Start

![Terminal mit Startbildschirm](img/fotos/terminal-front.jpg)

1. **Touch kalibrieren:** Nach dem ersten Start erscheinen Kreuze. Mit dem Stift oder dem Fingernagel genau auf die Kreuze tippen.
2. **WLAN eintragen:** Ohne WLAN-Daten öffnet das Terminal ein eigenes WLAN namens **„Plopp-Terminal-Setup“**. Das Passwort steht auf dem Display. Mit Handy oder PC in dieses WLAN gehen und `http://192.168.4.1` öffnen, mit dem Passwort anmelden und dein **WLAN** (Name und Passwort) eintragen. Das Terminal startet neu und geht ins Heim-WLAN.

   Im Webinterface findest du unter „Einstellungen“ den Knopf **„WLANs suchen“**. Antippen eines Netzes trägt den Namen ein, du gibst nur noch das Passwort ein.

   Das Setup-WLAN öffnet sich auch wieder, wenn das eingetragene WLAN 60 Sekunden lang nicht erreichbar ist. Es ist **passwortgeschützt**. Das Passwort steht am Terminal unter Admin → Info (oben in der Statusleiste antippen).

   **WLAN wechseln (Admin-Menü oder Webinterface):** Das Terminal merkt sich das neue WLAN, startet neu und testet es bis zu 40 Sekunden. Klappt es, wird es dauerhaft übernommen („WLAN gewechselt“). Klappt es nicht (falsches Passwort, außer Reichweite), wechselt das Terminal von selbst zurück ins bisherige WLAN und zeigt „WLAN nicht erreichbar“. Du sperrst dich also nicht aus.
3. **IP-Adresse merken:** Sie steht auf dem Display (Admin → Info). Im Netzwerk erreichst du das Webinterface unter `http://<IP>` oder `http://plopp-<Name>.local`.

## Schritt 3: Mit der Getränkekasse koppeln

Das Terminal wird per **Kopplungscode** verbunden. Einen Schlüssel von Hand kopieren musst du nicht.

1. In der Getränkekasse: **Menü → Server-Admin → Plopp-Terminal → „Terminal anlegen“**. Es erscheint ein **Kopplungscode** (8 Zeichen, 15 Minuten gültig, einmal nutzbar).
2. Im Webinterface des Terminals (Adresse siehe oben) anmelden und unter **„Mit Getränkekasse koppeln“** die **Adresse deiner Getränkekasse** (mit `https://`) und den **Code** eingeben.
3. Das Terminal startet neu und ist gekoppelt. Der Geräteschlüssel wird dabei automatisch erzeugt und nur im Terminal gespeichert.

Ein Terminal neu koppeln: In der Kasse beim Gerät „Neu koppeln (Code)“. Der alte Schlüssel wird dabei ungültig. Nicht mehr benötigte Terminals lassen sich in der Kasse löschen (die Striche bleiben).

Anmeldung im Webinterface des Terminals: „Mit Getränkekasse anmelden“ (Kassenwart oder Admin, ein Klick zur Bestätigung; Passwörter laufen nie über das Terminal) oder ein lokales Notfall-Passwort.

## Schritt 4: Chips zuordnen und testen

1. **NFC-Test (Funktioniert der Leser?):** Am Terminal im Admin-Menü „NFC-Test“ wählen (oder oben auf der Startseite das rote „NFC?“ antippen). Chip auflegen: Die Kennung erscheint. Es wird nichts gebucht. Bei einem Kombimodul (F02DC) zeigt die Seite die empfangenen Rohdaten.
2. **Unbekannten Chip auflegen.** Das Terminal zeigt „Chip unbekannt“, und die Kennung erscheint in der Kasse.
3. **Chip zuordnen:** Kassenwart oder Admin in der Kasse: **Menü → Chip-Zuordnung**. Die Tabelle zeigt alle Personen mit ihrem Chip (NFC-Symbol durchgestrichen = noch kein Chip). Mit dem **Stift** öffnest du den Editor der Person: Dort wählst du einen bekannten Chip (Suche nach Hex oder Nummer) oder **„Chip am Terminal lesen“**: Chip auflegen, die Seite zeigt ihn an, dann bestätigen. Alternativ unter „Bekannte NFC-Chips“.
4. **Testbuchung:** Zugeordneten Chip auflegen. Grüne Anzeige „+1 Strich“ (oder „+1 Freibier“) und der Plopp-Ton.

Zum gefahrlosen Ausprobieren gibt es in der Kasse den **Testbenutzer**: Seine Buchungen sehen aus wie echte, werden aber nicht gespeichert.

## Bedienung im Alltag

- **Per Chip:** Chip ranhalten, bucht sofort.
- **Von Hand:** Auf die Flasche tippen, Namen antippen, „+1 Bier“ bestätigen.
- **Admin-Menü** (Admin-Chip oder PIN): Strich stornieren, Freibier verwalten, offene Striche ansehen, Chip zuweisen.
- **Offline:** Ohne Verbindung merkt sich das Terminal die Striche und bucht sie später. Die Statuszeile zeigt „OFFLINE“ in Rot.
- Nach einer Weile dunkelt das Display ab. Der Startbildschirm wechselt zwischen Logo und QR-Code zur Bierliste.

## Fehlersuche

| Problem | Ursache und Lösung |
|---|---|
| Web-Flasher findet keinen Anschluss | Datenkabel? Treiber CH340/CP210x installieren, anderen USB-Anschluss probieren, Chrome oder Edge verwenden. |
| „Connecting…“ hängt | BOOT-Taste gedrückt halten, anderes Kabel. |
| Touch macht Fehleingaben, besonders bei fest angezogenen Schrauben | Das Display hat einen **resistiven** Touch (er reagiert auf Druck). Schrauben nur leicht anziehen (handfest, Platine darf sich nicht durchbiegen). Gehäuse ab Stand 29.12.2026 hat 0,8 mm Luft zwischen Front und Glas (`luft_display` in der SCAD). Bei älteren Drucken den Wert erhöhen und neu drucken. |
| Display zeigt falsche Farben | In `config.h` `DISPLAY_INVERT`, `DISPLAY_BGR` oder `DISPLAY_ST7789` umstellen (Selbstbau, Weg B). |
| Oben steht rot **„NFC?“** | Der Leser meldet sich nicht. NFC-Test öffnen: Ist Strom da (3V3, GND)? Sind die Leitungen richtig und fest? Beim PN532: DIP-Schalter beide auf 0? |
| NFC-Test: „SDA und SCL vertauscht“ | Die beiden Datenleitungen tauschen. |
| Piepst beim Auflegen, aber keine Reaktion (F02DC) | D0/TX muss an **IO27**. Zum Prüfen `monitor.bat` oder die Rohdaten im NFC-Test ansehen. |
| RDM6300 liest nicht | Spannungsteiler an IO35 und 5 V (VIN) prüfen; die Spule muss nah an der Front liegen. |
| Zuordnen findet den Chip nicht | Das Terminal muss gekoppelt und online sein; der Chip muss **unbekannt** sein. |
| Terminal findet die Kasse nicht | Adresse mit `https://` eingetragen? Gerätename in Kasse und Terminal gleich? Neuen Code erzeugen und neu koppeln. |
| Update „abgelehnt“ | Das war vermutlich die Komplett-Datei. Für Updates immer `plopp-terminal-update.bin`. |
| Ganz neu anfangen | Web-Flasher mit „Gerät löschen: ja“ ausführen und neu einrichten. |

## Mehr dazu

- Verkabelungsbilder zum Drucken: [Verkabelung](VERKABELUNG.html)
- Technische Einzelheiten und Schnittstelle: [ENTWICKLUNG](ENTWICKLUNG.md) und `terminal/API.md`
- Alle Funktionen der Getränkekasse: [Handbuch](HANDBUCH.md)

## Wartungsmodus und Admin-Zugang

**Wartungsmodus:** Bei öffentlichen Veranstaltungen oder Arbeiten am Gerät schaltest du die Buchungen am Terminal ab. Der Startbildschirm zeigt dann „WARTUNG, keine Buchungen möglich“, Antippen und Chips von normalen Mitgliedern buchen nichts. Der Admin-Zugang bleibt. Einschalten und Ausschalten geht an drei Stellen:

- am Terminal: **Admin → „Wartung: AN/AUS“**
- in der Terminal-Weboberfläche: Knopf „Wartungsmodus einschalten“
- in der Getränkekasse: **Plopp-Terminal → „🔧 Wartungsmodus“** beim Gerät (auch wenn es gerade offline ist, das Terminal holt es beim nächsten Abgleich)

**Admin-Zugang per Chip:** Auf der PIN-Anzeige („Admin-PIN eingeben oder Chip auflegen“) öffnet der Chip eines Admins oder Kassenwarts direkt das Admin-Menü. Unten läuft ein Balken mit der Restzeit ab, danach kehrt das Terminal zur normalen Anzeige zurück.
