#pragma once
// ---- ANLEITUNG --------------------------------------------------------------
// Diese Datei als "config.h" (im selben Ordner) kopieren und anpassen. config.h wird NICHT ins Git
// übernommen (.gitignore), damit keine Zugangsdaten veröffentlicht werden.
// Alle Werte hier sind nur STARTWERTE. Im Betrieb lassen sie sich im Webinterface des Terminals ändern
// (Flash-Speicher), ein Neu-Flashen ist dafür nicht nötig. Leere WLAN-Daten = Terminal öffnet beim
// Start das Setup-WLAN "Plopp-Terminal-Setup" (Passwort steht auf dem Display).
// API_URL und TERMINAL_KEY bleiben normalerweise leer: das Terminal wird im Webinterface per Kopplungscode
// mit der Getränkekasse verbunden (Abschnitt "Mit Getränkekasse koppeln").
#define WIFI_SSID      ""
#define WIFI_PASS      ""

// Adresse der Terminal-API in der Getränkekasse (ohne "?a=..."), z. B. "https://example.org/getraenkekasse/terminal_api.php"
#define API_URL        ""
// Geräteschlüssel aus Getränkekasse -> Server-Admin -> Plopp-Terminal (liegt auf dem Server nur als SHA-256)
#define TERMINAL_KEY   ""
// Gerätename, muss exakt dem Namen in Getränkekasse -> Server-Admin -> Plopp-Terminal entsprechen (2-24 Zeichen: A-Z a-z 0-9 -)
#define TERMINAL_NAME  "Getraenketerminal"

// 0 = Server-Zertifikat nicht prüfen (läuft sofort, Schlüssel ist aber abfangbar)
// 1 = Zertifikat prüfen: dazu ROOT_CA (PEM der Wurzel-CA des Servers) hier definieren
#define TLS_VERIFY     0
// #define ROOT_CA "-----BEGIN CERTIFICATE-----\n...\n-----END CERTIFICATE-----\n"

// ---- Display-Variante (nur ändern, wenn Farben/Anzeige falsch sind) ---------
#define DISPLAY_ST7789 0   // 1 = Boards mit ST7789 statt ILI9341
#define DISPLAY_INVERT 0   // 1 = Farben invertiert (Hintergrund weiß statt schwarz)
#define DISPLAY_BGR    0   // 1 = Rot und Blau vertauscht

// ---- Verhalten --------------------------------------------------------------
#define SYNC_INTERVAL_MS 3000   // Abgleich mit der Getränkekasse; hält auch die Verbindung warm
#define RETRY_MS         5000   // Wiederholung bei fehlender Verbindung
#define RESULT_MS        2500   // Dauer der Anzeige "+1 Strich"
#define QUEUE_MAX        500    // maximal gespeicherte Offline-Striche
