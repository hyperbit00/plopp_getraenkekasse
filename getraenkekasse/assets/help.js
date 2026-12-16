'use strict';
/* Getränkekasse – Hilfe-Texte (je nach Rolle) und Änderungsprotokoll */

const HELP = [
  { aud: 'alle', title: '🚀 Erste Schritte', body: () => [
    ['p', 'Rufe die Bierliste über den QR-Code am Aushang oder den Link auf und melde dich mit deinem Benutzernamen an. Dein Benutzername, Passwort bzw. PIN oder Wischmuster bekommst du vom Kassenwart oder Admin.'],
    ['p', 'Du bleibst angemeldet, bis du dich im Menü selbst abmeldest. Auf dem Handy musst du dich also nur einmal anmelden.'],
    ['p', 'Tipp – wie eine App nutzen: Tippe auf der Login-Seite oder im Menü auf „📲 App installieren“.'],
    ['ul', ['Android (Chrome): Der Button öffnet direkt den Installationsdialog. Alternativ Browser-Menü → „App installieren“.', 'iPhone: nur in Safari möglich. Teilen-Symbol → „Zum Home-Bildschirm“ → „Hinzufügen“. Der Button zeigt dir diese Schritte.']],
    ['p', 'Ist die App schon installiert, verschwindet der Button.']] },
  { aud: 'alle', title: '🍺 Bier anstreichen', body: () => [
    ['p', 'Nach dem Anmelden siehst du sofort die große Flasche. Einmal antippen – der Strich ist gespeichert. Oben stehen deine Striche von heute, die offenen Striche und der offene Betrag.'],
    ['p', 'Vertippt? Unten erscheint kurz die Meldung „Rückgängig“. Außerdem kannst du den Strich unter „Heute eingetragen“ mit „Zurück“ zurücknehmen, und zwar ' + ((S.settings.undo_minutes || 0) > 0 ? 'bis ' + S.settings.undo_minutes + ' Minuten' : 'nur kurz') + ' nach dem Eintragen. Danach kann nur der Kassenwart korrigieren.'],
    ['p', 'Doppelt getippt? Kein Problem: Doppelte Aufrufe werden erkannt und nur einmal gezählt.']] },
  { aud: 'alle', title: '👥 Bier für andere anstreichen', body: () => [
    ['p', 'Unten auf „Andere“ tippen. Namen suchen (oben das Suchfeld) oder in der alphabetischen Liste auswählen. Wen du zuletzt angestrichen hast, steht ganz oben unter „Zuletzt“.'],
    ['p', 'Person antippen, dann die Flasche. Der Strich wird für die andere Person gebucht. Im Verlauf steht „durch <dein Name>“, damit immer nachvollziehbar bleibt, wer den Strich gemacht hat.']] },
  { aud: 'alle', title: '📅 Anderer Tag oder mehrere Biere', body: () => [
    ['p', 'Unter der Flasche das Häkchen „Für einen anderen Tag / mehrere eintragen“ setzen. Dann erscheinen die Datumsauswahl und die Anzahl. Das Datum darf nicht in der Zukunft liegen.'],
    ['p', 'Normalerweise wird automatisch der heutige Tag gespeichert.']] },
  { aud: 'alle', title: '🎉 Freibier', body: () => [
    ['p', 'Hat der Kassenwart Freibier bereitgestellt (z. B. gespendet), erscheint über der Flasche 🎉 „Noch x von y Freibier übrig“. Der Preis unter der Flasche zeigt dann 0,00 €. Tippst du auf die Flasche, bekommst du die Meldung „Du hast ein Freibier eingelöst“. Der Strich kostet nichts und der Bestand sinkt um eins. Bei 0 verschwindet die Anzeige.'],
    ['ul', ['Das gilt für Striche mit heutigem Datum, auch wenn du für jemand anderen anstreichst (dann bekommt diese Person das Freibier).', 'Bei mehreren Bieren auf einmal werden zuerst die freien verbraucht, der Rest wird normal berechnet.', 'Im Verlauf steht bei diesen Strichen „🎉 Freibier“. Nimmst du den Strich zurück, geht das Freibier zurück in den Bestand.', 'Du möchtest trotzdem bezahlen? Unter der Flasche den Schalter „🎉 Freibier einlösen“ ausschalten. Dann wird ein normaler Strich berechnet, das Freibier bleibt für andere übrig, und es regnet zum Dank Konfetti. Der Schalter bleibt so eingestellt, bis du die App neu startest.']]] },
  { aud: 'alle', title: '🔊 Ton beim Anstreichen', body: () => [
    ['p', 'Beim Tippen auf die Flasche ertönt ein Plopp wie beim Öffnen eines Kronkorkens. Du kannst den Ton unter Menü → „Ton beim Anstreichen“ für dich aus- oder einschalten (Standard: an). Ist der Ton stumm, prüfe die Lautstärke und den Stumm-Schalter am Handy. Hat der Admin den Ton für alle abgeschaltet, gibt es den Menüpunkt nicht.']] },
  { aud: 'alle', title: '📜 Verlauf, Kosten und Übersicht', body: () => [
    ['p', '„Verlauf“ zeigt deine Striche nach Tag sortiert, die Kosten, bezahlte Striche (Marke „bezahlt“) und deine Zahlungen. „Übersicht“ zeigt, wer wie viel offen hat – sortierbar nach Name oder nach offenem Betrag.'],
    ['p', 'Der Betrag ergibt sich aus den Strichen mal dem Preis, der zum Zeitpunkt des Strichs galt. Spätere Preisänderungen verändern alte Striche nicht. Zahlungen werden mit den ältesten Strichen zuerst verrechnet.']] },
  { aud: 'alle', title: '🔑 Passwort, PIN oder Wischmuster', body: () => [
    ['p', 'Menü → „Passwort / PIN / Muster ändern“. Zuerst gibst du deine aktuelle Anmeldung ein, dann wählst du die neue Art:'],
    ['ul', ['Passwort: mindestens 6 Zeichen, zweimal eingeben.', 'PIN: 4 bis 8 Ziffern (einfache wie 0000 oder 1234 sind nicht erlaubt), zur Bestätigung zweimal eingeben.', 'Wischmuster: mindestens 4 Punkte auf dem 3×3-Feld verbinden, zur Bestätigung zweimal zeichnen.']],
    ['p', 'Beim Login erscheint dann automatisch das passende Eingabefeld. PIN und Muster sind bequem, aber leichter zu erraten: Nach 5 Fehlversuchen wird dein Konto für etwa 15 Minuten gesperrt.'],
    ['p', 'Vergessen? Kassenwart oder Admin setzen ein temporäres Passwort. Dieses musst du beim nächsten Login durch eine neue Anmeldung ersetzen: Anmeldeart wählen, neu eingeben und im Pop-up zur Bestätigung wiederholen. Das temporäre Passwort wird dafür nicht noch einmal abgefragt.']] },
  { aud: 'alle', title: '🔐 Fingerabdruck / Face ID (Passkey)', body: () => [
    ['p', 'Du kannst dich ohne Passwort mit dem Fingerabdruck, der Gesichtserkennung oder der Bildschirmsperre deines Handys anmelden. Deine biometrischen Daten bleiben auf dem Handy und werden nie an den Server gesendet.'],
    ['ul', ['Einrichten: Menü → „Fingerabdruck / Face ID“ → „Dieses Gerät einrichten“ und mit Fingerabdruck/Gesicht bestätigen.', 'Anmelden: Auf der Login-Seite „Mit Fingerabdruck / Face ID anmelden“ antippen und bestätigen. Der Benutzername muss nicht eingegeben werden.', 'Mehrere Handys sind möglich. Unter „Eingerichtete Geräte“ kannst du jedes wieder entfernen.']],
    ['p', 'Voraussetzung: Auf dem Handy ist eine Bildschirmsperre (Fingerabdruck, Gesicht oder PIN) eingerichtet. Auf dem iPhone in Safari, auf Android in Chrome. Wenn du dein Handy verlierst, bitte Kassenwart oder Admin: Beim Zurücksetzen deines Passworts werden alle Geräte entfernt. Du kannst dich weiter mit Passwort, PIN oder Muster anmelden.']] },
  { aud: 'alle', title: '👤 Benutzername ändern', body: () => [
    ['p', 'Menü → „Benutzername ändern“. Damit änderst du nur den Namen, mit dem du dich anmeldest. Der Name, der in den Listen angezeigt wird, bleibt gleich – den ändern nur Admin und Kassenwart. Deine Striche und Zahlungen bleiben unverändert.']] },
  { aud: 'alle', title: '🛟 Probleme und Antworten', body: () => [
    ['ul', ['„Keine Verbindung“: Bitte Internet prüfen. Striche werden nur gespeichert, wenn die Verbindung steht – so bleiben alle Daten sicher am Server.', 'Falscher Strich, aber die Rückgängig-Zeit ist vorbei: Kassenwart ansprechen.', 'Anmeldung klappt nicht: Auf Groß-/Kleinschreibung beim Passwort achten. Nach mehreren Fehlversuchen kurz warten.', 'Anderer Benutzer am selben Handy: Menü → Abmelden, oder beim Login „Anderer Benutzer“ antippen.']]] },

  { aud: 'kw', title: '💶 Zahlungen erfassen (Kassenwart)', body: () => [
    ['p', 'Menü → „Kasse & Zahlungen“ → Person antippen. Oben siehst du offene Striche und Betrag. Unter „Zahlung erfassen“ das Datum wählen und die bezahlten Striche und/oder den Betrag eintragen. Mit „Alles bezahlt“ wird der komplette offene Betrag eingesetzt.'],
    ['p', 'Wird die Anzahl der Striche eingegeben, rechnet die App den Betrag selbst aus (älteste offene Striche zuerst). Falsche Zahlung: in der Liste „Zahlungen“ auf „Storno“ tippen – sie wird nicht gelöscht, sondern als storniert markiert.']] },  { aud: 'kw', title: '📒 Altschuld buchen (Kassenwart)', body: () => [
    ['p', 'Für Schulden aus einer früheren Kasse: Menü → „Kasse & Zahlungen“ → Person antippen → „Altschuld buchen“ aufklappen. Betrag, Datum und eine Notiz eintragen (z. B. „aus alter Bierkasse 2025“), dann „Altschuld buchen“.'],
    ['ul', ['Die Altschuld zählt als offener Betrag, erscheint in der Abrechnung, in der Statistik und in der CSV-Übersicht. Es werden keine Striche gezählt.', 'Eine Zahlung deckt zuerst die Altschuld (älteste Schuld), danach die Striche.', 'Eine falsche Buchung stornierst du in der Liste „Altschulden“ mit „Storno“.']]] },

  { aud: 'kw', title: '📥 Benutzer per CSV importieren', body: () => [
    ['p', 'Menü → Benutzer → „📥 Import“. Eine CSV-Datei mit den Spalten Vorname;Nachname wählen (erste Zeile darf die Überschrift sein; Excel-Export mit Semikolon passt). Eine Vorlage lässt sich dort herunterladen.'],
    ['ul', ['Benutzername = Vorname (bei mehreren Vornamen der erste, klein geschrieben, ohne Umlaute und Leerzeichen). Ist er schon vergeben, wird der Anfangsbuchstabe des Nachnamens angehängt (z. B. steffim).', 'Standardpasswort wählen: Kombination aus Nachname oder Vorname plus Zahl (feste Zahl, zufällige Zahl oder laufende Nummer), für alle gleich, oder für jede Person einzeln in der Tabelle. Mindestens 4 Zeichen.', 'Die Vorschau zeigt alle Personen mit Vorname, Nachname, Benutzername und Passwort. Mit dem Häkchen links wählst du, wer importiert wird, mit ✕ entfernst du eine Zeile ganz. Wer schon existiert (gleicher Name), wird automatisch übersprungen.', 'Standardmäßig müssen alle Importierten das Passwort beim ersten Login ändern (abschaltbar).', 'Nach dem Import gibt es eine Übersicht mit Benutzernamen, auf Wunsch mit Passwort. Sie lässt sich drucken, als Text (z. B. WhatsApp) teilen oder als CSV laden. Sie wird nicht gespeichert, bitte gleich sichern.']]] },
  { aud: 'kw', title: '🎉 Freibier bereitstellen (Kassenwart)', body: () => [
    ['p', 'Menü → „Freibier“. Anzahl eintragen und „Neu setzen“ (ersetzt den Bestand, z. B. 20 gespendete Bier) oder „+ Aufstocken“ (erhöht Bestand und Gesamtzahl). „Beenden“ lässt den Rest verfallen.'],
    ['p', 'Solange Freibier da ist, sehen alle Benutzer beim Anstreichen 🎉 „Noch x von y Freibier übrig“. Jeder Strich mit heutigem Datum ist dann kostenlos und verbraucht ein Freibier. Unten stehen die letzten Einlösungen mit Person und Zeit. Wird ein Freibier-Strich storniert, geht das Freibier in den Bestand zurück.']] },
  { aud: 'kw', title: '📦 Einkauf und Bestand (Kassenwart)', body: () => [
    ['p', 'Menü → „Einkauf & Bestand“. Oben siehst du, was eingenommen (bezahlte Beträge) und ausgegeben (Einkäufe) wurde. Darunter pro Getränk den Soll-Bestand und den Gewinn pro Stück.'],
    ['p', 'Einkauf buchen: Getränk, Anzahl Stück und Gesamtpreis eintragen (ein Kasten mit 20 Flaschen: Anzahl 20 und der Preis des ganzen Kastens). Einen falschen Einkauf nimmst du mit „Storno“ zurück.'],
    ['p', 'Mitgebrachtes: Hat jemand Getränke mitgebracht, ohne dass die Kasse bezahlt hat, setze das Häkchen „Mitgebracht / gespendet“ und trage ein, von wem. Es kostet nichts, zählt aber zum Bestand. Mit „Gleich als Freibier freigeben“ landen die Flaschen zusätzlich im Freibier-Zähler. Die Statistik zeigt die mitgebrachten Stück getrennt.'],
    ['p', 'Inventur: Zähle den Bestand durch und trage die Stückzahl ein. Die erste Zählung ist der Anfangsbestand. Ab dann rechnet die App: Gezählt + Einkäufe − Striche = Soll. Bei jeder weiteren Zählung zeigt sie Fehlbestand oder Überschuss. Tipp: Buche Einkäufe immer vor der Zählung.'],
    ['ul', ['Ein Fehlbestand heißt: Es wurden mehr Flaschen genommen als angestrichen. Der Wert ist mit dem Verkaufspreis angegeben.', 'Freibier und Striche für andere zählen als Verbrauch.', 'Getränke mit Einkäufen oder Inventuren können nur deaktiviert, nicht gelöscht werden.']] ] },

  { aud: 'kw', title: '🍺 Preis und Getränke (Kassenwart)', body: () => [
    ['p', 'Menü → „Getränke & Preis“. Preis pro Strich ändern und speichern. Der neue Preis gilt nur für neue Striche. Weitere Getränke lassen sich anlegen; sobald es mehr als eines gibt, erscheint beim Anstreichen eine Auswahl. Ein Getränk, das noch nie angestrichen wurde (z. B. zum Testen angelegt), lässt sich mit „Löschen“ entfernen; alle anderen können nur deaktiviert werden. Ein Getränk muss immer aktiv bleiben.']] },
  { aud: 'kw', title: '📤 Abrechnung versenden (Kassenwart)', body: () => [
    ['p', 'In der Person „Abrechnung teilen“ antippen: Du bekommst Text und Bild mit den offenen Strichen und dem Betrag. Per WhatsApp, E-Mail, „Teilen“ oder als Bild (PNG) versenden.'],
    ['p', 'In „Kasse & Zahlungen“ erzeugt „Offene Posten teilen“ eine Liste aller Personen mit offenem Betrag, z. B. für die WhatsApp-Gruppe.']] },
  { aud: 'kw', title: '✏️ Striche korrigieren (Kassenwart)', body: () => [
    ['p', 'In „Kasse & Zahlungen“ → Person → „Striche“ lässt sich jeder Strich zurücknehmen (storniert). Er bleibt zur Nachvollziehbarkeit sichtbar, zählt aber nicht mehr. Unter „Alle Striche“ findest du alle Striche mit Filter nach Person und Zeitraum.']] },
  { aud: 'kw', title: '📊 Statistik und Export (Kassenwart)', body: () => [
    ['p', 'Menü → „Statistik“: Striche insgesamt, Umsatz, bezahlt, offen, Verlauf pro Monat und Wochentag, Rangliste und höchste offene Beträge. Unter „Alle Striche“ und „Kasse & Zahlungen“ gibt es CSV-Exporte für Excel.']] },
  { aud: 'kw', title: '📨 Löschanträge prüfen (Kassenwart)', body: () => [
    ['p', 'Benutzerverwalter können Benutzer nicht selbst löschen, sondern beantragen es. Beim Anmelden erscheint dann der Hinweis „Anträge zur Prüfung“, am Menü ein roter Zähler. Menü → „Löschanträge“ zeigt Person, Antragsteller, Grund und den offenen Betrag der Person.'],
    ['ul', ['Genehmigen: Das Konto wird deaktiviert, die Person verschwindet aus der Bierliste und kann sich nicht mehr anmelden. Striche und Zahlungen bleiben für Abrechnung und Statistik erhalten. Ein offener Betrag bleibt sichtbar, bis er bezahlt ist.', 'Ablehnen: Der Benutzer bleibt unverändert. Eine Begründung ist möglich und für den Antragsteller sichtbar.']],
    ['p', 'Jeder Antrag wird nur einmal entschieden. Alle Entscheidungen stehen im Protokoll.']] },
  { aud: 'kw', title: '👤 Benutzer verwalten (Kassenwart)', body: () => [
    ['p', 'Menü → „Benutzer verwalten“ → „+ Neu“. Benutzername, Anzeigename und ein Startpasswort festlegen (Würfel-Knopf erzeugt eins). Das Startpasswort dem Kameraden persönlich mitteilen.'],
    ['ul', ['„Muss Passwort bei der ersten Anmeldung ändern“: Der Benutzer legt beim ersten Login selbst Passwort, PIN oder Muster fest (empfohlen).', '„Benutzer kann … nicht ändern“: sperrt Änderungen von Benutzername und Anmeldung durch den Benutzer.', '„Mitglied der Bierliste“: nur diese Personen können angestrichen werden.', '„Deaktiviert“: kein Login mehr, offene Beträge bleiben sichtbar.']],
    ['p', 'Benutzer löschen: Person antippen → „Benutzer löschen“. Das geht nur, wenn nichts mehr offen ist und kein Guthaben besteht. Die Person wird aus allen Listen entfernt und kann sich nicht mehr anmelden; ihre alten Striche und Zahlungen bleiben unter „Gelöschter Benutzer“ für Abrechnung und Statistik erhalten. Rückgängig nur über eine Datensicherung. Admins und Kassenwarte löscht nur der Server-Admin.'],
    ['p', 'Du verwaltest normale Benutzer. Die Rolle „Benutzerverwalter“ kannst du an normale Benutzer vergeben und wieder entziehen. Admin- und Kassenwart-Rollen sowie Admins und Kassenwarte ändern kann nur der Server-Admin. Passwörter setzt du in der Personenansicht unter „Passwort“ zurück.']] },

  { aud: 'um', title: '👥 Benutzer verwalten (Benutzerverwalter)', body: () => [
    ['p', 'Als Benutzerverwalter hast du zusätzliche Rechte, siehst aber keine Kasse. Menü → „Benutzer verwalten“:'],
    ['ul', ['„+ Neu“: neuen Benutzer anlegen. Benutzername, Anzeigename und Startpasswort festlegen (🎲 erzeugt eins) und dem Kameraden persönlich mitteilen. Neue Benutzer sind normale Benutzer.', 'Benutzer antippen → „Passwort zurücksetzen“: nur für normale Benutzer. Der Benutzer muss danach beim nächsten Login ein eigenes Passwort, PIN oder Muster festlegen.', 'Benutzer antippen → „Löschung beantragen“: Du löschst nicht selbst, sondern stellst einen Antrag mit Grund.']],
    ['p', 'Bei Admins, Kassenwarten und anderen Benutzerverwaltern sowie beim Bearbeiten bestehender Benutzer erscheint der Hinweis: Bitte einen Admin oder Kassenwart fragen.']] },
  { aud: 'um', title: '🗑 Löschantrag stellen und verfolgen', body: () => [
    ['p', 'Nach „Löschung beantragen“ sieht ein Admin oder Kassenwart den Antrag beim nächsten Anmelden. Erst nach seiner Prüfung wird der Benutzer entfernt. Der Benutzer bleibt bis dahin unverändert.'],
    ['p', 'Den Stand deiner Anträge (wartet, genehmigt, abgelehnt, mit Notiz) findest du unter Menü → „Meine Löschanträge“.']] },
  { aud: 'admin', title: '🛠 Benutzer und Rollen (Admin)', body: () => [
    ['p', 'Rollen: Benutzer (keine Rolle), Benutzerverwalter (Benutzer anlegen, Passwörter normaler Benutzer zurücksetzen, Löschung beantragen), Kassenwart (Preis, Zahlungen, Abrechnung, Benutzer, entscheidet über Löschanträge) und Server-Admin (alles). Es bleibt immer mindestens ein aktiver Admin erhalten. Beim Ändern von Rollen oder Deaktivieren werden die Anmeldungen der Person beendet.']] },
  { aud: 'admin', title: '⚙️ Einstellungen (Admin)', body: () => [
    ['p', 'Menü → „Einstellungen & QR-Code“: App-Name, Zeitzone, Zeit zum Zurücknehmen, Sichtbarkeit der Übersicht, Dauer der Anmeldung, Hauptadresse der App und Plopp-Link sowie Optionen für den Aushang.'],
    ['p', 'Plopp-Ton: Mit dem Schalter „Plopp-Ton beim Anstreichen erlauben“ schaltest du den Kronkorken-Ton für alle ein oder aus. Ist er erlaubt, kann jeder Benutzer ihn für sich im Menü abschalten.'],
    ['p', 'Hauptadresse: Wird die App über die Plopp-Adresse aufgerufen, leitet sie hierhin um. Sie muss zu der Adresse passen, unter der du gerade angemeldet bist. Der Speicherort der Datenbank lässt sich nur in der Datei config.php ändern.']] },
  { aud: 'admin', title: '🖨 QR-Code und Aushang (Admin)', body: () => [
    ['p', 'Unter „Einstellungen & QR-Code“ den Plopp-Link (z. B. https://plopp.example.org) prüfen und speichern. Mit „A4-Aushang drucken“ entsteht eine DIN-A4-Seite mit QR-Code und Kurzanleitung. Optional mit Preis und einer Zusatzzeile (z. B. Ansprechpartner). Teste den QR-Code vor dem Aufhängen einmal mit dem Handy.']] },
  { aud: 'admin', title: '🗑 Alle Striche löschen (Admin)', body: () => [
    ['p', 'Einstellungen → ganz unten „Gefahrenbereich“ → „Alle Striche löschen …“, zum Beispiel zum Jahreswechsel.'],
    ['ul', ['Schritt 1: Sicherheitsabfrage mit Anzahl und Wert der Striche. Optional kannst du auch alle Zahlungen löschen. Bleiben Zahlungen bestehen, erscheinen sie danach als Guthaben.', 'Schritt 2: Bestätigung mit deinem Passwort (bzw. PIN/Muster).', 'Erst danach wird automatisch eine Sicherung („vor Löschen der Striche“) angelegt und dann gelöscht. Schlägt die Sicherung fehl, wird nichts gelöscht.']],
    ['p', 'Das Löschen ist endgültig. Rückgängig machst du es nur über „Datensicherung“ → Wiederherstellen der Sicherung davor. Die Aktion steht im Protokoll.']] },
  { aud: 'admin', title: '💣 Bierliste zurücksetzen (Admin)', body: () => [
    ['p', 'Einstellungen → „Gefahrenbereich“ → „Bierliste zurücksetzen …“ für einen kompletten Neustart, z. B. zum Jahreswechsel.'],
    ['ul', ['Gelöscht werden alle Striche und Zahlungen. Alle Personen stehen danach bei 0,00 €, offene Beträge gehen verloren. Das Freibier wird auf 0 gesetzt, anonymisierte (gelöschte) Benutzer verschwinden ganz.', 'Es bleiben alle Benutzer mit Rollen und Anmeldung, Getränke, Preise, Einstellungen und Datensicherungen. Das Protokoll bleibt, außer du wählst „Protokoll leeren“.', 'Zwei Bestätigungen: erst das Warnfenster mit Haken, dann ZURÜCKSETZEN eintippen und Passwort bzw. PIN eingeben.']],
    ['p', 'Vor dem Zurücksetzen entsteht automatisch eine Sicherung. Rückgängig machst du es nur über „Datensicherung“ → Wiederherstellen.']] },
  { aud: 'admin', title: '💾 Datensicherung / Backup (Admin)', body: () => [
    ['p', 'Menü → „Datensicherung“ (Backup). Jede Woche wird beim ersten Login bzw. App-Start automatisch eine Sicherung angelegt. Du kannst jederzeit manuell sichern, Sicherungen herunterladen, löschen und wiederherstellen.'],
    ['p', 'Beim Wiederherstellen wird der aktuelle Stand durch die Sicherung ersetzt. Vorher entsteht automatisch eine Sicherheitskopie („vor Wiederherstellung“). Lade gelegentlich eine Sicherung herunter und bewahre sie außerhalb des Servers auf.']] },
  { aud: 'admin', title: '🆘 Admin-Passwort vergessen (Notfall)', body: () => [
    ['p', 'Ist ein Admin ausgesperrt (auch der einzige), gehen keine Daten verloren. Dafür brauchst du Dateizugriff auf den Server (FTP oder Dateimanager):'],
    ['ul', ['Im Ordner „data“ eine Textdatei „admin-reset.key“ anlegen. Inhalt: ein selbst gewähltes Geheimwort (mindestens 8 Zeichen).', 'Im Browser die Seite „admin_reset.php“ in der App-Adresse aufrufen.', 'Benutzername des Admins, Geheimwort und ein neues Passwort eingeben.', 'Danach beim Login anmelden und ein eigenes Passwort, eine PIN oder ein Muster festlegen.']],
    ['p', 'Die Datei „admin-reset.key“ gilt 60 Minuten und wird nach der Nutzung automatisch gelöscht. Alle Anmeldungen des Admins werden beendet. Alle Benutzer, Striche und Zahlungen bleiben erhalten.']] },
];

function helpAllowed() { return isAdmin() ? ['alle', 'kw', 'um', 'admin'] : isKW() ? ['alle', 'kw'] : isVerwalter() ? ['alle', 'um'] : ['alle']; }
const AUD_LABEL = { alle: '', um: 'Benutzerverwalter', kw: 'Kassenwart', admin: 'Server-Admin' };

async function viewHelp() {
  const allowed = helpAllowed();
  const q = h('input', { type: 'search', placeholder: '🔍 In der Hilfe suchen …', oninput: filter });
  const items = HELP.filter(s => allowed.includes(s.aud)).map(s => {
    const parts = s.body();
    const body = parts.map(([t, v]) => t === 'p' ? h('p', {}, v) : h('ul', { style: 'margin:6px 0 10px;padding-left:20px' }, v.map(x => h('li', { style: 'margin-bottom:4px' }, x))));
    const text = norm(s.title + ' ' + parts.map(([, v]) => [].concat(v).join(' ')).join(' '));
    const el = h('details', { class: 'card help' }, h('summary', {}, s.title, AUD_LABEL[s.aud] ? h('span', { class: 'tag' }, AUD_LABEL[s.aud]) : null), h('div', { style: 'margin-top:8px' }, body));
    return { el, text };
  });
  function filter() { const s = norm(q.value.trim()); items.forEach(i => { const show = !s || i.text.includes(s); i.el.style.display = show ? '' : 'none'; if (s && show) i.el.open = true; if (!s) i.el.open = false; }); }
  if (items[0]) items[0].el.open = true;
  return { el: [h('a', { href: '#/menu', style: 'color:var(--red);text-decoration:none;font-weight:600' }, '‹ Menü'), h('h2', {}, 'Hilfe'),
    h('div', { class: 'search' }, q), items.map(i => i.el),
    h('p', { class: 'mute small', style: 'text-align:center' }, 'Noch Fragen? Frage den Kassenwart oder Server-Admin.'),
    h('p', { class: 'small', style: 'text-align:center' }, h('a', { href: '#/changelog', style: 'color:var(--red)' }, 'Was ist neu? · Version ' + (S.version || '')))] };
}

// ---------- Änderungsprotokoll ----------
const TYPE_LABEL = { neu: ['Neu', ''], besser: ['Verbessert', 'by'], fix: ['Behoben', 'off'] };
async function viewChangelog() {
  const j = await api('changelog');
  S.version = j.version; markVersionSeen(j.version);
  return { el: [h('a', { href: '#/menu', style: 'color:var(--red);text-decoration:none;font-weight:600' }, '‹ Menü'), h('h2', {}, 'Was ist neu?'),
    j.releases.map((r, i) => h('div', { class: 'card' },
      h('div', { class: 'row sp' }, h('h3', { style: 'margin:0' }, 'Version ' + r.version), h('span', { class: 'mute small' }, dDE(r.date)), i === 0 ? h('span', { class: 'tag by' }, 'aktuell') : null),
      h('ul', { style: 'margin:10px 0 0;padding-left:0;list-style:none' }, r.items.map(it => h('li', { style: 'margin-bottom:8px;display:flex;gap:8px' },
        h('span', { class: 'tag ' + (TYPE_LABEL[it.type] || TYPE_LABEL.neu)[1], style: 'flex:none;margin:2px 0 0;height:fit-content' }, (TYPE_LABEL[it.type] || TYPE_LABEL.neu)[0]),
        h('span', {}, it.text, AUD_LABEL[it.aud] ? h('span', { class: 'tag' }, AUD_LABEL[it.aud]) : null)))))),
    h('p', { class: 'mute small', style: 'text-align:center' }, 'Getränkekasse · Version ' + j.version + ' vom ' + dDE(j.date))] };
}
const SEEN_KEY = 'gk_seen_version';
function markVersionSeen(v) { try { localStorage.setItem(SEEN_KEY, v); } catch (e) { } }
function checkNewVersion() { // Beim App-Start: Hinweis, wenn sich die Version seit dem letzten Mal geändert hat
  try {
    const seen = localStorage.getItem(SEEN_KEY);
    if (!seen) { markVersionSeen(S.version); return; }          // erster Start: kein Hinweis
    if (seen !== S.version) { toast('🆕 Neu in Version ' + S.version, { action: 'Ansehen', fn: () => { location.hash = '#/changelog'; }, ms: 12000 }); markVersionSeen(S.version); } // Hinweis nur einmal
  } catch (e) { }
}
