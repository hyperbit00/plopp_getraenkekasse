# Getränkekasse (Bierliste) – Projekt-Handover

Stand: 17.11.2026 · Version 1.13.1 · Ziel-URL: `https://example.org/getraenkekasse/`

## 1. Was ist das?

Eine Bierliste als PWA (installierbar auf dem Handy) für die Feuerwehr. Benutzer melden sich an, machen per Tipp auf das Flaschen-Symbol einen Strich (auch für andere), sehen ihren Verlauf und die offenen Beträge. Der Kassenwart legt den Preis fest, erfasst Zahlungen und erstellt Abrechnungen. Der Server-Admin verwaltet Benutzer.

**Technik:** PHP 8+ (kein Framework), SQLite (Datei), Vanilla-JavaScript-Single-Page-App, Service Worker. Keine externen Dienste/CDNs, alles läuft self-hosted (QR-Bibliothek `assets/qr.js` ist lokal, MIT-Lizenz, `qrcode-generator` von Kazuhiko Arase).

## 2. Dateien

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

## 3. Installation

1. Ordner `getraenkekasse/` per FTP nach `example.org/getraenkekasse/` hochladen (WordPress-Root; Ordner liegt neben WordPress, kollidiert nicht – falls WordPress-Permalinks den Pfad abfangen, die vorhandene `.htaccess` des Ordners ist bereits gesetzt).
2. Ordner `data/` muss für PHP beschreibbar sein (Rechte 755, notfalls 775).
3. `https://example.org/getraenkekasse/install.php` aufrufen → ersten Admin anlegen (Passwort mind. 8 Zeichen). Die Seite meldet fehlende PHP-Erweiterungen (`pdo_sqlite`).
4. **Vor der Einrichtung prüfen:** In `data/` darf **keine** `getraenkekasse.sqlite` liegen (sonst meldet `install.php` „bereits durchgeführt"). **`install.php` danach löschen** (sie ist nach dem ersten Admin ohnehin gesperrt).
5. **Kontrolle:** `…/getraenkekasse/data/` und `…/data/getraenkekasse.sqlite` im Browser aufrufen → muss 403/404 liefern. Bei Nginx (ignoriert `.htaccess`) oder falls erreichbar: in `config.php` `db_path` auf einen Pfad **außerhalb** des Web-Roots setzen (z. B. `/home/<user>/gk-data/getraenkekasse.sqlite`) und die vorhandene Datei dorthin verschieben.
6. In der App anmelden → Menü → Server-Admin → Benutzer anlegen; Kassenwart → Preis prüfen (Standard: Bier 1,50 €).

### Plopp-Subdomain (QR-Code-Ziel)
- Die Subdomain `plopp.example.org` zeigt direkt in den Ordner `getraenkekasse/` (Weiterleitung/Dokument-Root im Hosting). Ein eigener Subdomain-Ordner ist nicht nötig.
- `plopp.php` (und `index.php`, falls die Subdomain die Startseite aufruft) erkennt den Host `plopp.*` und leitet auf die Hauptadresse `canonical_url` aus `config.php` um (`https://example.org/getraenkekasse/?plopp=1`). Dadurch gibt es nur **einen** Login und **eine** installierte PWA (Cookies gelten je Domain). Nicht angemeldet: Login, danach direkt der Bier-Button.
- Die `.htaccess` leitet die Startseite der Subdomain zusätzlich auf `plopp.php` (nur Apache; ohne mod_rewrite greift die Erkennung in `index.php`).
- Die Hauptadresse ist im Webinterface änderbar (Server-Admin → Einstellungen → Adressen, Button „Aktuelle Adresse übernehmen“). Sicherung: Sie muss zur Adresse passen, unter der man gerade angemeldet ist, sonst wird die Speicherung abgelehnt. `canonical_url` in `config.php` ist nur der Startwert.
- Im App-Menü: Server-Admin → Einstellungen → Plopp-Link prüfen (`https://plopp.example.org`), speichern, dann **„A4-Aushang drucken“**: eine DIN-A4-Seite mit QR-Code, Adresse und Kurzanleitung (Anmelden, eigenes Bier, Bier für andere, anderer Tag, Überblick, Startbildschirm-Tipp), optional mit Preis und einer Zusatzzeile (z. B. Kassenwart/Telefon). Alternativ nur den QR-Code als PNG.

## 4. Rollen & Rechte

| Funktion | Benutzer | Benutzer-verwalter | Kassenwart | Server-Admin |
|---|:-:|:-:|:-:|:-:|
| Eigene Striche, Verlauf, Übersicht, Striche für andere | ✔ | ✔ | ✔ | ✔ |
| Eigenen Strich zurücknehmen (innerhalb Frist, Standard 30 min) | ✔ | ✔ | ✔ | ✔ |
| Neue (normale) Benutzer anlegen | – | ✔ | ✔ | ✔ |
| Passwort zurücksetzen (normale Benutzer) | – | ✔ | ✔ | ✔ |
| Passwort von Verwaltern/Kassenwarten zurücksetzen | – | – (Hinweis: Admin/Kassenwart fragen) | ✔ | ✔ |
| Löschung eines Benutzers **beantragen** | – | ✔ | – | – |
| Löschanträge **genehmigen/ablehnen** | – | – | ✔ | ✔ |
| Benutzer **löschen** (anonymisieren, nur bei 0 € offen) | – | – | ✔ (Benutzer, Verwalter) | ✔ |
| Bestehende Benutzer bearbeiten/deaktivieren (Anzeigename, Optionen) | – | – (Hinweis) | ✔ (Benutzer, Verwalter) | ✔ |
| Rolle „Benutzerverwalter“ vergeben/entziehen | – | – | ✔ | ✔ |
| Beliebige Striche/Zahlungen stornieren | – | – | ✔ | ✔ |
| Preis/Getränke, Zahlungen, Abrechnung, Statistik, CSV | – | – | ✔ | ✔ |
| Admins/Kassenwarte anlegen oder ändern, alle Rollen | – | – | – | ✔ |
| Einstellungen, QR/Aushang, Backup-Verwaltung, Protokoll | – | – | – | ✔ |

**Benutzerverwalter** und **Löschanträge** (seit 1.5.0): Der Benutzerverwalter ist ein normaler Benutzer mit Verwaltungsrecht, sieht aber keine Kasse. Er darf Benutzer nicht selbst löschen: „Löschung beantragen“ (nur für normale, aktive Benutzer, nicht für sich selbst, ein offener Antrag je Person) legt einen Eintrag in `user_requests` an. Kassenwart und Admin sehen beim Anmelden einen Hinweis, am Menü einen roten Zähler und unter Menü → Löschanträge die Liste (mit offenem Betrag der Person). **Genehmigen** = Konto deaktivieren und aus der Bierliste nehmen (Sitzungen und Passkeys werden entfernt; Striche und Zahlungen bleiben für Abrechnung/Statistik erhalten, ein offener Betrag bleibt sichtbar). **Ablehnen** lässt den Benutzer unverändert; beides mit Notiz und Protokolleintrag (`delete_request`, `delete_approved`, `delete_rejected`). Ein Antrag wird nur einmal entschieden. Der Antragsteller sieht den Stand unter Menü → Meine Löschanträge. Datensätze (Striche/Zahlungen) werden nie hart gelöscht (Nachvollziehbarkeit der Kasse). Eine Person ganz entfernen: „Benutzer löschen“ (anonymisiert, ab 1.12.0, siehe Änderungsprotokoll).

Benutzer-Optionen: *Mitglied der Bierliste* · *Muss Passwort bei erster Anmeldung ändern* · *Kann Passwort nicht ändern* · *Deaktiviert*. Hinweis: „Muss ändern" hat Vorrang vor „Kann nicht ändern" (sonst wäre der Erstwechsel unmöglich). Es bleibt immer mindestens ein aktiver Admin erhalten.

**Benutzerverwaltung durch den Kassenwart:** Unter Menü → Kassenwart → „Benutzer verwalten" kann der Kassenwart Benutzer **mit der Rolle „Benutzer"** anlegen und bearbeiten. Er kann keine Rollen vergeben (neue Benutzer sind immer normale Benutzer) und keine Admins oder Kassenwarte (auch nicht sich selbst) ändern – das wird serverseitig geprüft, nicht nur in der Oberfläche. Eigene Zugangsdaten ändert jeder über sein Menü.

## 5. Wichtige Fachregeln

- **Strich** = Datensatz (`entries`) mit Mitglied, Getränk, Anzahl, **Konsumtag** (`consumed_on`), **Preis-Snapshot**, Erfassungszeitpunkt und **Ersteller** (`created_by`). Wird für jemand anderen gestrichen, steht in Verlauf/Listen „durch <Name>" (Transparenz).
- **Anderer Tag:** Checkbox „Für einen anderen Tag / mehrere" → Datum (nicht in der Zukunft, max. 3 Jahre zurück) und Anzahl.
- **Preis:** Der Kassenwart ändert den Preis; er gilt nur für **neue** Striche, alte behalten ihren Preis. Preisänderungen stehen im Protokoll.
- **Mehrere Getränke:** bereits vorbereitet (Tabelle `drinks`, Auswahl-Chips erscheinen automatisch ab 2 aktiven Getränken, Verwaltung unter Kassenwart → Getränke & Preis). Aktuell existiert nur „Bier".
- **Zahlungen:** mit Datum, Betrag, optional Anzahl Striche und Notiz. Offene Striche werden **FIFO** berechnet (älteste Striche werden zuerst bezahlt, `ledger_from()` in `lib/core.php`). Überzahlung = Guthaben.
- **Storno statt Löschen:** Striche und Zahlungen werden nie gelöscht, nur storniert (nachvollziehbar, Protokoll `audit`).
- **Abrechnung pro Person:** Kassenwart → Person → „Abrechnung teilen": Text (WhatsApp, E-Mail, Teilen, Kopieren) und Bild (PNG). Zusätzlich „Offene Posten teilen" (alle Schuldner als Liste).
- **Statistik:** Gesamtstriche, Umsatz, bezahlt, offen, Monate, Wochentage, Rangliste, höchste offene Beträge. CSV-Exporte: Striche, Zahlungen, Übersicht.

## 5a. Plopp-Ton und Freibier

**Ton:** Abgespielt wird `assets/plopp.mp3` (0,6 s). Im Repo liegt ein selbst erzeugter, frei nutzbarer Platzhalter-Ton (synthetischer Plopp). Wer einen eigenen Ton möchte, ersetzt die Datei (siehe Abschnitt „Eigener Plopp-Ton“ in der README; Nutzungsrechte fremder Töne beachten, z. B. dürfen Töne von Brauerei-Webseiten oft nur privat genutzt werden und gehören nicht in ein öffentliches Repo). `assets/sound.js` lädt und dekodiert die Datei beim App-Start (Web Audio, kaum Verzögerung). Fehlt die Datei oder lässt sie sich nicht laden, erzeugt `playPop()` ersatzweise einen synthetischen Kronkorken-Plopp. Zum Austauschen einfach die Datei ersetzen (mp3, möglichst kurz). Zwei Schalter: Admin → Einstellungen → „Plopp-Ton beim Anstreichen erlauben“ (Standard an, Einstellung `sound_enabled`) und je Benutzer unter Menü → „Ton beim Anstreichen“ (Spalte `users.sound_on`, Standard an, gilt auf allen Geräten des Benutzers). Der Ton wird nur gespielt, wenn beide an sind. Auf iPhone/Android wird der Ton beim Tippen freigeschaltet (Browser-Vorgabe); ein stumm geschaltetes iPhone bleibt stumm.

**Freibier:** Menü → „Freibier“ (Kassenwart und Admin). Bestand in den Einstellungen `free_left` / `free_total`. „Neu setzen“ ersetzt, „Aufstocken“ erhöht beide Werte, „Beenden“ setzt beide auf 0. Beim Anstreichen (Strich mit **heutigem Datum** für ein bezahlpflichtiges Getränk) werden bis zu `qty` Biere kostenlos gebucht: Der Strich erhält Preis 0 und `entries.free=1`; bei mehreren Bieren wird in eine freie und eine normale Buchung geteilt. Der Bestand wird in derselben Transaktion (Schreibsperre) reduziert, daher keine Doppelvergabe bei gleichzeitigen Strichen (getestet mit 20 parallelen Strichen). Wird ein Freibier-Strich storniert, geht er in den Bestand zurück (höchstens bis `free_total`). Anzeige: 🎉-Zeile über der Flasche nur bei Bestand > 0, nach Einlösung die Meldung „Du hast ein Freibier eingelöst“. Im Verlauf Marke „🎉 Freibier“, CSV-Spalte „Freibier“. Aktionen stehen im Protokoll (`free_new`, `free_add`, `free_end`).

## 6. Dauerhafte Anmeldung

Sessions liegen in der Tabelle `sessions` (nur SHA-256 des Tokens). Das Cookie (`gk_session`, HttpOnly, SameSite=Lax, Secure bei HTTPS) läuft nach `session_days` (Standard 730 Tage) ab und wird bei Nutzung automatisch verlängert. Der Benutzer bleibt angemeldet, **bis er sich im Menü ausdrücklich abmeldet** (löscht Session + Cookie). Zusätzlich beenden Passwort-Reset, Passwortänderung (andere Geräte) und Deaktivierung die Sessions.

## 6a. Anmeldearten: Passwort, PIN, Wischmuster

Jeder Benutzer kann unter Menü → „Passwort / PIN / Muster ändern“ wählen:
- **Passwort** (mind. 6 Zeichen), **PIN** (4–8 Ziffern; einfache wie 0000/1234 werden abgelehnt) oder **Wischmuster** (3×3-Punkte, mind. 4 Punkte, wie bei Android; Zwischenpunkte werden automatisch mitgenommen). PIN und Muster werden zur Bestätigung zweimal eingegeben.
- Beim Login fragt die App zuerst den Benutzernamen (wird auf dem Gerät gemerkt) und zeigt dann Passwortfeld, Ziffernblock oder Muster-Feld. „Anderer Benutzer“ wechselt das Konto.
- Gespeichert wird immer nur ein Hash (`pw_hash`) plus die Art (`login_method`); beim Anmelden entscheidet der Server anhand der gespeicherten Art. Zum Ändern muss die aktuelle Anmeldung eingegeben werden; danach werden andere Geräte abgemeldet.
- Der erzwungene Erstwechsel („Muss Passwort bei erster Anmeldung ändern“) bietet ebenfalls alle drei Arten an. Die Option „Benutzer kann Passwort/PIN/Muster nicht ändern“ sperrt auch den Wechsel der Art.
- **Passwort zurücksetzen** (Admin/Kassenwart) setzt die Anmeldeart immer auf „Passwort“ zurück (temporäres Passwort).
- **Sicherheit:** PIN und Muster haben einen kleinen Wertebereich und werden deshalb strenger begrenzt: **5 Fehlversuche je Benutzer in 15 Minuten** bzw. 25 pro Tag (Passwort: 10 je 15 Minuten); zusätzlich 40 Fehlversuche je IP in 15 Minuten (gemeinsames WLAN). Erfolgreiche Anmeldung setzt den Zähler des Benutzers zurück. Wer sich vertippt hat, wird also kurzzeitig gesperrt (Kassenwart kann nichts entsperren, die Sperre läuft nach 15 Minuten ab). Wer besonders geschützte Konten möchte (Admin/Kassenwart), sollte ein langes Passwort verwenden.
- Hinweis: Die Anmeldeart eines Benutzernamens ist vor dem Login abfragbar (nötig für die Anzeige des richtigen Eingabefelds). Das verrät nur „Passwort, PIN oder Muster“, keine Zugangsdaten.
- **Update bestehender Installation:** Die Datenbankspalte `login_method` wird beim ersten Aufruf automatisch ergänzt (Standard „Passwort“). Neue Datei `assets/auth.js` mit hochladen.

## 6b. Benutzername (Login) und Anzeigename sind getrennt

- **Benutzername** = Login-Name. Der Benutzer ändert ihn selbst unter Menü → „Benutzername ändern“ (zur Bestätigung ist die aktuelle Anmeldung nötig; 2–32 Zeichen, nicht doppelt vergeben, Groß-/Kleinschreibung egal). Danach meldet er sich mit dem neuen Namen an; auf bereits angemeldeten Geräten bleibt die Anmeldung bestehen.
- **Anzeigename** = Name in allen Listen (Übersicht, „Andere“, Abrechnung, Kasse). Er kann **nur der Server-Admin** ändern (Benutzer bearbeiten). Striche, Zahlungen und Protokoll hängen an der internen ID, die Umbenennung des Logins ändert daran nichts.
- Ist „Benutzer kann Benutzername/Passwort/PIN/Muster nicht ändern“ gesetzt, ist auch die Änderung des Benutzernamens gesperrt. Jede Änderung steht im Protokoll (alt → neu).
- Auf anderen Geräten merkt sich die Login-Seite den alten Namen, falls man sich dort abmeldet: „Anderer Benutzer“ antippen und den neuen Namen eingeben.

## 6c. Anmeldung per Fingerabdruck / Face ID (Passkeys)

Technik: WebAuthn (Standard für Passkeys), eigene Prüfung ohne Fremdbibliothek in `lib/webauthn.php`; Tabellen `passkeys` und `webauthn_challenges`. Die Biometrie bleibt auf dem Handy, der Server speichert nur den öffentlichen Schlüssel und die Kennung des Geräts.
- Benutzer: Menü → „Fingerabdruck / Face ID“ → Gerät einrichten (bis zu 10 Geräte). Login-Seite: Button „Mit Fingerabdruck / Face ID anmelden“, kein Benutzername nötig.
- Voraussetzungen: **HTTPS** und Bildschirmsperre am Handy. Die Passkeys gehören zur Domain (z. B. `example.org`); wird die App unter einer anderen Domain betrieben, müssen sie neu eingerichtet werden. Die `plopp.`-Adresse leitet nur um und ist nicht betroffen.
- Sicherheit: einmalige Challenges (5 Minuten), Prüfung von Domain, Signatur, Nutzerverifizierung (Biometrie/PIN zwingend) und Zähler; Fehlversuche je IP begrenzt. Es wird nur „attestation none“ verwendet (keine Herstellerprüfung der Geräte). Unterstützt: ES256 (Android, iPhone, Chrome) und RS256 (Windows Hello).
- Verlorenes Handy: Kassenwart/Admin setzt das Passwort zurück – dabei werden **alle** Passkeys der Person entfernt (ebenso beim Notfallzugang `admin_reset.php`). Passkeys sind Teil der Datensicherung.
- Nicht erlaubt für Benutzer mit „darf Anmeldung nicht ändern“.
- Getestet mit virtuellem Authenticator in Chrome (Einrichten, Login, Zähler, manipulierte Signatur, Wiederholung, falsche Challenge, Reset). **Nicht getestet** auf echten Geräten (Safari/iPhone, Android-Chrome mit echter Biometrie) – bitte nach dem Hochladen einmal ausprobieren.

## 7. Mehrbenutzerbetrieb (gleichzeitiger Zugriff)

- SQLite mit `busy_timeout` 15 s und WAL-Modus (wenn das Dateisystem ihn erlaubt): gleichzeitige Leser blockieren nicht, Schreiber warten kurz statt zu scheitern.
- Alle Schreibvorgänge laufen in kurzen Transaktionen (`BEGIN IMMEDIATE`), alle Summen/Salden werden nur serverseitig berechnet – nie „lesen → im Browser ändern → zurückschreiben".
- **Idempotenz:** Jeder Strich/jede Zahlung trägt eine `client_id`. Doppeltipp oder Wiederholung bei schlechtem Netz erzeugt keinen zweiten Strich.
- Ansichten (Übersicht, Verlauf, Kasse) aktualisieren sich alle 30 s und beim Zurückkehren in die App, sofern nicht gerade ein Eingabefeld/Dialog aktiv ist.
- Getestet: 40 parallele Strich-Anfragen → exakt 40 Datensätze; 3 parallele Anfragen mit derselben `client_id` → 1 Datensatz.

## 8. Sicherheit

Passwörter, PINs und Muster nur als `password_hash` (bcrypt/Standard), Login-Bremse (Passwort 10, PIN/Muster 5 Fehlversuche / 15 min je Benutzer; 40 je IP), CSRF-Header auf allen schreibenden Aufrufen, ausschließlich Prepared Statements, Ausgabe im Browser nur über `textContent` (kein HTML-Einschleusen), Rechteprüfung bei jeder API-Aktion serverseitig, `lib/` und `data/` per `.htaccess` gesperrt, `config.php` gesperrt. **Empfehlung:** Seite nur über HTTPS betreiben.

## 8a. Einstellungen im Webinterface (Server-Admin → Einstellungen)

Name der App, Zeitzone, Frist zum Zurücknehmen, Sichtbarkeit der Übersicht, Dauer der Anmeldung (Tage), Hauptadresse, Plopp-Link, Aushang-Optionen (Preis, Zusatzzeile). Sie liegen in der Tabelle `settings`; Werte aus `config.php` gelten nur als Startwerte. **Nur in `config.php`** bleibt `db_path` (Speicherort der Datenbank – vor dem Start nötig und sicherheitsrelevant).

## 8b. Notfall: Admin-Passwort vergessen

Ohne Datenverlust, ohne Löschen der Datenbank. Voraussetzung: Dateizugriff auf den Server.
1. In `data/` eine Textdatei `admin-reset.key` anlegen, Inhalt = selbst gewähltes Geheimwort (mind. 8 Zeichen).
2. `…/getraenkekasse/admin_reset.php` aufrufen, Admin-Benutzername, Geheimwort und neues Passwort (mind. 8 Zeichen) eingeben.
3. Anmelden; der Admin muss sofort ein eigenes Passwort/PIN/Muster festlegen.

Sicherheit: Ohne die Datei ist die Seite wirkungslos („nicht aktiv“). Die Datei ist nur 60 Minuten gültig, liegt im gesperrten Ordner `data/` und wird nach Erfolg automatisch gelöscht (lässt sie sich nicht löschen, wird nichts geändert). Fehlversuche sind begrenzt (5 je 15 Minuten). Alle Sitzungen des Admins werden beendet, ein deaktiviertes Admin-Konto wird wieder aktiviert, der Vorgang steht im Protokoll (`admin_emergency_reset`). Die Seite `admin_reset.php` darf auf dem Server bleiben oder gelöscht werden.

## 9. Betrieb & Wartung

- **Backup-Verwaltung** (Menü → Server-Admin → Datensicherung): siehe Abschnitt 9a.
- **Update:** Dateien überschreiben, **`data/` und `config.php` nicht überschreiben**. Das Schema wird beim Start automatisch ergänzt (`CREATE TABLE IF NOT EXISTS`); bei künftigen Schema-Änderungen Migration in `init_schema()` ergänzen **und `SCHEMA_VERSION` in lib/core.php um 1 erhöhen**, sonst wird sie nicht ausgeführt.
- **PWA-Cache:** `index.php` hängt Datei-Zeitstempel an CSS/JS; nach einem Update laden Clients automatisch neu. Bei Bedarf `CACHE` in `sw.js` hochzählen.
- **Passwort vergessen:** Kassenwart/Admin setzt es zurück (Kasse → Person → Passwort). Ist der einzige Admin gesperrt: DB-Datei sichern, `users`-Tabelle mit einem SQLite-Tool bearbeiten oder `data/` leeren und `install.php` neu starten (löscht alle Daten!).
- **Fehlersuche:** API-Fehler erscheinen als rote Meldung; Server-Details im PHP-Error-Log (`Getraenkekasse DB: …`).

## 9a. Datensicherung (Backup-Verwaltung)

- **Automatisch jede Woche:** Beim Login **und** beim ersten App-Start einer Kalenderwoche (Anmeldungen bleiben ja dauerhaft bestehen, ein reiner „Login-Trigger" würde selten auslösen) prüft die App, ob für die aktuelle Kalenderwoche (ISO, Mo–So) schon eine Sicherung existiert, und legt sonst eine an. Gleichzeitige Aufrufe erzeugen nur **eine** Sicherung (Woche wird per Datenbank-Sperre reserviert); schlägt sie fehl, wird beim nächsten Aufruf neu versucht. Ein Fehler blockiert nie den Login.
- **Aufbewahrung:** Es werden die letzten *n* automatischen Sicherungen behalten (Standard 8, einstellbar 1–100); ältere werden gelöscht. Manuelle Sicherungen und „vor Wiederherstellung" (letzte 10) bleiben getrennt.
- **Verwaltung:** Liste mit Datum, Art (automatisch / manuell / vor Wiederherstellung / extern) und Größe; **Jetzt sichern**, **Download** (⬇), **Löschen**, **Wiederherstellen**, Automatik an/aus.
- **Wiederherstellen:** ersetzt Benutzer, Striche, Zahlungen, Preise, Einstellungen und Protokoll durch den Stand der Sicherung. Vorher wird automatisch eine Sicherheitskopie („vor Wiederherstellung") angelegt; Bestätigung durch Eintippen von WIEDERHERSTELLEN. Sicherungen mit älterem Datenbankschema funktionieren. Angemeldete Geräte bleiben angemeldet, sofern der Benutzer in der Sicherung existiert. Sicherungen ohne aktiven Admin werden abgelehnt.
- **Speicherort:** Ordner `backups/` neben der Datenbank (`data/backups/`), per `.htaccess` gesperrt; mit `backup_dir` in `config.php` änderbar (am besten außerhalb des Web-Roots). Eine fremde `.sqlite`-Datei per FTP in diesen Ordner gelegt, erscheint in der Liste als „extern" und kann wiederhergestellt werden.
- **Wichtig:** Sicherungen liegen auf demselben Server wie die Datenbank. Für echte Ausfallsicherheit gelegentlich eine Sicherung herunterladen und extern aufbewahren. Sicherungen enthalten Passwort-Hashes – nicht weitergeben.
- Dateien: `lib/backup.php`, API-Aktionen `backups_list`, `backup_create`, `backup_settings`, `backup_download`, `backup_delete`, `backup_restore`.

## 9b. Alle Striche löschen (Admin)

Einstellungen → „Gefahrenbereich“. Ablauf: Sicherheitsabfrage (mit Anzahl/Wert; optional „auch alle Zahlungen löschen“) → Passwortbestätigung des Admins (bei PIN/Muster-Admins deren PIN/Muster; 5 Fehlversuche je 15 Minuten) → automatische Sicherung `…_vor-loeschen.sqlite` → Löschen in einer Transaktion. Scheitert die Sicherung, wird nichts gelöscht. Es werden nur Striche (inkl. stornierter) bzw. Zahlungen entfernt; Benutzer, Preise, Freibier-Bestand und Einstellungen bleiben. Protokolleintrag `entries_delete_all`. Rückgängig nur über die Sicherung (Backup-Verwaltung → Wiederherstellen). Die letzten 10 Sicherungen dieser Art werden aufbewahrt.

## 9c. Bierliste zurücksetzen (Admin)

Einstellungen → Gefahrenbereich → „Bierliste zurücksetzen“ (kompletter Neustart, z. B. zum Jahreswechsel; „Alle Striche löschen“ aus 9b bleibt für den Teil-Fall). Ablauf mit zwei Bestätigungen: (1) Warnfenster mit Umfang (Striche, Zahlungen, offene Beträge, Freibier, Zahl der anonymisierten Benutzer), Haken „Ich habe verstanden“, optional „Protokoll leeren“; (2) ZURÜCKSETZEN eintippen und Passwort/PIN/Muster des Admins (5 Fehlversuche je 15 Minuten) → automatische Sicherung `…_vor-loeschen.sqlite` → Reset in einer Transaktion. Scheitert die Sicherung, wird nichts verändert.
- **Gelöscht:** `entries`, `payments`, Freibier-Bestand (0/0), anonymisierte Benutzer (`deleted_at` gesetzt) mit Sitzungen, Passkeys und Anträgen, abgeschlossene Löschanträge, optional das Protokoll.
- **Bleibt:** Benutzer inkl. Rollen/Anmeldung, offene Löschanträge, Getränke und Preise, Einstellungen, Backups, Protokoll (außer „leeren“). Neuer Protokolleintrag `bierliste_reset`.
- Rückgängig nur über Backup-Verwaltung → Wiederherstellen.

## 9d. Altschuld buchen

Kasse & Zahlungen → Person → „Altschuld buchen“ (Kassenwart/Admin). Tabelle `old_debts(member_id, booked_on, amount_cents, note, …, voided_*)`, nur als Eurobetrag, keine Striche. Saldo (`balance_cents`) = Striche + Altschuld − Zahlungen. `ledger_from()` rechnet Zahlungen zuerst auf die Altschuld an, dann FIFO auf die Striche; `old_open_cents` ist der noch offene Teil. Storno setzt `voided_at` (bleibt im Protokoll `old_debt_void`). Benutzer löschen geht erst bei Saldo 0, also nach Ausgleich oder Storno.

## 10. Bekannte Grenzen / Ideen für später

- Kein Offline-Loggen: ohne Verbindung zeigt die App eine Meldung (Daten werden bewusst nie gecacht). Möglicher Ausbau: Warteschlange in IndexedDB; die `client_id`-Idempotenz ist dafür schon vorhanden.
- Zahlungen sind betragsbasiert (optional mit Stückzahl); keine Online-Zahlungsanbindung.
- Mehrere Getränke sind angelegt, aber die Abrechnung zeigt sie nur in Summe; getrennte Statistik je Getränk wäre eine einfache Ergänzung.
- E-Mail-Versand erfolgt über das Mailprogramm des Geräts (`mailto:`), nicht serverseitig.
- Mögliche Erweiterungen: Erinnerungsliste „länger als X Tage offen", Jahresabschluss/Archiv, Push-Benachrichtigung, zweite Liste (z. B. Softdrinks/Kaffee) als eigenes Getränk.

## 11. Testprotokoll (Auslieferung)

API-Test mit PHP-Server: Login, erzwungener Passwortwechsel, Rollen-/Rechteprüfung (Benutzer erhält 403 auf Kassenfunktionen), Strich mit Datum, Zukunftsdatum abgelehnt, Zahlung + FIFO-Saldo, Guthaben, Preisänderung, CSV, Abmelden, 40 parallele Schreibzugriffe, Doppelsende-Schutz. UI-Rauchtest (jsdom) aller Ansichten ohne JavaScript-Fehler; Test in echtem Chrome (Desktop-Emulation): Login, Erstwechsel auf PIN, Wechsel auf Wischmuster, Login mit PIN/Muster, falsche Eingaben, Sperre nach 5 Fehlversuchen, A4-Aushang als PDF (1 Seite). **Nicht getestet:** Touch-Bedienung auf echten Handys (Muster wurde per Maus gezeichnet) und die Produktivumgebung auf example.org – bitte nach der Installation einmal kurz durchklicken (Login, Strich, Zahlung, Abrechnung, QR-Link).

## 12. Versionierung, Hilfe und Änderungsprotokoll

**Aktuelle Version: 1.17.3 (07.12.2026)** – Schema MAJOR.MINOR.PATCH (MAJOR = Umbau, MINOR = neue Funktion, PATCH = Fehlerbehebung).

Die Version steht nur an **einer** Stelle: `lib/version.php` (`APP_VERSION`, `APP_DATE`, Liste `app_changelog()`). Daraus werden abgeleitet: Anzeige auf Login-Seite und im Menü, die Seite „Was ist neu?“ (API `changelog`, nach Rolle gefiltert), der Hinweis nach einem Update und der Name des ZIP (`build_zip.sh`).

**Bei jedem Release:**
1. `APP_VERSION`/`APP_DATE` in `lib/version.php` erhöhen und oben in `app_changelog()` einen Eintrag ergänzen (nur für Benutzer Relevantes; Art `neu`/`besser`/`fix`; Zielgruppe `alle`/`kw`/`admin`).
2. In `sw.js` die Konstante `CACHE` auf `getraenkekasse-<Version>` setzen, sonst liefern Handys evtl. alte Dateien.
3. Neue Version in diesem Dokument (Abschnitt 12) eintragen. `build_zip.sh` bricht ab, wenn Version, `sw.js` und Handover nicht zusammenpassen.
4. `./build_zip.sh` ausführen – erzeugt `Getraenkekasse_v<Version>.zip` ohne Datenbank/Backups.

**Hilfe:** Texte in `assets/help.js` (Liste `HELP`, je Abschnitt Zielgruppe `alle`/`kw`/`admin`). Jeder sieht nur die Abschnitte seiner Rolle; es gibt eine Suche. Bei neuen Funktionen bitte Hilfetext ergänzen.

**Hinweis nach Update:** Beim ersten Start einer neuen Version erscheint einmalig „Neu in Version x“ mit Link zum Änderungsprotokoll (gemerkt im Browser unter `gk_seen_version`).

### Änderungen

- 1.17.3 (07.12.2026): Ursache des „Zurückspringens“: Hintergrundanfragen (resumeRefresh, 30-s-/60-s-Timer) liefen auch während der Erstanmeldung (`must_change_pw`); die Antwort `must_change` bzw. `auth` rief `showForcedChange()`/`showLogin()` erneut auf und baute den Bildschirm neu. Jetzt: Timer und resumeRefresh überspringen `must_change_pw`, `api()` schaltet nur um, wenn der Bildschirm nicht schon `[data-forced]` ist bzw. `S.me` gesetzt war. `modal()` hat die Option `sticky` (kein Schließen per Klick auf den Hintergrund oder Escape). Die Bestätigungsabfrage der Erstanmeldung nutzt sie, weil ein Klick neben die PIN-Eingabe sie sonst schloss und zur ersten Eingabe zurücksprang.
- 1.17.2 (07.12.2026): Login-Eingabe verschwand, wenn die Autofill-/Passwortmanager-Vorschläge des Handys weggetippt wurden. Benutzername-Feld jetzt autocomplete=off mit zufälligem name; `keepValue()` in auth.js stellt ein still (ohne input-Ereignis) geleertes Feld wieder her (Passwort- und Benutzerfeld, `secretField`). Eigenes Leeren im Code mit `clearField()`. Das Passwortfeld beim Login bleibt type=password/current-password, damit der Passwortmanager gespeicherte Passwörter anbieten kann.
- 1.17.1 (07.12.2026): Fix: „Was ist neu?“ brach ab, weil ein Changelog-Eintrag den Typ `info` hatte. Erlaubte Typen: `neu`, `besser`, `fix` (TYPE_LABEL in help.js); unbekannte Typen werden jetzt als „Neu“ angezeigt statt abzustürzen.
- 1.17.0 (07.12.2026): Erste Anmeldung (`must_change_pw`): `change_password` verlangt dann KEIN `current` mehr (die Sitzung kommt aus dem Login mit dem temporären Passwort; neue Eingabe darf nicht dem temporären Passwort entsprechen). Frontend `showForcedChange()` in app.js: Anmeldeart wählen → einmal eingeben → Modal „Bitte zur Bestätigung wiederholen“ → speichern → `boot()`. Neue Helfer in auth.js: `secretField()` (Textfeld mit CSS `-webkit-text-security`, kein type=password, autocomplete=off → keine Handy-Passwortvorschläge; Fallback type=password), `entryPad()`. `newSecretPicker` (Passwort ändern im Menü) nutzt ebenfalls `secretField`. Das Feld „aktuelle Anmeldung“ im normalen Ändern-Dialog bleibt Pflicht.
- 1.16.1 (19.11.2026): Fix: Beim Zurückkehren in die App wurde (v. a. als installierte Handy-App) nicht zuverlässig neu geladen. Jetzt `resumeRefresh()` in app.js auf visibilitychange, pageshow, focus und online, mit bis zu 3 Wiederholungen bei Netzfehlern; `refreshFree(true)` wirft Fehler weiter.
- 1.16.0 (19.11.2026): Mitgebrachtes: `purchases.donated` (SCHEMA_VERSION 5, Migration per ALTER), `purchase_add` mit `donated`=1 (Preis 0, Notiz = Spender Pflicht) und optional `to_free` (erhöht den Freibier-Zähler; beim Storno wird er NICHT automatisch zurückgenommen). Spenden zählen zum Soll-Bestand, nicht zum Ø-Einkaufspreis. `stats` liefert zusätzlich spent_cents, bought_qty, donated_qty, spend_months, shrink_qty/shrink_cents (Inventur-Differenzen, bewertet mit aktuellem Verkaufspreis); Statistik-Seite hat den Bereich „Einkauf & Bestand“.
- 1.15.0 (19.11.2026): „Einkauf & Bestand“ (Kassenwart/Admin; Seite `#/kasse/stock`). Tabellen `purchases` und `stocktakes`, `SCHEMA_VERSION` 4; API `stock_overview`, `purchase_add/void`, `stocktake_add/void`; `stock_calc()` in lib/core.php: Soll = letzte gültige Inventur + Einkäufe danach − Striche danach (Vergleich über `created_at`, nicht über das Strichdatum; ohne Inventur kein Soll). `bierliste_reset` löscht beides, `entries_delete_all` lässt Einkäufe/Inventuren stehen (Soll weicht danach ab, neue Inventur machen). `drink_delete` blockiert bei Einkäufen/Inventuren. Der Rückgängig-Knopf (Toast + „Zurück“ für `undo_minutes`) existierte schon.
- 1.14.1 (19.11.2026): Fix: `replaceChildren()` mit `null`-Argument zeigte „null“ als Text (Bier-Seite). Regel: bei `replaceChildren` nie `null`/`undefined` übergeben, sondern `.filter(Boolean)` verwenden (`h()` und `put()` ignorieren `null` selbst).
- 1.14.0 (19.11.2026): „Altschuld buchen“ (Kassenwart/Admin; Tabelle `old_debts`, `SCHEMA_VERSION` 3; API `old_debt_add`, `old_debt_void`; `history` liefert `old_debts` und `summary.old_cents/old_open_cents`). Altschuld = Eurobetrag ohne Striche, Pflicht-Notiz, Stornierbar. Saldo = Striche + Altschuld − Zahlungen; Zahlungen decken zuerst die Altschuld (`ledger_from($entries,$paid,$old)`), Rest FIFO die Striche. In Abrechnung, Statistik (`old_cents`), CSV „Übersicht“ (Spalte Altschuld), eigenem Verlauf. „Alle Striche löschen“ entfernt Altschulden nur zusammen mit den Zahlungen; „Bierliste zurücksetzen“ löscht sie immer.
- 1.13.1 (17.11.2026): Fehler „Datenbankfehler“ (SQLite „database is locked“) bei „Alle Striche löschen“/„Bierliste zurücksetzen“ auf Servern mit SQLite < 3.27 im WAL-Modus: Die Passwort-Abfrage blieb offen und blockierte die Backup-Kopie (`backup_copy_locked`). Abfrage wird jetzt vor dem Backup geschlossen (`closeCursor`). Regel für künftigen Code: vor `backup_create()` keine offenen Abfragen (`$st`) halten. Server-Admins sehen bei Datenbankfehlern die technische Ursache.
- 1.13.0 (17.11.2026): „Bierliste zurücksetzen“ (nur Server-Admin, Einstellungen → Gefahrenbereich, API `reset_info` / `bierliste_reset`, siehe Abschnitt 9c). Löscht alle Striche und Zahlungen, setzt Freibier auf 0/0 und entfernt anonymisierte Benutzer samt ihrer Anträge endgültig; abgeschlossene Löschanträge werden geleert, Protokoll optional. Benutzer, Rollen, Getränke, Preise, Einstellungen bleiben.
- 1.12.0 (17.11.2026): „Benutzer löschen“ (Kassenwart/Admin, API `user_delete`, Button im Dialog „Benutzer bearbeiten“). Nur möglich bei Saldo 0 (weder offen noch Guthaben), nicht für sich selbst, Admins/Kassenwarte nur durch Admin. Es wird **anonymisiert**, nicht hart gelöscht: `users.deleted_at` gesetzt (neue Spalte, `SCHEMA_VERSION` 2), Anzeigename „Gelöschter Benutzer“, Benutzername `geloescht-<id>`, Zufallspasswort, Rolle `user`, inaktiv, Sitzungen/Passkeys entfernt, offene Löschanträge abgelehnt. Striche und Zahlungen bleiben (Fremdschlüssel, Kassenabschluss, Statistik). Gelöschte Benutzer erscheinen nicht mehr in `users_list`. Das Protokoll (`user_delete`) hält den alten Namen fest (Nachvollziehbarkeit der Kasse). Rückgängig nur über Backup.
- 1.11.0 (17.11.2026): Import erweitert: Eingabe als `people` (first/last/password) statt nur CSV, Passwort wird im Client nach gewähltem Modus (Kombination/gleich/einzeln) berechnet und mitgeschickt (Server: 4–72 Zeichen, hasht), `must_change` wählbar, Zeilen abwählen/entfernen, Ergebnisübersicht mit Druck (`#printarea`), Text/WhatsApp (`shareModal`) und CSV. Der Server gibt Passwörter nicht zurück.
- 1.10.0 (17.11.2026): Benutzer-Import per CSV (Kassenwart/Admin): `users_import_preview` / `users_import` in api.php, Logik in lib/userimport.php (`ui_parse`, `ui_slug`, `ui_plan`), UI `adminImport()` unter `#/admin/import`. Benutzername = erster Vorname (klein, ohne Umlaute), bei Kollision + Anfangsbuchstabe(n) des Nachnamens, Initialpasswort = Nachname (Mindestlänge 6 gilt hier nicht, `must_change_pw=1`). Import prüft die Vorschau erneut in der Transaktion (`expect`).
- 1.9.0 (15.11.2026): Schalter „Freibier einlösen“ im Strich-Dialog; ausgeschaltet sendet der Client `no_free=1` an `entry_add` (normaler bezahlter Strich, Freibier-Bestand bleibt), dazu Konfetti (`confetti()` in app.js) und Dankestext.
- 1.8.0 (15.11.2026): Getränke ohne Striche löschbar (`drink_delete`, Kassenwart/Admin; mit Strichen nur deaktivierbar, letztes aktives Getränk bleibt).
- 1.7.5 (15.11.2026): Backup-Fallback für SQLite < 3.27 (`backup_copy_locked()` in lib/backup.php: Dateikopie unter `BEGIN IMMEDIATE`, danach `quick_check`), da `VACUUM INTO` dort nicht existiert.
- 1.7.4 (14.11.2026): Stocken in der installierten Android-App beim schnellen Tab-Wechsel: Tabs unten nutzen `history.replaceState` + `route()` statt neuer Verlaufseinträge; Freibier-Animation nicht mehr endlos.
- 1.7.3 (14.11.2026): Schnelles Wechseln der Menüpunkte staut nichts mehr (Client bricht veraltete Ladeanfragen ab, nur die letzte Seite wird gerendert); Schema-Prüfung nur noch bei Änderung über `PRAGMA user_version` (`SCHEMA_VERSION` in lib/core.php).
- 1.7.2 (14.11.2026): Toast-Meldungen blockieren die untere Navigation nicht mehr (pointer-events, Schließen bei Seitenwechsel/Tippen auf die Leiste).
- 1.7.1 (14.11.2026): Plopp-Ton wird aus `assets/plopp.mp3` geladen (im Repo: synthetischer Platzhalter).
- 1.7.0 (14.11.2026): Preis unter der Flasche zeigt bei Freibier 0,00 €; Admin: „Alle Striche löschen“ im Gefahrenbereich (Sicherheitsabfrage + Passwort + Auto-Backup, siehe Abschnitt 9b).
- 1.6.0 (14.11.2026): Plopp-Ton beim Anstreichen (Admin-Schalter + persönlicher Schalter je Benutzer, Standard an); Freibier-Verwaltung durch Kassenwart/Admin mit 🎉-Anzeige „Noch x von y“ (siehe Abschnitt 5a).
- 1.5.1 (14.11.2026): Stornos zeigen „storniert von … am …“ (Striche und Zahlungen, für alle sichtbar); CSV-Export mit Spalte „Storniert von“.
- 1.5.0 (14.11.2026): Neue Rolle „Benutzerverwalter“ (Benutzer anlegen, Passwörter normaler Benutzer zurücksetzen, Löschung beantragen); Löschanträge mit Prüfung durch Kassenwart/Admin; Kassenwart darf die Rolle Benutzerverwalter vergeben (siehe Abschnitt 4).
- 1.4.0 (14.11.2026): Anmeldung per Fingerabdruck/Face ID (Passkeys/WebAuthn), siehe Abschnitt 6c.
- 1.3.1 (14.11.2026): `.htaccess` sperrt HANDOVER.md und andere interne Dateien; Notfallzugang `admin_reset.php` für vergessene Admin-Passwörter (siehe Abschnitt 8b).
- 1.3.0 (14.11.2026): Button „App installieren“ (Login-Seite und Menü): Android über den Browser-Installationsdialog (`beforeinstallprompt`), iPhone mit Anleitung für Safari; nur auf Handys und nur wenn noch nicht installiert.
- 1.2.0 (14.11.2026): Hilfe und „Was ist neu?“ in der App; Versionsanzeige; Benutzerverwaltung auch für den Kassenwart (nur normale Benutzer); Backup-Verwaltung mit automatischer Wochen-Sicherung; `install.php` sperrt nur bei vorhandenem Admin.
- 1.1.0 (14.11.2026): Anmeldung per Passwort, PIN oder Wischmuster; Benutzername selbst änderbar (Anzeigename nur durch Admin); Einstellungen im Webinterface; A4-Aushang mit QR-Code und Kurzanleitung; Plopp-Weiterleitung hostabhängig (`plopp.php`/`index.php`).
- 1.0.0 (14.11.2026): Erstversion (Strichliste, Verlauf, Übersicht, Kasse, Abrechnung, Statistik, CSV, Rollen, PWA).


## 10. Plopp-Terminal (ESP32, seit 1.18.0, Verwaltung im Menü seit 1.18.1)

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
- Pro Terminal in `cfg`: `dim` (Minuten, 0 = nie, Standard 3) und `dl` (Helligkeit in %, 5 bis 60, Standard 15). Erstes Antippen im abgedunkelten Zustand weckt nur auf.
- Statusleiste: „N Striche warten“ wird bei Platzmangel zu „N warten“ bzw. „N“ gekürzt.

## v1.24.0: Töne (Firmware 1.6.0, Gehäuse mit Lautsprecher)
- Pro Terminal in `cfg`: `snd` (0/1, Standard 1) und `vol` (1 bis 10, Standard 5). Töne kommen über den Anschluss SPEAK (Verstärker an GPIO 26, LEDC-Kanal 2): Buchung, Fehler (roter Hinweis), Rückgängig.
- Gehäuse (terminal/case/plopp_terminal.scad): Parameter `lautsprecher` (Ø 22,8, 6,6 dick), verlängert das Gehäuse hinter dem NFC-Modul um etwa 20 mm. Aufnahme-Ring mit Schallöffnungen im Deckel, drei Niederhalter-Stifte in der Front.

## v1.25.0: Klangarten und Testton (Firmware 1.7.0)
- Pro Terminal in `cfg` zusätzlich: `st` (Klangart 0 bis 5: Plopp, Einfach, Glocke, Klick, Melodie, Zwitschern; `TERMINAL_SOUND_STYLES`), und die Testton-Felder `tst` (Zähler), `tt` (Klangart), `tv` (Lautstärke), `tk` (Art: 0 Buchung, 1 Fehler, 2 Rückgängig). Aktion `terminal_test` zählt `tst` hoch und erhöht `cfg_rev`; das Terminal spielt den Ton beim nächsten Abgleich einmal (merkt sich `tst` im Flash, spielt nach einem Neustart nichts nach). `terminal_cfg` behält die Testton-Felder.
- Firmware: Plopp-Sample (`plopp_sample.h`, erzeugt mit `terminal/tools/make_sample.py` aus assets/plopp.mp3, 11 kHz 8 Bit) über den eingebauten DAC, nur Kanal GPIO 26 (GPIO 25 ist der Touch-Takt, darf nicht in den DAC-Modus), die anderen Klangarten als Tonfolgen über LEDC.
