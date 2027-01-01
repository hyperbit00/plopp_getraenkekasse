# Teil 1b: Bildanleitung der Getränkekasse

Hier siehst du jede Seite der Getränkekasse mit Bild und Erklärung, besonders alle **Einstellmöglichkeiten**. Alle Bilder stammen aus einer Demo-Installation mit **erfundenen Namen und Daten** („Musterverein“). Die Bilder wurden mit dem Handy-Layout aufgenommen, am PC sieht es genauso aus, nur breiter.

Alle Teile der Anleitung: [1 Getränkekasse installieren](01-Getraenkekasse-installieren.md) · **1b Bildanleitung** · [2 Terminal bauen](02-Terminal-bauen.md) · [3 Terminal installieren](03-Terminal-installieren.md)

## Inhalt

1. [Anmelden](#1-anmelden)
2. [Für alle Mitglieder: Bier, Andere, Übersicht, Verlauf](#2-für-alle-mitglieder)
3. [Das Menü und die Rollen](#3-das-menü-und-die-rollen)
4. [Kassenwart: Kasse, Striche, Statistik, Getränke, Bestand, Freibier](#4-kassenwart)
5. [Chips für das Terminal](#5-chips-für-das-terminal)
6. [Server-Admin: Benutzer, Löschanträge, Datensicherung](#6-benutzer-löschanträge-und-datensicherung)
7. [Einstellungen, QR-Code und Aushang](#7-einstellungen-qr-code-und-aushang)
8. [Plopp-Terminal und Updates](#8-plopp-terminal-und-updates)
9. [Konto: Passwort, PIN, Fingerabdruck](#9-konto-passwort-pin-fingerabdruck)
10. [Hilfe und Änderungsprotokoll](#10-hilfe-und-änderungsprotokoll)

## 1. Anmelden

Die Anmeldung hat zwei Schritte: erst der **Benutzername** mit „Weiter“, dann je nach Konto **Passwort, PIN oder Wischmuster**. Wer sein Handy eingerichtet hat, kann sich auch per **Fingerabdruck oder Face ID** anmelden. Man bleibt angemeldet, bis man sich selbst abmeldet.

<p><img src="img/app/login.jpg" width="250"> <img src="img/app/login-passwort.jpg" width="250"></p>

Den Benutzernamen und das erste Passwort legt der Kassenwart oder Admin an (siehe [Abschnitt 6](#6-benutzer-löschanträge-und-datensicherung)). Wer ein vom Admin gesetztes Startpasswort hat, wird bei der ersten Anmeldung aufgefordert, ein eigenes zu wählen.

## 2. Für alle Mitglieder

Unten sind immer fünf Reiter: **Bier**, **Andere**, **Übersicht**, **Verlauf**, **Menü**.

### Bier: den eigenen Strich machen

Oben stehen drei Zahlen: Striche **heute**, **offene Striche** und der **offene Betrag** (grün, wenn man Guthaben hat). Darunter ist die große Flasche. Ein Tipp darauf macht einen Strich und spielt den Plopp-Ton. Gibt es mehr als ein Getränk, wählst du es vorher über die Knöpfe darüber (hier **Bier** und **Cola**). Das gelbe Feld zeigt, wie viele **Freibier** noch übrig sind. Mit dem Haken „Freibier einlösen“ wird der Strich kostenlos.

Mit **„Für einen anderen Tag / mehrere eintragen“** trägst du Striche nach, mit Datum und Anzahl (nicht in der Zukunft).

<p><img src="img/app/bier.jpg" width="250"></p>

### Andere: für jemand anderen anstreichen

Hier suchst du eine Person (Suchfeld oder Buchstabe) und tippst auf den Namen. Der Strich geht auf deren Konto, im Verlauf steht „erfasst von dir“. So bleibt nachvollziehbar, wer für wen gestrichen hat. Namen mit Unterstrich wie `_Gastbuchung` sind Sonderkonten (Gäste und Testbenutzer, siehe [Abschnitt 6](#6-benutzer-löschanträge-und-datensicherung)).

<p><img src="img/app/andere.jpg" width="250"></p>

### Übersicht: wer hat wie viel offen

Die Liste zeigt jede Person mit offenem Betrag und Zahl der Striche, sortierbar nach Name oder offenem Betrag. Der Admin kann in den Einstellungen festlegen, ob alle Mitglieder diese Übersicht sehen dürfen oder nur der Kassenwart.

### Verlauf: die eigenen Striche, Rücknahme

Der Verlauf zeigt deine eigenen Striche nach Tag. Wer sich vertippt hat, drückt **„Zurücknehmen“**. Das geht nur innerhalb der **Frist zum Zurücknehmen** (Standard 30 Minuten, einstellbar). Danach kann nur noch der Kassenwart stornieren. Ein zurückgenommenes Freibier geht zurück in den Freibier-Bestand.

<p><img src="img/app/uebersicht.jpg" width="250"> <img src="img/app/verlauf.jpg" width="250"></p>

## 3. Das Menü und die Rollen

Im Menü stehen oben dein Name mit Rolle und darunter, **je nach Rolle**, die Verwaltungsseiten. Ein normales Mitglied sieht nur den Bereich „Konto“ und „Info“.

<p><img src="img/app/menue-1.jpg" width="250"> <img src="img/app/menue-2.jpg" width="250"></p>

| Rolle | Darf |
|---|---|
| **Benutzer** | eigene Striche, für andere anstreichen, Verlauf, Übersicht |
| **Benutzerverwalter** | zusätzlich Benutzer anlegen, Passwörter zurücksetzen, Löschung beantragen (sieht keine Kasse) |
| **Kassenwart** | zusätzlich Kasse, Zahlungen, Preise, Bestand, Freibier, Statistik, Chips, Benutzer, Löschanträge entscheiden |
| **Server-Admin** | alles, dazu Einstellungen, Datensicherung, Terminal, Updates, Rollen vergeben |

Die genaue Rechtetabelle steht im [Handbuch](HANDBUCH.md#rollen--rechte).

## 4. Kassenwart

### Kasse & Zahlungen

Die Liste zeigt jede Person mit offenem Betrag, Zahl der offenen Striche und dem bisher Bezahlten. Oben gibt es **„Offene Posten teilen“** (Liste aller Schuldner als Text, z. B. für WhatsApp) und **„CSV Übersicht“** (für Excel). Ein Tipp auf eine Person öffnet ihre Seite: dort bucht der Kassenwart **Zahlungen** (Datum, Betrag, optional Anzahl Striche, Notiz), kann Striche und Zahlungen **stornieren**, eine **Altschuld** aus einer früheren Kasse buchen und die **Abrechnung teilen** (als Text oder Bild).

Offene Striche werden automatisch der Reihe nach bezahlt (älteste zuerst). Zahlt jemand mehr, entsteht ein **Guthaben**.

<p><img src="img/app/kasse.jpg" width="250"></p>

### Alle Striche

Filter nach **Person** und **Zeitraum**, auf Wunsch auch **stornierte** Striche. Darunter alle Treffer, jeder mit **Zurücknehmen**. Mit **CSV Striche** und **CSV Zahlungen** exportierst du für die Buchhaltung.

<p><img src="img/app/alle-striche.jpg" width="250"></p>

### Statistik

Kennzahlen (Striche, Umsatz, bezahlt, offen), **Striche pro Monat**, **Verteilung nach Wochentag**, Einkäufe und Gewinn, die **Rangliste** der meisten Striche und die **höchsten offenen Beträge**. Der Gewinn rechnet nur bezahlte Beträge gegen erfasste Einkäufe.

<p><img src="img/app/statistik-1.jpg" width="250"> <img src="img/app/statistik-2.jpg" width="250"> <img src="img/app/statistik-3.jpg" width="250"></p>

### Getränke & Preis

Hier legst du fest, was angestrichen werden kann. Je Getränk:

| Einstellung | Bedeutung |
|---|---|
| **Name** | wie das Getränk in der App heißt |
| **Preis pro Strich (€)** | gilt nur für **neue** Striche, bereits erfasste behalten ihren damaligen Preis |
| **Symbol** | Bild auf der großen Taste (Flasche usw.) |
| **Aktiv (auswählbar)** | nur aktive Getränke erscheinen zur Auswahl; gelöscht wird nie, nur deaktiviert |

Ab zwei aktiven Getränken erscheinen oben auf der Bier-Seite die Auswahlknöpfe. Ganz unten legst du mit „Neues Getränk“ weitere an.

<p><img src="img/app/getraenke.jpg" width="250"></p>

### Einkauf & Bestand

Hier trägst du ein, was für die Kasse **eingekauft** wurde (Getränk, Menge in Stück, Gesamtpreis, Datum, Notiz), und zählst per **Inventur** den Bestand. Daraus berechnet die App für jedes Getränk den **Soll-Bestand** und den Gewinn. Dort gibt es auch die Option **„Mitgebracht / gespendet“** für Getränke, die jemand mitgebracht hat und die nicht aus der Kasse bezahlt wurden.

<p><img src="img/app/bestand-1.jpg" width="250"> <img src="img/app/bestand-2.jpg" width="250"></p>

### Freibier

Freibier ist ein Vorrat an kostenlosen Bieren (z. B. eine gespendete Kiste), der beim Anstreichen automatisch **vor dem Bezahlen** verbraucht wird. Das gilt für Striche am Handy und am Terminal.

| Knopf | Wirkung |
|---|---|
| **Neu setzen** | Bestand und Gesamtzahl neu festlegen (z. B. 20 spendierte Bier) |
| **+ Aufstocken** | erhöht Bestand und Gesamtzahl |
| **Beenden** | setzt den Bestand auf null |

Solange Freibier da ist, erscheint auf der Bier-Seite das gelbe Feld „Freibier! Noch x von y übrig“. Darunter stehen die letzten Einlösungen.

<p><img src="img/app/freibier.jpg" width="250"></p>

## 5. Chips für das Terminal

Dieser Teil ist nur nötig, wenn du ein [Plopp-Terminal](02-Terminal-bauen.md) benutzt.

### Chip-Zuordnung

Die Tabelle zeigt jede Person und ob ein Chip zugeordnet ist (grünes Chip-Symbol, durchgestrichen und rot = noch kein Chip). Über der Tabelle steht, wie viele Personen schon einen Chip haben. Das Suchfeld findet Personen und auch Chips, wahlweise nach **Hex-Kennung** oder **Seriennummer** (die Zahl in Klammern, wie sie oft auf dem Chip aufgedruckt ist).

Der **Stift ✏️** öffnet die Chips einer Person: oben die zugeordneten Chips mit **„Lösen“**, darunter die **bekannten Chips**, die du mit **„Zuordnen“** übernimmst. Mit **„Chip am Terminal lesen“** legst du den Chip einfach auf das Terminal. Er erscheint nach wenigen Sekunden von selbst in der Liste, auch wenn das Fenster schon offen ist. Bei jedem Chip steht, **wann er zuletzt gesehen** wurde. Ein Chip darf mehreren Personen gehören (z. B. ein Familienchip).

<p><img src="img/app/chip-zuordnung.jpg" width="250"> <img src="img/app/chip-editor.jpg" width="250"></p>

### Bekannte NFC-Chips

Oben stehen **neu am Terminal gesehene** Chips, die noch niemandem gehören. Du wählst eine Person aus und ordnest zu oder vergisst den Chip wieder. Darunter stehen alle zugeordneten Chips, jeweils mit Person und Datum.

<p><img src="img/app/chips-bekannt.jpg" width="250"></p>

## 6. Benutzer, Löschanträge und Datensicherung

### Benutzer verwalten

Die Liste zeigt alle Konten mit Rolle und letzter Anmeldung. Oben **+ Neu** legt ein Konto an, **Import** lädt eine Liste. Ein Tipp auf einen Namen öffnet das Bearbeiten:

| Einstellung | Bedeutung |
|---|---|
| **Benutzername** | zum Anmelden, kann der Benutzer später selbst ändern |
| **Anzeigename** | so steht die Person in den Listen |
| **Neues Passwort setzen** | leer lassen = unverändert; der Würfel erzeugt eines |
| **Rolle** | Benutzer, Benutzerverwalter, Kassenwart, Server-Admin |
| **Mitglied der Bierliste** | kann angestrichen werden; ohne Haken ist es ein reines Verwaltungskonto |
| **Testbenutzer (Debug)** | kein Login, bucht nur zum Ausprobieren, **nichts wird gespeichert** (zum Testen von Terminal und Chip) |
| **Gast / Kostenstelle** | bekommt keine Rechnung, die Kasse übernimmt die Striche |
| **Muss Passwort ändern** | wird bei der nächsten Anmeldung abgefragt |
| **Kann Passwort nicht ändern** | der Admin vergibt es allein |
| **Deaktiviert** | Konto gesperrt, Striche und Zahlungen bleiben erhalten |

Es bleibt immer mindestens ein aktiver Admin erhalten. Eine Person ganz zu entfernen („Benutzer löschen“, anonymisiert) geht erst bei 0 € offen.

<p><img src="img/app/benutzer.jpg" width="250"> <img src="img/app/benutzer-bearbeiten.jpg" width="250"></p>

### Löschanträge

Ein Benutzerverwalter darf niemanden selbst löschen, er **beantragt** es. Kassenwart und Admin sehen die Anträge hier (mit dem offenen Betrag der Person) und **genehmigen oder lehnen ab**. Am Menü erscheint dafür ein roter Zähler.

<p><img src="img/app/loeschantraege.jpg" width="250"></p>

### Datensicherung

Die App sichert die Datenbank **automatisch einmal pro Woche** und behält die letzten Sicherungen (einstellbar, Standard 8). Du kannst jederzeit **„Jetzt sichern“**, eine Sicherung **herunterladen** (⬇), **löschen** oder **wiederherstellen**. Vor einer Wiederherstellung legt die App selbst eine Sicherheitskopie an. Die Sicherungen liegen auf demselben Server wie die Datenbank: lade gelegentlich eine herunter und bewahre sie woanders auf.

<p><img src="img/app/datensicherung-1.jpg" width="250"></p>

## 7. Einstellungen, QR-Code und Aushang

Menü → **Einstellungen & QR-Code** (nur Server-Admin). Gespeichert wird mit **„Einstellungen speichern“** unter dem Aushang-Block.

<p><img src="img/app/einstellungen-1.jpg" width="250"> <img src="img/app/einstellungen-2.jpg" width="250"></p>

### Allgemein

| Einstellung | Bedeutung |
|---|---|
| **Name der App** | Titel oben in der App und auf dem Aushang |
| **Zeitzone** | z. B. `Europe/Berlin`, bestimmt „heute“ und die Zeitstempel |
| **Zeit zum Zurücknehmen eigener Striche (Minuten)** | so lange darf man den eigenen Strich selbst zurücknehmen |
| **Übersicht „Wer hat wie viel offen“ für alle sichtbar** | aus = nur Kassenwart und Admin sehen die Liste |
| **Plopp-Ton beim Anstreichen erlauben** | jeder kann ihn danach für sich im Menü ausschalten |

### Anmeldung

**Anmeldung bleibt gültig (Tage):** wird bei jeder Nutzung verlängert. Wer das Handy länger nicht benutzt, muss sich danach neu anmelden.

### Adressen

| Einstellung | Bedeutung |
|---|---|
| **Hauptadresse der App** | die Adresse, unter der die Kasse wirklich läuft, Ziel der Plopp-Weiterleitung. „Aktuelle Adresse übernehmen“ trägt die Adresse ein, unter der du gerade angemeldet bist |
| **Plopp-Link** | die kurze Adresse im QR-Code (z. B. eine Subdomain wie `plopp.deinverein.de`), die auf die Hauptadresse weiterleitet. Leer = keine Umleitung |

### Aushang

**Zusatzzeile auf dem Aushang** (z. B. „Fragen? Kassenwart …“) und der Haken, ob der **Preis pro Strich** auf dem Aushang steht.

### QR-Code und A4-Aushang

Der QR-Code führt auf den Plopp-Link. **„A4-Aushang drucken“** erzeugt eine fertige DIN-A4-Seite mit QR-Code und Kurzanleitung (Anmelden, eigenes Bier, Bier für andere) zum Aufhängen am Kühlschrank. **„Nur QR als PNG“** lädt nur den Code herunter. Vorher bitte Einstellungen speichern.

<p><img src="img/app/einstellungen-3.jpg" width="250"> <img src="img/app/einstellungen-4.jpg" width="250"></p>

### Datensicherung und Protokoll, Gefahrenbereich

Die Knöpfe führen zur Backup-Verwaltung und zum **Protokoll** (wer hat wann was geändert). Im **Gefahrenbereich** gibt es zwei Aufräumfunktionen, jeweils mit Sicherheitsabfrage, Passwortbestätigung und **automatischer Sicherung davor**:

| Funktion | Wirkung |
|---|---|
| **Alle Striche löschen** | entfernt nur die Striche (auf Wunsch auch die Zahlungen). Benutzer, Preise und Einstellungen bleiben |
| **Bierliste zurücksetzen** | kompletter Neustart, z. B. zum Jahreswechsel: Striche, Zahlungen und Freibier werden null, anonymisierte Benutzer verschwinden. Zwei Bestätigungen nötig |

Notfall „Admin-Passwort vergessen“: siehe [Handbuch](HANDBUCH.md#notfall-admin-passwort-vergessen).

## 8. Plopp-Terminal und Updates

### Plopp-Terminal (Geräteverwaltung)

Hier koppelst du Terminals mit der Kasse. Pro Gerät siehst du **online/offline**, die letzte Meldung, die Firmware-Version und die **lokale Adresse** (die Terminal-Weboberfläche im Heimnetz). **Neu koppeln (Code)** erzeugt den Code, den du am Terminal eingibst. **Sperren** und **Löschen** nehmen ein Gerät außer Betrieb.

**Wartungsmodus:** Der Knopf „🔧 Wartungsmodus“ beim Gerät schaltet die Buchungen am Terminal ab (z. B. bei öffentlichen Veranstaltungen). Das Terminal zeigt dann „WARTUNG“, nur der Admin-Zugang bleibt. Er lässt sich auch am Terminal (Admin → Wartung) und in dessen Weboberfläche umschalten. Wer zuletzt geändert hat, gewinnt.

Die **Einstellungen** werden aus der Ferne an das Terminal geschickt (Knopf „Einstellungen senden“):

| Einstellung | Bedeutung |
|---|---|
| Zurück zur Flasche nach (Sekunden) | wann der Startbildschirm ohne Eingabe wiederkommt |
| Anzeige „+1 Strich“ (Sekunden) | wie lange die Bestätigung nach dem Strich zu sehen ist |
| Abgleich mit dem Server alle (Sekunden) | wie oft das Terminal die Kasse fragt |
| QR-Code (Plopp-Link) auf dem Startbildschirm | zeigt den Link zum Anmelden direkt am Gerät |
| Flasche und QR-Code tauschen die Seite alle (Minuten) | 0 = nie |
| Display abdunkeln nach (Minuten) | Stromsparen, Helligkeit im abgedunkelten Zustand einstellbar |
| Töne über den Lautsprecher, Klangart, Lautstärke | mit „Testton“ vorher anhören |

Darunter legst du die **Admin-PIN** fest (für Admin-Funktionen am Gerät, z. B. Chip zuweisen) und siehst die **NFC-Chips** mit Löschen-Knopf. Der Aufbau und die Einrichtung des Terminals stehen in [Teil 2](02-Terminal-bauen.md) und [Teil 3](03-Terminal-installieren.md).

<p><img src="img/app/terminal-1.jpg" width="250"> <img src="img/app/terminal-2.jpg" width="250"> <img src="img/app/terminal-3.jpg" width="250"></p>

### Updates

Die Seite zeigt die installierte Version und prüft auf Knopfdruck auf GitHub, ob es eine neuere gibt. Es wird **nie von selbst** installiert. „Jetzt installieren“ macht vorher eine Sicherung, prüft die Prüfsumme und ersetzt nur Programmdateien. Deine Daten und `config.php` bleiben unberührt. Die Quelle (GitHub-Repository) ist einstellbar. Der Haken **„Auch Vorabversionen anbieten“** ist nur zum Testen gedacht. Ablauf und Terminal-Firmware: [Handbuch](HANDBUCH.md#updates-server-admin--updates).

<p><img src="img/app/updates.jpg" width="250"></p>

## 9. Konto: Passwort, PIN, Fingerabdruck

Jeder ändert seine Zugangsdaten selbst im Menü unter **Konto**.

**Passwort / PIN / Wischmuster ändern:** Zuerst das aktuelle Passwort, dann die neue Anmeldeart: **Passwort** (mindestens 6 Zeichen), **PIN** (nur Ziffern) oder **Wischmuster**. PIN und Wischmuster sind am Handy schneller, sie werden bei Fehlversuchen strenger gesperrt.

**Fingerabdruck / Face ID (Passkeys):** „Dieses Gerät einrichten“ verknüpft das Handy mit deinem Konto. Danach meldest du dich mit Fingerabdruck oder Gesicht an. Die biometrischen Daten bleiben auf dem Handy. Passwort, PIN oder Wischmuster bleiben als Rückfall bestehen, falls du das Handy wechselst. Eingerichtete Geräte stehen in der Liste und lassen sich einzeln entfernen.

<p><img src="img/app/passwort.jpg" width="250"> <img src="img/app/passkeys.jpg" width="250"></p>

Weitere Einträge im Konto: **Benutzername ändern**, **Ton beim Anstreichen** (an/aus nur für dich) und **Abmelden**.

## 10. Hilfe und Änderungsprotokoll

**Hilfe** ist eine durchsuchbare Anleitung in der App selbst (Erste Schritte, Installieren der App auf dem Handy, Funktionen der Rollen). **Was ist neu** zeigt, was sich mit jeder Version geändert hat.

<p><img src="img/app/hilfe.jpg" width="250"> <img src="img/app/was-ist-neu.jpg" width="250"></p>

## Weiter

Mehr zu Rollen, Fachregeln und Wartung findest du im [Handbuch](HANDBUCH.md). Wenn du ein Terminal bauen möchtest, geht es weiter mit [Teil 2: Terminal bauen](02-Terminal-bauen.md).
