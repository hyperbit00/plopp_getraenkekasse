# Getränkekasse und Plopp-Terminal – technische Dokumentation

Für Entwicklung und Weiterbau. Bedienung und Betrieb: [HANDBUCH.md](HANDBUCH.md). Versionshistorie: [CHANGELOG.md](CHANGELOG.md).

**Technik:** PHP 8+ (kein Framework), SQLite (Datei), Vanilla-JavaScript-Single-Page-App, Service Worker. Keine externen Dienste oder CDNs, alles läuft self-hosted (die QR-Bibliothek `assets/qr.js` liegt lokal).

## Dateien

```
getraenkekasse/
├─ index.php            App-Shell (HTML), bindet CSS/JS mit Versions-Parameter ein
├─ api.php              Gesamte JSON-API (?a=<aktion>)
├─ plopp.php            Ziel des QR-Codes/der Subdomain → leitet auf die Hauptadresse der App
├─ install.php          Einmalige Einrichtung (erster Admin), danach gesperrt
├─ config.php           Pfade, Zeitzone, Session-Dauer, canonical_url
├─ manifest.webmanifest PWA-Manifest      sw.js  Service Worker (nur App-Hülle, nie Daten)
├─ lib/core.php         DB-Schema, Sessions, Berechnungen (FIFO-Abrechnung)
├─ lib/backup.php       Datensicherung (wöchentlich automatisch, Wiederherstellung)
├─ assets/app.js        Kern: Login, Router, Bier loggen, Übersicht, Verlauf
├─ assets/auth.js       Eingabe-Komponenten: Passwort, PIN-Feld, 3×3-Wischmuster
├─ assets/admin.js      Kassenwart- und Admin-Ansichten, Abrechnung teilen, QR-Code, A4-Aushang
├─ assets/app.css, qr.js, icon-*.png
├─ data/                SQLite-Datenbank (per .htaccess gesperrt)
```

## Mehrbenutzerbetrieb (gleichzeitiger Zugriff)

- SQLite mit `busy_timeout` 15 s und WAL-Modus (wenn das Dateisystem ihn erlaubt): gleichzeitige Leser blockieren nicht, Schreiber warten kurz statt zu scheitern.
- Alle Schreibvorgänge laufen in kurzen Transaktionen (`BEGIN IMMEDIATE`), alle Summen/Salden werden nur serverseitig berechnet – nie „lesen → im Browser ändern → zurückschreiben".
- **Idempotenz:** Jeder Strich/jede Zahlung trägt eine `client_id`. Doppeltipp oder Wiederholung bei schlechtem Netz erzeugt keinen zweiten Strich.
- Ansichten (Übersicht, Verlauf, Kasse) aktualisieren sich alle 30 s und beim Zurückkehren in die App, sofern nicht gerade ein Eingabefeld/Dialog aktiv ist.
- Getestet: 40 parallele Strich-Anfragen → exakt 40 Datensätze; 3 parallele Anfragen mit derselben `client_id` → 1 Datensatz.

## Sicherheit

Passwörter, PINs und Muster nur als `password_hash` (bcrypt/Standard), Login-Bremse (Passwort 10, PIN/Muster 5 Fehlversuche / 15 min je Benutzer; 40 je IP), CSRF-Header auf allen schreibenden Aufrufen, ausschließlich Prepared Statements, Ausgabe im Browser nur über `textContent` (kein HTML-Einschleusen), Rechteprüfung bei jeder API-Aktion serverseitig, `lib/` und `data/` per `.htaccess` gesperrt, `config.php` gesperrt. **Empfehlung:** Seite nur über HTTPS betreiben.

Weitere Ergebnisse der Sicherheitsprüfung (Dezember 2026): durchgängig vorbereitete SQL-Anweisungen, CSRF-Header auf allen schreibenden Aufrufen, Rollenprüfung serverseitig, Dateinamen bei Sicherungen nur nach festem Muster, Oberfläche baut DOM aus Text (HTML nur aus einer festen Icon-Liste). `install.php` bleibt gesperrt, sobald ein Benutzer existiert. Bekannte, bewusst akzeptierte Punkte: Die Anmeldeart eines Benutzernamens ist vor dem Login abfragbar; Passkey-Domain wird aus dem Host-Header der Anfrage abgeleitet (Server korrekt einrichten); es gibt (noch) keinen Content-Security-Policy-Header.

## Bekannte Grenzen / Ideen für später

- Kein Offline-Loggen: ohne Verbindung zeigt die App eine Meldung (Daten werden bewusst nie gecacht). Möglicher Ausbau: Warteschlange in IndexedDB; die `client_id`-Idempotenz ist dafür schon vorhanden.
- Zahlungen sind betragsbasiert (optional mit Stückzahl); keine Online-Zahlungsanbindung.
- Mehrere Getränke sind angelegt, aber die Abrechnung zeigt sie nur in Summe; getrennte Statistik je Getränk wäre eine einfache Ergänzung.
- E-Mail-Versand erfolgt über das Mailprogramm des Geräts (`mailto:`), nicht serverseitig.
- Mögliche Erweiterungen: Erinnerungsliste „länger als X Tage offen", Jahresabschluss/Archiv, Push-Benachrichtigung, zweite Liste (z. B. Softdrinks/Kaffee) als eigenes Getränk.

## Testprotokoll (Auslieferung)

API-Test mit PHP-Server: Login, erzwungener Passwortwechsel, Rollen-/Rechteprüfung (Benutzer erhält 403 auf Kassenfunktionen), Strich mit Datum, Zukunftsdatum abgelehnt, Zahlung + FIFO-Saldo, Guthaben, Preisänderung, CSV, Abmelden, 40 parallele Schreibzugriffe, Doppelsende-Schutz. UI-Rauchtest (jsdom) aller Ansichten ohne JavaScript-Fehler; Test in echtem Chrome (Desktop-Emulation): Login, Erstwechsel auf PIN, Wechsel auf Wischmuster, Login mit PIN/Muster, falsche Eingaben, Sperre nach 5 Fehlversuchen, A4-Aushang als PDF (1 Seite). **Nicht getestet:** Touch-Bedienung auf echten Handys (Muster wurde per Maus gezeichnet) und die Produktivumgebung auf example.org – bitte nach der Installation einmal kurz durchklicken (Login, Strich, Zahlung, Abrechnung, QR-Link).

## Versionierung und Release

Schema MAJOR.MINOR.PATCH (MAJOR = Umbau, MINOR = neue Funktion, PATCH = Fehlerbehebung). Die Version der Web-App steht an **einer** Stelle: `getraenkekasse/lib/version.php` (`APP_VERSION`, `APP_DATE`, Liste `app_changelog()`). Daraus werden Anzeige auf der Login-Seite und im Menü sowie „Neu in Version x“ abgeleitet.

**Bei jeder neuen Version der Web-App:**
1. `APP_VERSION`/`APP_DATE` in `lib/version.php` erhöhen und oben in `app_changelog()` einen Eintrag ergänzen (nur für Benutzer Relevantes; Art `neu`/`besser`/`fix`).
2. In `sw.js` die Konstante `CACHE` auf `getraenkekasse-<Version>` setzen, sonst liefern Handys evtl. alte Dateien.
3. Bei Schema-Änderungen `SCHEMA_VERSION` in `lib/core.php` um 1 erhöhen.
4. In `docs/CHANGELOG.md` ergänzen.

**Release auf GitHub (automatisch):** Wird auf `main` eine neue `APP_VERSION` gepusht und es gibt den Tag `v<Version>` noch nicht, baut `release.yml` (nach PHP-Tests und Update-Test) alles, setzt den Tag und **veröffentlicht** das Release sofort. Nach ca. 3 Minuten erscheint in der Kasse „Update verfügbar“. Ohne Erhöhung von `APP_VERSION` entsteht kein Release (auch nicht bei reinen Firmware-Änderungen: dann `APP_VERSION` mit erhöhen). Vorab-Versionen (Tag mit `-`) sind nur sichtbar, wenn in der Kasse „Vorab-Versionen“ an ist.

**Release von Hand:** Ein Tag `v…` (z. B. `v2.0.0`) startet den Workflow `.github/workflows/release.yml`. Er baut die Firmware ohne Zugangsdaten und legt als **Entwurf** ein Release an mit `plopp-terminal-update.bin` (Update), `plopp-terminal-komplett.bin` (Erstflashen), `getraenkekasse.zip` (ohne `config.php` und Datenbank) und `SHA256SUMS.txt`. Der Workflow `ci.yml` prüft bei jedem Push die PHP-Syntax, baut die Firmware und sucht mit gitleaks nach Zugangsdaten.

**Hilfe in der App:** Texte in `assets/help.js` (Liste `HELP`, je Abschnitt Zielgruppe `alle`/`kw`/`admin`). Jeder sieht nur die Abschnitte seiner Rolle, es gibt eine Suche.

## Testbenutzer (seit 1.28.0, Schema 12)

`users.test_user/test_terminal/test_web`. `entry_create(..., $channel)` in `lib/booking.php` gibt für Testbenutzer ohne Schreiben `id = -1` zurück (oder lehnt ab, wenn der Weg abgeschaltet ist). Terminal-`storno`/`undo` melden für Testbenutzer immer Erfolg, `entry_void` mit `id < 0` ebenso. Testbenutzer sind aus `all_balances()` ausgeschlossen (Übersicht, Abrechnung, Exporte), Login ist gesperrt, Zahlungen/Altschulden werden abgelehnt. Test: `php tests/testuser_test.php` (läuft in CI).

## Update-System (seit 1.27.0, `lib/update.php`)

- Quelle: GitHub-Releases von `update_repo` (Einstellung > `config.php` > Standard `hyperbit00/plopp_getraenkekasse`). Entwürfe werden übersprungen, Vorab-Releases nur mit Einstellung `update_pre`. Ergebnis wird 6 h in `settings` (`update_info`) zwischengespeichert.
- Jedes Release braucht `manifest.json` (`app_version`, `fw_version`, SHA-256 und Größe von `getraenkekasse.zip` und `plopp-terminal-update.bin`); `release.yml` erzeugt sie. Download-URLs müssen mit `https://github.com/<repo>/releases/download/` beginnen, Hosts sind auf api.github.com/github.com beschränkt.
- App-Update (`upd_install_app`): Sperre (flock) → Backup `vor-update` → Download (max. 30 MB) → SHA-256 → Entpacken in Arbeitsordner (`<db-Ordner>/update/`) → Pflichtdateien und Versionsprüfung → Dateien einzeln ersetzen mit Rückrollen bei Fehler. Erlaubt sind nur bekannte Endungen; `config.php`, `data/`, `update/` und der eigene Ton werden nie angefasst; Zip-Slip wird abgelehnt. Tests: `php tests/update_test.php` (läuft in CI).
- Firmware: Admin gibt je Gerät frei (`terminal_devices.fw_want`, Schema 11), der Server lädt und prüft die Datei (Magic 0xE9, SHA-256). Der Abgleich liefert `fu:{v,s,n}`; das Terminal holt `terminal_api.php?a=fw` (Schlüssel im Header), schreibt per `Update`, vergleicht die SHA-256 vor `Update.end()` und startet neu. Fehler gehen als `&fe=<code>` an den Server (`fw_err`). Start nur im Leerlauf (keine offenen Striche, 20 s ohne Bedienung), nach Fehler 30 min Pause.
- Das Setup-WLAN des Terminals schaltet sich ab, wenn es 10 Minuten im Heim-WLAN verbunden ist.

## Kopplung per Code (Terminal, seit 1.26.0)

- Tabelle `terminal_pair(code_hash PK, device_id, expires)`. Der Code besteht aus 8 Zeichen eines Alphabets ohne `0/O/1/I` (Anzeige `XXXX-XXXX`), gespeichert wird nur der SHA-256, Gültigkeit 15 Minuten, einmal nutzbar.
- `terminal_api.php?a=pair` (POST `{code}`, ohne Geräteschlüssel, max. 1 KB) löst den Code ein, **erzeugt einen neuen Geräteschlüssel** (der alte wird ungültig) und liefert `{ok, name, key}`. Versuche sind über `login_blocked('terminal-pair')` begrenzt.
- Admin-API: `terminal_pair_code` (neuer Code für ein Gerät), `terminal_delete` (löscht ein Gerät samt Kopplungs- und Freigabe-Einträgen; verweigert bei aktivem, online befindlichem Gerät).
- Die Firmware speichert Adresse, Schlüssel und Namen im NVS (Namespace `plopp`). Werte aus `config.h` sind nur Startwerte.

## Plopp-Terminal (ESP32, seit 1.18.0, Verwaltung im Menü seit 1.18.1)

Ein kleines Gerät (ESP32-2432S028 mit Touchdisplay + PN532-NFC-Leser) bucht Striche per Touch oder NFC-Chip. Es spricht nur die schnelle JSON-API `terminal_api.php` (kein Laden der Webseite), speichert bei fehlender Verbindung Striche und gleicht später ab.

- **Dateien:** `terminal_api.php` (API, Header `X-Terminal-Key`), `terminal_auth.php` (Freigabe der Terminal-Weboberfläche mit dem Konto der Getränkekasse), `lib/terminal.php` + Menü *Server-Admin → Plopp-Terminal* (`assets/admin.js` `adminTerminal`, API `terminal_list/add/toggle/pin/token_del`, nur Server-Admin: Geräte anlegen/sperren, Admin-PIN, NFC-Chips ansehen/entfernen), `lib/booking.php` (Buchungslogik inkl. Freibier, gemeinsam mit `api.php`).
- **Tabellen** (Schema 6): `terminal_devices` (Schlüssel nur als SHA-256, Dienstkonto je Gerät), `nfc_tokens` (Chips, je Benutzer beliebig viele), `terminal_auth` (Einmal-Token, 2 min).
- **Einrichten:** Menü *Server-Admin → Plopp-Terminal* als Admin öffnen → Gerät anlegen (Schlüssel wird nur einmal angezeigt) → Admin-PIN setzen. Der Gerätename muss am Terminal identisch eingetragen werden.
- **Fachregeln:** Jeder Terminal-Strich ist ein normaler Strich (`created_by` = Dienstkonto „Plopp-Terminal <Name>“, deaktiviert, kein Mitglied). Freibier-Bestand wird wie in der App automatisch zuerst verbraucht (nur bei Konsumtag heute; am Terminal gespeicherte Offline-Striche vom Vortag zählen als normale Striche). Storno nimmt den neuesten gültigen Strich des Mitglieds zurück (ein Freibier-Strich geht zurück in den Bestand). Admin-Funktionen am Terminal: Storno, Freibier aufstocken/beenden, Chips zuweisen, offene Striche ansehen; berechtigt sind Chips von Kassenwart/Admin oder der Admin-PIN.
- **Sicherheit:** Geräteschlüssel zufällig (128 Bit), nur Hash gespeichert; Gerät sperrbar. Der Admin-PIN wird als Salt + SHA-256 an die Terminals gegeben (damit er auch offline geprüft werden kann). Einmal-Token der Web-Anmeldung gilt 2 Minuten, einmal, nur mit Geräteschlüssel einlösbar, Rücksprung nur in lokale Adressen.

## Terminal-Fernkonfiguration (v1.19.0)
- `terminal_devices` hat neue Spalten `ip`, `fw`, `cfg` (JSON), `cfg_rev`, `applied_rev` (SCHEMA_VERSION 7).
- Terminal meldet bei jedem `sync` seine lokale IP, Firmware und den übernommenen Einstellungsstand: `?a=sync&ip=..&fw=..&r=<rev>`. Die Antwort enthält `c:{rev,idle,res,sync}` nur, wenn `r` vom Server-Stand abweicht.
- Einstellungen: `idle` (Sek. bis zurück zur Flasche, 5–120), `res` (Sek. Anzeige „+1 Strich“, 1–10), `sync` (Abgleich-Intervall Sek., 2–60). Setzen mit api.php `terminal_cfg` (nur Server-Admin, nur wenn das Terminal in den letzten 2 Minuten online war).
- Admin-Oberfläche: Menü Server-Admin → Plopp-Terminal: Status online/offline, lokale IP als Link (nur im selben Netzwerk erreichbar), Einstellungen.

## NFC-Chips: mehrere Personen je Chip, Verwaltung in der Weboberfläche (v1.20.0)
- `nfc_tokens` hat jetzt den Schlüssel `(uid, user_id)` (SCHEMA_VERSION 8, Migration der alten Tabelle automatisch). Ein Chip darf mehreren Personen gehören; das Terminal fragt beim Auflegen („Wer bist du?“, nur die zugeordneten Personen, höchstens 4).
- Neue Tabelle `nfc_seen`: Terminal meldet unbekannte Chips mit `terminal_api.php?a=seen` (`{uid}`), sie erscheinen unter „Bekannte NFC-Chips“ zum Zuordnen (max. 200, älteste fallen weg).
- api.php (Kassenwart/Admin): `nfc_list`, `nfc_assign {uid,user_id}`, `nfc_replace {user_id,old,new}`, `nfc_remove {uid,user_id}`, `nfc_seen_del {uid}`. Kennungen: 8–20 Hex-Zeichen, Leer-/Doppelpunkt-/Bindestrich werden entfernt.
- Am Terminal selbst bleibt „Chip zuweisen“ exklusiv (Antwort `taken`, wenn der Chip einer anderen Person gehört); gemeinsame Chips legt man in der Weboberfläche fest.
- Oberfläche: Benutzer bearbeiten zeigt die Chips der Person (ändern/entfernen/hinzufügen); Menü → Kassenwart/Admin → „Bekannte NFC-Chips“.

## Gäste / Kostenstellen: Kasse übernimmt die Striche (v1.21.0)
- `users.no_charge = 1` (Schalter in „Benutzer bearbeiten“, nur Kassenwart/Admin). Neue Striche solcher Benutzer: zuerst Freibier wie üblich (`free=1`), der Rest als `free=2` mit `price_cents=0` und dem damaligen Einzelpreis in `entries.cost_cents`. Dadurch bleiben Salden, Umsatz und Rechnungen unverändert (0 €), der Bestand sinkt aber (Bestandsrechnung zählt `qty` aller Striche).
- `free=2` gibt beim Storno kein Freibier zurück (nur `free=1`). In der App erscheint ein Tag „Kasse übernimmt“.
- Kasse → Einkauf & Bestand zeigt „Von der Kasse übernommen“ (`absorbed_qty`, `absorbed_cents` in `stock_overview`). Gilt für App und Terminal, da beide `entry_create` nutzen. Alte Striche bleiben unverändert.
- SCHEMA_VERSION 9 (Spalten `users.no_charge`, `entries.cost_cents`).

## QR-Code auf dem Terminal-Startbildschirm (v1.22.0, Firmware 1.4.0)
- `terminal_api.php?a=sync` liefert bei jedem Abgleich `q` = Einstellung `plopp_url` (Plopp-Link). Leer = kein QR-Code. Die Firmware speichert den Link im Flash.
- Pro Terminal in `terminal_devices.cfg`: `qr` (0/1, Standard 1) und `swap` (Minuten, 0 bis 60, Standard 5; 0 = Seiten wechseln nie). Wird wie die übrigen Einstellungen nur bei online-Terminal gesetzt und per `c` übertragen.
- Firmware: Flasche links, QR rechts, Seitenwechsel über `(millis()/swapMs)&1`. QR mit `lcd.qrcode()` (LovyanGFX), 126 px inkl. weißem Rand. Hinweis und Admin-Knopf liegen unten.

## v1.22.1
- Menüpunkt "Plopp-Terminal" (#/admin/terminal) im Server-Admin-Menü wiederhergestellt (war in 1.20.0 durch das Überschreiben der Menüzeile in app.js verloren gegangen).

## v1.23.0: Rückgängig am Terminal, Abdunkeln (Firmware 1.5.0)
- `terminal_api.php?a=undo` {c: Client-ID, u: Mitglied}: storniert den Strich dieses Terminals (created_by = Geräte-Benutzer, client_id oder `<id>-p`), nur bis 10 min nach dem Buchen, ohne Admin-PIN. Freibier geht zurück in den Bestand (`entry_void_core`). Antwort `{ok, open, fl}` oder `{ok:0, e:none|late}`.
- Firmware: 30 s nach dem Buchen Knopf „Rückgängig“ (Ergebnis-Bildschirm, danach anstelle des Hinweistexts auf dem Startbildschirm). Liegt der Strich noch in der Warteschlange, wird er lokal gestrichen, sonst geht `undo` an den Server.
- Pro Terminal in `cfg`: `dim` (Minuten, 0 = nie, Standard 3) und `dl` (Helligkeit in %, 5 bis 60, Standard 15). Erstes Antippen im abgedunkelten Zustand weckt nur auf. Im abgedunkelten Zustand läuft ein Bildschirmschoner (schwarz, fallende Plopp-Flaschen, Firmware ab 2.0.0-pre14); eine offene Admin-Sitzung wird dabei beendet, ein aufgelegter Chip weckt und bucht sofort. Bei `dim` = 0 gibt es keinen Schoner.
- Statusleiste: „N Striche warten“ wird bei Platzmangel zu „N warten“ bzw. „N“ gekürzt.

## v1.24.0: Töne (Firmware 1.6.0, Gehäuse mit Lautsprecher)
- Pro Terminal in `cfg`: `snd` (0/1, Standard 1) und `vol` (1 bis 10, Standard 5). Töne kommen über den Anschluss SPEAK (Verstärker an GPIO 26, LEDC-Kanal 2): Buchung, Fehler (roter Hinweis), Rückgängig.
- Gehäuse (terminal/case/plopp_terminal.scad): Parameter `lautsprecher` (Ø 22,8, 6,6 dick), verlängert das Gehäuse hinter dem NFC-Modul um etwa 20 mm. Aufnahme-Ring mit Schallöffnungen im Deckel, drei Niederhalter-Stifte in der Front.

## v1.25.0: Klangarten und Testton (Firmware 1.7.0)
- Pro Terminal in `cfg` zusätzlich: `st` (Klangart 0 bis 5: Plopp, Einfach, Glocke, Klick, Melodie, Zwitschern; `TERMINAL_SOUND_STYLES`), und die Testton-Felder `tst` (Zähler), `tt` (Klangart), `tv` (Lautstärke), `tk` (Art: 0 Buchung, 1 Fehler, 2 Rückgängig). Aktion `terminal_test` zählt `tst` hoch und erhöht `cfg_rev`; das Terminal spielt den Ton beim nächsten Abgleich einmal (merkt sich `tst` im Flash, spielt nach einem Neustart nichts nach). `terminal_cfg` behält die Testton-Felder.
- Firmware: Plopp-Sample (`plopp_sample.h`, erzeugt mit `terminal/tools/make_sample.py` aus assets/plopp.mp3, 11 kHz 8 Bit) über den eingebauten DAC, nur Kanal GPIO 26 (GPIO 25 ist der Touch-Takt, darf nicht in den DAC-Modus), die anderen Klangarten als Tonfolgen über LEDC.

## Web-Flasher und Anleitung (GitHub Pages)

`docs/flasher/index.html` ist eine Seite mit dem ESP-Web-Tools-Knopf. Der Workflow `.github/workflows/pages.yml` holt nach jedem Release `plopp-terminal-komplett.bin` und `manifest.json` (Firmware-Version), erzeugt daraus das Manifest für ESP Web Tools (Offset 0, Komplett-Abbild), baut aus `docs/01…03` per `tools/doku_pdf.py` (pandoc und Chrome) das PDF und veröffentlicht alles auf GitHub Pages. Einmalig nötig: Repository → Settings → Pages → Source „GitHub Actions“. Der Web-Flasher spielt bewusst die Komplett-Datei auf (Erstinstallation, löscht die Einstellungen); Updates laufen über `plopp-terminal-update.bin`.
