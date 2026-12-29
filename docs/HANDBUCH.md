# Getränkekasse – Handbuch für Betrieb und Verwaltung

Dieses Handbuch beschreibt Installation, Rollen, Abläufe und Wartung der Getränkekasse (Bierliste). Technische Hintergründe stehen in [ENTWICKLUNG.md](ENTWICKLUNG.md), die Versionshistorie in [CHANGELOG.md](CHANGELOG.md). Die Adressen in diesem Text (`example.org`) sind Platzhalter für deine eigene Domain.

## Was ist das?

Eine Bierliste als PWA (installierbar auf dem Handy) für die Feuerwehr. Benutzer melden sich an, machen per Tipp auf das Flaschen-Symbol einen Strich (auch für andere), sehen ihren Verlauf und die offenen Beträge. Der Kassenwart legt den Preis fest, erfasst Zahlungen und erstellt Abrechnungen. Der Server-Admin verwaltet Benutzer.

**Technik:** PHP 8+ (kein Framework), SQLite (Datei), Vanilla-JavaScript-Single-Page-App, Service Worker. Keine externen Dienste/CDNs, alles läuft self-hosted (QR-Bibliothek `assets/qr.js` ist lokal, MIT-Lizenz, `qrcode-generator` von Kazuhiko Arase).

## Installation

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

## Rollen & Rechte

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

## Wichtige Fachregeln

- **Strich** = Datensatz (`entries`) mit Mitglied, Getränk, Anzahl, **Konsumtag** (`consumed_on`), **Preis-Snapshot**, Erfassungszeitpunkt und **Ersteller** (`created_by`). Wird für jemand anderen gestrichen, steht in Verlauf/Listen „durch <Name>" (Transparenz).
- **Anderer Tag:** Checkbox „Für einen anderen Tag / mehrere" → Datum (nicht in der Zukunft, max. 3 Jahre zurück) und Anzahl.
- **Preis:** Der Kassenwart ändert den Preis; er gilt nur für **neue** Striche, alte behalten ihren Preis. Preisänderungen stehen im Protokoll.
- **Mehrere Getränke:** bereits vorbereitet (Tabelle `drinks`, Auswahl-Chips erscheinen automatisch ab 2 aktiven Getränken, Verwaltung unter Kassenwart → Getränke & Preis). Aktuell existiert nur „Bier".
- **Zahlungen:** mit Datum, Betrag, optional Anzahl Striche und Notiz. Offene Striche werden **FIFO** berechnet (älteste Striche werden zuerst bezahlt, `ledger_from()` in `lib/core.php`). Überzahlung = Guthaben.
- **Storno statt Löschen:** Striche und Zahlungen werden nie gelöscht, nur storniert (nachvollziehbar, Protokoll `audit`).
- **Abrechnung pro Person:** Kassenwart → Person → „Abrechnung teilen": Text (WhatsApp, E-Mail, Teilen, Kopieren) und Bild (PNG). Zusätzlich „Offene Posten teilen" (alle Schuldner als Liste).
- **Statistik:** Gesamtstriche, Umsatz, bezahlt, offen, Monate, Wochentage, Rangliste, höchste offene Beträge. CSV-Exporte: Striche, Zahlungen, Übersicht.

## Plopp-Ton und Freibier

**Ton:** Abgespielt wird `assets/plopp.mp3` (0,6 s). Im Repo liegt ein selbst erzeugter, frei nutzbarer Platzhalter-Ton (synthetischer Plopp). Wer einen eigenen Ton möchte, ersetzt die Datei (siehe Abschnitt „Eigener Plopp-Ton“ in der README; Nutzungsrechte fremder Töne beachten, z. B. dürfen Töne von Brauerei-Webseiten oft nur privat genutzt werden und gehören nicht in ein öffentliches Repo). `assets/sound.js` lädt und dekodiert die Datei beim App-Start (Web Audio, kaum Verzögerung). Fehlt die Datei oder lässt sie sich nicht laden, erzeugt `playPop()` ersatzweise einen synthetischen Kronkorken-Plopp. Zum Austauschen einfach die Datei ersetzen (mp3, möglichst kurz). Zwei Schalter: Admin → Einstellungen → „Plopp-Ton beim Anstreichen erlauben“ (Standard an, Einstellung `sound_enabled`) und je Benutzer unter Menü → „Ton beim Anstreichen“ (Spalte `users.sound_on`, Standard an, gilt auf allen Geräten des Benutzers). Der Ton wird nur gespielt, wenn beide an sind. Auf iPhone/Android wird der Ton beim Tippen freigeschaltet (Browser-Vorgabe); ein stumm geschaltetes iPhone bleibt stumm.

**Freibier:** Menü → „Freibier“ (Kassenwart und Admin). Bestand in den Einstellungen `free_left` / `free_total`. „Neu setzen“ ersetzt, „Aufstocken“ erhöht beide Werte, „Beenden“ setzt beide auf 0. Beim Anstreichen (Strich mit **heutigem Datum** für ein bezahlpflichtiges Getränk) werden bis zu `qty` Biere kostenlos gebucht: Der Strich erhält Preis 0 und `entries.free=1`; bei mehreren Bieren wird in eine freie und eine normale Buchung geteilt. Der Bestand wird in derselben Transaktion (Schreibsperre) reduziert, daher keine Doppelvergabe bei gleichzeitigen Strichen (getestet mit 20 parallelen Strichen). Wird ein Freibier-Strich storniert, geht er in den Bestand zurück (höchstens bis `free_total`). Anzeige: 🎉-Zeile über der Flasche nur bei Bestand > 0, nach Einlösung die Meldung „Du hast ein Freibier eingelöst“. Im Verlauf Marke „🎉 Freibier“, CSV-Spalte „Freibier“. Aktionen stehen im Protokoll (`free_new`, `free_add`, `free_end`).

## Dauerhafte Anmeldung

Sessions liegen in der Tabelle `sessions` (nur SHA-256 des Tokens). Das Cookie (`gk_session`, HttpOnly, SameSite=Lax, Secure bei HTTPS) läuft nach `session_days` (Standard 730 Tage) ab und wird bei Nutzung automatisch verlängert. Der Benutzer bleibt angemeldet, **bis er sich im Menü ausdrücklich abmeldet** (löscht Session + Cookie). Zusätzlich beenden Passwort-Reset, Passwortänderung (andere Geräte) und Deaktivierung die Sessions.

## Anmeldearten: Passwort, PIN, Wischmuster

Jeder Benutzer kann unter Menü → „Passwort / PIN / Muster ändern“ wählen:
- **Passwort** (mind. 6 Zeichen), **PIN** (4–8 Ziffern; einfache wie 0000/1234 werden abgelehnt) oder **Wischmuster** (3×3-Punkte, mind. 4 Punkte, wie bei Android; Zwischenpunkte werden automatisch mitgenommen). PIN und Muster werden zur Bestätigung zweimal eingegeben.
- Beim Login fragt die App zuerst den Benutzernamen (wird auf dem Gerät gemerkt) und zeigt dann Passwortfeld, Ziffernblock oder Muster-Feld. „Anderer Benutzer“ wechselt das Konto.
- Gespeichert wird immer nur ein Hash (`pw_hash`) plus die Art (`login_method`); beim Anmelden entscheidet der Server anhand der gespeicherten Art. Zum Ändern muss die aktuelle Anmeldung eingegeben werden; danach werden andere Geräte abgemeldet.
- Der erzwungene Erstwechsel („Muss Passwort bei erster Anmeldung ändern“) bietet ebenfalls alle drei Arten an. Die Option „Benutzer kann Passwort/PIN/Muster nicht ändern“ sperrt auch den Wechsel der Art.
- **Passwort zurücksetzen** (Admin/Kassenwart) setzt die Anmeldeart immer auf „Passwort“ zurück (temporäres Passwort).
- **Sicherheit:** PIN und Muster haben einen kleinen Wertebereich und werden deshalb strenger begrenzt: **5 Fehlversuche je Benutzer in 15 Minuten** bzw. 25 pro Tag (Passwort: 10 je 15 Minuten); zusätzlich 40 Fehlversuche je IP in 15 Minuten (gemeinsames WLAN). Erfolgreiche Anmeldung setzt den Zähler des Benutzers zurück. Wer sich vertippt hat, wird also kurzzeitig gesperrt (Kassenwart kann nichts entsperren, die Sperre läuft nach 15 Minuten ab). Wer besonders geschützte Konten möchte (Admin/Kassenwart), sollte ein langes Passwort verwenden.
- Hinweis: Die Anmeldeart eines Benutzernamens ist vor dem Login abfragbar (nötig für die Anzeige des richtigen Eingabefelds). Das verrät nur „Passwort, PIN oder Muster“, keine Zugangsdaten.
- **Update bestehender Installation:** Die Datenbankspalte `login_method` wird beim ersten Aufruf automatisch ergänzt (Standard „Passwort“). Neue Datei `assets/auth.js` mit hochladen.

## Benutzername (Login) und Anzeigename sind getrennt

- **Benutzername** = Login-Name. Der Benutzer ändert ihn selbst unter Menü → „Benutzername ändern“ (zur Bestätigung ist die aktuelle Anmeldung nötig; 2–32 Zeichen, nicht doppelt vergeben, Groß-/Kleinschreibung egal). Danach meldet er sich mit dem neuen Namen an; auf bereits angemeldeten Geräten bleibt die Anmeldung bestehen.
- **Anzeigename** = Name in allen Listen (Übersicht, „Andere“, Abrechnung, Kasse). Er kann **nur der Server-Admin** ändern (Benutzer bearbeiten). Striche, Zahlungen und Protokoll hängen an der internen ID, die Umbenennung des Logins ändert daran nichts.
- Ist „Benutzer kann Benutzername/Passwort/PIN/Muster nicht ändern“ gesetzt, ist auch die Änderung des Benutzernamens gesperrt. Jede Änderung steht im Protokoll (alt → neu).
- Auf anderen Geräten merkt sich die Login-Seite den alten Namen, falls man sich dort abmeldet: „Anderer Benutzer“ antippen und den neuen Namen eingeben.

## Anmeldung per Fingerabdruck / Face ID (Passkeys)

Technik: WebAuthn (Standard für Passkeys), eigene Prüfung ohne Fremdbibliothek in `lib/webauthn.php`; Tabellen `passkeys` und `webauthn_challenges`. Die Biometrie bleibt auf dem Handy, der Server speichert nur den öffentlichen Schlüssel und die Kennung des Geräts.
- Benutzer: Menü → „Fingerabdruck / Face ID“ → Gerät einrichten (bis zu 10 Geräte). Login-Seite: Button „Mit Fingerabdruck / Face ID anmelden“, kein Benutzername nötig.
- Voraussetzungen: **HTTPS** und Bildschirmsperre am Handy. Die Passkeys gehören zur Domain (z. B. `example.org`); wird die App unter einer anderen Domain betrieben, müssen sie neu eingerichtet werden. Die `plopp.`-Adresse leitet nur um und ist nicht betroffen.
- Sicherheit: einmalige Challenges (5 Minuten), Prüfung von Domain, Signatur, Nutzerverifizierung (Biometrie/PIN zwingend) und Zähler; Fehlversuche je IP begrenzt. Es wird nur „attestation none“ verwendet (keine Herstellerprüfung der Geräte). Unterstützt: ES256 (Android, iPhone, Chrome) und RS256 (Windows Hello).
- Verlorenes Handy: Kassenwart/Admin setzt das Passwort zurück – dabei werden **alle** Passkeys der Person entfernt (ebenso beim Notfallzugang `admin_reset.php`). Passkeys sind Teil der Datensicherung.
- Nicht erlaubt für Benutzer mit „darf Anmeldung nicht ändern“.
- Getestet mit virtuellem Authenticator in Chrome (Einrichten, Login, Zähler, manipulierte Signatur, Wiederholung, falsche Challenge, Reset). **Nicht getestet** auf echten Geräten (Safari/iPhone, Android-Chrome mit echter Biometrie) – bitte nach dem Hochladen einmal ausprobieren.

## Einstellungen im Webinterface (Server-Admin → Einstellungen)

Name der App, Zeitzone, Frist zum Zurücknehmen, Sichtbarkeit der Übersicht, Dauer der Anmeldung (Tage), Hauptadresse, Plopp-Link, Aushang-Optionen (Preis, Zusatzzeile). Sie liegen in der Tabelle `settings`; Werte aus `config.php` gelten nur als Startwerte. **Nur in `config.php`** bleibt `db_path` (Speicherort der Datenbank – vor dem Start nötig und sicherheitsrelevant).

## Notfall: Admin-Passwort vergessen

Ohne Datenverlust, ohne Löschen der Datenbank. Voraussetzung: Dateizugriff auf den Server.
1. In `data/` eine Textdatei `admin-reset.key` anlegen, Inhalt = selbst gewähltes Geheimwort (mind. 8 Zeichen).
2. `…/getraenkekasse/admin_reset.php` aufrufen, Admin-Benutzername, Geheimwort und neues Passwort (mind. 8 Zeichen) eingeben.
3. Anmelden; der Admin muss sofort ein eigenes Passwort/PIN/Muster festlegen.

Sicherheit: Ohne die Datei ist die Seite wirkungslos („nicht aktiv“). Die Datei ist nur 60 Minuten gültig, liegt im gesperrten Ordner `data/` und wird nach Erfolg automatisch gelöscht (lässt sie sich nicht löschen, wird nichts geändert). Fehlversuche sind begrenzt (5 je 15 Minuten). Alle Sitzungen des Admins werden beendet, ein deaktiviertes Admin-Konto wird wieder aktiviert, der Vorgang steht im Protokoll (`admin_emergency_reset`). Die Seite `admin_reset.php` darf auf dem Server bleiben oder gelöscht werden.

## Betrieb & Wartung

- **Backup-Verwaltung** (Menü → Server-Admin → Datensicherung): siehe „Datensicherung“ weiter unten.
- **Update:** Dateien überschreiben, **`data/` und `config.php` nicht überschreiben**. Das Schema wird beim Start automatisch ergänzt (`CREATE TABLE IF NOT EXISTS`); bei künftigen Schema-Änderungen Migration in `init_schema()` ergänzen **und `SCHEMA_VERSION` in lib/core.php um 1 erhöhen**, sonst wird sie nicht ausgeführt.
- **PWA-Cache:** `index.php` hängt Datei-Zeitstempel an CSS/JS; nach einem Update laden Clients automatisch neu. Bei Bedarf `CACHE` in `sw.js` hochzählen.
- **Passwort vergessen:** Kassenwart/Admin setzt es zurück (Kasse → Person → Passwort). Ist der einzige Admin gesperrt: DB-Datei sichern, `users`-Tabelle mit einem SQLite-Tool bearbeiten oder `data/` leeren und `install.php` neu starten (löscht alle Daten!).
- **Fehlersuche:** API-Fehler erscheinen als rote Meldung; Server-Details im PHP-Error-Log (`Getraenkekasse DB: …`).

## Datensicherung (Backup-Verwaltung)

- **Automatisch jede Woche:** Beim Login **und** beim ersten App-Start einer Kalenderwoche (Anmeldungen bleiben ja dauerhaft bestehen, ein reiner „Login-Trigger" würde selten auslösen) prüft die App, ob für die aktuelle Kalenderwoche (ISO, Mo–So) schon eine Sicherung existiert, und legt sonst eine an. Gleichzeitige Aufrufe erzeugen nur **eine** Sicherung (Woche wird per Datenbank-Sperre reserviert); schlägt sie fehl, wird beim nächsten Aufruf neu versucht. Ein Fehler blockiert nie den Login.
- **Aufbewahrung:** Es werden die letzten *n* automatischen Sicherungen behalten (Standard 8, einstellbar 1–100); ältere werden gelöscht. Manuelle Sicherungen und „vor Wiederherstellung" (letzte 10) bleiben getrennt.
- **Verwaltung:** Liste mit Datum, Art (automatisch / manuell / vor Wiederherstellung / extern) und Größe; **Jetzt sichern**, **Download** (⬇), **Löschen**, **Wiederherstellen**, Automatik an/aus.
- **Wiederherstellen:** ersetzt Benutzer, Striche, Zahlungen, Preise, Einstellungen und Protokoll durch den Stand der Sicherung. Vorher wird automatisch eine Sicherheitskopie („vor Wiederherstellung") angelegt; Bestätigung durch Eintippen von WIEDERHERSTELLEN. Sicherungen mit älterem Datenbankschema funktionieren. Angemeldete Geräte bleiben angemeldet, sofern der Benutzer in der Sicherung existiert. Sicherungen ohne aktiven Admin werden abgelehnt.
- **Speicherort:** Ordner `backups/` neben der Datenbank (`data/backups/`), per `.htaccess` gesperrt; mit `backup_dir` in `config.php` änderbar (am besten außerhalb des Web-Roots). Eine fremde `.sqlite`-Datei per FTP in diesen Ordner gelegt, erscheint in der Liste als „extern" und kann wiederhergestellt werden.
- **Wichtig:** Sicherungen liegen auf demselben Server wie die Datenbank. Für echte Ausfallsicherheit gelegentlich eine Sicherung herunterladen und extern aufbewahren. Sicherungen enthalten Passwort-Hashes – nicht weitergeben.
- Dateien: `lib/backup.php`, API-Aktionen `backups_list`, `backup_create`, `backup_settings`, `backup_download`, `backup_delete`, `backup_restore`.

## Alle Striche löschen (Admin)

Einstellungen → „Gefahrenbereich“. Ablauf: Sicherheitsabfrage (mit Anzahl/Wert; optional „auch alle Zahlungen löschen“) → Passwortbestätigung des Admins (bei PIN/Muster-Admins deren PIN/Muster; 5 Fehlversuche je 15 Minuten) → automatische Sicherung `…_vor-loeschen.sqlite` → Löschen in einer Transaktion. Scheitert die Sicherung, wird nichts gelöscht. Es werden nur Striche (inkl. stornierter) bzw. Zahlungen entfernt; Benutzer, Preise, Freibier-Bestand und Einstellungen bleiben. Protokolleintrag `entries_delete_all`. Rückgängig nur über die Sicherung (Backup-Verwaltung → Wiederherstellen). Die letzten 10 Sicherungen dieser Art werden aufbewahrt.

## Bierliste zurücksetzen (Admin)

Einstellungen → Gefahrenbereich → „Bierliste zurücksetzen“ (kompletter Neustart, z. B. zum Jahreswechsel; „Alle Striche löschen“ aus 9b bleibt für den Teil-Fall). Ablauf mit zwei Bestätigungen: (1) Warnfenster mit Umfang (Striche, Zahlungen, offene Beträge, Freibier, Zahl der anonymisierten Benutzer), Haken „Ich habe verstanden“, optional „Protokoll leeren“; (2) ZURÜCKSETZEN eintippen und Passwort/PIN/Muster des Admins (5 Fehlversuche je 15 Minuten) → automatische Sicherung `…_vor-loeschen.sqlite` → Reset in einer Transaktion. Scheitert die Sicherung, wird nichts verändert.
- **Gelöscht:** `entries`, `payments`, Freibier-Bestand (0/0), anonymisierte Benutzer (`deleted_at` gesetzt) mit Sitzungen, Passkeys und Anträgen, abgeschlossene Löschanträge, optional das Protokoll.
- **Bleibt:** Benutzer inkl. Rollen/Anmeldung, offene Löschanträge, Getränke und Preise, Einstellungen, Backups, Protokoll (außer „leeren“). Neuer Protokolleintrag `bierliste_reset`.
- Rückgängig nur über Backup-Verwaltung → Wiederherstellen.

## Altschuld buchen

Kasse & Zahlungen → Person → „Altschuld buchen“ (Kassenwart/Admin). Tabelle `old_debts(member_id, booked_on, amount_cents, note, …, voided_*)`, nur als Eurobetrag, keine Striche. Saldo (`balance_cents`) = Striche + Altschuld − Zahlungen. `ledger_from()` rechnet Zahlungen zuerst auf die Altschuld an, dann FIFO auf die Striche; `old_open_cents` ist der noch offene Teil. Storno setzt `voided_at` (bleibt im Protokoll `old_debt_void`). Benutzer löschen geht erst bei Saldo 0, also nach Ausgleich oder Storno.

## Testbenutzer (Debug)

Zum Ausprobieren von Terminal, Chip und App, ohne die Kasse zu verfälschen: Benutzer anlegen oder bearbeiten (Kassenwart/Admin) und **Testbenutzer** ankreuzen. Er hat keinen Login. Seine Buchungen sehen aus wie echte (Plopp, Meldung, Rückgängig), werden aber **nicht gespeichert**: kein Strich, kein Bestand, kein Freibier, keine Rechnung, nicht in der Übersicht. Mit „am Terminal und per Chip wählbar“ und „in der App wählbar“ lässt sich jeder Weg einzeln abschalten; ganz abschalten geht mit „Benutzer deaktiviert“. Chips lassen sich ihm wie jedem Benutzer zuordnen. Ein Benutzer mit bereits gebuchten Strichen kann nicht zum Testbenutzer werden.

## Updates (Server-Admin → Updates)

Neue Versionen entstehen auf GitHub als **Release**. Die Getränkekasse prüft dort (alle 6 Stunden und auf Knopfdruck) und zeigt „Update verfügbar“. Es wird nie von selbst installiert.

1. Menü → **Updates** → „Jetzt prüfen“.
2. „Jetzt installieren“: Die Kasse legt eine Sicherung „vor-update“ an, lädt das Paket, prüft die SHA-256-Prüfsumme und ersetzt nur Programmdateien. `config.php`, Datenbank, Sicherungen und der eigene Ton (`assets/plopp-eigen.mp3`) bleiben unberührt. Bei einem Fehler wird der alte Stand wiederhergestellt.
3. Seite neu laden.

**Terminal-Firmware:** Unter Plopp-Terminal beim Gerät „Firmware installieren“ wählen. Das Terminal holt die geprüfte Firmware von der Kasse, sobald niemand bedient und keine Striche offen sind, prüft sie und startet neu. Schlägt es fehl, bleibt die alte Firmware aktiv; der Grund steht beim Gerät.

Voraussetzungen: Das GitHub-Repository ist öffentlich, der Webspace darf per HTTPS nach github.com. Die erste Update-fähige Version (App 1.27.0, Firmware 2.0.0-pre2) muss einmal von Hand hochgeladen bzw. per USB geflasht werden.

## Plopp-Terminal einrichten (Kurzfassung)

Das Terminal (ESP32 mit Touchdisplay und NFC-Leser) wird mit der Getränkekasse **per Code gekoppelt**; ein Geräteschlüssel muss nie von Hand kopiert werden.

1. Server-Admin → Plopp-Terminal → **Terminal anlegen**. Es erscheint ein Kopplungscode (8 Zeichen, 15 Minuten gültig, einmal nutzbar).
2. Im Webinterface des Terminals (Adresse steht auf dem Display) unter „Mit Getränkekasse koppeln“ die Adresse der Getränkekasse (mit `https://`) und den Code eingeben. Das Terminal startet neu.
3. Neuer Code für ein bereits angelegtes Gerät: „🔗 Neu koppeln (Code)“. Dabei wird der alte Geräteschlüssel ungültig.
4. Nicht mehr benötigte Terminals lassen sich löschen (Striche bleiben erhalten; ein aktives, online befindliches Gerät muss vorher deaktiviert werden).

Hardware, Aufbau und Firmware: siehe [README](../README.md) und `terminal/`.

### Chip-Zuordnung (Kassenwart/Admin)
Menü → „🧩 Chip-Zuordnung“ (früher Chip-Matrix): Eine Tabelle mit allen Personen und ihrem Chip. Das NFC-Symbol ist grün, wenn ein Chip zugeordnet ist, und durchgestrichen, wenn nicht. Daneben steht die Kennung des Chips in Hex, die Seriennummer in Klammern (wie auf gängigen Lesegeräten). Die Suche oben findet Personen und Chips nach Hex oder Nummer.

Der Stift ✏️ öffnet den Editor einer Person: Dort lösen Sie zugeordnete Chips, suchen einen bekannten Chip (nach Hex oder Nummer) und ordnen ihn zu oder lesen einen neuen: „Chip am Terminal lesen“, Chip auflegen, die Seite zeigt ihn an, dann bestätigen. Erkannt werden neue, noch unbekannte Chips; das Terminal muss online sein. Chips können mehreren Personen zugeordnet sein, eine Person kann mehrere Chips haben.
