<?php
// Einzige Quelle für Versionsnummer und Änderungsprotokoll.
// Bei jedem Release: APP_VERSION/APP_DATE erhöhen und oben einen Eintrag in app_changelog() ergänzen.
// Versionierung (Semantic Versioning): MAJOR.MINOR.PATCH
//   MAJOR = tiefgreifende Änderung/Umbau, MINOR = neue Funktion, PATCH = Fehlerbehebung/kleine Verbesserung.
declare(strict_types=1);

const APP_VERSION = '1.31.0';
const APP_DATE = '2026-12-29';

/**
 * Änderungsprotokoll, neueste Version zuerst. Nur Änderungen, die für Benutzer relevant sind.
 * Eintrag: [Art, Zielgruppe, Text]   Art: neu | besser | fix   Zielgruppe: alle | um (Benutzerverwalter) | kw (Kassenwart) | admin
 */
function app_changelog(): array {
    return [
        ['version' => '1.31.0', 'date' => '2026-12-30', 'items' => [
            ['neu', 'admin', 'Wartungsmodus für Plopp-Terminals: In der Terminal-Verwaltung pro Gerät „Wartungsmodus“ ein- und ausschalten (auch am Terminal im Admin-Menü und in dessen Weboberfläche möglich). Am Terminal sind dann keine Buchungen möglich, der Admin-Zugang bleibt (z. B. bei öffentlichen Veranstaltungen).'],
            ['besser', 'admin', 'Terminal-Firmware 2.0.0-pre15: WLAN wechseln ist zuverlässig (Neustart mit Test, bei Misserfolg automatisch zurück ins alte WLAN), WLAN-Suche in der Terminal-Weboberfläche, Wartungsmodus (keine Buchungen am Terminal, schaltbar am Terminal, in dessen Weboberfläche und in der Terminal-Verwaltung der Getränkekasse), Admin-/Kassenwart-Chip öffnet auf der PIN-Anzeige das Admin-Menü, PIN-Anzeige mit Countdown.'],
        ]],
        ['version' => '1.30.3', 'date' => '2026-12-29', 'items' => [
            ['neu', 'admin', 'Terminal-Firmware 2.0.0-pre14: Bildschirmschoner. Im abgedunkelten Zustand verschwinden alle festen Bildelemente (Menü, QR-Code, Flasche), stattdessen fallen kleine Plopp-Flaschen über den schwarzen Bildschirm (gegen Nachbilder). Eine offene Admin-Sitzung wird dabei beendet. Antippen oder ein aufgelegter Chip weckt das Terminal; ein Chip bucht dabei sofort.'],
        ]],
        ['version' => '1.30.2', 'date' => '2026-12-29', 'items' => [
            ['besser', 'kw', 'Chip-Zuordnung: Im Editor einer Person erscheinen neue Chips, die gerade am Terminal aufgelegt werden, sofort in der Liste der bekannten Chips (ohne Neuladen). Neu gesehene Chips stehen oben, bei jedem Chip steht, wann er zuletzt gesehen wurde.'],
        ]],
        ['version' => '1.30.1', 'date' => '2026-12-29', 'items' => [
            ['besser', 'kw', 'Chip-Zuordnung statt Matrix: eine Tabelle mit Name und zugeordnetem Chip (NFC-Symbol, durchgestrichen = kein Chip) samt Hex-Kennung und Seriennummer in Klammern. Der Stift öffnet den Editor: Chips lösen, bekannte Chips nach Hex oder Nummer suchen und zuordnen oder „Chip am Terminal lesen“. Die Darstellung bleibt bei vielen Chips übersichtlich.'],
        ]],
        ['version' => '1.30.0', 'date' => '2026-12-29', 'items' => [
            ['neu', 'kw', 'Chip-Matrix (Menü → Bekannte NFC-Chips / Chip-Matrix): Übersicht Person × Chip mit Zuordnen und Lösen per Tippen. Pro Person „+ Chip“: bekannten Chip wählen oder „Chip am Terminal lesen“, dann Chip auflegen, die Seite zeigt ihn an und fragt, ob er zugeordnet werden soll.'],
        ]],
        ['version' => '1.29.5', 'date' => '2026-12-29', 'items' => [
            ['fix', 'admin', 'Terminal-Firmware 2.0.0-pre13: Nach einem unbekannten Chip (roter Bildschirm) wird ein direkt danach aufgelegter bekannter Chip sofort gebucht, statt ignoriert zu werden.'],
        ]],
        ['version' => '1.29.4', 'date' => '2026-12-29', 'items' => [
            ['besser', 'kw', 'Bekannte NFC-Chips: Am Terminal neu aufgelegte, noch unbekannte Chips erscheinen jetzt von selbst in der Liste (Aktualisierung alle 3 Sekunden), ohne dass man die Seite neu laden muss.'],
        ]],
        ['version' => '1.29.3', 'date' => '2026-12-29', 'items' => [
            ['fix', 'admin', 'Terminal-Firmware 2.0.0-pre12: Das F02DC-Modul wird nach der Telegrammlänge gelesen statt nach Sendepausen. Ein direkt nach dem Einschalten zerstückeltes Telegramm wird dadurch nicht mehr als ungültig verworfen.'],
        ]],
        ['version' => '1.29.2', 'date' => '2026-12-29', 'items' => [
            ['fix', 'admin', 'Terminal-Firmware 2.0.0-pre11: F02DC-Modul wird sofort und durchgehend abgehört (vorher gab es regelmäßig Lücken durch die PN532-Suche). Ein aufliegender Chip wird nur einmal gebucht, auch wenn das Modul sein Telegramm alle ein bis zwei Sekunden wiederholt.'],
        ]],
        ['version' => '1.29.1', 'date' => '2026-12-29', 'items' => [
            ['fix', 'admin', 'Terminal-Firmware 2.0.0-pre10: F02DC-Kombimodul liest jetzt auch Mifare-Chips (UID wie beim PN532, z. B. B9A6183A). 125-kHz-Chips haben dasselbe Format wie am RDM6300 (z. B. 36002CDF9F), bereits zugewiesene Chips funktionieren also weiter.'],
        ]],
        ['version' => '1.29.0', 'date' => '2026-12-29', 'items' => [
            ['neu', 'admin', 'Terminal-Firmware 2.0.0-pre9: Kombimodul F02DC-TTL (13,56 MHz + 125 kHz) wird unterstützt. Anschluss: VCC an 3V3, GND, D0/TX an IO27, 9600 Baud. Die Chip-ID besteht aus den ID-Bytes des Telegramms als Hex-Text. PN532 und RDM6300 arbeiten unverändert.'],
        ]],
        ['version' => '1.28.6', 'date' => '2026-12-29', 'items' => [
            ['besser', 'admin', 'Terminal-Firmware 2.0.0-pre8: Auf der NFC-Testseite zeigt das Terminal die Rohbytes des F02DC-Kombimoduls jetzt direkt auf dem Bildschirm an.'],
        ]],
        ['version' => '1.28.5', 'date' => '2026-12-29', 'items' => [
            ['fix', 'admin', 'Terminal-Firmware 2.0.0-pre7: Beim F02DC-Kombimodul lauscht das Terminal jetzt 4 statt 1,5 Sekunden am Stück, damit aufgelegte Chips nicht zwischen den Lauschfenstern verpasst werden.'],
        ]],
        ['version' => '1.28.4', 'date' => '2026-12-29', 'items' => [
            ['neu', 'admin', 'Terminal-Firmware 2.0.0-pre6: Vorbereitung für das Kombimodul F02DC-TTL (13,56 MHz + 125 kHz). Antwortet kein PN532, lauscht das Terminal an IO27 und zeigt die Rohdaten im Monitor und auf der NFC-Testseite. Gebucht wird damit noch nichts. PN532 und RDM6300 arbeiten unverändert.'],
        ]],
        ['version' => '1.28.3', 'date' => '2026-12-17', 'items' => [
            ['fix', 'admin', 'Terminal-Firmware 2.0.0-pre5: Die WLAN-Suche am Terminal fand bei fehlendem WLAN oft nichts („Kein WLAN gefunden“). Die Verbindungsversuche pausieren jetzt während der Suche, und eine leere Suche wird bis zu 3-mal automatisch wiederholt.'],
        ]],
        ['version' => '1.28.2', 'date' => '2026-12-16', 'items' => [
            ['fix', 'admin', 'Terminal-Firmware 2.0.0-pre4: Bei langem Abgleich-Abstand (z. B. 15 Sekunden) zeigte das Terminal zwischendurch „OFFLINE“, weil die Verbindung zum Server inzwischen geschlossen war. Es verbindet jetzt neu und wiederholt einmal.'],
        ]],
        ['version' => '1.28.1', 'date' => '2026-12-16', 'items' => [
            ['besser', 'admin', 'Die technischen Konten der Plopp-Terminals stehen nicht mehr in der Benutzerverwaltung. Wird ein Terminal gelöscht, verschwindet auch sein Konto (die Historie behält den Namen).'],
        ]],
        ['version' => '1.28.0', 'date' => '2026-12-16', 'items' => [
            ['neu', 'admin', 'Testbenutzer (Debug): Benutzer ohne Login, der am Terminal (auch per Chip) und in der App buchen kann, ohne dass etwas gespeichert wird: kein Strich, kein Bestand, kein Freibier. Terminal- und App-Buchung sind einzeln abschaltbar, komplett abschalten über „Benutzer deaktiviert“.'],
        ]],
        ['version' => '1.27.2', 'date' => '2026-12-16', 'items' => [
            ['besser', 'admin', 'Neue Versionen werden auf GitHub automatisch als Release veröffentlicht und sind danach sofort unter Updates verfügbar.'],
        ]],
        ['version' => '1.27.1', 'date' => '2026-12-16', 'items' => [
            ['besser', 'admin', 'Test des Update-Systems: Diese Version wurde per Klick unter Server-Admin → Updates installiert.'],
        ]],
        ['version' => '1.27.0', 'date' => '2026-12-16', 'items' => [
            ['neu', 'admin', 'Updates mit einem Klick: Server-Admin → Updates prüft das neueste GitHub-Release und installiert es (vorher automatische Datensicherung, Prüfsumme, config.php und Daten bleiben unberührt).'],
            ['neu', 'admin', 'Plopp-Terminal: neue Firmware lässt sich je Gerät freigeben und wird vom Terminal selbst installiert, ohne USB-Kabel. Braucht Firmware 2.0.0-pre2.'],
        ]],
        ['version' => '1.26.2', 'date' => '2026-12-16', 'items' => [
            ['besser', 'admin', 'Sicherheit: Die Einrichtungsseite (install.php) bleibt gesperrt, sobald es einen Benutzer gibt, auch wenn alle Admins deaktiviert werden.'],
        ]],
        ['version' => '1.26.1', 'date' => '2026-12-16', 'items' => [
            ['neu', 'admin', 'Plopp-Terminal: nicht mehr benötigte Terminals lassen sich löschen (Striche bleiben erhalten).'],
        ]],
        ['version' => '1.26.0', 'date' => '2026-12-16', 'items' => [
            ['neu', 'admin', 'Plopp-Terminal: Kopplung per Code. Beim Anlegen oder über „Neu koppeln“ erscheint ein 15 Minuten gültiger Code, den man am Terminal eingibt; der Geräteschlüssel wird dabei automatisch erzeugt.'],
            ['besser', 'admin', 'Die App läuft auch ohne eigene config.php mit Standardwerten.'],
        ]],
        ['version' => '1.25.0', 'date' => '2026-12-13', 'items' => [
            ['neu', 'admin', 'Plopp-Terminal: Klangart wählbar (Plopp wie die Webseite, Einfach, Glocke, Klick, Melodie, Zwitschern), Lautstärke als Regler und Testton-Tasten (Buchung, Fehler, Rückgängig) in der Terminal-Verwaltung. Braucht Firmware 1.7.0.'],
        ]],
        ['version' => '1.24.0', 'date' => '2026-12-13', 'items' => [
            ['neu', 'admin', 'Plopp-Terminal: Töne über einen Lautsprecher (Buchung, Fehler, Rückgängig). In der Terminal-Verwaltung ein- und ausschaltbar, Lautstärke 1 bis 10. Braucht Firmware 1.6.0 und das neue Gehäuse mit Lautsprecher.'],
        ]],
        ['version' => '1.23.0', 'date' => '2026-12-13', 'items' => [
            ['neu', 'admin', 'Plopp-Terminal: Der letzte Strich lässt sich 30 Sekunden lang ohne PIN zurücknehmen („Rückgängig“ auf der Bestätigung und auf dem Startbildschirm). Freibier geht dabei zurück in den Bestand.'],
            ['neu', 'admin', 'Plopp-Terminal: Das Display wird nach einstellbarer Zeit abgedunkelt (nicht ausgeschaltet). Antippen oder Chip weckt es. Einstellbar in der Terminal-Verwaltung. Braucht Firmware 1.5.0.'],
            ['fix', 'admin', 'Plopp-Terminal: Die Anzeige „Striche warten“ in der Statusleiste überlappt keine anderen Texte mehr.'],
        ]],
        ['version' => '1.22.1', 'date' => '2026-12-13', 'items' => [
            ['fix', 'admin', 'Der Menüpunkt „Plopp-Terminal“ im Server-Admin-Bereich war seit 1.20.0 verschwunden und ist wieder da.'],
        ]],
        ['version' => '1.22.0', 'date' => '2026-12-13', 'items' => [
            ['neu', 'admin', 'Plopp-Terminal: Der Startbildschirm zeigt neben der Flasche einen QR-Code mit dem Plopp-Link (Einstellung „Plopp-Link“ unter Einstellungen & QR-Code). Flasche und QR-Code tauschen regelmäßig die Seite. In der Terminal-Verwaltung lassen sich QR-Code und Seitenwechsel (0 bis 60 Minuten) pro Terminal einstellen. Braucht Firmware 1.4.0.'],
        ]],
        ['version' => '1.21.0', 'date' => '2026-12-13', 'items' => [
            ['neu', 'kw', 'Gäste und Kostenstellen: Bei einem Benutzer lässt sich „Gast / Kostenstelle“ einstellen. Seine Striche zählen für Bestand und Freibier (Freibier wird zuerst vergeben), kosten die Person aber nichts. Der Wert der übernommenen Striche steht unter Kasse → Einkauf & Bestand. Gilt für neue Striche; Storno funktioniert wie sonst.'],
        ]],
        ['version' => '1.20.0', 'date' => '2026-12-13', 'items' => [
            ['neu', 'kw', 'NFC-Chips: Beim Benutzer (Benutzer bearbeiten) werden die zugeordneten Chips angezeigt und lassen sich ändern, entfernen oder neu hinzufügen. Neue Seite „Bekannte NFC-Chips“ im Menü mit allen Chips, den zugeordneten Personen und den am Terminal neu aufgelegten, noch unbekannten Chips.'],
            ['neu', 'kw', 'Ein Chip kann mehreren Personen gehören. Das Terminal fragt beim Auflegen, wer gebucht werden soll, und zeigt nur diese Personen an.'],
        ]],
        ['version' => '1.19.0', 'date' => '2026-12-13', 'items' => [
            ['neu', 'admin', 'Plopp-Terminal: Einstellungen (Rückkehr zur Flasche, Anzeige „+1 Strich“, Abgleich) lassen sich in der Terminal-Verwaltung ändern, solange das Terminal online ist. Dort steht auch die lokale IP des Terminals als Link (nur im selben Netzwerk erreichbar).'],
        ]],
        ['version' => '1.18.1', 'date' => '2026-12-09', 'items' => [
            ['neu', 'admin', 'Plopp-Terminal im Menü „Server-Admin“: Geräte anlegen und sperren, Admin-PIN setzen, NFC-Chips ansehen und entfernen. Die separate Seite terminal_admin.php entfällt.'],
        ]],
        ['version' => '1.18.0', 'date' => '2026-12-09', 'items' => [
            ['neu', 'admin', 'Plopp-Terminal (ESP32 mit Touchdisplay und NFC-Leser): schnelle Schnittstelle terminal_api.php, Geräteverwaltung und Admin-PIN unter terminal_admin.php. Striche am Terminal nutzen dieselbe Freibier-Logik wie die App (Freibier wird zuerst vergeben).'],
            ['besser', 'admin', 'Buchen und Stornieren eines Strichs liegen jetzt in lib/booking.php und werden von App und Terminal gemeinsam genutzt (Verhalten der App unverändert).'],
        ]],
        ['version' => '1.17.3', 'date' => '2026-12-07', 'items' => [
            ['fix', 'alle', 'Erste Anmeldung und Login: Der Bildschirm wurde nach einiger Zeit oder beim Tippen daneben neu aufgebaut, dabei ging die Eingabe verloren und man sprang zurück zum Anfang. Hintergrundanfragen bauen den Bildschirm jetzt nicht mehr neu auf. Das Pop-up „Bitte zur Bestätigung wiederholen“ schließt sich außerdem nicht mehr beim Daneben-Tippen.'],
        ]],
        ['version' => '1.17.2', 'date' => '2026-12-07', 'items' => [
            ['fix', 'alle', 'Login: Die Eingabe verschwindet nicht mehr, wenn man die Vorschläge des Handys (Google Passwortmanager) wegtippt. Der Benutzername löst keine Vorschläge mehr aus, und leert der Browser ein Feld still, wird die Eingabe wiederhergestellt.'],
        ]],
        ['version' => '1.17.1', 'date' => '2026-12-07', 'items' => [
            ['fix', 'alle', 'Die Seite „Was ist neu?“ zeigte nur einen Fehler an („Cannot read properties of undefined“). Behoben.'],
        ]],
        ['version' => '1.17.0', 'date' => '2026-12-07', 'items' => [
            ['neu', 'alle', 'Erste Anmeldung: Das temporäre Passwort wird nicht noch einmal abgefragt. Neue Anmeldung wählen und eingeben, dann im Pop-up „Bitte zur Bestätigung wiederholen“ bestätigen – danach öffnet die App.'],
            ['fix', 'alle', 'Passwortfelder beim Festlegen lösen keine Autofill-/„Starkes Passwort“-Vorschläge des Handys mehr aus, dadurch wird die Eingabe nicht mehr versehentlich geleert.'],
        ]],
        ['version' => '1.16.1', 'date' => '2026-11-19', 'items' => [
            ['fix', 'alle', 'Handy-App: Nach dem Zurückholen aus dem Hintergrund wird sofort neu geladen (z. B. neues Freibier), auch wenn das Netz erst kurz danach bereit ist. Vorher half nur Runterwischen.'],
        ]],
        ['version' => '1.16.0', 'date' => '2026-11-19', 'items' => [
            ['neu', 'kw', 'Einkauf & Bestand: Mitgebrachtes (Getränke, die jemand spendiert hat) lässt sich ohne Kosten einbuchen und zählt zum Bestand. Optional gleich als Freibier freigeben.'],
            ['neu', 'kw', 'Statistik: neuer Bereich „Einkauf & Bestand“ mit Ausgaben, Gewinn, mitgebrachten Stück, Fehlbestand aus Inventuren und Einkäufen pro Monat.'],
        ]],
        ['version' => '1.15.0', 'date' => '2026-11-19', 'items' => [
            ['neu', 'kw', 'Neu: „Einkauf & Bestand“. Einkäufe mit Menge und Preis buchen, Inventur (Bestand zählen) mit Soll/Ist-Vergleich und Fehlbestand, Gewinn pro Stück, Eingenommen/Ausgaben/Saldo.'],
            ['besser', 'admin', 'Der Reset der Bierliste löscht auch Einkäufe und Inventuren. Getränke mit Einkäufen oder Inventuren lassen sich nur deaktivieren.'],
        ]],
        ['version' => '1.14.1', 'date' => '2026-11-19', 'items' => [
            ['fix', 'alle', 'Auf der Bier-Seite erschien unter den Kacheln der Text „null“. Behoben.'],
        ]],
        ['version' => '1.14.0', 'date' => '2026-11-19', 'items' => [
            ['neu', 'kw', 'Altschuld buchen: Unter Kasse & Zahlungen → Person → „Altschuld buchen“ lässt sich ein Eurobetrag als Schuld erfassen (z. B. aus einer früheren Kasse), mit Datum und Pflicht-Notiz. Die Altschuld zählt zum offenen Betrag, steht in Abrechnung, Statistik und CSV-Übersicht und wird von Zahlungen zuerst abgedeckt. Es entstehen keine Striche. Fehlbuchungen lassen sich stornieren.'],
            ['neu', 'alle', 'In „Verlauf“ und auf der Bier-Seite siehst du eine eventuelle Altschuld getrennt ausgewiesen.'],
        ]],
        ['version' => '1.13.1', 'date' => '2026-11-17', 'items' => [
            ['fix', 'admin', '„Alle Striche löschen“ und „Bierliste zurücksetzen“ brachen auf Servern mit älterem SQLite mit „Datenbankfehler“ ab (Datenbank gesperrt). Behoben. Bei Datenbankfehlern zeigt die App dem Server-Admin jetzt die technische Ursache an.'],
        ]],
        ['version' => '1.13.0', 'date' => '2026-11-17', 'items' => [
            ['neu', 'admin', 'Bierliste zurücksetzen (Einstellungen → Gefahrenbereich): setzt Striche, Zahlungen und Freibier auf null und entfernt anonymisierte Benutzer. Alle anderen Benutzer, Preise und Einstellungen bleiben. Mit Warnung, zwei Bestätigungen (Haken, dann ZURÜCKSETZEN eintippen plus Passwort) und automatischer Sicherung vorab.'],
        ]],
        ['version' => '1.12.0', 'date' => '2026-11-17', 'items' => [
            ['neu', 'kw', 'Benutzer löschen: Unter Benutzer → Person antippen → „Benutzer löschen“. Das geht, sobald nichts mehr offen ist (und kein Guthaben besteht). Die Person verschwindet aus allen Listen und kann sich nicht mehr anmelden. Ihre alten Striche und Zahlungen bleiben unter „Gelöschter Benutzer“ für Kassenabschluss und Statistik erhalten.'],
        ]],
        ['version' => '1.11.0', 'date' => '2026-11-17', 'items' => [
            ['neu', 'kw', 'Benutzer-Import erweitert: Zeilen lassen sich abwählen oder entfernen, das Standardpasswort ist wählbar (Name + Zahl, für alle gleich oder einzeln), und nach dem Import gibt es eine Übersicht mit Benutzername und auf Wunsch Passwort zum Drucken, als Text (WhatsApp) oder als CSV.'],
        ]],
        ['version' => '1.10.0', 'date' => '2026-11-17', 'items' => [
            ['neu', 'kw', 'Benutzer-Import: Unter Benutzer → „Import“ lassen sich viele Benutzer auf einmal per CSV (Vorname;Nachname) anlegen. Benutzername = Vorname (bei Doppelungen + Anfangsbuchstabe des Nachnamens), Initialpasswort = Nachname. Vorher zeigt eine Vorschau alle Benutzer samt Passwort.'],
        ]],
        ['version' => '1.9.0', 'date' => '2026-11-15', 'items' => [
            ['neu', 'alle', 'Freibier ablehnen: Solange Freibier da ist, gibt es unter der Flasche den Schalter „Freibier einlösen“. Ausgeschaltet wird ein normaler Strich berechnet, das Freibier bleibt für andere übrig, und es gibt Konfetti sowie den Dank „Du gönnst jemand anderem ein Freigetränk mehr, Danke!“.'],
        ]],
        ['version' => '1.8.0', 'date' => '2026-11-15', 'items' => [
            ['neu', 'kw', 'Getränke ohne erfasste Striche (z. B. zum Testen angelegt) lassen sich unter „Getränke & Preis“ endgültig löschen. Getränke mit Strichen können weiterhin nur deaktiviert werden.'],
        ]],
        ['version' => '1.7.5', 'date' => '2026-11-15', 'items' => [
            ['fix', 'admin', 'Datensicherung: Auf Servern mit älterer SQLite-Version (vor 3.27) schlug „Jetzt sichern“ mit „near INTO: syntax error“ fehl. Es wird jetzt automatisch ein kompatibler Weg verwendet.'],
        ]],
        ['version' => '1.7.4', 'date' => '2026-11-14', 'items' => [
            ['fix', 'alle', 'Installierte App (Android): Schnelles Wechseln zwischen den Menüpunkten sollte nicht mehr stocken. Die Tabs unten legen keine Verlaufseinträge mehr an, und das Freibier-Symbol wackelt nur noch kurz statt dauerhaft.'],
        ]],
        ['version' => '1.7.3', 'date' => '2026-11-14', 'items' => [
            ['fix', 'alle', 'Schnelles Hin- und Herspringen zwischen den Menüpunkten lässt die App nicht mehr hängen: Beim Seitenwechsel werden noch laufende Ladeanfragen der vorherigen Seite abgebrochen, und es wird immer sofort die zuletzt gewählte Seite geladen.'],
            ['besser', 'admin', 'Der Server prüft das Datenbank-Schema nur noch bei Änderungen statt bei jedem Aufruf (schnellere Antworten).'],
        ]],
        ['version' => '1.7.2', 'date' => '2026-11-14', 'items' => [
            ['fix', 'alle', 'Die Hinweis-Meldungen unten (z. B. „Freibier eingelöst“) blockieren die untere Menüleiste nicht mehr: Sie verschwinden beim Antippen der Leiste und beim Seitenwechsel, und nur der Knopf „Rückgängig“ ist antippbar. Freibier-Meldungen verschwinden nach 6 Sekunden.'],
        ]],
        ['version' => '1.7.1', 'date' => '2026-11-14', 'items' => [
            ['besser', 'alle', 'Der Plopp-Ton ist jetzt eine echte Aufnahme (Flaschen-Plopp) statt eines erzeugten Geräuschs.'],
        ]],
        ['version' => '1.7.0', 'date' => '2026-11-14', 'items' => [
            ['besser', 'alle', 'Solange Freibier da ist, zeigt der Preis unter der Flasche 0,00 € (bei mehreren Bieren nur den Preis der nicht freien).'],
            ['neu', 'admin', 'Alle Striche löschen (Einstellungen → Gefahrenbereich), z. B. zum Jahreswechsel: mit Sicherheitsabfrage, Bestätigung per Passwort und automatischer Sicherung vorab. Wahlweise auch alle Zahlungen.'],
        ]],
        ['version' => '1.6.0', 'date' => '2026-11-14', 'items' => [
            ['neu', 'alle', 'Plopp-Ton: Beim Tippen auf die Flasche ertönt ein Geräusch wie beim Öffnen eines Kronkorkens. Standardmäßig an; du kannst ihn unter Menü → Ton beim Anstreichen für dich aus- und einschalten.'],
            ['neu', 'alle', 'Freibier: Ist Freibier vorhanden, zeigt der Bier-Bildschirm 🎉 „Noch x von y Freibier übrig“. Nach dem Tippen kommt „Du hast ein Freibier eingelöst!“, der Strich kostet nichts, und es gibt ein Freibier weniger. Bei 0 verschwindet die Anzeige.'],
            ['neu', 'kw', 'Neuer Menüpunkt „Freibier“: Anzahl bereitstellen (neu setzen oder aufstocken), beenden und sehen, wer Freibier eingelöst hat. Wird ein Freibier-Strich storniert, geht das Freibier zurück in den Bestand.'],
            ['neu', 'admin', 'Der Plopp-Ton lässt sich unter Einstellungen für alle abschalten (dann erscheint der Schalter im Menü nicht mehr).'],
        ]],
        ['version' => '1.5.1', 'date' => '2026-11-14', 'items' => [
            ['neu', 'alle', 'Stornierte Striche und Zahlungen zeigen jetzt, wer sie storniert hat und wann („storniert von … am …“, bei Strichen auch mit Grund, falls angegeben).'],
            ['neu', 'kw', 'In den CSV-Exporten steht zusätzlich die Spalte „Storniert von“.'],
        ]],
        ['version' => '1.5.0', 'date' => '2026-11-14', 'items' => [
            ['neu', 'um', 'Neue Rolle „Benutzerverwalter“: Du darfst neue Benutzer anlegen und Passwörter normaler Benutzer zurücksetzen (Menü → Benutzer verwalten).'],
            ['neu', 'um', 'Löschen kannst du Benutzer nicht selbst: Du stellst einen Löschantrag. Admin oder Kassenwart prüfen ihn, erst dann wird der Benutzer entfernt. Den Stand siehst du unter Menü → Meine Löschanträge.'],
            ['neu', 'um', 'Bei Admins, Kassenwarten und anderen Benutzerverwaltern erscheint der Hinweis, einen Admin oder Kassenwart zu fragen.'],
            ['neu', 'kw', 'Löschanträge prüfen: Beim Anmelden erscheint ein Hinweis auf offene Anträge, am Menü ein roter Zähler. Unter Menü → Löschanträge genehmigen oder ablehnen (mit Notiz).'],
            ['neu', 'kw', 'Du kannst die Rolle „Benutzerverwalter“ an normale Benutzer vergeben und wieder entziehen.'],
            ['neu', 'admin', 'Neue Rolle „Benutzerverwalter“ und Löschanträge (Prüfung durch Kassenwart oder Admin). Alle Entscheidungen stehen im Protokoll.'],
        ]],
        ['version' => '1.4.0', 'date' => '2026-11-14', 'items' => [
            ['neu', 'alle', 'Anmeldung per Fingerabdruck, Gesichtserkennung oder Bildschirmsperre des Handys (Passkey). Einrichten unter Menü → Fingerabdruck / Face ID. Danach genügt auf der Login-Seite ein Tipp auf „Mit Fingerabdruck / Face ID anmelden“.'],
            ['neu', 'alle', 'Mehrere Geräte pro Person möglich; Geräte lassen sich jederzeit wieder entfernen. Passwort, PIN und Wischmuster funktionieren weiterhin.'],
            ['neu', 'kw', 'Beim Zurücksetzen eines Passworts werden auch die Fingerabdruck-/Face-ID-Geräte der Person entfernt (z. B. bei verlorenem Handy).'],
        ]],
        ['version' => '1.3.1', 'date' => '2026-11-14', 'items' => [
            ['neu', 'admin', 'Notfallzugang: Hat der einzige Admin sein Passwort vergessen, lässt es sich über die Seite admin_reset.php zurücksetzen – ohne Datenverlust (siehe Hilfe).'],
        ]],
        ['version' => '1.3.0', 'date' => '2026-11-14', 'items' => [
            ['neu', 'alle', 'Button „App installieren“ auf der Login-Seite und im Menü. Android: öffnet direkt den Installationsdialog. iPhone: zeigt die Schritte für Safari.'],
        ]],
        ['version' => '1.2.0', 'date' => '2026-11-14', 'items' => [
            ['neu', 'alle', 'Hilfe in der App: Menü → Hilfe erklärt alle Funktionen Schritt für Schritt.'],
            ['neu', 'alle', 'Änderungsprotokoll „Was ist neu?“ direkt in der App. Bei einer neuen Version erscheint ein Hinweis.'],
            ['neu', 'kw', 'Der Kassenwart kann jetzt normale Benutzer anlegen und bearbeiten (Menü → Benutzer verwalten).'],
            ['neu', 'admin', 'Datensicherung: Jede Woche wird automatisch eine Sicherung angelegt. Sicherungen lassen sich herunterladen, löschen und wiederherstellen.'],
            ['besser', 'admin', 'Die Einrichtungsseite meldet „bereits eingerichtet“ nur noch, wenn wirklich schon ein Admin existiert.'],
        ]],
        ['version' => '1.1.0', 'date' => '2026-11-14', 'items' => [
            ['neu', 'alle', 'Anmeldung wahlweise mit Passwort, PIN (Ziffernfeld) oder Wischmuster (3×3-Punkte). Einstellen unter Menü → Passwort / PIN / Muster ändern.'],
            ['neu', 'alle', 'Den Benutzernamen kannst du jetzt selbst ändern (Menü → Benutzername ändern). Der in der Liste angezeigte Name bleibt unverändert.'],
            ['neu', 'alle', 'Die Login-Seite merkt sich den zuletzt genutzten Benutzer und zeigt direkt das passende Eingabefeld.'],
            ['besser', 'alle', 'Der QR-Code / Plopp-Link führt auf die Anmeldung und danach direkt zum Bier-Button.'],
            ['neu', 'admin', 'Einstellungen (Zeitzone, Anmeldedauer, Adressen, Aushang) lassen sich im Browser ändern.'],
            ['neu', 'admin', 'A4-Aushang mit QR-Code und Kurzanleitung zum Ausdrucken (Menü → Einstellungen & QR-Code).'],
        ]],
        ['version' => '1.0.0', 'date' => '2026-11-14', 'items' => [
            ['neu', 'alle', 'Bier mit einem Tipp auf die Flasche anstreichen, auch für andere Personen, für einen anderen Tag oder mehrere auf einmal. Ein Strich lässt sich kurz danach zurücknehmen.'],
            ['neu', 'alle', 'Verlauf deiner Striche mit Kosten, Zahlungen und die Übersicht, wer wie viel offen hat. Bei Strichen für andere steht, wer sie gemacht hat.'],
            ['neu', 'alle', 'Als App aufs Handy installierbar. Du bleibst angemeldet, bis du dich selbst abmeldest.'],
            ['neu', 'kw', 'Kassenwart: Preis festlegen, Zahlungen mit Datum erfassen, Abrechnung pro Person per WhatsApp, E-Mail oder als Bild teilen, offene Posten, alle Striche, Statistik und CSV-Export.'],
            ['neu', 'kw', 'Passwörter zurücksetzen für normale Benutzer.'],
            ['neu', 'admin', 'Benutzerverwaltung mit Rollen (Benutzer, Kassenwart, Server-Admin), Optionen pro Benutzer und Änderungsprotokoll.'],
        ]],
    ];
}

/** Changelog für eine Rolle: Benutzer sehen nur "alle", Benutzerverwalter "alle"+"um", Kassenwart "alle"+"kw", Admin alles. */
function app_changelog_for(string $role): array {
    $allowed = $role === 'admin' ? ['alle', 'kw', 'um', 'admin'] : ($role === 'kassenwart' ? ['alle', 'kw'] : ($role === 'verwalter' ? ['alle', 'um'] : ['alle']));
    $out = [];
    foreach (app_changelog() as $rel) {
        $items = [];
        foreach ($rel['items'] as [$type, $aud, $text]) {
            if (in_array($aud, $allowed, true)) $items[] = ['type' => $type, 'aud' => $aud, 'text' => $text];
        }
        if ($items) $out[] = ['version' => $rel['version'], 'date' => $rel['date'], 'items' => $items];
    }
    return $out;
}
