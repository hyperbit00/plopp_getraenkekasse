# Änderungsprotokoll

Sichtbare Änderungen der Web-App (Getränkekasse), neueste zuerst. Die Firmware des Terminals hat eine eigene Versionsnummer (siehe `terminal/firmware`).

## 1.31.0 (2026-12-30)

- **neu** (Admin): Wartungsmodus für Plopp-Terminals: pro Gerät in der Terminal-Verwaltung („🔧 Wartungsmodus“), am Terminal im Admin-Menü („Wartung: AN/AUS“) und in der Terminal-Weboberfläche. Am Terminal sind dann keine Buchungen möglich, der Admin-Zugang bleibt. Bei Änderungen am Gerät und am Server gewinnt die zuletzt geänderte Seite.
- **besser** (Admin): Terminal-Firmware 2.0.0-pre15: WLAN wechseln ist zuverlässig (Neustart mit Test, bei Misserfolg automatisch zurück ins alte WLAN), WLAN-Suche in der Terminal-Weboberfläche, Wartungsmodus (keine Buchungen am Terminal, schaltbar am Terminal, in dessen Weboberfläche und in der Terminal-Verwaltung der Getränkekasse), Admin-/Kassenwart-Chip öffnet auf der PIN-Anzeige das Admin-Menü, PIN-Anzeige mit Countdown.

## 1.30.3 (2026-12-29)

- **neu** (Admin): Terminal-Firmware 2.0.0-pre14: Bildschirmschoner. Im abgedunkelten Zustand verschwinden alle festen Bildelemente (Menü, QR-Code, Flasche), stattdessen fallen kleine Plopp-Flaschen über den schwarzen Bildschirm (gegen Nachbilder). Eine offene Admin-Sitzung wird dabei beendet. Antippen oder ein aufgelegter Chip weckt das Terminal; ein Chip bucht dabei sofort.

## 1.30.2 (2026-12-29)

- **besser** (Kassenwart/Admin): Chip-Zuordnung: Neue Chips vom Terminal erscheinen im geöffneten Editor sofort in der Liste, neu gesehene stehen oben, mit „zuletzt gesehen“.

## 1.30.1 (2026-12-29)

- **besser** (Kassenwart/Admin): Chip-Zuordnung statt Matrix: Tabelle mit Name, NFC-Symbol (durchgestrichen = kein Chip) und Chip-Kennung (Hex, Seriennummer in Klammern). Stift öffnet den Editor mit Chip-Suche (Hex oder Nummer) und „Chip am Terminal lesen“.

## 1.30.0 (2026-12-29)

- **neu** (Kassenwart/Admin): Chip-Matrix mit Zuordnen per Tippen und „Chip am Terminal lesen“.

## 1.29.5 (2026-12-29)

- **fix** (admin): Terminal-Firmware 2.0.0-pre13: Ein bekannter Chip direkt nach einem unbekannten (rote Meldung) wird sofort gebucht.

## 1.29.4 (2026-12-29)

- **besser** (Kassenwart): Bekannte NFC-Chips lädt neu gesehene Chips automatisch nach (alle 3 Sekunden).

## 1.29.3 (2026-12-29)

- **fix** (admin): Terminal-Firmware 2.0.0-pre12: F02DC-Telegramme werden nach ihrer Längenangabe zusammengesetzt; kein ungültiges Telegramm mehr direkt nach dem Einschalten.

## 1.29.2 (2026-12-29)

- **fix** (admin): Terminal-Firmware 2.0.0-pre11: F02DC wird durchgehend abgehört; ein aufliegender Chip wird nur einmal gebucht.

## 1.29.1 (2026-12-29)

- **fix** (admin): Terminal-Firmware 2.0.0-pre10: F02DC liest Mifare-Chips (UID wie PN532) und 125-kHz-Chips (wie RDM6300).

## 1.29.0 (2026-12-29)

- **neu** (admin): Terminal-Firmware 2.0.0-pre9: Kombimodul F02DC-TTL wird unterstützt (D0/TX an IO27, 9600 Baud, Telegramm `02 LEN CMD ID.. XOR 03`).

## 1.28.6 (2026-12-29)

- **besser** (admin): Terminal-Firmware 2.0.0-pre8: NFC-Testseite zeigt die Rohbytes des F02DC-Moduls auf dem Bildschirm.

## 1.28.5 (2026-12-29)

- **fix** (admin): Terminal-Firmware 2.0.0-pre7: F02DC-Modul wird 4 statt 1,5 Sekunden am Stück abgehört, damit aufgelegte Chips nicht verpasst werden.

## 1.28.4 (2026-12-29)

- **neu** (admin): Terminal-Firmware 2.0.0-pre6: Vorbereitung für das Kombimodul F02DC-TTL. Antwortet kein PN532, lauscht das Terminal an IO27 und zeigt die Rohdaten im Monitor und auf der NFC-Testseite. Gebucht wird damit noch nichts.

## 1.28.3 (2026-12-17)

- **fix** (admin): Terminal-Firmware 2.0.0-pre5: Die WLAN-Suche am Terminal fand bei fehlendem WLAN oft nichts („Kein WLAN gefunden“). Die Verbindungsversuche pausieren jetzt während der Suche, und eine leere Suche wird bis zu 3-mal automatisch wiederholt.

## 1.28.2 (2026-12-16)

- **fix** (admin): Terminal-Firmware 2.0.0-pre4: Bei langem Abgleich-Abstand (z. B. 15 Sekunden) zeigte das Terminal zwischendurch „OFFLINE“, weil die Verbindung zum Server inzwischen geschlossen war. Es verbindet jetzt neu und wiederholt einmal.

## 1.28.1 (2026-12-16)

- **besser** (admin): Die technischen Konten der Plopp-Terminals stehen nicht mehr in der Benutzerverwaltung. Wird ein Terminal gelöscht, verschwindet auch sein Konto (die Historie behält den Namen).

## 1.28.0 (2026-12-16)

- **neu** (admin): Testbenutzer (Debug): Benutzer ohne Login, der am Terminal (auch per Chip) und in der App buchen kann, ohne dass etwas gespeichert wird: kein Strich, kein Bestand, kein Freibier. Terminal- und App-Buchung sind einzeln abschaltbar, komplett abschalten über „Benutzer deaktiviert“.

## 1.27.2 (2026-12-16)

- **besser** (admin): Neue Versionen werden auf GitHub automatisch als Release veröffentlicht und sind danach sofort unter Updates verfügbar.

## 1.27.1 (2026-12-16)

- **besser** (admin): Test des Update-Systems: Diese Version wurde per Klick unter Server-Admin → Updates installiert.

## 1.27.0 (2026-12-16)

- **neu** (admin): Updates mit einem Klick: Server-Admin → Updates prüft das neueste GitHub-Release und installiert es (vorher automatische Datensicherung, Prüfsumme, config.php und Daten bleiben unberührt).
- **neu** (admin): Plopp-Terminal: neue Firmware lässt sich je Gerät freigeben und wird vom Terminal selbst installiert, ohne USB-Kabel. Braucht Firmware 2.0.0-pre2.

## 1.26.2 (2026-12-16)

- **besser** (admin): Sicherheit: Die Einrichtungsseite (install.php) bleibt gesperrt, sobald es einen Benutzer gibt, auch wenn alle Admins deaktiviert werden.

## 1.26.1 (2026-12-16)

- **neu** (admin): Plopp-Terminal: nicht mehr benötigte Terminals lassen sich löschen (Striche bleiben erhalten).

## 1.26.0 (2026-12-16)

- **neu** (admin): Plopp-Terminal: Kopplung per Code. Beim Anlegen oder über „Neu koppeln“ erscheint ein 15 Minuten gültiger Code, den man am Terminal eingibt; der Geräteschlüssel wird dabei automatisch erzeugt.
- **besser** (admin): Die App läuft auch ohne eigene config.php mit Standardwerten.

## 1.25.0 (2026-12-13)

- **neu** (admin): Plopp-Terminal: Klangart wählbar (Plopp wie die Webseite, Einfach, Glocke, Klick, Melodie, Zwitschern), Lautstärke als Regler und Testton-Tasten (Buchung, Fehler, Rückgängig) in der Terminal-Verwaltung. Braucht Firmware 1.7.0.

## 1.24.0 (2026-12-13)

- **neu** (admin): Plopp-Terminal: Töne über einen Lautsprecher (Buchung, Fehler, Rückgängig). In der Terminal-Verwaltung ein- und ausschaltbar, Lautstärke 1 bis 10. Braucht Firmware 1.6.0 und das neue Gehäuse mit Lautsprecher.

## 1.23.0 (2026-12-13)

- **neu** (admin): Plopp-Terminal: Der letzte Strich lässt sich 30 Sekunden lang ohne PIN zurücknehmen („Rückgängig“ auf der Bestätigung und auf dem Startbildschirm). Freibier geht dabei zurück in den Bestand.
- **neu** (admin): Plopp-Terminal: Das Display wird nach einstellbarer Zeit abgedunkelt (nicht ausgeschaltet). Antippen oder Chip weckt es. Einstellbar in der Terminal-Verwaltung. Braucht Firmware 1.5.0.
- **fix** (admin): Plopp-Terminal: Die Anzeige „Striche warten“ in der Statusleiste überlappt keine anderen Texte mehr.

## 1.22.1 (2026-12-13)

- **fix** (admin): Der Menüpunkt „Plopp-Terminal“ im Server-Admin-Bereich war seit 1.20.0 verschwunden und ist wieder da.

## 1.22.0 (2026-12-13)

- **neu** (admin): Plopp-Terminal: Der Startbildschirm zeigt neben der Flasche einen QR-Code mit dem Plopp-Link (Einstellung „Plopp-Link“ unter Einstellungen & QR-Code). Flasche und QR-Code tauschen regelmäßig die Seite. In der Terminal-Verwaltung lassen sich QR-Code und Seitenwechsel (0 bis 60 Minuten) pro Terminal einstellen. Braucht Firmware 1.4.0.

## 1.21.0 (2026-12-13)

- **neu** (kw): Gäste und Kostenstellen: Bei einem Benutzer lässt sich „Gast / Kostenstelle“ einstellen. Seine Striche zählen für Bestand und Freibier (Freibier wird zuerst vergeben), kosten die Person aber nichts. Der Wert der übernommenen Striche steht unter Kasse → Einkauf & Bestand. Gilt für neue Striche; Storno funktioniert wie sonst.

## 1.20.0 (2026-12-13)

- **neu** (kw): NFC-Chips: Beim Benutzer (Benutzer bearbeiten) werden die zugeordneten Chips angezeigt und lassen sich ändern, entfernen oder neu hinzufügen. Neue Seite „Bekannte NFC-Chips“ im Menü mit allen Chips, den zugeordneten Personen und den am Terminal neu aufgelegten, noch unbekannten Chips.
- **neu** (kw): Ein Chip kann mehreren Personen gehören. Das Terminal fragt beim Auflegen, wer gebucht werden soll, und zeigt nur diese Personen an.

## 1.19.0 (2026-12-13)

- **neu** (admin): Plopp-Terminal: Einstellungen (Rückkehr zur Flasche, Anzeige „+1 Strich“, Abgleich) lassen sich in der Terminal-Verwaltung ändern, solange das Terminal online ist. Dort steht auch die lokale IP des Terminals als Link (nur im selben Netzwerk erreichbar).

## 1.18.1 (2026-12-09)

- **neu** (admin): Plopp-Terminal im Menü „Server-Admin“: Geräte anlegen und sperren, Admin-PIN setzen, NFC-Chips ansehen und entfernen. Die separate Seite terminal_admin.php entfällt.

## 1.18.0 (2026-12-09)

- **neu** (admin): Plopp-Terminal (ESP32 mit Touchdisplay und NFC-Leser): schnelle Schnittstelle terminal_api.php, Geräteverwaltung und Admin-PIN unter terminal_admin.php. Striche am Terminal nutzen dieselbe Freibier-Logik wie die App (Freibier wird zuerst vergeben).
- **besser** (admin): Buchen und Stornieren eines Strichs liegen jetzt in lib/booking.php und werden von App und Terminal gemeinsam genutzt (Verhalten der App unverändert).

## 1.17.3 (2026-12-07)

- **fix** (alle): Erste Anmeldung und Login: Der Bildschirm wurde nach einiger Zeit oder beim Tippen daneben neu aufgebaut, dabei ging die Eingabe verloren und man sprang zurück zum Anfang. Hintergrundanfragen bauen den Bildschirm jetzt nicht mehr neu auf. Das Pop-up „Bitte zur Bestätigung wiederholen“ schließt sich außerdem nicht mehr beim Daneben-Tippen.

## 1.17.2 (2026-12-07)

- **fix** (alle): Login: Die Eingabe verschwindet nicht mehr, wenn man die Vorschläge des Handys (Google Passwortmanager) wegtippt. Der Benutzername löst keine Vorschläge mehr aus, und leert der Browser ein Feld still, wird die Eingabe wiederhergestellt.

## 1.17.1 (2026-12-07)

- **fix** (alle): Die Seite „Was ist neu?“ zeigte nur einen Fehler an („Cannot read properties of undefined“). Behoben.

## 1.17.0 (2026-12-07)

- **neu** (alle): Erste Anmeldung: Das temporäre Passwort wird nicht noch einmal abgefragt. Neue Anmeldung wählen und eingeben, dann im Pop-up „Bitte zur Bestätigung wiederholen“ bestätigen – danach öffnet die App.
- **fix** (alle): Passwortfelder beim Festlegen lösen keine Autofill-/„Starkes Passwort“-Vorschläge des Handys mehr aus, dadurch wird die Eingabe nicht mehr versehentlich geleert.

## 1.16.1 (2026-11-19)

- **fix** (alle): Handy-App: Nach dem Zurückholen aus dem Hintergrund wird sofort neu geladen (z. B. neues Freibier), auch wenn das Netz erst kurz danach bereit ist. Vorher half nur Runterwischen.

## 1.16.0 (2026-11-19)

- **neu** (kw): Einkauf & Bestand: Mitgebrachtes (Getränke, die jemand spendiert hat) lässt sich ohne Kosten einbuchen und zählt zum Bestand. Optional gleich als Freibier freigeben.
- **neu** (kw): Statistik: neuer Bereich „Einkauf & Bestand“ mit Ausgaben, Gewinn, mitgebrachten Stück, Fehlbestand aus Inventuren und Einkäufen pro Monat.

## 1.15.0 (2026-11-19)

- **neu** (kw): Neu: „Einkauf & Bestand“. Einkäufe mit Menge und Preis buchen, Inventur (Bestand zählen) mit Soll/Ist-Vergleich und Fehlbestand, Gewinn pro Stück, Eingenommen/Ausgaben/Saldo.
- **besser** (admin): Der Reset der Bierliste löscht auch Einkäufe und Inventuren. Getränke mit Einkäufen oder Inventuren lassen sich nur deaktivieren.

## 1.14.1 (2026-11-19)

- **fix** (alle): Auf der Bier-Seite erschien unter den Kacheln der Text „null“. Behoben.

## 1.14.0 (2026-11-19)

- **neu** (kw): Altschuld buchen: Unter Kasse & Zahlungen → Person → „Altschuld buchen“ lässt sich ein Eurobetrag als Schuld erfassen (z. B. aus einer früheren Kasse), mit Datum und Pflicht-Notiz. Die Altschuld zählt zum offenen Betrag, steht in Abrechnung, Statistik und CSV-Übersicht und wird von Zahlungen zuerst abgedeckt. Es entstehen keine Striche. Fehlbuchungen lassen sich stornieren.
- **neu** (alle): In „Verlauf“ und auf der Bier-Seite siehst du eine eventuelle Altschuld getrennt ausgewiesen.

## 1.13.1 (2026-11-17)

- **fix** (admin): „Alle Striche löschen“ und „Bierliste zurücksetzen“ brachen auf Servern mit älterem SQLite mit „Datenbankfehler“ ab (Datenbank gesperrt). Behoben. Bei Datenbankfehlern zeigt die App dem Server-Admin jetzt die technische Ursache an.

## 1.13.0 (2026-11-17)

- **neu** (admin): Bierliste zurücksetzen (Einstellungen → Gefahrenbereich): setzt Striche, Zahlungen und Freibier auf null und entfernt anonymisierte Benutzer. Alle anderen Benutzer, Preise und Einstellungen bleiben. Mit Warnung, zwei Bestätigungen (Haken, dann ZURÜCKSETZEN eintippen plus Passwort) und automatischer Sicherung vorab.

## 1.12.0 (2026-11-17)

- **neu** (kw): Benutzer löschen: Unter Benutzer → Person antippen → „Benutzer löschen“. Das geht, sobald nichts mehr offen ist (und kein Guthaben besteht). Die Person verschwindet aus allen Listen und kann sich nicht mehr anmelden. Ihre alten Striche und Zahlungen bleiben unter „Gelöschter Benutzer“ für Kassenabschluss und Statistik erhalten.

## 1.11.0 (2026-11-17)

- **neu** (kw): Benutzer-Import erweitert: Zeilen lassen sich abwählen oder entfernen, das Standardpasswort ist wählbar (Name + Zahl, für alle gleich oder einzeln), und nach dem Import gibt es eine Übersicht mit Benutzername und auf Wunsch Passwort zum Drucken, als Text (WhatsApp) oder als CSV.

## 1.10.0 (2026-11-17)

- **neu** (kw): Benutzer-Import: Unter Benutzer → „Import“ lassen sich viele Benutzer auf einmal per CSV (Vorname;Nachname) anlegen. Benutzername = Vorname (bei Doppelungen + Anfangsbuchstabe des Nachnamens), Initialpasswort = Nachname. Vorher zeigt eine Vorschau alle Benutzer samt Passwort.

## 1.9.0 (2026-11-15)

- **neu** (alle): Freibier ablehnen: Solange Freibier da ist, gibt es unter der Flasche den Schalter „Freibier einlösen“. Ausgeschaltet wird ein normaler Strich berechnet, das Freibier bleibt für andere übrig, und es gibt Konfetti sowie den Dank „Du gönnst jemand anderem ein Freigetränk mehr, Danke!“.

## 1.8.0 (2026-11-15)

- **neu** (kw): Getränke ohne erfasste Striche (z. B. zum Testen angelegt) lassen sich unter „Getränke & Preis“ endgültig löschen. Getränke mit Strichen können weiterhin nur deaktiviert werden.

## 1.7.5 (2026-11-15)

- **fix** (admin): Datensicherung: Auf Servern mit älterer SQLite-Version (vor 3.27) schlug „Jetzt sichern“ mit „near INTO: syntax error“ fehl. Es wird jetzt automatisch ein kompatibler Weg verwendet.

## 1.7.4 (2026-11-14)

- **fix** (alle): Installierte App (Android): Schnelles Wechseln zwischen den Menüpunkten sollte nicht mehr stocken. Die Tabs unten legen keine Verlaufseinträge mehr an, und das Freibier-Symbol wackelt nur noch kurz statt dauerhaft.

## 1.7.3 (2026-11-14)

- **fix** (alle): Schnelles Hin- und Herspringen zwischen den Menüpunkten lässt die App nicht mehr hängen: Beim Seitenwechsel werden noch laufende Ladeanfragen der vorherigen Seite abgebrochen, und es wird immer sofort die zuletzt gewählte Seite geladen.
- **besser** (admin): Der Server prüft das Datenbank-Schema nur noch bei Änderungen statt bei jedem Aufruf (schnellere Antworten).

## 1.7.2 (2026-11-14)

- **fix** (alle): Die Hinweis-Meldungen unten (z. B. „Freibier eingelöst“) blockieren die untere Menüleiste nicht mehr: Sie verschwinden beim Antippen der Leiste und beim Seitenwechsel, und nur der Knopf „Rückgängig“ ist antippbar. Freibier-Meldungen verschwinden nach 6 Sekunden.

## 1.7.1 (2026-11-14)

- **besser** (alle): Der Plopp-Ton ist jetzt eine echte Aufnahme (Flaschen-Plopp) statt eines erzeugten Geräuschs.

## 1.7.0 (2026-11-14)

- **besser** (alle): Solange Freibier da ist, zeigt der Preis unter der Flasche 0,00 € (bei mehreren Bieren nur den Preis der nicht freien).
- **neu** (admin): Alle Striche löschen (Einstellungen → Gefahrenbereich), z. B. zum Jahreswechsel: mit Sicherheitsabfrage, Bestätigung per Passwort und automatischer Sicherung vorab. Wahlweise auch alle Zahlungen.

## 1.6.0 (2026-11-14)

- **neu** (alle): Plopp-Ton: Beim Tippen auf die Flasche ertönt ein Geräusch wie beim Öffnen eines Kronkorkens. Standardmäßig an; du kannst ihn unter Menü → Ton beim Anstreichen für dich aus- und einschalten.
- **neu** (alle): Freibier: Ist Freibier vorhanden, zeigt der Bier-Bildschirm 🎉 „Noch x von y Freibier übrig“. Nach dem Tippen kommt „Du hast ein Freibier eingelöst!“, der Strich kostet nichts, und es gibt ein Freibier weniger. Bei 0 verschwindet die Anzeige.
- **neu** (kw): Neuer Menüpunkt „Freibier“: Anzahl bereitstellen (neu setzen oder aufstocken), beenden und sehen, wer Freibier eingelöst hat. Wird ein Freibier-Strich storniert, geht das Freibier zurück in den Bestand.
- **neu** (admin): Der Plopp-Ton lässt sich unter Einstellungen für alle abschalten (dann erscheint der Schalter im Menü nicht mehr).

## 1.5.1 (2026-11-14)

- **neu** (alle): Stornierte Striche und Zahlungen zeigen jetzt, wer sie storniert hat und wann („storniert von … am …“, bei Strichen auch mit Grund, falls angegeben).
- **neu** (kw): In den CSV-Exporten steht zusätzlich die Spalte „Storniert von“.

## 1.5.0 (2026-11-14)

- **neu** (um): Neue Rolle „Benutzerverwalter“: Du darfst neue Benutzer anlegen und Passwörter normaler Benutzer zurücksetzen (Menü → Benutzer verwalten).
- **neu** (um): Löschen kannst du Benutzer nicht selbst: Du stellst einen Löschantrag. Admin oder Kassenwart prüfen ihn, erst dann wird der Benutzer entfernt. Den Stand siehst du unter Menü → Meine Löschanträge.
- **neu** (um): Bei Admins, Kassenwarten und anderen Benutzerverwaltern erscheint der Hinweis, einen Admin oder Kassenwart zu fragen.
- **neu** (kw): Löschanträge prüfen: Beim Anmelden erscheint ein Hinweis auf offene Anträge, am Menü ein roter Zähler. Unter Menü → Löschanträge genehmigen oder ablehnen (mit Notiz).
- **neu** (kw): Du kannst die Rolle „Benutzerverwalter“ an normale Benutzer vergeben und wieder entziehen.
- **neu** (admin): Neue Rolle „Benutzerverwalter“ und Löschanträge (Prüfung durch Kassenwart oder Admin). Alle Entscheidungen stehen im Protokoll.

## 1.4.0 (2026-11-14)

- **neu** (alle): Anmeldung per Fingerabdruck, Gesichtserkennung oder Bildschirmsperre des Handys (Passkey). Einrichten unter Menü → Fingerabdruck / Face ID. Danach genügt auf der Login-Seite ein Tipp auf „Mit Fingerabdruck / Face ID anmelden“.
- **neu** (alle): Mehrere Geräte pro Person möglich; Geräte lassen sich jederzeit wieder entfernen. Passwort, PIN und Wischmuster funktionieren weiterhin.
- **neu** (kw): Beim Zurücksetzen eines Passworts werden auch die Fingerabdruck-/Face-ID-Geräte der Person entfernt (z. B. bei verlorenem Handy).

## 1.3.1 (2026-11-14)

- **neu** (admin): Notfallzugang: Hat der einzige Admin sein Passwort vergessen, lässt es sich über die Seite admin_reset.php zurücksetzen – ohne Datenverlust (siehe Hilfe).

## 1.3.0 (2026-11-14)

- **neu** (alle): Button „App installieren“ auf der Login-Seite und im Menü. Android: öffnet direkt den Installationsdialog. iPhone: zeigt die Schritte für Safari.

## 1.2.0 (2026-11-14)

- **neu** (alle): Hilfe in der App: Menü → Hilfe erklärt alle Funktionen Schritt für Schritt.
- **neu** (alle): Änderungsprotokoll „Was ist neu?“ direkt in der App. Bei einer neuen Version erscheint ein Hinweis.
- **neu** (kw): Der Kassenwart kann jetzt normale Benutzer anlegen und bearbeiten (Menü → Benutzer verwalten).
- **neu** (admin): Datensicherung: Jede Woche wird automatisch eine Sicherung angelegt. Sicherungen lassen sich herunterladen, löschen und wiederherstellen.
- **besser** (admin): Die Einrichtungsseite meldet „bereits eingerichtet“ nur noch, wenn wirklich schon ein Admin existiert.

## 1.1.0 (2026-11-14)

- **neu** (alle): Anmeldung wahlweise mit Passwort, PIN (Ziffernfeld) oder Wischmuster (3×3-Punkte). Einstellen unter Menü → Passwort / PIN / Muster ändern.
- **neu** (alle): Den Benutzernamen kannst du jetzt selbst ändern (Menü → Benutzername ändern). Der in der Liste angezeigte Name bleibt unverändert.
- **neu** (alle): Die Login-Seite merkt sich den zuletzt genutzten Benutzer und zeigt direkt das passende Eingabefeld.
- **besser** (alle): Der QR-Code / Plopp-Link führt auf die Anmeldung und danach direkt zum Bier-Button.
- **neu** (admin): Einstellungen (Zeitzone, Anmeldedauer, Adressen, Aushang) lassen sich im Browser ändern.
- **neu** (admin): A4-Aushang mit QR-Code und Kurzanleitung zum Ausdrucken (Menü → Einstellungen & QR-Code).

## 1.0.0 (2026-11-14)

- **neu** (alle): Bier mit einem Tipp auf die Flasche anstreichen, auch für andere Personen, für einen anderen Tag oder mehrere auf einmal. Ein Strich lässt sich kurz danach zurücknehmen.
- **neu** (alle): Verlauf deiner Striche mit Kosten, Zahlungen und die Übersicht, wer wie viel offen hat. Bei Strichen für andere steht, wer sie gemacht hat.
- **neu** (alle): Als App aufs Handy installierbar. Du bleibst angemeldet, bis du dich selbst abmeldest.
- **neu** (kw): Kassenwart: Preis festlegen, Zahlungen mit Datum erfassen, Abrechnung pro Person per WhatsApp, E-Mail oder als Bild teilen, offene Posten, alle Striche, Statistik und CSV-Export.
- **neu** (kw): Passwörter zurücksetzen für normale Benutzer.
- **neu** (admin): Benutzerverwaltung mit Rollen (Benutzer, Kassenwart, Server-Admin), Optionen pro Benutzer und Änderungsprotokoll.


## Technische Notizen bis 1.17.3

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
- 1.13.0 (17.11.2026): „Bierliste zurücksetzen“ (nur Server-Admin, Einstellungen → Gefahrenbereich, API `reset_info` / `bierliste_reset`, siehe Handbuch, „Bierliste zurücksetzen“). Löscht alle Striche und Zahlungen, setzt Freibier auf 0/0 und entfernt anonymisierte Benutzer samt ihrer Anträge endgültig; abgeschlossene Löschanträge werden geleert, Protokoll optional. Benutzer, Rollen, Getränke, Preise, Einstellungen bleiben.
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
- 1.4.0 (14.11.2026): Anmeldung per Fingerabdruck/Face ID (Passkeys/WebAuthn), siehe Handbuch, „Anmeldung per Fingerabdruck“.
- 1.3.1 (14.11.2026): `.htaccess` sperrt interne Dokumentationsdateien und andere interne Dateien; Notfallzugang `admin_reset.php` für vergessene Admin-Passwörter (siehe Handbuch, „Notfall: Admin-Passwort vergessen“).
- 1.3.0 (14.11.2026): Button „App installieren“ (Login-Seite und Menü): Android über den Browser-Installationsdialog (`beforeinstallprompt`), iPhone mit Anleitung für Safari; nur auf Handys und nur wenn noch nicht installiert.
- 1.2.0 (14.11.2026): Hilfe und „Was ist neu?“ in der App; Versionsanzeige; Benutzerverwaltung auch für den Kassenwart (nur normale Benutzer); Backup-Verwaltung mit automatischer Wochen-Sicherung; `install.php` sperrt nur bei vorhandenem Admin.
- 1.1.0 (14.11.2026): Anmeldung per Passwort, PIN oder Wischmuster; Benutzername selbst änderbar (Anzeigename nur durch Admin); Einstellungen im Webinterface; A4-Aushang mit QR-Code und Kurzanleitung; Plopp-Weiterleitung hostabhängig (`plopp.php`/`index.php`).
- 1.0.0 (14.11.2026): Erstversion (Strichliste, Verlauf, Übersicht, Kasse, Abrechnung, Statistik, CSV, Rollen, PWA).
