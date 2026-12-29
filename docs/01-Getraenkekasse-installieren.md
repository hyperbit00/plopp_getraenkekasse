# Teil 1: Die Getränkekasse installieren und benutzen

Das ist die Grundlage des ganzen Projekts: eine **Bierliste als Web-App**. Alle Mitglieder machen ihre Striche am Handy (oder später am Terminal per Chip), der Kassenwart rechnet ab. Das Terminal (Teil 2 und 3) ist nur ein zusätzlicher Bedienweg und ganz optional. Du kannst also erst die Kasse in Betrieb nehmen und das Terminal später bauen.

Alle Teile der Anleitung:

1. **Getränkekasse installieren und benutzen** (diese Seite)
   - [Bildanleitung mit Screenshots: alle Funktionen und Einstellungen (Teil 1b)](01a-Getraenkekasse-Bildanleitung.md)
2. [Terminal bauen: Teile, Chip-Wahl, Gehäuse, Verkabelung](02-Terminal-bauen.md)
3. [Terminal installieren und einrichten (Web-Flasher, Update oder Komplett, Fehlersuche)](03-Terminal-installieren.md)

## Was kann die Getränkekasse?

- **Striche machen:** Ein Tipp auf die Flasche, fertig (mit „Plopp“-Ton). Auch für andere oder für einen anderen Tag.
- **Verlauf und Übersicht:** Jeder sieht seine Striche und was noch offen ist.
- **Kassenwart:** Preis festlegen, Zahlungen erfassen, Abrechnung pro Person als Text oder Bild verschicken, Statistik, CSV-Export.
- **Freibier:** Ein Vorrat an Freibieren wird automatisch zuerst verbraucht.
- **Benutzerverwaltung** mit Rollen (Benutzer, Benutzerverwalter, Kassenwart, Admin), Anmeldung per Passwort, PIN, Wischmuster oder Fingerabdruck/Face ID (Passkey).
- **Installierbar** auf dem Handy wie eine App (PWA). Ein QR-Code-Aushang für die Wand lässt sich mit einem Klick drucken.
- **Datensicherung** automatisch jede Woche, Wiederherstellung per Klick.
- **Updates per Klick** direkt aus der App.
- **Plopp-Terminal:** Chip auflegen, Strich ist gebucht (Teil 2 und 3).

Es gibt keine fremden Dienste: alles läuft auf deinem eigenen Webspace, die Daten liegen in einer einzigen SQLite-Datei.

## Was du brauchst

| Voraussetzung | Hinweis |
|---|---|
| Webspace oder eigener Server mit **PHP 8** | normaler Hoster reicht |
| PHP-Erweiterung **pdo_sqlite** | meist schon aktiv; die Installationsseite meldet es, falls sie fehlt |
| **HTTPS** (Zertifikat) | nötig für Passkeys, QR-Code und das Terminal |
| FTP-Zugang (oder Dateimanager des Hosters) | zum Hochladen |
| Eine Datenbank wie MySQL | **nicht** nötig |

Wenn du später Updates per Klick willst: Der Webspace muss per HTTPS auf `github.com` zugreifen dürfen (bei fast allen Hostern der Fall).

## Installation Schritt für Schritt

1. **Paket herunterladen.** Auf der Seite [Releases](https://github.com/hyperbit00/plopp_getraenkekasse/releases/latest) die Datei `getraenkekasse.zip` laden und auf dem PC entpacken. (Alternativ im Repository den Ordner `getraenkekasse/` verwenden.)
2. **Hochladen.** Den entpackten Inhalt per FTP in einen Ordner auf dem Webspace legen, zum Beispiel `getraenkekasse/` (dann erreichbar unter `https://deine-domain.de/getraenkekasse/`).
3. **Einstellungsdatei anlegen.** Auf dem Webspace `config.example.php` kopieren und die Kopie `config.php` nennen. Öffnen und mindestens `canonical_url` eintragen, zum Beispiel `'https://deine-domain.de/getraenkekasse/'` (mit Schrägstrich am Ende). Alles andere kannst du so lassen.
4. **Schreibrechte.** Der Ordner `data/` muss für PHP beschreibbar sein (Rechte 755, wenn das nicht reicht 775). Dort entstehen Datenbank und Sicherungen.
5. **Installationsseite öffnen:** `https://deine-domain.de/getraenkekasse/install.php`. Hier legst du den ersten **Admin** an (Passwort mindestens 8 Zeichen). Die Seite meldet fehlende PHP-Erweiterungen.
6. **`install.php` danach löschen.** (Sie sperrt sich nach dem ersten Admin ohnehin selbst.)
7. **Sicherheit prüfen:** Rufe `https://deine-domain.de/getraenkekasse/data/` im Browser auf. Es muss „Zugriff verweigert“ (403) oder „nicht gefunden“ (404) kommen. Wenn Dateien sichtbar sind (zum Beispiel bei Nginx, das `.htaccess` ignoriert), setze in `config.php` bei `db_path` einen Pfad **außerhalb** des Web-Ordners, zum Beispiel `/home/<benutzer>/gk-daten/getraenkekasse.sqlite`, und lege den Ordner dort an.
8. **Anmelden** und loslegen.

Wichtig: `config.php` und der Ordner `data/` sind deine Daten. Sie gehören nie in ein öffentliches Repository und werden bei Updates nie überschrieben.

## Die ersten Schritte nach der Installation

1. **Menü → Server-Admin → Benutzer anlegen.** Für jedes Mitglied einen Benutzer. Mit der Option „Muss Passwort bei erster Anmeldung ändern“ wählt jeder sein eigenes Passwort.
2. **Kassenwart bestimmen.** Einen Benutzer zum Kassenwart machen (Server-Admin → Benutzer). Der Kassenwart sieht die Kasse, den Preis, Zahlungen und die Abrechnung.
3. **Preis prüfen.** Kassenwart → Getränke und Preis (Standard 1,50 € pro Bier).
4. **Aushang drucken.** Server-Admin → Einstellungen → Plopp-Link eintragen, dann „A4-Aushang drucken“: eine Seite mit QR-Code und Kurzanleitung für den Vereinsraum.
5. **Auf dem Handy installieren.** Adresse im Browser öffnen, dann „Zum Startbildschirm hinzufügen“.

Optional: Eine eigene kurze Adresse (Subdomain) wie `plopp.deine-domain.de`, die direkt in den Ordner `getraenkekasse/` zeigt, macht den QR-Code kürzer. Die Einrichtung steht im [Handbuch](HANDBUCH.md) unter „Plopp-Subdomain“.

## Im Alltag

| Wer | Was |
|---|---|
| Jedes Mitglied | Flasche antippen = ein Strich. Verlauf ansehen, Strich innerhalb von 30 Minuten zurücknehmen. |
| Kassenwart | Zahlung erfassen, Person öffnen, „Abrechnung teilen“ (WhatsApp, E-Mail, als Bild). Freibier verwalten. |
| Admin | Benutzer, Einstellungen, Sicherungen, Updates, Terminals. |

Offene Striche werden nach Datum abgerechnet (die ältesten werden zuerst bezahlt). Striche und Zahlungen werden nie gelöscht, nur storniert, damit alles nachvollziehbar bleibt.

Die vollständige Beschreibung aller Funktionen steht im [Handbuch](HANDBUCH.md).

## Updates und Sicherungen

- **Update:** Menü → Updates → „Jetzt prüfen“ → „Jetzt installieren“. Die Kasse sichert vorher selbst. `config.php`, Datenbank und eigene Töne bleiben unberührt. Es wird nie von allein installiert.
- **Sicherung:** automatisch jede Woche (die letzten 8 bleiben). Zusätzlich gelegentlich eine Sicherung herunterladen und woanders aufbewahren, denn die automatischen liegen auf demselben Server.
- **Passwort vergessen:** Kassenwart oder Admin setzt es zurück. Wenn der einzige Admin das Passwort vergessen hat, hilft die Notfallseite, siehe Handbuch („Notfall: Admin-Passwort vergessen“).

## Häufige Probleme

| Problem | Lösung |
|---|---|
| `install.php` sagt „bereits durchgeführt“ | In `data/` liegt schon eine `getraenkekasse.sqlite`. Datei entfernen (oder bewusst weiterverwenden). |
| Weiße Seite oder Fehler 500 | PHP-Version mindestens 8 und `pdo_sqlite` aktiv? Fehlermeldung im PHP-Fehlerprotokoll des Hosters. |
| „Daten können nicht gespeichert werden“ | `data/` ist nicht beschreibbar (Rechte 755/775). |
| Kein Ton | Handy nicht stumm? In der App Menü → „Ton beim Anstreichen“ prüfen. |
| Update schlägt fehl | Hoster blockiert Verbindungen zu github.com. Dann Paket von Hand hochladen (Dateien überschreiben, **nicht** `data/` und `config.php`). |

## Eigener Plopp-Ton

Im Projekt liegt ein selbst erzeugter Platzhalter-Ton. Einen eigenen Ton legst du als `assets/plopp-eigen.mp3` auf den Webspace; er hat Vorrang und wird bei Updates nie überschrieben. Bitte nur Töne verwenden, deren Rechte du hast (Töne von Brauerei-Webseiten sind oft nur für den privaten Gebrauch erlaubt und gehören nicht in ein öffentliches Repository).

**Weiter mit** der [Bildanleitung (Teil 1b)](01a-Getraenkekasse-Bildanleitung.md), die jede Seite und Einstellung mit Bildern erklärt, oder direkt mit [Teil 2: Terminal bauen](02-Terminal-bauen.md).
