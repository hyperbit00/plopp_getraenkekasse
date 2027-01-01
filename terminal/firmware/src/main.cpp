// Plopp-Terminal: Striche per Touch oder NFC-Chip buchen.
// Hardware: ESP32-2432S028 ("CYD") + RC522-kompatibles NFC-Modul (MFRC522, HW-147C) per I2C, Adresse 0x28, an IO27 (SDA) / IO22 (SCL).
//
// Aufbau: Kern 1 = Oberfläche + NFC (reagiert sofort, wartet nie auf das Netz),
//         Kern 0 = Netzwerk (Abgleich, Offline-Warteschlange, Admin-Aufträge).

#include <Arduino.h>
#include <WiFi.h>
#include <WiFiClientSecure.h>
#include <HTTPClient.h>
#include <LittleFS.h>
#include <Preferences.h>
#include <Wire.h>
#include <WebServer.h>
#include <Update.h>
#include <ESPmDNS.h>
#include <ArduinoJson.h>
#include <Adafruit_PN532.h>   // PN532-Module (I2C 0x24)
#include <MFRC522v2.h>        // RC522-kompatible Module (I2C 0x28)
#include <MFRC522DriverI2C.h>
#include <mbedtls/sha256.h>
#include <driver/rtc_io.h>
#include <driver/i2s.h>      // eingebauter DAC (GPIO 26) für den Plopp-Ton
#include <algorithm>
#include <deque>
#include <vector>

#define LGFX_USE_V1
#include <LovyanGFX.hpp>

#include "config.h"
#undef FW_VERSION                 // Version gehört zur Firmware, nicht zur (eigenen) config.h
#define FW_VERSION "2.0.0-pre15"
#if __has_include("plopp_sample_eigen.h")
#include "plopp_sample_eigen.h"   // eigener Ton (nicht im Git), siehe terminal/tools/make_sample.py
#else
#include "plopp_sample.h"
#endif
#include "fonts.h"

// ============================================================================
// Display + Touch (CYD)
// ============================================================================
class LGFX : public lgfx::LGFX_Device {
#if DISPLAY_ST7789
  lgfx::Panel_ST7789 _panel;
#else
  lgfx::Panel_ILI9341 _panel;
#endif
  lgfx::Bus_SPI _bus;
  lgfx::Light_PWM _light;
  lgfx::Touch_XPT2046 _touch;

public:
  LGFX() {
    {
      auto c = _bus.config();
      c.spi_host = SPI2_HOST;
      c.spi_mode = 0;
      c.freq_write = 40000000;
      c.freq_read = 16000000;
      c.spi_3wire = false;
      c.use_lock = true;
      c.dma_channel = SPI_DMA_CH_AUTO;
      c.pin_sclk = 14;
      c.pin_mosi = 13;
      c.pin_miso = 12;
      c.pin_dc = 2;
      _bus.config(c);
      _panel.setBus(&_bus);
    }
    {
      auto c = _panel.config();
      c.pin_cs = 15;
      c.pin_rst = -1;
      c.pin_busy = -1;
      c.panel_width = 240;
      c.panel_height = 320;
      c.offset_x = 0;
      c.offset_y = 0;
      c.offset_rotation = 0;
      c.readable = true;
      c.invert = (DISPLAY_INVERT != 0);
      c.rgb_order = (DISPLAY_BGR != 0);
      c.dlen_16bit = false;
      c.bus_shared = false;
      _panel.config(c);
    }
    {
      auto c = _light.config();
      c.pin_bl = 21;
      c.invert = false;
      c.freq = 44100;
      c.pwm_channel = 7;
      _light.config(c);
      _panel.setLight(&_light);
    }
    {
      auto c = _touch.config();
      c.x_min = 300;
      c.x_max = 3900;
      c.y_min = 200;
      c.y_max = 3700;
      c.pin_int = 36;
      c.bus_shared = false;
      c.offset_rotation = 0;
      c.spi_host = SPI3_HOST;
      c.freq = 1000000;
      c.pin_sclk = 25;
      c.pin_mosi = 32;
      c.pin_miso = 39;
      c.pin_cs = 33;
      _touch.config(c);
      _panel.setTouch(&_touch);
    }
    setPanel(&_panel);
  }
};

static LGFX lcd;

static const lgfx::U8g2font F10(font_helvB10_tf);
static const lgfx::U8g2font F14(font_helvB14_tf);
static const lgfx::U8g2font F18(font_helvB18_tf);
static const lgfx::U8g2font F24(font_helvB24_tf);

#define RGB(r, g, b) ((uint16_t)((((r) & 0xF8) << 8) | (((g) & 0xFC) << 3) | ((b) >> 3)))
static const uint16_t C_BG = RGB(12, 14, 20);
static const uint16_t C_ROW_A = RGB(26, 30, 40);
static const uint16_t C_ROW_B = RGB(18, 21, 30);
static const uint16_t C_TXT = RGB(235, 235, 235);
static const uint16_t C_DIM = RGB(140, 146, 160);
static const uint16_t C_GREEN = RGB(40, 170, 80);
static const uint16_t C_DKGREEN = RGB(16, 90, 44);
static const uint16_t C_RED = RGB(210, 60, 60);
static const uint16_t C_ORANGE = RGB(235, 150, 30);
static const uint16_t C_BLUE = RGB(50, 110, 210);
static const uint16_t C_BTN = RGB(52, 60, 80);
static const uint16_t C_YELLOW = RGB(250, 215, 70);

#define DT_TL lgfx::textdatum::top_left
#define DT_ML lgfx::textdatum::middle_left
#define DT_MC lgfx::textdatum::middle_center
#define DT_MR lgfx::textdatum::middle_right

static void txt(const String& s, int x, int y, const lgfx::U8g2font& f, uint16_t fg, uint16_t bg,
                lgfx::textdatum::textdatum_t dt, float size = 1.0f) {
  lcd.setFont(&f);
  lcd.setTextSize(size);
  lcd.setTextColor(fg, bg);
  lcd.setTextDatum(dt);
  lcd.drawString(s, x, y);
  lcd.setTextSize(1.0f);
}

static void button(int x, int y, int w, int h, const String& label, uint16_t col, const lgfx::U8g2font& f = F18) {
  lcd.fillRoundRect(x, y, w, h, 6, col);
  txt(label, x + w / 2, y + h / 2, f, C_TXT, col, DT_MC);
}

static bool inRect(int px, int py, int x, int y, int w, int h) {
  return px >= x && px < x + w && py >= y && py < y + h;
}

// ============================================================================
// Daten (werden von beiden Kernen benutzt, geschützt durch g_mx)
// ============================================================================
struct User {
  uint16_t id = 0;
  String name;
  String key;       // Sortierschlüssel (klein, Umlaute aufgelöst)
  uint16_t open = 0;
  bool adm = false;
};
struct Tok {
  String uid;
  uint16_t user;
};
struct Booking {
  String cid;
  uint16_t user = 0;
  char src = 'n';   // n = NFC, t = Touch
  uint32_t epoch = 0;
  uint32_t bootId = 0;
  uint32_t bootMs = 0;
};

static SemaphoreHandle_t g_mx;
struct Lock {
  Lock() { xSemaphoreTake(g_mx, portMAX_DELAY); }
  ~Lock() { xSemaphoreGive(g_mx); }
};

static std::vector<User> g_users;
static std::vector<Tok> g_toks;
static std::deque<Booking> g_queue;
static std::vector<String> g_flight;          // Striche, die gerade an den Server gesendet werden (Antwort noch offen)
static String g_hash, g_pinSalt, g_pinHash;
static volatile uint32_t g_rev = 0;           // zählt hoch, wenn sich Daten geändert haben
static volatile bool g_wifi = false;
static volatile bool g_online = false;        // letzte Anfrage an die Getränkekasse war erfolgreich
static volatile bool g_authErr = false;
static uint32_t g_bootId = 0;
static uint32_t g_seq = 0;

// ---- Einstellungen (im Webinterface änderbar, liegen im Flash; Startwerte aus config.h) ----
struct Cfg { String ssid, pass, api, key, name, webpw; };
static Cfg g_cfg;
// Vom Server (Getränkekasse, Terminal-Verwaltung) einstellbar; Startwerte aus config.h
static volatile uint32_t g_idleMs = 10000;            // Zeit ohne Eingabe bis zurück zur Flasche
static volatile uint32_t g_resMs = RESULT_MS;         // Dauer der Anzeige "+1 Strich"
static volatile uint32_t g_syncMs = SYNC_INTERVAL_MS; // Abgleich mit dem Server
static volatile int g_cfgRev = 0;                     // Stand der Server-Einstellungen, der hier gilt
static volatile uint32_t g_dimMs = 180000;            // Zeit ohne Bedienung bis zum Abdunkeln (0 = nie)
static volatile uint8_t g_dimLvl = 15;                // Helligkeit im abgedunkelten Zustand in Prozent
static volatile bool g_sndOn = true;                  // Töne über den Lautsprecher (Anschluss SPEAK, Verstärker an GPIO 26)
static volatile uint8_t g_sndVol = 5;                 // Lautstärke 1 bis 10
static volatile uint8_t g_sndStyle = 0;               // Klangart (siehe SND_STYLES)
static volatile uint8_t g_sndVolNow = 5;              // Lautstärke des gerade laufenden Tons (beim Testton die gewählte)
static uint32_t g_tst = 0;                            // Zähler des zuletzt abgespielten Testtons
static volatile bool g_qrOn = true;                   // QR-Code auf dem Startbildschirm anzeigen
static volatile uint32_t g_swapMs = 300000;           // Seitenwechsel Flasche/QR-Code (0 = nie)
// Inhalt des QR-Codes (kommt vom Server, Einstellung "Plopp-Link"). Eigener Spinlock statt g_mx, weil vom Zeichnen aus gelesen wird.
static char g_qrBuf[104] = "http://plopp.example.org/";
static portMUX_TYPE g_qrMux = portMUX_INITIALIZER_UNLOCKED;
static String getQrUrl() { char t[104]; portENTER_CRITICAL(&g_qrMux); strlcpy(t, g_qrBuf, sizeof t); portEXIT_CRITICAL(&g_qrMux); return String(t); }
// ---- Töne: kurze Tonfolgen, werden von loop() abgespielt (nichts blockiert) ----
#define SPK_PIN 26
#define SPK_CH  2
struct Tone { uint16_t f; uint16_t ms; };           // f = Hz, ms = 0 beendet die Folge
// Klangarten (Auswahl in der Terminal-Verwaltung). f = 0 ist eine Pause. Art 0 spielt bei der Buchung das Plopp-Sample (ok = nullptr).
static const Tone S1_OK[]  = {{988, 55}, {1319, 85}, {0, 0}};
static const Tone S1_ERR[] = {{262, 150}, {196, 260}, {0, 0}};
static const Tone S1_UN[]  = {{784, 65}, {523, 110}, {0, 0}};
static const Tone S2_OK[]  = {{1319, 90}, {1760, 260}, {0, 0}};
static const Tone S2_ERR[] = {{440, 180}, {330, 320}, {0, 0}};
static const Tone S2_UN[]  = {{1760, 80}, {1319, 170}, {0, 0}};
static const Tone S3_OK[]  = {{3000, 10}, {0, 35}, {2000, 12}, {0, 0}};
static const Tone S3_ERR[] = {{800, 70}, {0, 50}, {800, 70}, {0, 0}};
static const Tone S3_UN[]  = {{2000, 12}, {0, 35}, {3000, 10}, {0, 0}};
static const Tone S4_OK[]  = {{523, 50}, {659, 50}, {784, 50}, {1047, 120}, {0, 0}};
static const Tone S4_ERR[] = {{330, 120}, {262, 120}, {196, 240}, {0, 0}};
static const Tone S4_UN[]  = {{1047, 50}, {784, 50}, {659, 50}, {523, 110}, {0, 0}};
static const Tone S5_OK[]  = {{700, 25}, {900, 25}, {1100, 25}, {1400, 25}, {1800, 55}, {0, 0}};
static const Tone S5_ERR[] = {{600, 70}, {500, 70}, {400, 70}, {300, 220}, {0, 0}};
static const Tone S5_UN[]  = {{1800, 25}, {1400, 25}, {1100, 25}, {900, 25}, {700, 55}, {0, 0}};
struct SndStyle { const Tone* ok; const Tone* err; const Tone* undo; };
static const SndStyle SND_STYLES[] = {
  {nullptr, S1_ERR, S1_UN},   // 0 Plopp (wie die Webseite)
  {S1_OK, S1_ERR, S1_UN},     // 1 Einfach
  {S2_OK, S2_ERR, S2_UN},     // 2 Glocke
  {S3_OK, S3_ERR, S3_UN},     // 3 Klick
  {S4_OK, S4_ERR, S4_UN},     // 4 Melodie
  {S5_OK, S5_ERR, S5_UN},     // 5 Zwitschern
};
#define SND_STYLE_N 6
static const Tone* g_snd = nullptr;
static uint8_t g_sndI = 0;
static uint32_t g_sndNext = 0;
// Plopp (wie auf der Webseite): Sample über den eingebauten DAC an GPIO 26, läuft in einer eigenen Aufgabe auf Kern 0.
// Währenddessen ist der Pin vom DAC belegt; die Tonfolgen (LEDC) pausieren.
static volatile bool g_ploppBusy = false;
static TaskHandle_t g_ploppTask = nullptr;
static void ploppTask(void*) {
  for (;;) {
    ulTaskNotifyTake(pdTRUE, portMAX_DELAY);
    g_ploppBusy = true;
    ledcWrite(SPK_CH, 0); ledcDetachPin(SPK_PIN);
    i2s_config_t c = {};
    c.mode = (i2s_mode_t)(I2S_MODE_MASTER | I2S_MODE_TX | I2S_MODE_DAC_BUILT_IN);
    c.sample_rate = PLOPP_RATE;
    c.bits_per_sample = I2S_BITS_PER_SAMPLE_16BIT;
    c.channel_format = I2S_CHANNEL_FMT_RIGHT_LEFT;
    c.communication_format = I2S_COMM_FORMAT_STAND_MSB;
    c.intr_alloc_flags = 0;
    c.dma_buf_count = 4; c.dma_buf_len = 128;
    c.use_apll = false; c.tx_desc_auto_clear = true;
    if (i2s_driver_install(I2S_NUM_0, &c, 0, nullptr) == ESP_OK) {
      // Kein i2s_set_pin(): das würde beide DAC-Kanäle aktivieren, GPIO 25 ist aber der Takt des Touch-Chips
      i2s_set_dac_mode(I2S_DAC_CHANNEL_LEFT_EN);            // nur linker DAC-Kanal = GPIO 26
      int vol = g_sndVolNow; if (vol < 1) vol = 1; if (vol > 10) vol = 10;
      static uint16_t buf[256];                              // 128 Stereo-Frames
      size_t w = 0;
      for (int k = 0; k < 256; k += 2) buf[k] = buf[k + 1] = 0x8000;
      i2s_write(I2S_NUM_0, buf, sizeof(buf), &w, portMAX_DELAY);   // Mittellage zuerst (kein Knacken)
      for (int i = 0; i < PLOPP_LEN; i += 128) {
        for (int k = 0; k < 128; k++) {
          int idx = i + k; int sv = idx < PLOPP_LEN ? (int)PLOPP_DATA[idx] - 128 : 0;
          sv = sv * vol / 10;
          buf[2 * k] = buf[2 * k + 1] = (uint16_t)((sv + 128) << 8);
        }
        i2s_write(I2S_NUM_0, buf, sizeof(buf), &w, portMAX_DELAY);
      }
      for (int k = 0; k < 256; k += 2) buf[k] = buf[k + 1] = 0x8000;
      i2s_write(I2S_NUM_0, buf, sizeof(buf), &w, portMAX_DELAY);
      vTaskDelay(pdMS_TO_TICKS(30));
      i2s_zero_dma_buffer(I2S_NUM_0);
      i2s_driver_uninstall(I2S_NUM_0);
    }
    rtc_gpio_deinit(GPIO_NUM_25);                            // Sicherheit: Touch-Takt-Pin wieder ganz normal (digital)
    pinMode(SPK_PIN, OUTPUT); digitalWrite(SPK_PIN, LOW);
    ledcAttachPin(SPK_PIN, SPK_CH); ledcWrite(SPK_CH, 0);
    g_ploppBusy = false;
  }
}
static void sndInit() {
  ledcSetup(SPK_CH, 1000, 8); ledcAttachPin(SPK_PIN, SPK_CH); ledcWrite(SPK_CH, 0);
  xTaskCreatePinnedToCore(ploppTask, "plopp", 4096, nullptr, 1, &g_ploppTask, 0);
}
// kind: 0 = Buchung, 1 = Fehler, 2 = Rückgängig. force = auch bei ausgeschalteten Tönen (Testton)
static void sndPlayStyle(uint8_t style, int kind, uint8_t vol, bool force) {
  if ((!g_sndOn && !force) || g_ploppBusy) return;
  if (style >= SND_STYLE_N) style = 0;
  const SndStyle& st = SND_STYLES[style];
  const Tone* t = kind == 0 ? st.ok : kind == 1 ? st.err : st.undo;
  g_sndVolNow = vol < 1 ? 1 : vol > 10 ? 10 : vol;
  if (!t) { g_snd = nullptr; if (g_ploppTask) xTaskNotifyGive(g_ploppTask); return; }
  g_snd = t; g_sndI = 0; g_sndNext = 0;
}
static void sndEvt(int kind) { sndPlayStyle(g_sndStyle, kind, g_sndVol, false); }
static void sndTick() {
  if (!g_snd || g_ploppBusy) return;
  uint32_t n = millis();
  if (g_sndNext && (int32_t)(n - g_sndNext) < 0) return;
  const Tone& t = g_snd[g_sndI];
  if (t.ms == 0) { ledcWrite(SPK_CH, 0); g_snd = nullptr; return; }
  if (t.f == 0) ledcWrite(SPK_CH, 0);                // Pause
  else {
    ledcSetup(SPK_CH, t.f, 8);
    ledcWrite(SPK_CH, g_sndVolNow * 12);             // Lautstärke 1..10 -> Tastverhältnis 12..120 von 256
  }
  g_sndNext = n + t.ms; g_sndI++;
}
static void setQrUrl(const String& u) { portENTER_CRITICAL(&g_qrMux); strlcpy(g_qrBuf, u.c_str(), sizeof g_qrBuf); portEXIT_CRITICAL(&g_qrMux); }
static volatile bool g_maintRedraw = false;           // Wartungsmodus kam vom Server: Bildschirm neu zeichnen
static volatile bool g_maint = false;                // Wartungsmodus: am Terminal sind keine Buchungen möglich
static bool g_tryWifi = false;                        // dieser Start testet ein neues WLAN (siehe loadCfg/netTask)
static String g_tSsid, g_tPass;                       // das neue WLAN während des Tests
static String g_seenUid;                              // unbekannter Chip, der noch an den Server gemeldet werden muss (Lock)
static void loadCfg() {
  Preferences p;
  p.begin("plopp", true);
  g_cfg.ssid  = p.getString("ssid", WIFI_SSID);
  g_cfg.pass  = p.getString("pass", WIFI_PASS);
  g_cfg.api   = p.getString("api", API_URL);
  g_cfg.key   = p.getString("key", TERMINAL_KEY);
  g_cfg.name  = p.getString("name", TERMINAL_NAME);
  g_cfg.webpw = p.getString("webpw", "");
  g_idleMs = p.getUInt("idle", 10000);
  g_resMs  = p.getUInt("res", RESULT_MS);
  g_syncMs = p.getUInt("sync", SYNC_INTERVAL_MS);
  g_cfgRev = p.getInt("crev", 0);
  g_qrOn = p.getBool("qr", true);
  g_sndOn = p.getBool("snd", true);
  g_sndVol = p.getUChar("vol", 5);
  g_sndStyle = p.getUChar("sst", 0);
  g_tst = p.getUInt("tst", 0);
  g_dimMs = p.getUInt("dim", 180000);
  g_dimLvl = p.getUChar("dimlvl", 15);
  g_swapMs = p.getUInt("swap", 300000);
  setQrUrl(p.getString("qrurl", getQrUrl()));
  g_maint = p.getBool("mt", false);
  uint8_t wt = p.getUChar("wt", 0);
  String tss = p.getString("tssid", ""), tps = p.getString("tpass", "");
  p.end();
  // WLAN-Wechsel mit Test: wt=1 neues WLAN wurde eingegeben -> dieser Start versucht es (wt=2). Klappt es, übernimmt netTask es
  // dauerhaft. Klappt es nicht (oder startet das Gerät währenddessen neu), gilt wieder das alte WLAN (wt=0, Meldung wres=2).
  if (wt == 1 && tss.length()) {
    Preferences w;
    if (w.begin("plopp", false)) { w.putUChar("wt", 2); w.end(); }
    g_tryWifi = true; g_tSsid = tss; g_tPass = tps;
    g_cfg.ssid = tss; g_cfg.pass = tps;
  } else if (wt != 0) {
    Preferences w;
    if (w.begin("plopp", false)) { w.putUChar("wt", 0); w.putUChar("wres", 2); w.end(); }
  }
}
// Neues WLAN zum Testen vormerken und neu starten (wird beim Start ausprobiert, siehe loadCfg)
static void wifiTryAndRestart(const String& ssid, const String& pass) {
  Preferences w;
  if (w.begin("plopp", false)) { w.putString("tssid", ssid); w.putString("tpass", pass); w.putUChar("wt", 1); w.end(); }
  delay(800);
  ESP.restart();
}
// Freibier-Bestand laut Getränkekasse (kommt mit jedem Abgleich)
static volatile int g_freeLeft = 0, g_freeTotal = 0;
static String g_freeCid;                      // Client-ID des zuletzt als Freibier bestätigten Strichs
static volatile bool g_otaBusy = false;       // Firmware-Update läuft: alles andere pausiert
static volatile int g_otaPct = 0;
// Firmware-Update über die Getränkekasse: Freigabe kommt mit dem Abgleich (fu = {v, s, n}), geladen wird über ?a=fw
static String g_fuV, g_fuSha;               // freigegebene Version und SHA-256
static uint32_t g_fuN = 0;                  // Größe in Byte
static String g_fwErr;                      // Fehlergrund des letzten Versuchs (geht beim nächsten Abgleich an den Server)
static uint32_t g_fuRetryAt = 0;            // frühester nächster Versuch nach einem Fehler
static volatile uint32_t g_userMs = 0;      // letzte Bedienung (Touch oder Chip): während der Bedienung kein Update starten
static String g_apPw;                         // Setup-WLAN-Passwort (wird am Display angezeigt)
static volatile bool g_apOn = false;

#define QFILE "/queue.txt"
#define UFILE "/users.json"

static bool timeValid() { return time(nullptr) > 1700000000; }

static String sortKey(const String& n) {
  String k;
  for (size_t i = 0; i < n.length(); i++) {
    uint8_t c = (uint8_t)n[i];
    if (c == 0xC3 && i + 1 < n.length()) {
      uint8_t d = (uint8_t)n[++i];
      char m = 'z';
      if (d == 0x84 || d == 0xA4) m = 'a';
      else if (d == 0x96 || d == 0xB6) m = 'o';
      else if (d == 0x9C || d == 0xBC) m = 'u';
      else if (d == 0x9F) m = 's';
      k += m;
      continue;
    }
    if (c >= 'A' && c <= 'Z') c += 32;
    k += (char)c;
  }
  return k;
}

static int groupOf(char c) {
  if (c < 'a' || c > 'z') return 0;
  int g = (c - 'a') / 3;
  return g > 7 ? 7 : g;
}

// ---- Hilfen: Aufruf nur mit gehaltenem Lock -------------------------------
static int idxById(uint16_t id) {
  for (size_t i = 0; i < g_users.size(); i++) if (g_users[i].id == id) return (int)i;
  return -1;
}
static int idxByUid(const String& uid) {
  for (auto& t : g_toks) if (t.uid == uid) return idxById(t.user);
  return -1;
}
// Alle Benutzer, denen ein Chip gehört (ein Chip darf mehreren gehören). Gibt die Anzahl zurück, höchstens max werden eingetragen.
static int usersByUid(const String& uid, uint16_t* ids, int max) {
  int n = 0, total = 0;
  for (size_t i = 0; i < g_users.size(); i++) {
    for (auto& t : g_toks) {
      if (t.uid == uid && t.user == g_users[i].id) { total++; if (n < max) ids[n++] = g_users[i].id; break; }
    }
  }
  return total;
}
static int pendingFor(uint16_t id) {
  int n = 0;
  for (auto& b : g_queue) if (b.user == id) n++;
  return n;
}

// ---- Offline-Warteschlange (überlebt Neustart) -----------------------------
static void queueSaveLocked() {
  File f = LittleFS.open(QFILE, "w");
  if (!f) return;
  for (auto& b : g_queue)
    f.printf("%s;%u;%c;%u;%u;%u\n", b.cid.c_str(), b.user, b.src, b.epoch, b.bootId, b.bootMs);
  f.close();
}
static void queueAppendLocked(const Booking& b) {
  File f = LittleFS.open(QFILE, "a");
  if (!f) return;
  f.printf("%s;%u;%c;%u;%u;%u\n", b.cid.c_str(), b.user, b.src, b.epoch, b.bootId, b.bootMs);
  f.close();
}
static void queueLoad() {
  File f = LittleFS.open(QFILE, "r");
  if (!f) return;
  Lock l;
  while (f.available()) {
    String line = f.readStringUntil('\n');
    line.trim();
    if (!line.length()) continue;
    char cid[48];
    unsigned u, ep, bid, bms;
    char src;
    if (sscanf(line.c_str(), "%47[^;];%u;%c;%u;%u;%u", cid, &u, &src, &ep, &bid, &bms) == 6) {
      Booking b;
      b.cid = cid; b.user = u; b.src = src; b.epoch = ep; b.bootId = bid; b.bootMs = bms;
      g_queue.push_back(b);
    }
  }
  f.close();
}

// Neuen Strich vormerken. Gibt false zurück, wenn der Speicher voll ist.
static bool addBooking(uint16_t user, char src, String& cidOut) {
  Lock l;
  if ((int)g_queue.size() >= QUEUE_MAX) return false;
  Booking b;
  b.cid = g_cfg.name + "-" + String(g_bootId, HEX) + "-" + String(++g_seq);
  b.user = user;
  b.src = src;
  b.epoch = timeValid() ? (uint32_t)time(nullptr) : 0;
  b.bootId = g_bootId;
  b.bootMs = millis();
  g_queue.push_back(b);
  queueAppendLocked(b);
  cidOut = b.cid;
  g_rev++;
  return true;
}

// ---- Benutzerliste aus JSON übernehmen -------------------------------------
static bool applySync(const String& resp, bool save) {
  JsonDocument d;
  if (deserializeJson(d, resp)) return false;
  if (d["fu"].is<JsonObject>()) { g_fuV = String(d["fu"]["v"] | ""); g_fuSha = String(d["fu"]["s"] | ""); g_fuN = d["fu"]["n"] | 0; }
  else g_fuV = "";
  if (save && d["c"].is<JsonObject>()) {                 // neue Einstellungen aus der Terminal-Verwaltung
    JsonObject c = d["c"];
    uint32_t idle = constrain(c["idle"] | 10, 5, 120) * 1000UL;
    uint32_t res  = (uint32_t)(constrain(c["res"] | 2.5f, 1.0f, 10.0f) * 1000.0f);
    uint32_t sy   = constrain(c["sync"] | 3, 2, 60) * 1000UL;
    int rev = c["rev"] | 0;
    bool qr = (c["qr"] | 1) != 0;
    uint32_t swp = constrain(c["swap"] | 5, 0, 60) * 60000UL;
    uint32_t dim = constrain(c["dim"] | 3, 0, 60) * 60000UL;
    uint8_t dl = constrain(c["dl"] | 15, 5, 60);
    bool snd = (c["snd"] | 1) != 0;
    uint8_t vol = constrain(c["vol"] | 5, 1, 10);
    uint8_t sst = constrain(c["st"] | 0, 0, SND_STYLE_N - 1);
    g_sndOn = snd; g_sndVol = vol; g_sndStyle = sst;
    { bool mt = (c["mt"] | 0) != 0; if (mt != g_maint) { g_maint = mt; Preferences pm; if (pm.begin("plopp", false)) { pm.putBool("mt", mt); pm.end(); } g_maintRedraw = true; } }
    uint32_t tst = c["tst"] | 0;                          // Testton aus der Terminal-Verwaltung: neuer Zähler = einmal abspielen
    if (tst != g_tst) {
      g_tst = tst;
      if (tst) sndPlayStyle(constrain(c["tt"] | 0, 0, SND_STYLE_N - 1), constrain(c["tk"] | 0, 0, 2), constrain(c["tv"] | 5, 1, 10), true);
    }
    g_idleMs = idle; g_resMs = res; g_syncMs = sy; g_cfgRev = rev; g_qrOn = qr; g_swapMs = swp; g_dimMs = dim; g_dimLvl = dl;
    Preferences p;
    if (p.begin("plopp", false)) { p.putUInt("idle", idle); p.putUInt("res", res); p.putUInt("sync", sy); p.putInt("crev", rev); p.putBool("qr", qr); p.putUInt("swap", swp); p.putUInt("dim", dim); p.putUChar("dimlvl", dl); p.putBool("snd", snd); p.putUChar("vol", vol); p.putUChar("sst", sst); p.putUInt("tst", tst); p.end(); }
  }
  if (save && d["q"].is<const char*>()) {                // Plopp-Link für den QR-Code (Server-Einstellung)
    String q = d["q"].as<String>();
    q.trim();
    if (q.length() > 100) q = "";
    bool changed = (q != getQrUrl());
    if (changed) { setQrUrl(q); Preferences p; if (p.begin("plopp", false)) { p.putString("qrurl", q); p.end(); } }
  }
  if (d["nc"].as<int>() == 1) return true;
  if (!d["u"].is<JsonArray>()) return false;
  g_freeLeft = d["fl"].as<int>();
  g_freeTotal = d["ft"].as<int>();

  std::vector<User> us;
  std::vector<Tok> ts;
  for (JsonVariant uv : d["u"].as<JsonArray>()) {
    JsonArray a = uv.as<JsonArray>();
    User u;
    u.id = a[0].as<int>();
    u.name = String(a[1] | "");
    u.open = a[2].as<int>();
    u.adm = a[3].as<int>() == 1;
    u.key = sortKey(u.name);
    for (JsonVariant t : a[4].as<JsonArray>()) ts.push_back(Tok{String(t | ""), u.id});
    us.push_back(u);
  }
  std::sort(us.begin(), us.end(), [](const User& x, const User& y) { return x.key < y.key; });
  {
    Lock l;
    g_users.swap(us);
    g_toks.swap(ts);
    g_hash = String(d["h"] | "");
    g_pinSalt = String(d["ps"] | "");
    g_pinHash = String(d["ph"] | "");
    g_rev++;
  }
  if (save) {
    File f = LittleFS.open(UFILE, "w");
    if (f) { f.print(resp); f.close(); }
  }
  return true;
}

// ============================================================================
// Netzwerk (läuft auf Kern 0)
// ============================================================================
static WiFiClientSecure g_sc;
static WiFiClient g_pc;
static HTTPClient g_http;
static SemaphoreHandle_t g_apiMx;   // Netz-Task und Web-Task teilen sich die Verbindung

// Eine Anfrage an die API. Hält die Verbindung offen (Keep-Alive), damit Folgeanfragen schnell sind.
static bool apiCall(const String& path, const String* body, String& resp, int& code) {
  xSemaphoreTake(g_apiMx, portMAX_DELAY);
  struct Rel { ~Rel() { xSemaphoreGive(g_apiMx); } } rel;
  String url = g_cfg.api + path;
  WiFiClient& cl = url.startsWith("https") ? (WiFiClient&)g_sc : g_pc;
  // Der Server schließt ruhende Verbindungen nach wenigen Sekunden. Bei langem Abgleich-Abstand wäre die alte Verbindung
  // tot und die Anfrage scheiterte ("OFFLINE" im Display, obwohl alles läuft): deshalb nach einer Pause frisch verbinden,
  // und ein Fehlschlag auf einer wiederverwendeten Verbindung wird einmal mit neuer Verbindung wiederholt.
  static uint32_t lastApi = 0;
  const bool stale = (millis() - lastApi > 4000);
  for (int att = 0; att < 2; att++) {
    if (att == 1 || stale) { g_http.end(); cl.stop(); }
    if (!g_http.begin(cl, url)) { code = -1; g_online = false; return false; }
    g_http.setReuse(true);
    g_http.setConnectTimeout(2500);
    g_http.setTimeout(4000);
    g_http.addHeader("X-Terminal-Key", g_cfg.key);
    if (body) {
      g_http.addHeader("Content-Type", "application/json");
      code = g_http.POST(*body);
    } else {
      code = g_http.GET();
    }
    if (code > 0) resp = g_http.getString();
    g_http.end();
    if (code > 0 || stale) break;   // bei frischer Verbindung nicht noch einmal versuchen
  }
  if (code > 0) lastApi = millis();
  g_authErr = (code == 401);
  g_online = (code == 200);
  return code == 200;
}

// Kopplung: Code bei der Getränkekasse einlösen (ohne Geräteschlüssel). base = Adresse der Getränkekasse oder der Terminal-API.
// Liefert true bei Erfolg und füllt name/key/api, sonst err (Klartext für die Weboberfläche).
static bool pairCall(String base, const String& code, String& name, String& key, String& api, String& err) {
  base.trim();
  if (!(base.startsWith("http://") || base.startsWith("https://"))) { err = "Adresse muss mit https:// beginnen"; return false; }
  int k = base.indexOf("terminal_api.php");
  if (k > 0) base = base.substring(0, k);
  int q = base.indexOf('?'); if (q > 0) base = base.substring(0, q);
  if (!base.endsWith("/")) base += "/";
  api = base + "terminal_api.php";
  JsonDocument d; d["code"] = code.c_str();
  String body, resp; serializeJson(d, body);
  xSemaphoreTake(g_apiMx, portMAX_DELAY);
  struct Rel { ~Rel() { xSemaphoreGive(g_apiMx); } } rel;
  String url = api + "?a=pair";
  g_http.end(); g_sc.stop(); g_pc.stop();   // frische Verbindung, keine alte Keep-Alive-Sitzung wiederverwenden
  WiFiClient& cl = url.startsWith("https") ? (WiFiClient&)g_sc : g_pc;
  if (!g_http.begin(cl, url)) { err = "Adresse nicht lesbar"; return false; }
  g_http.setReuse(false);
  g_http.setConnectTimeout(4000);
  g_http.setTimeout(8000);
  g_http.addHeader("Content-Type", "application/json");
  int code2 = g_http.POST(body);
  if (code2 > 0) resp = g_http.getString();
  g_http.end();
  if (code2 <= 0) {
    // Diagnose: wo bricht die Verbindung ab? DNS -> TCP -> TLS
    String host = api.substring(api.indexOf("//") + 2); host = host.substring(0, host.indexOf('/'));
    bool tls = api.startsWith("https"); int port = tls ? 443 : 80;
    int c = host.indexOf(':'); if (c > 0) { port = host.substring(c + 1).toInt(); host = host.substring(0, c); }
    IPAddress ip; String diag = "DNS ";
    if (WiFi.hostByName(host.c_str(), ip)) {
      diag += ip.toString();
      WiFiClient t; t.setTimeout(4);
      diag += t.connect(ip, port, 4000) ? ", TCP ok" : ", TCP FEHLER";
      t.stop();
      if (tls) {
        g_sc.stop(); char eb[100] = ""; int le = 0;
        bool ok = g_sc.connect(host.c_str(), port, 6000);
        if (!ok) le = g_sc.lastError(eb, sizeof eb);
        diag += ok ? ", TLS ok" : String(", TLS FEHLER ") + String(le) + " " + eb;
        g_sc.stop();
      }
    } else diag += "FEHLER (Adresse nicht aufgelöst)";
    err = "Getränkekasse nicht erreichbar (Fehler " + String(code2) + ", Speicher " + String(ESP.getFreeHeap() / 1024) + " KB, größter Block " + String(heap_caps_get_largest_free_block(MALLOC_CAP_8BIT) / 1024) + " KB). " + diag;
    return false;
  }
  if (false) { err = "Getränkekasse nicht erreichbar (" + HTTPClient::errorToString(code2) + ", Fehler " + String(code2) + ", freier Speicher " + String(ESP.getFreeHeap() / 1024) + " KB). WLAN und Adresse prüfen."; return false; }
  JsonDocument r;
  if (deserializeJson(r, resp)) { err = "Unerwartete Antwort, HTTP " + String(code2) + " (stimmt die Adresse?)"; return false; }
  if (r["ok"].as<bool>() != true) { err = String(r["message"] | "Kopplung abgelehnt"); return false; }
  name = String(r["name"] | ""); key = String(r["key"] | "");
  if (name.length() < 2 || key.length() < 16) { err = "Unvollständige Antwort"; return false; }
  return true;
}

static bool doSync() {
  String path = "?a=sync&ip=" + WiFi.localIP().toString() + "&fw=" FW_VERSION "&r=" + String((int)g_cfgRev) + "&mt=" + String(g_maint ? 1 : 0);
  if (g_fwErr.length()) path += "&fe=" + g_fwErr;   // nur Buchstaben, Ziffern und _ (siehe otaFromServer)
  { Lock l; if (g_hash.length()) path += "&h=" + g_hash; }
  String resp;
  int code;
  if (!apiCall(path, nullptr, resp, code)) return false;
  return applySync(resp, true);
}

// Wartende Striche an die Getränkekasse schicken (bis zu 20 pro Anfrage).
static bool flushQueue() {
  std::vector<Booking> batch;
  {
    Lock l;
    for (size_t i = 0; i < g_queue.size() && batch.size() < 20; i++) batch.push_back(g_queue[i]);
    g_flight.clear();
    for (auto& b : batch) g_flight.push_back(b.cid);
  }
  if (batch.empty()) return false;
  struct FlightEnd { ~FlightEnd() { Lock l; g_flight.clear(); } } flightEnd;   // am Ende der Funktion: nichts mehr unterwegs

  JsonDocument d;
  JsonArray arr = d["b"].to<JsonArray>();
  uint32_t nowMs = millis();
  uint32_t now = timeValid() ? (uint32_t)time(nullptr) : 0;
  for (auto& b : batch) {
    JsonObject o = arr.add<JsonObject>();
    o["c"] = b.cid.c_str();
    o["u"] = b.user;
    o["s"] = (b.src == 't') ? "t" : "n";
    uint32_t ago = 0;                                   // Alter des Strichs in Sekunden
    if (b.epoch && now) ago = now > b.epoch ? now - b.epoch : 0;
    else if (b.bootId == g_bootId) ago = (nowMs - b.bootMs) / 1000;
    o["a"] = ago;
  }
  String body, resp;
  serializeJson(d, body);
  int code;
  if (!apiCall("?a=book", &body, resp, code)) return false;

  JsonDocument r;
  if (deserializeJson(r, resp)) return false;
  {
    Lock l;
    for (JsonVariant ev : r["r"].as<JsonArray>()) {
      JsonArray e = ev.as<JsonArray>();
      String cid = String(e[0] | "");
      for (auto it = g_queue.begin(); it != g_queue.end(); ++it) {
        if (it->cid != cid) continue;
        String st = String(e[1] | "");
        if (st == "ok" || st == "dup") {
          int ui = idxById(it->user);
          if (ui >= 0) g_users[ui].open = e[2].as<int>();
          if (e[3].as<int>() == 1) g_freeCid = it->cid;     // dieser Strich war ein Freibier
        }                                               // "err" (Benutzer gelöscht): Strich verwerfen
        g_queue.erase(it);
        break;
      }
    }
    if (r["fl"].is<int>()) g_freeLeft = r["fl"].as<int>();
    queueSaveLocked();
    g_rev++;
  }
  return true;
}

// ---- Aufträge der Oberfläche (Admin-Funktionen, nur online) -----------------
enum JobType : uint8_t { J_NONE, J_STORNO, J_FREEADD, J_ASSIGN, J_UNDO };
static JobType g_jobType = J_NONE;
static uint16_t g_jobUser = 0, g_jobBy = 0;
static int g_jobN = 0;                    // Freibier: Anzahl zum Aufstocken, 0 = beenden
static String g_jobUid;
static volatile uint8_t g_jobState = 0;   // 0 frei, 1 angefordert, 2 fertig
static bool g_jobOk = false;
static String g_jobErr;
static int g_jobOpen = 0;
static String g_jobOther;

static void runJob() {
  g_jobOk = false;
  g_jobErr = "offline";
  g_jobOpen = 0;
  g_jobOther = "";

  // Erst offene Striche abliefern, damit "letzter Strich" auch wirklich der letzte ist.
  for (int i = 0; i < 40; i++) {
    { Lock l; if (g_queue.empty()) break; }
    if (!flushQueue()) break;
  }
  bool empty;
  { Lock l; empty = g_queue.empty(); }

  if (g_jobType == J_UNDO) {   // Strich liegt (nach gescheitertem Senden) noch in der Warteschlange: einfach streichen
    bool found = false;
    { Lock l; for (auto it = g_queue.begin(); it != g_queue.end(); ++it) if (it->cid == g_jobUid) { g_queue.erase(it); queueSaveLocked(); g_rev++; found = true; break; } }
    if (found) { g_jobOk = true; g_jobErr = ""; g_jobOpen = -1; g_jobState = 2; return; }
  }

  if (empty || g_jobType == J_UNDO) {   // Rücknahme geht über die Client-ID und braucht keine leere Warteschlange
    JsonDocument d;
    d["by"] = g_jobBy;
    const char* act = "storno";
    if (g_jobType == J_FREEADD) { act = "freeadd"; d["n"] = g_jobN; d["end"] = g_jobN == 0 ? 1 : 0; }
    else d["u"] = g_jobUser;
    if (g_jobType == J_ASSIGN) { act = "assign"; d["uid"] = g_jobUid.c_str(); }
    if (g_jobType == J_UNDO) { act = "undo"; d["c"] = g_jobUid.c_str(); }
    String body, resp;
    serializeJson(d, body);
    int code;
    if (apiCall(String("?a=") + act, &body, resp, code)) {
      JsonDocument r;
      if (!deserializeJson(r, resp)) {
        g_jobOk = r["ok"].as<int>() == 1;
        g_jobErr = String(r["e"] | "");
        g_jobOpen = r["open"].as<int>();
        g_jobOther = String(r["u"] | "?");
        if (r["fl"].is<int>()) g_freeLeft = r["fl"].as<int>();
        if (r["ft"].is<int>()) g_freeTotal = r["ft"].as<int>();
      } else {
        g_jobErr = "antwort";
      }
    } else if (code > 0) {
      g_jobErr = "server";
    }
  }
  g_jobState = 2;
}

// Firmware-Update vom Server (nach Freigabe in der Verwaltung): laden, SHA-256 prüfen, erst dann aktivieren.
// Rückgabe: 1 = installiert (Neustart folgt), 0 = fehlgeschlagen (g_fwErr gesetzt), -1 = jetzt ungünstig, später erneut versuchen.
static int otaFromServer() {
  if (!g_fuV.length() || g_fuV == FW_VERSION || g_fuSha.length() != 64 || g_fuN < 100000 || g_fuN > 0x1B0000) return -1;
  { Lock l; if (!g_queue.empty() || g_jobState != 0) return -1; }              // erst offene Striche abliefern
  if (millis() - g_userMs < 20000) return -1;                                  // nicht mitten in einer Bedienung
  xSemaphoreTake(g_apiMx, portMAX_DELAY);
  struct Rel { ~Rel() { xSemaphoreGive(g_apiMx); } } rel;
  g_fwErr = "";
  String url = g_cfg.api + "?a=fw";
  g_http.end(); g_sc.stop(); g_pc.stop();
  WiFiClient& cl = url.startsWith("https") ? (WiFiClient&)g_sc : g_pc;
  if (!g_http.begin(cl, url)) { g_fwErr = "begin"; return 0; }
  g_http.setReuse(false);
  g_http.setConnectTimeout(5000);
  g_http.setTimeout(15000);
  g_http.addHeader("X-Terminal-Key", g_cfg.key);
  int code = g_http.GET();
  if (code != 200) { g_fwErr = "http_" + String(code < 0 ? 0 : code); g_http.end(); return 0; }
  int len = g_http.getSize();
  if (len != (int)g_fuN) { g_fwErr = "size"; g_http.end(); return 0; }
  g_otaPct = 0; g_otaBusy = true;                                              // Anzeige "Firmware-Update", Netz/NFC/Touch pausieren
  if (!Update.begin(len)) { g_fwErr = "space"; g_otaBusy = false; g_http.end(); return 0; }
  mbedtls_sha256_context sc;
  mbedtls_sha256_init(&sc);
  mbedtls_sha256_starts_ret(&sc, 0);
  WiFiClient* s = g_http.getStreamPtr();
  uint8_t buf[1024];
  int got = 0;
  uint32_t lastData = millis();
  bool ok = true;
  while (got < len) {
    int av = s->available();
    if (av <= 0) {
      if (!s->connected()) { ok = false; g_fwErr = "cut"; break; }
      if (millis() - lastData > 20000) { ok = false; g_fwErr = "timeout"; break; }
      delay(2);
      continue;
    }
    int n = s->readBytes(buf, std::min<int>(std::min<int>(av, (int)sizeof buf), len - got));
    if (n <= 0) continue;
    if (got == 0 && buf[0] != 0xE9) { ok = false; g_fwErr = "magic"; break; }
    mbedtls_sha256_update_ret(&sc, buf, n);
    if (Update.write(buf, n) != (size_t)n) { ok = false; g_fwErr = "write"; break; }
    got += n;
    lastData = millis();
    g_otaPct = std::min(99, (int)((int64_t)got * 100 / len));
  }
  unsigned char dig[32];
  mbedtls_sha256_finish_ret(&sc, dig);
  mbedtls_sha256_free(&sc);
  g_http.end();
  if (ok) {
    char hx[65];
    for (int i = 0; i < 32; i++) snprintf(hx + i * 2, 3, "%02x", dig[i]);
    if (!g_fuSha.equalsIgnoreCase(hx)) { ok = false; g_fwErr = "sha"; }          // Prüfsumme stimmt nicht: nichts aktivieren
  }
  if (!ok) { Update.abort(); g_otaBusy = false; return 0; }
  if (!Update.end(true)) { g_fwErr = "end"; g_otaBusy = false; return 0; }
  g_otaPct = 100;
  delay(600);
  ESP.restart();
  return 1;
}

static void startSetupAp() {
  if (g_apOn) return;
  if (!g_apPw.length()) { char b[12]; snprintf(b, sizeof b, "%08u", (unsigned)(esp_random() % 100000000UL)); g_apPw = b; }
  g_apOn = WiFi.softAP("Plopp-Terminal-Setup", g_apPw.c_str());
}

static void netTask(void*) {
  bool haveSsid = g_cfg.ssid.length() > 0;
  bool unpaired = !g_cfg.key.length();   // noch nicht gekoppelt: Setup-WLAN zusätzlich anbieten, damit man sich mit dem Display-Passwort anmelden kann
  WiFi.mode((haveSsid && !unpaired) ? WIFI_STA : WIFI_AP_STA);
  WiFi.setSleep(false);
  WiFi.setAutoReconnect(true);
  WiFi.setHostname(("plopp-" + g_cfg.name).c_str());
  if (!haveSsid || unpaired) startSetupAp();
  if (haveSsid) WiFi.begin(g_cfg.ssid.c_str(), g_cfg.pass.c_str());
  uint32_t bootMs = millis();
  bool mdnsOn = false;
  configTzTime("CET-1CEST,M3.5.0,M10.5.0/3", "pool.ntp.org", "time.google.com");
#if TLS_VERIFY
  g_sc.setCACert(ROOT_CA);
#else
  g_sc.setInsecure();
#endif

  uint32_t lastSync = 0, lastAttempt = 0 - RETRY_MS;
  uint32_t staSince = 0;   // seit wann im Heim-WLAN verbunden
  uint32_t failN = 0;   // Fehlversuche in Folge: Wiederholabstand wächst, damit der Server (Schutzsperre!) nicht bedrängt wird
  for (;;) {
    g_wifi = (WiFi.status() == WL_CONNECTED);
    if (g_otaBusy) { vTaskDelay(pdMS_TO_TICKS(100)); continue; }   // Firmware-Update läuft
    if (g_tryWifi) {                                                // neues WLAN wird getestet
      if (g_wifi) {                                                 // verbunden: dauerhaft übernehmen
        Preferences w;
        if (w.begin("plopp", false)) { w.putString("ssid", g_tSsid); w.putString("pass", g_tPass); w.putUChar("wt", 0); w.putUChar("wres", 1); w.end(); }
        g_tryWifi = false;
      } else if (millis() - bootMs > 40000) {                       // nicht erreichbar: zurück ins alte WLAN
        Preferences w;
        if (w.begin("plopp", false)) { w.putUChar("wt", 0); w.putUChar("wres", 2); w.end(); }
        ESP.restart();
      }
    }
    // Setup-WLAN schaltet sich ab, wenn das Terminal 10 Minuten lang im Heim-WLAN verbunden ist (Weboberfläche bleibt über dessen Adresse erreichbar)
    if (g_wifi) { if (!staSince) staSince = millis(); if (g_apOn && millis() - staSince > 600000UL) { WiFi.softAPdisconnect(true); g_apOn = false; } }
    else staSince = 0;
    if (!g_wifi) {
      g_online = false;
      // Kein WLAN nach 60 s: Setup-WLAN öffnen, damit man die Einstellungen korrigieren kann
      if (!g_apOn && haveSsid && millis() - bootMs > 60000) { WiFi.mode(WIFI_AP_STA); startSetupAp(); WiFi.begin(g_cfg.ssid.c_str(), g_cfg.pass.c_str()); }
      vTaskDelay(pdMS_TO_TICKS(200));
      continue;
    }
    if (!mdnsOn) { mdnsOn = MDNS.begin(("plopp-" + g_cfg.name).c_str()); if (mdnsOn) MDNS.addService("http", "tcp", 80); }
    uint32_t now = millis();
    if (g_online && g_seenUid.length() && g_jobState != 1) {       // unbekannten Chip melden, damit er in der Weboberfläche zugeordnet werden kann
      String s; { Lock l; s = g_seenUid; g_seenUid = ""; }
      String body = "{\"uid\":\"" + s + "\"}", r;
      int c = 0;
      bool was = g_online;
      apiCall("?a=seen", &body, r, c);
      if (c > 0 && c != 401) g_online = was;                       // ein Fehler dabei (z. B. älterer Server) soll nicht "offline" anzeigen
    }
    if (g_jobState == 1) {
      runJob();
      lastSync = 0;                                      // danach sofort neu abgleichen
    } else if (g_online || now - lastAttempt >= (g_authErr ? 60000UL : failN < 6 ? (uint32_t)RETRY_MS : 30000UL)) {
      bool pending;
      { Lock l; pending = !g_queue.empty(); }
      if (pending) {
        lastAttempt = now;
        flushQueue();
      } else if (now - lastSync >= g_syncMs || !g_online) {
        lastSync = now;
        lastAttempt = now;
        doSync();
        failN = g_online ? 0 : failN + 1;
        if (g_online && g_fuV.length() && g_fuV != FW_VERSION && (int32_t)(millis() - g_fuRetryAt) >= 0) {
          if (otaFromServer() == 0) g_fuRetryAt = millis() + 1800000UL;           // nach einem Fehler 30 Minuten warten
        }
      }
    }
    vTaskDelay(pdMS_TO_TICKS(15));
  }
}

// ============================================================================
// NFC (MFRC522/RC522-kompatibel per I2C an IO27/IO22, Adresse 0x28)
// ============================================================================
#define PIN_SDA 27
#define PIN_SCL 22
static Adafruit_PN532 nfc(255, 255, &Wire);   // PN532 per I2C, ohne IRQ/RESET-Leitung
static Adafruit_PN532 nfcU(255, &Serial2);    // PN532 per UART (HSU): Schalter 0/0, TX=IO22 -> Modul-RXD (Pad SCL), RX=IO27 <- Modul-TXD (Pad SDA)
static Adafruit_PN532* g_pn = &nfc;           // aktives PN532-Objekt
static bool g_pnUart = false;                 // PN532 hängt am UART
static volatile uint8_t g_backend = 0;        // 0 = kein Modul, 1 = PN532, 2 = RC522
#define NFC_ADDR 0x28
// Treiber ohne eigenes Wire.begin() (der Bus wird unten mit den richtigen Pins gestartet)
class NfcDrv : public MFRC522DriverI2C {
public:
  NfcDrv() : MFRC522DriverI2C(NFC_ADDR, Wire) {}
  bool init() override { return true; }
};
static NfcDrv g_drv;
static MFRC522 g_rc{g_drv};
using RcReg = MFRC522Constants::PCD_Register;
static volatile bool g_nfcOk = false;
static uint32_t g_f02Cur = 0;                // aktuelle Baudrate des F02-Lauschens (0 = Serial2 gehoert dem PN532)
static bool g_f02Seen = false;               // gueltiges F02-Telegramm wurde schon empfangen
static bool g_wireRunning = false;

// Messwerte für den NFC-Test am Display (geschützt durch g_mx)
struct NfcDiag {
  int pullSda = -1, pullScl = -1;     // 1 = externer Pull-up vorhanden (Modul angeschlossen und mit Strom)
  String found, foundSwap;            // gefundene I2C-Adressen (normal / mit vertauschten Leitungen)
  String fw;                          // z. B. "PN532 v1.6"
  String uid;
  String raw1, raw2;                  // Rohantworten des Moduls (Diagnose)
  String live; uint32_t liveN = 0;    // Live-Status beim Warten auf einen Chip
  uint32_t reads = 0, uidAt = 0, rev = 0;
  bool probed = false;
};
static NfcDiag g_nd;
static volatile bool g_nfcTest = false;       // NFC-Testseite ist offen
static volatile bool g_nfcProbeReq = false;   // Leitungen/Adressen neu prüfen

// Prüft, ob das erkannte Modul noch antwortet.
static bool g_uartPref = false;               // PN532 wurde zuletzt am UART gefunden
// ---- Eigener PN532-Treiber fuer UART (HSU): die Adafruit-Bibliothek liest dort falsche Laengen und verschluckt Antworten ----
// Sendet payload (beginnt mit 0xD4) als Telegramm und liefert die Antwortdaten (beginnen mit 0xD5) in out. Rueckgabe: Laenge oder -1.
static int hsuCmd(const uint8_t* pl, int n, uint8_t* out, int maxOut, uint32_t ms) {
  uint8_t fr[48];
  if (n > 40) return -1;
  int k = 0;
  fr[k++] = 0x00; fr[k++] = 0x00; fr[k++] = 0xFF;
  fr[k++] = (uint8_t)n; fr[k++] = (uint8_t)(0x100 - n);
  uint8_t sum = 0;
  for (int i = 0; i < n; i++) { fr[k++] = pl[i]; sum += pl[i]; }
  fr[k++] = (uint8_t)(0x100 - sum); fr[k++] = 0x00;
  while (Serial2.available()) Serial2.read();
  Serial2.write(fr, k);
  uint8_t buf[64]; int cnt = 0; uint32_t t0 = millis();
  while (millis() - t0 < ms) {
    while (Serial2.available() && cnt < (int)sizeof(buf)) buf[cnt++] = Serial2.read();
    for (int i = 0; i + 4 < cnt; i++) {
      if (buf[i] != 0x00 || buf[i + 1] != 0x00 || buf[i + 2] != 0xFF) continue;
      uint8_t len = buf[i + 3], lcs = buf[i + 4];
      if (len == 0 && lcs == 0xFF) { i += 4; continue; }          // ACK ueberspringen
      if ((uint8_t)(len + lcs) != 0 || len == 0) continue;
      if (i + 5 + len + 2 > cnt) break;                            // noch nicht vollstaendig
      int m = len < maxOut ? len : maxOut;
      for (int j = 0; j < m; j++) out[j] = buf[i + 5 + j];
      return m;
    }
    delay(1);
  }
  return -1;
}
static bool hsuAlive() {
  const uint8_t pl[2] = {0xD4, 0x02};
  uint8_t o[16];
  int n = hsuCmd(pl, 2, o, sizeof(o), 80);
  if (n >= 6 && o[0] == 0xD5 && o[1] == 0x03) return true;
  delay(60);
  n = hsuCmd(pl, 2, o, sizeof(o), 80);
  return n >= 6 && o[0] == 0xD5 && o[1] == 0x03;
}

static bool nfcAlive() {
  if (g_backend == 1) {
    if (g_pnUart) return hsuAlive();
    if (g_pn->getFirmwareVersion() != 0) return true;
    delay(60); return g_pn->getFirmwareVersion() != 0;
  }
  if (g_backend == 2) return g_drv.PCD_ReadRegister(RcReg::TPrescalerReg) == 0xA9;
  return false;
}

// Erkennt selbst, welches Modul angeschlossen ist: zuerst PN532 (0x24), sonst RC522 (0x28).
static void nfcInit() {
  g_f02Cur = 0;
  Serial.println("[NFC] nfcInit: Start");
  g_nfcOk = false;
  g_backend = 0;
  String fw;
  bool hasPn = false, hasRc = false;
  auto ack = [](uint8_t a) { Wire.beginTransmission(a); return Wire.endTransmission() == 0; };
  // Die Leitung IO22 ist beim UART der Eingang des PN532: I2C-Takt dort stoert ihn. Daher zuerst UART, I2C nur jede 6. Runde.
  static uint8_t failN = 0;
  const bool doI2c = (failN % 6 == 5);
  if (doI2c) {
    if (!g_wireRunning) { Wire.begin(PIN_SDA, PIN_SCL, 100000); g_wireRunning = true; }
    Wire.setClock(100000);
    Wire.setTimeOut(15);                                  // kurz: bei offener Leitung wartet sonst jeder Zugriff 50 ms
  // Schnelltest: antwortet überhaupt etwas auf 0x24 (PN532) oder 0x28 (RC522)? Sonst keine langen Startversuche.
    Wire.beginTransmission(0x24); Wire.endTransmission(); // weckt den PN532 (erstes Telegramm weckt nur auf)
    delay(20);
    hasPn = ack(0x24); hasRc = ack(0x28);
    if (!hasPn && !hasRc) { delay(40); hasPn = ack(0x24); hasRc = ack(0x28); }   // zweiter Versuch (langsames Aufwachen)
    Wire.setTimeOut(50);
  }
  Serial.printf("[NFC] Schnelltest: 0x24=%d 0x28=%d\n", hasPn, hasRc);
  uint32_t v = 0;
  // 1) PN532
  // Der PN532 quittiert einen blanken Adress-Scan NICHT (nur echte Telegramme), daher immer direkt versuchen.
  (void)hasPn;
  auto tryI2c = [&]() -> uint32_t {
    if (!g_wireRunning) { Wire.begin(PIN_SDA, PIN_SCL, 100000); g_wireRunning = true; }
    g_pn = &nfc; g_pnUart = false;
    nfc.begin();
    Serial.println("[NFC] I2C: frage PN532-Firmware ab");
    uint32_t r = nfc.getFirmwareVersion();
    Serial.printf("[NFC] I2C Firmware-Antwort 1: 0x%08X\n", (unsigned)r);
    if (!r) { delay(100); r = nfc.getFirmwareVersion(); }
    if (!r) { delay(200); r = nfc.getFirmwareVersion(); }
    return r;
  };
  auto tryUartPins = [&](int rx, int tx) -> uint32_t {
    if (g_wireRunning) { Wire.end(); g_wireRunning = false; }
    g_pn = &nfcU; g_pnUart = true;
    Serial2.end();
    Serial2.begin(115200, SERIAL_8N1, rx, tx);
    Serial2.setTimeout(30);   // Standard waere 1000 ms: die Bibliothek liest feste Laengen und wartete ohne Chip jedes Mal 1 s
    delay(10);
    // Wake-up laut PN532-Handbuch (HSU): 0x55 0x55 + Nullen, dann sofort SAMConfig (Normal Mode).
    // Ohne SAMConfig faellt der PN532 wieder in den Schlaf und beantwortet nur jedes zweite Telegramm.
    const uint8_t wakeSam[24] = {0x55, 0x55, 0x00, 0x00, 0x00, 0x00, 0x00, 0x00, 0x00, 0x00, 0x00, 0x00, 0x00, 0x00, 0x00, 0x00,
                                 0xFF, 0x03, 0xFD, 0xD4, 0x14, 0x01, 0x17, 0x00};
    const uint8_t fr[9] = {0x00, 0x00, 0xFF, 0x02, 0xFE, 0xD4, 0x02, 0x2A, 0x00};   // GetFirmwareVersion
    auto rd = [&](uint8_t* buf, int maxn, uint32_t ms) -> int {
      int n = 0; uint32_t t0 = millis();
      while (millis() - t0 < ms && n < maxn) { if (Serial2.available()) buf[n++] = Serial2.read(); else delay(1); }
      return n;
    };
    auto hex = [&](const uint8_t* b, int n) { String h; for (int k = 0; k < n; k++) { char c[4]; snprintf(c, sizeof(c), "%02X ", b[k]); h += c; } return h; };
    for (int att = 0; att < 3; att++) {
      uint8_t buf[40];
      while (Serial2.available()) Serial2.read();
      Serial2.write(wakeSam, sizeof(wakeSam));
      int n1 = rd(buf, sizeof(buf), 250);                // ACK + Antwort auf SAMConfig
      Serial.printf("[NFC] UART Versuch %d: Wake+SAM: %d Byte(s): %s\n", att + 1, n1, hex(buf, n1).c_str());
      if (n1 == 0) { delay(100); continue; }
      delay(20);
      while (Serial2.available()) Serial2.read();
      Serial2.write(fr, sizeof(fr));
      int n2 = rd(buf, sizeof(buf), 250);
      Serial.printf("[NFC] UART Versuch %d: Firmware: %d Byte(s): %s\n", att + 1, n2, hex(buf, n2).c_str());
      for (int k = 0; k + 6 < n2; k++) {                  // Antwort suchen: D5 03 IC Ver Rev Support
        if (buf[k] == 0xD5 && buf[k + 1] == 0x03) {
          return ((uint32_t)buf[k + 2] << 24) | ((uint32_t)buf[k + 3] << 16) | ((uint32_t)buf[k + 4] << 8) | buf[k + 5];
        }
      }
    }
    return 0;
  };
  auto tryUart = [&]() -> uint32_t {
    uint32_t r = tryUartPins(PIN_SDA, PIN_SCL);          // RX=IO27, TX=IO22
    return r;
  };
  if (!doI2c) v = tryUart();                             // normale Runde: nur UART (stoert nichts)
  else        { v = tryI2c(); if (!v && !hasRc) v = tryUart(); }   // jede 6. Runde zusaetzlich I2C (falls das Modul per I2C angeschlossen ist)
  if (v) { g_uartPref = g_pnUart; failN = 0; } else failN++;
  if (v) {
    fw = "PN5" + String((v >> 24) & 0xFF, HEX) + " v" + String((v >> 16) & 0xFF) + "." + String((v >> 8) & 0xFF);
    if (g_pnUart) {
      const uint8_t rt[6] = {0xD4, 0x32, 0x05, 0xFF, 0x01, 0x01};   // RFConfiguration: 1 Versuch je Abfrage (schnell)
      uint8_t o[8]; hsuCmd(rt, 6, o, sizeof(o), 80);
      fw += " (UART)";
    } else {
      g_pn->SAMConfig();
      g_pn->setPassiveActivationRetries(1);
    }
    g_backend = 1;
  } else if (hasRc) {
    // 2) RC522
    g_rc.PCD_Init();                                    // Reset, Timer, Antenne an; schreibt TPrescaler = 0xA9
    uint8_t ver = g_drv.PCD_ReadRegister(RcReg::VersionReg);
    if (g_drv.PCD_ReadRegister(RcReg::TPrescalerReg) == 0xA9) {
      char b[24]; snprintf(b, sizeof(b), "RC522 Ver 0x%02X", ver);
      fw = b;
      g_rc.PCD_AntennaOn();
      g_rc.PCD_SetAntennaGain(0x70);                    // Empfangsverstärkung maximal (48 dB)
      g_backend = 2;
    }
  }
  {
    Lock l;
    g_nd.fw = fw;
    g_nd.rev++;
  }
  Serial.printf("[NFC] Init: %s\n", g_backend == 1 ? "PN532 gefunden" : g_backend == 2 ? "RC522 gefunden" : "keine Antwort");
  g_nfcOk = g_backend != 0;
}

static String i2cScanOn(int sda, int scl) {
  Wire.begin(sda, scl, 100000);
  Wire.setTimeOut(15);
  Wire.beginTransmission(0x24); Wire.endTransmission();   // weckt einen PN532
  delay(20);
  String s;
  for (uint8_t a = 8; a < 120; a++) {
    Wire.beginTransmission(a);
    if (Wire.endTransmission() == 0) { char b[8]; snprintf(b, sizeof(b), "0x%02X ", a); s += b; }
  }
  Wire.end();
  return s;
}


// Rohdiagnose: Versions- und Timer-Register des Moduls (Sollwert TPrescaler nach Init: 0xA9)
static void rawProbe(uint8_t addr, String& r1, String& r2) {
  (void)addr;
  Wire.begin(PIN_SDA, PIN_SCL, 100000);
  Wire.setTimeOut(50);
  g_rc.PCD_Init();
  char b[40];
  snprintf(b, sizeof(b), "VersionReg: 0x%02X", g_drv.PCD_ReadRegister(RcReg::VersionReg)); r1 = b;
  snprintf(b, sizeof(b), "TPrescaler: 0x%02X (soll A9)", g_drv.PCD_ReadRegister(RcReg::TPrescalerReg)); r2 = b;
  Wire.end();
}

// Prüft die Leitungen: Pull-ups (Modul angeschlossen und mit Strom?) und I2C-Adressen, auch mit vertauschtem SDA/SCL.
static void nfcProbe() {
  g_f02Cur = 0;
  g_nfcOk = false;
  Wire.end();
  g_wireRunning = false;
  pinMode(PIN_SDA, INPUT_PULLDOWN);
  pinMode(PIN_SCL, INPUT_PULLDOWN);
  delay(10);
  int ps = digitalRead(PIN_SDA), pc = digitalRead(PIN_SCL);
  pinMode(PIN_SDA, INPUT);
  pinMode(PIN_SCL, INPUT);
  String f, fs;
  if (ps && pc) {
    f = i2cScanOn(PIN_SDA, PIN_SCL);
    if (!f.length()) fs = i2cScanOn(PIN_SCL, PIN_SDA);
  }
  String r1, r2;
  if (f.indexOf("0x28") >= 0) { rawProbe(0x28, r1, r2); }   // RC522: Rohregister zur Diagnose
  Serial.printf("[NFC] Roh: %s | %s\n", r1.c_str(), r2.c_str());
  Serial.printf("[NFC] Pull-up SDA=%d SCL=%d, Adressen: %s | vertauscht: %s\n", ps, pc, f.c_str(), fs.c_str());
  { Lock l; g_nd.pullSda = ps; g_nd.pullScl = pc; g_nd.found = f; g_nd.foundSwap = fs; g_nd.raw1 = r1; g_nd.raw2 = r2; g_nd.probed = true; g_nd.rev++; }
  nfcInit();
}

static bool nfcRead(String& hex, int* st = nullptr) {
  if (g_backend == 1) {
    uint8_t uid[10]; uint8_t len = 0;
    bool ok = false;
    if (g_pnUart) {
      const uint8_t pl[4] = {0xD4, 0x4A, 0x01, 0x00};           // InListPassiveTarget, 1 Ziel, ISO14443A
      uint8_t o[40];
      int n = hsuCmd(pl, 4, o, sizeof(o), 120);
      if (n >= 8 && o[0] == 0xD5 && o[1] == 0x4B && o[2] >= 1 && o[7] <= 10 && n >= 8 + o[7]) {
        len = o[7];
        for (uint8_t i = 0; i < len; i++) uid[i] = o[8 + i];
        ok = true;
      }
    } else {
      ok = g_pn->readPassiveTargetID(PN532_MIFARE_ISO14443A, uid, &len, 120);
    }
    if (st) *st = ok ? 0 : 3;
    if (!ok) return false;
    hex = "";
    for (uint8_t i = 0; i < len; i++) { char b[3]; snprintf(b, sizeof(b), "%02X", uid[i]); hex += b; }
    return len >= 4;
  }
  if (g_backend != 2) return false;
  using SC = MFRC522Constants::StatusCode;
  g_drv.PCD_WriteRegister(RcReg::TxModeReg, 0x00);
  g_drv.PCD_WriteRegister(RcReg::RxModeReg, 0x00);
  g_drv.PCD_WriteRegister(RcReg::ModWidthReg, 0x26);
  byte atqa[2]; byte sz = sizeof(atqa);
  SC r = g_rc.PICC_RequestA(atqa, &sz);
  if (st) *st = (int)r;
  if (r != SC::STATUS_OK && r != SC::STATUS_COLLISION) return false;
  if (!g_rc.PICC_ReadCardSerial()) { if (st) *st = 100; return false; }
  uint8_t n = g_rc.uid.size;
  hex = "";
  for (uint8_t i = 0; i < n && i < 10; i++) {
    char b[3];
    snprintf(b, sizeof(b), "%02X", g_rc.uid.uidByte[i]);
    hex += b;
  }
  g_rc.PICC_HaltA();                                    // Chip "schlafen legen": wird erst nach Entfernen erneut erkannt
  return n >= 4;
}


// ---------------------------------------------------------------------------
// NFC-Debugkonsole (Weboberfläche /nfcdbg): Befehle laufen in der NFC-Task, damit der I2C-Bus nur einer anfasst.
// ---------------------------------------------------------------------------
static String g_dbgCmd, g_dbgOut;
static volatile bool g_dbgPend = false, g_dbgDone = false;
static volatile uint32_t g_dbgLast = 0;          // Zeitpunkt des letzten Debugbefehls (solange frisch, pausiert das normale Lesen)

static String hx(uint8_t v) { char b[5]; snprintf(b, sizeof(b), "%02X", v); return b; }
static uint8_t parseHex(const String& t) { return (uint8_t)strtol(t.c_str(), nullptr, 16); }
static const char* scName(int st) {
  static const char* n[] = {"OK", "ERROR", "COLLISION", "TIMEOUT", "NO_ROOM", "INTERNAL", "INVALID", "CRC_WRONG", "UNKNOWN"};
  return (st >= 0 && st <= 8) ? n[st] : (st == 255 ? "MIFARE_NACK" : "?");
}
static String dbgReqa(bool wupa, byte* atqaOut = nullptr) {
  using SC = MFRC522Constants::StatusCode;
  g_drv.PCD_WriteRegister(RcReg::TxModeReg, 0x00);
  g_drv.PCD_WriteRegister(RcReg::RxModeReg, 0x00);
  g_drv.PCD_WriteRegister(RcReg::ModWidthReg, 0x26);
  byte a[2] = {0, 0}; byte sz = 2;
  SC r = wupa ? g_rc.PICC_WakeupA(a, &sz) : g_rc.PICC_RequestA(a, &sz);
  if (atqaOut) { atqaOut[0] = a[0]; atqaOut[1] = a[1]; }
  return String((int)r) + " " + scName((int)r) + (r == SC::STATUS_OK ? " ATQA=" + hx(a[1]) + hx(a[0]) : String());
}

static String nfcDebugRun(String cmd) {
  cmd.trim();
  String a[4]; int n = 0;
  for (int i = 0; i < 4 && cmd.length(); i++) {
    int sp = cmd.indexOf(' ');
    a[n++] = sp < 0 ? cmd : cmd.substring(0, sp);
    cmd = sp < 0 ? String() : cmd.substring(sp + 1);
    cmd.trim();
  }
  String c = a[0]; c.toLowerCase();
  String o;
  if (g_backend != 2 && (c == "dump" || c == "r" || c == "w" || c == "ant" || c == "gain" || c == "reqa" || c == "wupa" || c == "sweep" || c == "selftest")) {
    return String(g_backend == 1 ? "Dieser Befehl gilt nur für RC522-Module. Erlaubt: info, read, poll, scan, init" : "Kein NFC-Modul erkannt. Erlaubt: info, scan, init");
  }
  if (c == "help" || c == "") {
    o = "info | dump | r <reg> | w <reg> <wert> | init | ant on|off | gain <hex 00-70>\n"
        "reqa | wupa | read | scan | sweep [n] | poll [ms] | selftest | reset\n(Zahlen hexadezimal)\nStatus: 0 OK, 1 ERROR, 2 COLLISION, 3 TIMEOUT, 7 CRC_WRONG";
  } else if (c == "info" && g_backend != 2) {
    o = String("Modul=") + (g_backend == 1 ? "PN532 " + g_nd.fw : String("keines")) + " Ok=" + String(g_nfcOk ? 1 : 0) + " FW=" FW_VERSION " Heap=" + String(ESP.getFreeHeap());
  } else if (c == "info") {
    o = "Version=0x" + hx(g_drv.PCD_ReadRegister(RcReg::VersionReg)) + " Adresse=0x" + hx(NFC_ADDR)
      + " TxControl=0x" + hx(g_drv.PCD_ReadRegister(RcReg::TxControlReg)) + " RFCfg=0x" + hx(g_drv.PCD_ReadRegister(RcReg::RFCfgReg))
      + " TPrescaler=0x" + hx(g_drv.PCD_ReadRegister(RcReg::TPrescalerReg)) + " Ok=" + String(g_nfcOk ? 1 : 0)
      + " FW=" FW_VERSION " Heap=" + String(ESP.getFreeHeap());
  } else if (c == "dump") {
    for (int r = 0x01; r <= 0x3F; r++) {
      if ((r - 1) % 8 == 0) o += "\n" + hx(r) + ": ";
      o += hx(g_drv.PCD_ReadRegister((RcReg)r)) + " ";
    }
  } else if (c == "r" && n >= 2) {
    o = hx(g_drv.PCD_ReadRegister((RcReg)parseHex(a[1])));
  } else if (c == "w" && n >= 3) {
    g_drv.PCD_WriteRegister((RcReg)parseHex(a[1]), parseHex(a[2]));
    o = "ok, zurückgelesen: " + hx(g_drv.PCD_ReadRegister((RcReg)parseHex(a[1])));
  } else if (c == "init" || c == "reset") {
    nfcInit(); o = String("init: ") + (g_nfcOk ? "ok " : "keine Antwort ") + g_nd.fw;
  } else if (c == "ant" && n >= 2) {
    if (a[1] == "on") g_rc.PCD_AntennaOn(); else g_rc.PCD_AntennaOff();
    o = "TxControl=0x" + hx(g_drv.PCD_ReadRegister(RcReg::TxControlReg));
  } else if (c == "gain" && n >= 2) {
    g_rc.PCD_SetAntennaGain(parseHex(a[1]) & 0x70);
    o = "RFCfg=0x" + hx(g_drv.PCD_ReadRegister(RcReg::RFCfgReg));
  } else if (c == "reqa") {
    o = dbgReqa(false);
  } else if (c == "wupa") {
    o = dbgReqa(true);
  } else if (c == "read") {
    String uid; int st = -1;
    bool ok = nfcRead(uid, &st);
    o = String("REQA/Select-Status ") + st + " " + scName(st) + (ok ? " UID=" + uid + (g_backend == 2 ? " SAK=" + hx(g_rc.uid.sak) : String()) : String());
  } else if (c == "scan") {
    for (uint8_t ad = 8; ad < 120; ad++) { Wire.beginTransmission(ad); if (Wire.endTransmission() == 0) o += "0x" + hx(ad) + " "; }
    if (!o.length()) o = "keine Geräte";
  } else if (c == "sweep") {
    int cnt = n >= 2 ? constrain((int)strtol(a[1].c_str(), nullptr, 10), 1, 20) : 8;
    uint8_t keep = g_drv.PCD_ReadRegister(RcReg::RFCfgReg) & 0x70;
    o = "Gain: Treffer von " + String(cnt) + " (OK/COLL)  Timeout\n";
    for (int g = 0; g <= 7; g++) {
      g_rc.PCD_SetAntennaGain(g << 4);
      int hit = 0, to = 0;
      for (int i = 0; i < cnt; i++) {
        String r = dbgReqa(false);
        if (r.startsWith("0 ") || r.startsWith("2 ")) hit++; else if (r.startsWith("3 ")) to++;
        delay(5);
      }
      o += hx(g << 4) + ": " + String(hit) + "  " + String(to) + "\n";
    }
    g_rc.PCD_SetAntennaGain(keep);
  } else if (c == "poll") {
    uint32_t ms = n >= 2 ? constrain((uint32_t)strtol(a[1].c_str(), nullptr, 10), 100u, 5000u) : 2000;
    uint32_t t0 = millis(); int tries = 0, hits = 0; String last, uids;
    while (millis() - t0 < ms) {
      String uid; int st = -1;
      tries++;
      if (nfcRead(uid, &st)) { hits++; if (uids.indexOf(uid) < 0) uids += uid + " "; }
      last = String(st) + " " + scName(st);
      delay(20);
    }
    o = "Versuche=" + String(tries) + " Treffer=" + String(hits) + " UIDs=" + (uids.length() ? uids : String("-")) + " letzter Status=" + last;
  } else if (c == "selftest") {
    bool ok = g_rc.PCD_PerformSelfTest();
    nfcInit();
    o = String("Selbsttest (digital): ") + (ok ? "bestanden" : "FEHLER") + " – danach neu initialisiert";
  } else {
    o = "unbekannter Befehl, 'help' zeigt die Liste";
  }
  return o;
}

// Eigene Task, damit das Lesen (I2C, bis ~120 ms) nie das Touch-Display ausbremst.
static volatile bool g_nfcWanted = false;   // Oberfläche will gerade Chips annehmen
static volatile bool g_nfcHas = false;
static String g_nfcEvt;                      // geschützt durch g_mx

// ---- 125-kHz-Leser RDM6300 (EM4100): sendet zyklisch ein 14-Byte-Telegramm per UART, 9600 Baud ----
// Telegramm: 0x02, 10 Hex-Zeichen (Version + 4 Byte ID), 2 Hex-Zeichen Pruefsumme (XOR der 5 Bytes), 0x03.
// Anschluss: Sendepin des Moduls ueber Spannungsteiler (z. B. 1 k / 2 k) an IO35 (nur Eingang, Steckfeld P3).
#define RDM_RX_PIN 35
static bool rdmPoll(String& uid) {
  static char buf[16]; static uint8_t n = 0;
  bool got = false;
  auto hv = [](char ch) -> int {
    if (ch >= '0' && ch <= '9') return ch - '0';
    if (ch >= 'A' && ch <= 'F') return ch - 'A' + 10;
    if (ch >= 'a' && ch <= 'f') return ch - 'a' + 10;
    return -1;
  };
  while (Serial1.available()) {
    int c = Serial1.read();
    if (c == 0x02) { n = 0; buf[n++] = (char)c; continue; }       // Start eines Telegramms
    if (n == 0) continue;
    buf[n++] = (char)c;
    if (n < 14) continue;
    n = 0;
    if (buf[13] != 0x03) continue;
    int v[12]; bool ok = true;
    for (int i = 0; i < 12; i++) { v[i] = hv(buf[1 + i]); if (v[i] < 0) ok = false; }
    if (!ok) continue;
    uint8_t x = 0;
    for (int i = 0; i < 5; i++) x ^= (uint8_t)((v[2 * i] << 4) | v[2 * i + 1]);
    if (x != (uint8_t)((v[10] << 4) | v[11])) continue;           // Pruefsumme falsch
    uid = "";
    for (int i = 0; i < 10; i++) uid += (char)toupper(buf[1 + i]);
    got = true;
  }
  return got;
}

// ---- Kombimodul F02DC-TTL (13,56 MHz + 125 kHz, nur Sendeleitung D0/TX an IO27, 9600 Baud) ----
// Telegramm (beobachtet): 02 | LEN | CMD | ID... | XOR | 03. LEN = Gesamtlaenge inkl. 02 und 03, XOR ueber LEN bis letztes ID-Byte.
// Beispiele: 02 0A 02 36 00 2C DF 9F 52 03 (125 kHz) -> 36002CDF9F; 02 09 01 3A 18 A6 B9 35 03 (Mifare, rueckwaerts) -> B9A6183A. Die ID wird als Hex-Text gebucht (8-20 Zeichen).
static bool f02Parse(const uint8_t* b, size_t n, String& uid, uint8_t& typ) {
  if (n < 7 || b[0] != 0x02 || b[1] != n || b[n - 1] != 0x03) return false;
  uint8_t x = 0;
  for (size_t i = 1; i <= n - 3; i++) x ^= b[i];
  if (x != b[n - 2]) return false;
  typ = b[2];                                   // 0x01 = 13,56 MHz (Mifare), 0x02 = 125 kHz (EM4100)
  uid = "";
  char c[3];
  if (typ == 0x01) {                            // Mifare: UID kommt rueckwaerts, wie der PN532 sie liefert drehen
    for (size_t i = n - 3; i >= 3; i--) { snprintf(c, sizeof(c), "%02X", b[i]); uid += c; if (i == 3) break; }
  } else {                                      // 125 kHz: 5 Byte wie beim RDM6300 (z. B. 36002CDF9F)
    for (size_t i = 3; i <= n - 3; i++) { snprintf(c, sizeof(c), "%02X", b[i]); uid += c; }
  }
  return uid.length() >= 8 && uid.length() <= 20;
}
static void f02Window(uint32_t ms) {
  const uint32_t baud = 9600;
  if (g_f02Cur != baud) {
    Serial2.end();
    Serial2.begin(baud, SERIAL_8N1, PIN_SDA, -1);
    g_f02Cur = baud;
  }
  static String lastUid; static uint32_t lastAt = 0;
  uint8_t buf[48]; size_t n = 0; uint32_t last = 0, t0 = millis();
  auto flush = [&]() {
    if (!n) return;
    String h;
    for (size_t i = 0; i < n; i++) { char b[4]; snprintf(b, sizeof(b), "%02X ", buf[i]); h += b; }
    String uid; uint8_t typ = 0;
    bool ok = f02Parse(buf, n, uid, typ);
    Serial.printf("[F02] %u Byte: %s%s\n", (unsigned)n, h.c_str(), ok ? "-> ID " : "(kein gueltiges Telegramm)");
    uint32_t now = millis();
    if (ok) {
      g_f02Seen = true;
      if (g_nfcTest) {
        Lock l;
        g_nd.uid = uid; g_nd.reads++; g_nd.uidAt = now; g_nd.rev++;
        g_nd.live = String("F02 Typ ") + String(typ, HEX) + " ID " + uid; g_nd.liveN++;
      } else {
        bool same = (uid == lastUid) && (now - lastAt < 800);
        lastAt = now; lastUid = uid;
        if (!same) Serial.printf("[F02] Chip %s\n", uid.c_str());
        if (!same && g_nfcWanted) { Lock l; g_nfcEvt = uid; g_nfcHas = true; }
      }
    } else if (g_nfcTest) {
      Lock l; g_nd.live = String("F02 ") + h; g_nd.liveN++;
    }
    n = 0;
  };
  while (millis() - t0 < ms) {
    while (Serial2.available()) {
      int c = Serial2.read();
      if (n == 0 && c != 0x02) continue;                       // Streuner (z. B. Rest eines geteilten Telegramms) verwerfen
      if (n < sizeof(buf)) buf[n++] = (uint8_t)c;
      last = millis();
      if (n >= 2 && n == buf[1]) flush();                      // Telegramm laut LEN vollstaendig
    }
    if (n && millis() - last > 150) flush();
    vTaskDelay(pdMS_TO_TICKS(5));
  }
  flush();
}

static void nfcTask(void*) {
  String lastUid;
  uint32_t lastSeen = 0, lastCheck = 0;
  nfcInit();
  for (;;) {
    uint32_t now = millis();
    if (g_dbgPend) {                                   // Debugbefehl aus der Weboberfläche
      String out = nfcDebugRun(g_dbgCmd);
      { Lock l; g_dbgOut = out; }
      g_dbgDone = true; g_dbgPend = false; g_dbgLast = millis();
      continue;
    }
    {                                                  // 125-kHz-Leser (RDM6300), unabhaengig vom PN532
      String ruid;
      if (rdmPoll(ruid)) {
        if (g_nfcTest) { Lock l; g_nd.uid = ruid; g_nd.reads++; g_nd.uidAt = now; g_nd.rev++; }
        else {
          bool same = (ruid == lastUid) && (now - lastSeen < 800);
          if (!same) Serial.printf("[RDM] Chip %s\n", ruid.c_str());
          lastSeen = now;
          lastUid = ruid;
          if (!same && g_nfcWanted) { Lock l; g_nfcEvt = ruid; g_nfcHas = true; }
        }
      }
    }
    if (millis() - g_dbgLast < 4000) { vTaskDelay(pdMS_TO_TICKS(30)); continue; }   // Debug aktiv: normales Lesen pausiert
    if (g_nfcTest) {                                   // Testseite: Prüfung und jede Lesung anzeigen, nichts buchen
      if (g_nfcProbeReq) { g_nfcProbeReq = false; nfcProbe(); lastCheck = millis(); }
      else if (!g_nfcOk) { if (now - lastCheck > 60000u || lastCheck == 0) { lastCheck = now; nfcInit(); } if (!g_nfcOk) f02Window(300); }
      else {
        String uid; int st = -1;
        static uint8_t sweep = 0;                      // Testmodus: Verstärkung und Befehl reihum durchprobieren (Antenne evtl. schlecht abgestimmt)
        static const uint8_t gains[] = {0x70, 0x50, 0x30, 0x10};
        if (g_backend == 2) g_rc.PCD_SetAntennaGain(gains[sweep & 3]);
        sweep++;
        if (nfcRead(uid, &st)) { Lock l; g_nd.uid = uid; g_nd.reads++; g_nd.uidAt = now; g_nd.rev++; }
        char lv[64];
        snprintf(lv, sizeof(lv), "REQA %d  Tx %02X  (Gain wechselt)", st, g_drv.PCD_ReadRegister(RcReg::TxControlReg));
        { Lock l; if (g_nd.live != lv) { g_nd.live = lv; g_nd.liveN++; } }
      }
      vTaskDelay(pdMS_TO_TICKS(60));
      continue;
    }
    if (!g_nfcOk) {
      if (now - lastCheck > 60000u) { lastCheck = now; nfcInit(); }   // Hot-Plug eines PN532 (selten), sonst durchgehend F02 abhoeren
      if (!g_nfcOk) f02Window(300);
      vTaskDelay(pdMS_TO_TICKS(5));
      continue;
    }
    String uid;
    if (nfcRead(uid)) {
      // Liegt derselbe Chip noch auf dem Leser, wird er nicht erneut gebucht.
      bool same = (uid == lastUid) && (now - lastSeen < 800);
      lastSeen = now;
      lastUid = uid;
      if (!same && g_nfcWanted) {
        Lock l;
        g_nfcEvt = uid;
        g_nfcHas = true;
      }
    } else if (now - lastCheck > 10000) {          // Lebenszeichen des Moduls prüfen
      lastCheck = now;
      if (!nfcAlive()) g_nfcOk = false;
    }
    vTaskDelay(pdMS_TO_TICKS(40));
  }
}

// ============================================================================
// Oberfläche (Kern 1)
// ============================================================================
// ---- Bildschirm-Spiegel für die Weboberfläche (/mirror): Streifenweise auslesen, Klicks als Tipps einspeisen ----
#define SNAP_LINES 30                      // Zeilen je Streifen (320 x 30 x 2 Byte = 19 KB)
static volatile int g_snapY = -1;          // angeforderter Streifen (erste Zeile), -1 = keine Anfrage
static volatile bool g_snapDone = false;
static uint16_t* g_snapBuf = nullptr;
static volatile int g_injKind = 0;         // 1 = Tipp, 2 = Wischen (aus dem Web); wird von loop() abgeholt
static volatile int g_injX = 0, g_injY = 0, g_injRows = 0;
// Wartungsmodus umschalten: wird gespeichert und beim nächsten Abgleich an die Getränkekasse gemeldet
static void setMaint(bool on) {
  g_maint = on;
  g_maintRedraw = true;
  Preferences pm;
  if (pm.begin("plopp", false)) { pm.putBool("mt", on); pm.end(); }
}
#include "web.h"   // Webinterface (braucht g_nfcOk u. a. von oben)

enum Screen : uint8_t { S_HOME, S_CONFIRM, S_RESULT, S_PIN, S_ADMIN, S_PICK, S_WAIT, S_BUSY, S_MSG, S_FREE, S_INFO, S_NFCTEST, S_IDLE, S_CHIPSEL, S_WSCAN, S_WPW, S_WCONN };
enum PickMode : uint8_t { P_BOOK, P_STORNO, P_ASSIGN, P_VIEW };

static Screen g_scr = S_IDLE;   // Startbildschirm: Flasche; S_HOME ist die Namensliste
static PickMode g_mode = P_BOOK;
static int g_scroll = 0;
static uint16_t g_selUser = 0;
static uint16_t g_adminId = 0;
static bool g_adminViaChip = false;
static bool g_adminMode = false;
static uint32_t g_lastAct = 0;
static uint32_t g_scrSince = 0;
static String g_pin;
static uint32_t g_seenRev = 0;

// Ergebnis-Anzeige "+1 Strich"
static uint16_t g_resUser = 0;
static String g_resCid;
static uint32_t g_resStart = 0;
static int g_resShown = -1;
static int g_resState = -1;
static bool g_resFree = false;

// Meldung
static String g_msg1, g_msg2;
static uint16_t g_msgCol = C_BLUE;
static uint32_t g_msgUntil = 0;
static volatile bool g_msgChip = false;     // Meldung "Chip unbekannt": ein weiterer Chip darf sie sofort ablösen
static Screen g_msgNext = S_HOME;

static String g_lastUid;
static uint32_t g_lastUidSeen = 0;

#define ROWS 5
#define ROW_H 38
#define LIST_Y 24
#define LETTER_X 256
#define BAR_Y 216

static const char* LETTERS[8] = {"A-C", "D-F", "G-I", "J-L", "M-O", "P-R", "S-U", "V-Z"};

static void gotoHome();
static void drawHome();
static void drawListHome();
void gotoAdmin();
void gotoPin();
static void gotoFree();
static void gotoNfcTest();

static int userCount() { Lock l; return (int)g_users.size(); }

// ---- Statusleiste -----------------------------------------------------------
static String g_barKey;
static void drawStatusBar(bool force = false) {
  String left;
  uint16_t col;
  if (!g_wifi) { left = "OFFLINE - kein WLAN"; col = C_RED; }
  else if (!g_cfg.key.length() || !g_cfg.api.length()) { left = "NICHT GEKOPPELT"; col = C_RED; }
  else if (g_authErr) { left = "SCHLÜSSEL FALSCH"; col = C_RED; }
  else if (!g_online) { left = "OFFLINE - Getränkekasse"; col = C_RED; }
  else { left = "ONLINE"; col = C_GREEN; }
  int q;
  { Lock l; q = (int)g_queue.size(); }
  String mid;
  if (q) mid = String(q) + (q == 1 ? " Strich wartet" : " Striche warten");
  bool adminBar = (g_scr == S_ADMIN || g_scr == S_PICK || g_scr == S_BUSY || g_scr == S_WAIT || g_scr == S_FREE);
  int fl = g_freeLeft;
  bool showFree = ((g_scr == S_HOME || g_scr == S_IDLE) && g_online && fl > 0);
  String key = left + "|" + mid + "|" + (showFree ? String(fl) : String("-")) + "|" + (g_nfcOk ? "n" : "x") + "|" + (adminBar ? "a" : "h") + "|" + (int)g_scr;
  if (!force && key == g_barKey) return;
  g_barKey = key;

  lcd.fillRect(0, 0, 320, 22, C_BG);
  txt(left, 4, 11, F10, col, C_BG, DT_ML);
  lcd.setFont(&F10);
  if (q) {                                               // wartende Striche: bei Platzmangel kürzer, damit nichts überlappt
    int x0 = 4 + lcd.textWidth(left) + 12;
    int lim = showFree ? 228 - lcd.textWidth("Freibier: " + String(fl)) - 10 : (g_nfcOk ? 316 : 230);
    if (x0 + lcd.textWidth(mid) > lim) mid = String(q) + " warten";
    if (x0 + lcd.textWidth(mid) > lim) mid = String(q);
    txt(mid, x0, 11, F10, C_YELLOW, C_BG, DT_ML);
  }
  if (showFree) txt("Freibier: " + String(fl), 228, 11, F10, C_YELLOW, C_BG, DT_MR);
  if (!g_nfcOk && !g_f02Seen) txt("NFC?", 236, 11, F10, C_RED, C_BG, DT_ML);
  if (adminBar) { txt("ADMIN", 316, 11, F10, C_ORANGE, C_BG, DT_MR); button(232, 1, 40, 20, "Info", C_BTN, F10); }
}

// ---- Liste (Startseite und Admin-Auswahl) -------------------------------------
static int maxScroll() { return std::max(0, userCount() - ROWS); }

static void drawListRows() {
  Lock l;
  int n = (int)g_users.size();
  if (g_scroll > std::max(0, n - ROWS)) g_scroll = std::max(0, n - ROWS);
  for (int r = 0; r < ROWS; r++) {
    int y = LIST_Y + r * ROW_H;
    uint16_t bg = (r & 1) ? C_ROW_B : C_ROW_A;
    lcd.fillRect(0, y, LETTER_X, ROW_H, bg);
    int i = g_scroll + r;
    if (i >= n) continue;
    User& u = g_users[i];
    lcd.setClipRect(0, y, LETTER_X - 52, ROW_H);
    txt(u.name, 10, y + ROW_H / 2, F18, C_TXT, bg, DT_ML);
    lcd.clearClipRect();
    int open = u.open + pendingFor(u.id);
    txt(String(open), LETTER_X - 8, y + ROW_H / 2, F18, open ? C_ORANGE : C_DIM, bg, DT_MR);
  }
  if (n == 0) txt(g_online ? "Keine Benutzer" : "Lade Benutzer ...", 130, 110, F18, C_DIM, C_ROW_B, DT_MC);
}

static void drawLetters() {
  for (int g = 0; g < 8; g++) {
    int y = LIST_Y + g * 24;
    lcd.fillRect(LETTER_X, y, 320 - LETTER_X, 24, C_BG);
    lcd.fillRoundRect(LETTER_X + 2, y + 1, 320 - LETTER_X - 4, 22, 4, C_BTN);
    txt(LETTERS[g], LETTER_X + (320 - LETTER_X) / 2, y + 12, F14, C_TXT, C_BTN, DT_MC);
  }
}

static void drawBottomBar() {
  lcd.fillRect(0, BAR_Y, 320, 24, C_BG);
  if (g_scr == S_HOME) {
    button(4, BAR_Y, 96, 24, "Zurück", C_BTN, F14);
    txt("Namen antippen oder Chip auflegen", 108, BAR_Y + 12, F10, C_DIM, C_BG, DT_ML);
  } else {
    button(4, BAR_Y + 1, 90, 22, "Zurück", C_BTN, F14);
    const char* t = g_mode == P_STORNO ? "Storno: Benutzer wählen"
                  : g_mode == P_ASSIGN ? "Chip zuweisen: Benutzer wählen"
                                       : "Offene Striche";
    txt(t, 106, BAR_Y + 12, F14, C_ORANGE, C_BG, DT_ML);
  }
}

static void drawList() {
  drawListRows();
  drawLetters();
  drawBottomBar();
}

static void jumpToGroup(int g) {
  Lock l;
  for (size_t i = 0; i < g_users.size(); i++) {
    if (groupOf(g_users[i].key.length() ? g_users[i].key[0] : 'a') >= g) {
      g_scroll = std::min((int)i, std::max(0, (int)g_users.size() - ROWS));
      return;
    }
  }
  g_scroll = std::max(0, (int)g_users.size() - ROWS);
}

// ---- Bildschirme ----------------------------------------------------------------
// Millisekunden seit einem früheren Zeitpunkt, nie negativ (auch wenn der Zeitpunkt in dieser Runde erst gesetzt wurde)
static uint32_t since(uint32_t t) { int32_t d = (int32_t)(millis() - t); return d < 0 ? 0 : (uint32_t)d; }
// Letzten Strich zurücknehmen (30 s nach dem Buchen, ohne PIN)
#define UNDO_MS 30000
static String g_undoCid;
static uint16_t g_undoUser = 0;
static uint32_t g_undoAt = 0;                       // 0 = nichts zum Zurücknehmen
static bool undoActive() { return g_undoAt != 0 && since(g_undoAt) < UNDO_MS; }
static String userName(uint16_t id);
static void startJob(JobType t, uint16_t user, const String& uid, int n);
static volatile bool g_touchReset = true;   // nach jedem Bildschirmwechsel: Finger erst loslassen lassen
static void setScreen(Screen s) {
  if (s != S_NFCTEST) g_nfcTest = false;
  g_touchReset = true;
  g_scr = s;
  g_scrSince = millis();
  g_lastAct = g_scrSince;
}

// Startbildschirm: Plopp-Flasche, Hinweis, Admin-Knopf
static void drawBottle(int cx, int top) {
  const uint16_t GL = RGB(168, 100, 24), GL2 = RGB(214, 150, 56), CAP = RGB(232, 192, 64), LAB = RGB(240, 232, 208), INK = RGB(150, 40, 24);
  lcd.fillRoundRect(cx - 8, top + 8, 16, 34, 4, GL);                                   // Hals
  lcd.fillTriangle(cx - 8, top + 36, cx + 8, top + 36, cx + 29, top + 64, GL);         // Schulter
  lcd.fillTriangle(cx - 8, top + 36, cx - 29, top + 64, cx + 29, top + 64, GL);
  lcd.fillRoundRect(cx - 29, top + 58, 58, 68, 10, GL);                                // Körper
  lcd.fillRoundRect(cx - 5, top + 12, 3, 24, 1, GL2);                                  // Glanz Hals
  lcd.fillRoundRect(cx - 25, top + 68, 4, 48, 2, GL2);                                 // Glanz Körper
  lcd.fillRoundRect(cx - 10, top, 20, 11, 3, CAP);                                     // Kronkorken
  lcd.fillRoundRect(cx - 26, top + 80, 52, 30, 3, LAB);                                // Etikett
  txt("PLOPP", cx, top + 95, F10, INK, LAB, DT_MC);
}

// Startbildschirm: links/rechts Flasche und QR-Code (Seite wechselt regelmäßig), unten Hinweis und Admin-Knopf
static int homeFlip() { return (g_swapMs > 0) ? (int)((millis() / g_swapMs) & 1) : 0; }
static String qrUrlNow() { return getQrUrl(); }
static bool homeHasQr() { return g_qrOn && qrUrlNow().length() > 0; }
static int g_homeFlip = 0;
static bool g_homeUndo = false;
static void drawHome() {
  lcd.fillScreen(C_BG);
  drawStatusBar(true);
  if (g_maint) {                                          // Wartungsmodus: keine Buchungen, nur der Admin-Zugang
    lcd.fillRoundRect(16, 40, 288, 104, 10, C_ORANGE);
    txt("WARTUNG", 160, 76, F24, TFT_BLACK, C_ORANGE, DT_MC);
    txt("Keine Buchungen möglich", 160, 112, F18, TFT_BLACK, C_ORANGE, DT_MC);
    lcd.fillRect(0, 160, 320, 2, C_DIM);
    txt("Bitte die Getränkekasse", 115, 183, F14, C_TXT, C_BG, DT_MC);
    txt("am Handy benutzen", 115, 205, F14, C_TXT, C_BG, DT_MC);
    button(238, 170, 76, 56, "Admin", C_BTN, F18);
    return;
  }
  String url = qrUrlNow();
  bool qr = g_qrOn && url.length() > 0;
  g_homeFlip = homeFlip();
  if (qr) {
    int bottleX = g_homeFlip ? 240 : 80, qrX = g_homeFlip ? 80 : 240;
    drawBottle(bottleX, 28);
    lcd.qrcode(url.c_str(), qrX - 63, 28, 126, 1);   // 126 px inkl. weißem Rand; Version wächst nach Bedarf
  } else {
    drawBottle(160, 28);
  }
  lcd.fillRect(0, 160, 320, 2, C_DIM);                   // Trennlinie zwischen Flasche/QR und Hinweis
  // Hinweistext mittig im Bereich links vom Admin-Knopf (x 0..230); wird zu breit -> kleinere Schrift
  lcd.setFont(&F18);
  const lgfx::U8g2font& hf = (lcd.textWidth("oder manuell buchen") > 218) ? F14 : F18;
  g_homeUndo = undoActive();
  if (g_homeUndo) {                                       // kurz nach dem Buchen: Hinweis durch Rückgängig-Knopf ersetzen
    lcd.fillRoundRect(6, 168, 224, 58, 6, C_RED);
    txt("+1 zurücknehmen", 118, 187, F18, C_TXT, C_RED, DT_MC);
    lcd.setClipRect(10, 168, 216, 58);
    txt(userName(g_undoUser), 118, 211, F14, C_TXT, C_RED, DT_MC);
    lcd.clearClipRect();
  } else {
    txt("Bitte Chip auflegen", 115, 183, hf, C_TXT, C_BG, DT_MC);
    txt("oder manuell buchen", 115, 211, hf, C_TXT, C_BG, DT_MC);
  }
  button(238, 170, 76, 56, "Admin", C_BTN, F18);
}

// Namensliste zum manuellen Buchen
static void drawListHome() {
  lcd.fillScreen(C_BG);
  drawStatusBar(true);
  drawList();
}


// Bildschirmschoner im abgedunkelten Zustand: schwarzer Hintergrund, kleine Plopp-Flaschen fallen herunter.
// So bleiben keine festen Bildelemente (Menü, QR-Code) stehen (Nachbilder). Antippen oder ein Chip weckt das Terminal.
#define SAV_N 7          // Anzahl Flaschen
#define SAV_W 18         // Breite der Flasche
#define SAV_H 36         // Höhe der Flasche
#define SAV_TRAIL 6      // schwarze Zeilen über der Flasche (löschen die Spur, größer als die größte Fallgeschwindigkeit)
static lgfx::LGFX_Sprite *g_savSpr = nullptr;
static int16_t g_savX[SAV_N], g_savY[SAV_N]; static uint8_t g_savV[SAV_N];
static uint32_t g_savLast = 0;
static void savReset(int i, bool first) {
  g_savX[i] = (int16_t)(esp_random() % (320 - SAV_W));
  g_savY[i] = first ? -(int16_t)(esp_random() % 240) : -(int16_t)(SAV_H + SAV_TRAIL + esp_random() % 60);
  g_savV[i] = 2 + esp_random() % 4;                       // 2 bis 5 Pixel je Bild
}
static void saverStart() {
  lcd.fillScreen(TFT_BLACK);
  if (!g_savSpr) g_savSpr = new lgfx::LGFX_Sprite(&lcd);
  g_savSpr->setColorDepth(16);
  if (!g_savSpr->createSprite(SAV_W, SAV_H + SAV_TRAIL)) { delete g_savSpr; g_savSpr = nullptr; return; }
  const uint16_t GL = RGB(168, 100, 24), GL2 = RGB(214, 150, 56), CAP = RGB(232, 192, 64), LAB = RGB(240, 232, 208), INK = RGB(150, 40, 24);
  g_savSpr->fillSprite(TFT_BLACK);
  const int o = SAV_TRAIL;                                // Flasche beginnt unter der schwarzen Spur
  g_savSpr->fillRoundRect(6, o + 3, 6, 11, 2, GL);        // Hals
  g_savSpr->fillTriangle(6, o + 12, 12, o + 12, 17, o + 20, GL);
  g_savSpr->fillTriangle(6, o + 12, 0, o + 20, 17, o + 20, GL);
  g_savSpr->fillRoundRect(0, o + 18, 18, 18, 3, GL);      // Körper
  g_savSpr->fillRect(2, o + 21, 2, 11, GL2);              // Glanz
  g_savSpr->fillRoundRect(5, o, 8, 5, 1, CAP);            // Kronkorken
  g_savSpr->fillRect(5, o + 23, 11, 8, LAB);              // Etikett
  g_savSpr->fillRect(7, o + 26, 7, 2, INK);
  for (int i = 0; i < SAV_N; i++) savReset(i, true);
  g_savLast = 0;
}
static void saverStop() {
  if (g_savSpr) { g_savSpr->deleteSprite(); delete g_savSpr; g_savSpr = nullptr; }
}
static void saverTick() {
  if (!g_savSpr) return;
  if (millis() - g_savLast < 33) return;                  // etwa 30 Bilder je Sekunde
  g_savLast = millis();
  for (int i = 0; i < SAV_N; i++) {
    g_savY[i] += g_savV[i];
    if (g_savY[i] > 240) { savReset(i, false); continue; }
    g_savSpr->pushSprite(g_savX[i], g_savY[i] - SAV_TRAIL);
  }
}

static void gotoHome() {
  g_mode = P_BOOK;
  g_adminId = 0;
  g_adminMode = false;
  g_pin = "";
  setScreen(S_IDLE);      // Startbildschirm (Flasche); die Namensliste ist S_HOME
  drawHome();
}

static void gotoList() {
  g_mode = P_BOOK;
  g_scroll = 0;
  setScreen(S_HOME);
  drawListHome();
}

static void gotoPick(PickMode m) {
  g_mode = m;
  g_scroll = 0;
  setScreen(S_PICK);
  lcd.fillScreen(C_BG);
  drawStatusBar(true);
  drawList();
}

static String userName(uint16_t id) {
  Lock l;
  int i = idxById(id);
  return i >= 0 ? g_users[i].name : String("?");
}
static int userOpen(uint16_t id) {
  Lock l;
  int i = idxById(id);
  return i >= 0 ? g_users[i].open + pendingFor(id) : 0;
}

static void drawConfirm() {
  lcd.fillScreen(C_BG);
  drawStatusBar(true);
  txt(userName(g_selUser), 160, 52, F24, C_TXT, C_BG, DT_MC);
  txt("Offene Striche: " + String(userOpen(g_selUser)), 160, 88, F18, C_DIM, C_BG, DT_MC);
  if (g_mode == P_BOOK) button(20, 112, 280, 70, "+1 Bier", C_GREEN, F24);
  else if (g_mode == P_STORNO) button(20, 112, 280, 70, "Letzten Strich stornieren", C_RED, F18);
  button(20, 192, 120, 40, "Zurück", C_BTN, F18);
}

static void showMsg(const String& a, const String& b, uint16_t col, uint32_t ms, Screen next) {
  if (col == C_RED) sndEvt(1);
  g_msgChip = false;
  g_msg1 = a; g_msg2 = b; g_msgCol = col; g_msgUntil = millis() + ms; g_msgNext = next;
  setScreen(S_MSG);
  lcd.fillScreen(col);
  txt(a, 160, 90, F24, C_TXT, col, DT_MC);
  txt(b, 160, 140, F18, C_TXT, col, DT_MC);
  txt("antippen = weiter", 160, 220, F10, C_TXT, col, DT_MC);
}

static void gotoWifi();
static void leaveMsg() {
  if (g_msgNext == S_ADMIN) {
    gotoAdmin();
  } else if (g_msgNext == S_FREE) {
    gotoFree();
  } else if (g_msgNext == S_PIN) {
    gotoPin();
  } else if (g_msgNext == S_WSCAN) {
    gotoWifi();
  } else {
    gotoHome();
  }
}

// Strich-Ergebnis
static void drawResult(bool full) {
  int open = userOpen(g_resUser);
  bool confirmed;
  { Lock l; confirmed = true; for (auto& b : g_queue) if (b.cid == g_resCid) confirmed = false; }
  int state = confirmed ? 1 : (g_online ? 0 : 2);
  bool isFree;
  { Lock l; isFree = confirmed && g_freeCid == g_resCid; }
  if (!full && open == g_resShown && state == g_resState && isFree == g_resFree) return;
  g_resShown = open;
  g_resState = state;
  g_resFree = isFree;
  lcd.fillScreen(isFree ? C_BLUE : C_DKGREEN);
  uint16_t bg = isFree ? C_BLUE : C_DKGREEN;
  txt(isFree ? "+1 Freibier" : "+1 Strich", 160, 50, F24, C_TXT, bg, DT_MC, 2.0f);
  txt(userName(g_resUser), 160, 112, F24, C_TXT, bg, DT_MC);
  String line = "Offene Striche: " + String(open);
  if (state == 0) line += " ...";
  txt(line, 160, 156, F24, C_TXT, bg, DT_MC);
  if (state == 2) {
    lcd.fillRect(0, 214, 320, 26, C_ORANGE);
    txt("OFFLINE: wird später gebucht", 160, 227, F14, RGB(20, 20, 20), C_ORANGE, DT_MC);
  }
  if (undoActive()) button(80, 174, 160, 36, "Rückgängig", C_RED, F18);
}

static void bookFor(uint16_t user, char src) {
  if (g_maint) { showMsg("Wartungsmodus", "Keine Buchung möglich", C_ORANGE, 2500, S_IDLE); return; }
  String cid;
  if (!addBooking(user, src, cid)) {
    showMsg("Speicher voll", "Bitte Admin informieren", C_RED, 4000, S_HOME);
    return;
  }
  g_resUser = user;
  g_resCid = cid;
  g_undoCid = cid; g_undoUser = user; g_undoAt = millis() | 1;
  sndEvt(0);
  g_resStart = millis();
  g_resShown = -1;
  g_resState = -1;
  g_resFree = false;
  setScreen(S_RESULT);
  drawResult(true);
}

static void doUndo() {
  uint16_t u = g_undoUser;
  String cid = g_undoCid;
  g_undoAt = 0;
  bool local = false;
  {
    Lock l;
    bool inFlight = false;
    for (auto& f : g_flight) if (f == cid) inFlight = true;
    if (!inFlight)   // wird der Strich gerade gesendet, nicht streichen: der Server hat ihn dann vielleicht schon, die Rücknahme läuft dann über den Server
      for (auto it = g_queue.begin(); it != g_queue.end(); ++it) if (it->cid == cid) { g_queue.erase(it); queueSaveLocked(); g_rev++; local = true; break; }
  }
  if (local) { sndEvt(2); showMsg("Zurückgenommen", userName(u) + ": " + String(userOpen(u)) + " offen", C_DKGREEN, 2500, S_HOME); return; }   // noch nicht gesendet: einfach streichen
  startJob(J_UNDO, u, cid, 0);                                                                                                          // schon gesendet: Server storniert
}

// ---- Admin ----------------------------------------------------------------------
struct AdminItem { const char* label; uint8_t act; uint16_t col; uint8_t half; };   // half: 0 ganze Zeile, 1 linke Hälfte, 2 rechte Hälfte (gleiche Zeile)
enum { A_SELF = 1, A_STORNO, A_FREE, A_VIEW, A_ASSIGN, A_NFC, A_WIFI, A_EXIT, A_MAINT };
static AdminItem g_items[9];
static int g_itemCnt = 0;
static int g_itX[9], g_itY[9], g_itW[9], g_itH[9];
static void adminLayout() {
  int rows = 0;
  for (int i = 0; i < g_itemCnt; i++) if (g_items[i].half != 2) rows++;
  int pitch = rows > 6 ? 30 : 36, row = -1;
  for (int i = 0; i < g_itemCnt; i++) {
    if (g_items[i].half != 2) row++;
    g_itY[i] = 26 + row * pitch; g_itH[i] = pitch - 4;
    g_itX[i] = g_items[i].half == 2 ? 164 : 8;
    g_itW[i] = g_items[i].half == 0 ? 304 : 148;
  }
}

void gotoAdmin() {
  g_itemCnt = 0;
  if (g_adminViaChip && !g_maint) g_items[g_itemCnt++] = {"Eigenes Bier +1", A_SELF, C_GREEN, 0};
  g_items[g_itemCnt++] = {"Strich stornieren", A_STORNO, C_RED, 0};
  g_items[g_itemCnt++] = {"Freibier verwalten", A_FREE, C_BLUE, 0};
  g_items[g_itemCnt++] = {"Offene Striche ansehen", A_VIEW, C_BTN, 0};
  g_items[g_itemCnt++] = {"NFC-Chip zuweisen", A_ASSIGN, C_BTN, 0};
  g_items[g_itemCnt++] = {"NFC-Test", A_NFC, C_BTN, 1};
  g_items[g_itemCnt++] = {"WLAN ändern", A_WIFI, C_BTN, 2};
  g_items[g_itemCnt++] = {g_maint ? "Wartung: AUS" : "Wartung: AN", A_MAINT, g_maint ? C_ORANGE : C_BTN, 1};
  g_items[g_itemCnt++] = {"Admin beenden", A_EXIT, C_BTN, 2};
  adminLayout();
  setScreen(S_ADMIN);
  lcd.fillScreen(C_BG);
  drawStatusBar(true);
  for (int i = 0; i < g_itemCnt; i++) button(g_itX[i], g_itY[i], g_itW[i], g_itH[i], g_items[i].label, g_items[i].col, F18);
}

// ---- NFC-Test ---------------------------------------------------------------------
static String g_ntKey;
static uint32_t g_ntReads = 0xFFFFFFFF;

static void drawNfcChipLine(const NfcDiag& d) {
  if (!g_nfcOk) {                          // Bereich gehört dann den Rohdaten (siehe drawNfcTest)
    if (d.live.startsWith("F02")) {        // Kombimodul F02DC: zuletzt empfangene Rohbytes zeigen
      lcd.fillRect(0, 140, 320, 48, C_BG);
      txt(d.live.substring(0, 46), 4, 150, F10, C_GREEN, C_BG, DT_ML);
      txt(d.live.substring(46, 92), 4, 166, F10, C_GREEN, C_BG, DT_ML);
    }
    return;
  }
  lcd.fillRect(0, 150, 320, 36, C_BG);
  if (d.reads == 0) { txt("Chip auflegen ...", 8, 164, F18, C_DIM, C_BG, DT_ML); txt(d.live, 8, 182, F10, C_DIM, C_BG, DT_ML); return; }
  bool fresh = millis() - d.uidAt < 1500;
  txt(d.uid, 8, 160, F18, fresh ? C_GREEN : C_TXT, C_BG, DT_ML);
  txt(String(d.reads) + "x gelesen" + (fresh ? "  (jetzt)" : ""), 8, 180, F10, C_DIM, C_BG, DT_ML);
}

static void drawNfcTest(bool full) {
  NfcDiag d;
  { Lock l; d = g_nd; }
  String key = String(d.probed ? "1" : "0") + "|" + d.pullSda + "|" + d.pullScl + "|" + d.found + "|" + d.foundSwap + "|" + d.fw + "|" + (g_nfcOk ? "1" : "0");
  if (full || key != g_ntKey) {
    g_ntKey = key;
    lcd.fillScreen(C_BG);
    txt("NFC-Test", 8, 11, F18, C_ORANGE, C_BG, DT_ML);
    int y = 36;
    auto line = [&](const String& a, uint16_t c) { txt(a, 8, y, F14, c, C_BG, DT_ML); y += 20; };
    if (!d.probed) {
      line("Prüfe Leitungen ...", C_DIM);
    } else {
      line(String("Pull-up SDA (IO27): ") + (d.pullSda ? "ja" : "NEIN"), d.pullSda ? C_GREEN : C_RED);
      line(String("Pull-up SCL (IO22): ") + (d.pullScl ? "ja" : "NEIN"), d.pullScl ? C_GREEN : C_RED);
      line("I2C-Adressen: " + (d.found.length() ? d.found : String("keine")), d.found.length() ? C_GREEN : C_RED);
      line(g_nfcOk ? d.fw + " bereit" : String("NFC-Chip: keine Antwort"), g_nfcOk ? C_GREEN : C_RED);
      y += 2;
      const char* h1 = ""; const char* h2 = "";
      if (g_nfcOk) { }
      else if (!d.pullSda || !d.pullScl) { h1 = "Modul ohne Strom oder Kabel lose:"; h2 = "VCC=3V3, GND, SDA=IO27, SCL=IO22"; }
      else if (!d.found.length() && d.foundSwap.length()) { h1 = "SDA und SCL sind vertauscht!"; h2 = "SDA muss an IO27, SCL an IO22"; }
      else if (d.found.indexOf("0x28") >= 0 || d.found.indexOf("0x29") >= 0 || d.found.indexOf("0x2A") >= 0 || d.found.indexOf("0x2B") >= 0) { h1 = "Modul antwortet, Chip aber unklar."; h2 = "Rohdaten unten bitte fotografieren"; }
      else if (!d.found.length()) { h1 = "Keine Antwort: Schalter am Modul"; h2 = "auf I2C stellen (SEL0=1, SEL1=0)"; }
      else if (!g_nfcOk) { h1 = "Gerät da, aber kein MFRC522."; h2 = "Neu prüfen oder Modul tauschen"; }
      if (h1[0]) { txt(h1, 8, y, F14, C_ORANGE, C_BG, DT_ML); txt(h2, 8, y + 18, F14, C_ORANGE, C_BG, DT_ML); }
      if (d.raw1.length()) { txt(d.raw1, 8, 160, F10, C_DIM, C_BG, DT_ML); txt(d.raw2, 8, 176, F10, C_DIM, C_BG, DT_ML); }
    }
    button(8, 192, 150, 40, "Neu prüfen", C_BTN, F18);
    button(170, 192, 142, 40, "Zurück", C_BTN, F18);
    g_ntReads = 0xFFFFFFFF;
  }
  uint32_t ntk = d.reads + (millis() - d.uidAt < 1500 ? 1000000 : 0) + d.liveN * 7919u;
  if (g_ntReads != ntk) {
    g_ntReads = ntk;
    drawNfcChipLine(d);
  }
}

static void gotoNfcTest() {
  setScreen(S_NFCTEST);
  { Lock l; g_nd = NfcDiag(); }
  g_nfcProbeReq = true;
  g_nfcTest = true;
  g_ntKey = "";
  drawNfcTest(true);
}

static void drawInfo() {
  lcd.fillScreen(C_BG);
  drawStatusBar(true);
  int y = 34;
  // Zu lange Zeilen werden kleiner gesetzt, damit nichts über den Rand läuft
  auto line = [&](const String& a, uint16_t c = C_TXT) {
    lcd.setFont(&F14);
    bool small = lcd.textWidth(a) > 304;
    txt(a, 8, y, small ? F10 : F14, c, C_BG, DT_ML);
    y += small ? 18 : 22;
  };
  line("Terminal " + g_cfg.name);
  line(String("Firmware ") + FW_VERSION);
  if (WiFi.status() == WL_CONNECTED) {
    line("Web: http://" + WiFi.localIP().toString());
    line("oder http://plopp-" + g_cfg.name + ".local");
  } else line("Kein WLAN verbunden", C_RED);
  if (g_apOn) {
    line("Setup-WLAN: Plopp-Terminal-Setup", C_ORANGE);
    line("Passwort: " + g_apPw + " (= Web-Code)", C_ORANGE);
    line("Web: http://192.168.4.1", C_ORANGE);
  }
  { Lock l; line("Wartende Striche: " + String((int)g_queue.size())); }
  txt("antippen = zurück", 160, 226, F10, C_DIM, C_BG, DT_MC);
}
static void gotoInfo() { setScreen(S_INFO); drawInfo(); }

// ---- WLAN wechseln (Admin): Suche, Passwort-Tastatur, Verbindungstest ----------------------
struct WNet { String ssid; int rssi; bool enc; };
static std::vector<WNet> g_wn;
static int g_wnTop = 0;                 // erste sichtbare Zeile der Liste
static bool g_wnScanning = false;
static uint32_t g_wnScanAt = 0;
static String g_wSsid, g_wPw, g_wOldSsid, g_wOldPw;
static bool g_wEnc = true, g_wShow = false, g_wShift = false, g_wSym = false, g_wSym2 = false, g_wSeenDown = false;
static uint32_t g_wConnAt = 0;
#define WL_ROWS 5
#define WL_ROW_H 32
#define WL_Y0 26

static void drawWifiList() {
  lcd.fillScreen(C_BG);
  txt("WLAN wählen", 8, 11, F18, C_ORANGE, C_BG, DT_ML);
  if (g_wnScanning) { txt("Suche WLANs ...", 160, 120, F18, C_DIM, C_BG, DT_MC); }
  else if (g_wn.empty()) { txt("Kein WLAN gefunden", 160, 110, F18, C_RED, C_BG, DT_MC); txt("Neu suchen antippen", 160, 140, F14, C_DIM, C_BG, DT_MC); }
  else {
    for (int i = 0; i < WL_ROWS; i++) {
      int k = g_wnTop + i;
      if (k >= (int)g_wn.size()) break;
      const WNet& n = g_wn[k];
      int y = WL_Y0 + i * WL_ROW_H;
      bool cur = (n.ssid == g_cfg.ssid) && WiFi.status() == WL_CONNECTED;
      uint16_t col = cur ? C_DKGREEN : C_BTN;
      lcd.fillRoundRect(4, y, 312, WL_ROW_H - 3, 6, col);
      lcd.setFont(&F14);
      String s = n.ssid;
      while (s.length() > 3 && lcd.textWidth(s) > 190) s.remove(s.length() - 1);
      txt(s, 12, y + (WL_ROW_H - 3) / 2, F14, C_TXT, col, DT_ML);
      txt(n.enc ? "Passwort" : "offen", 252, y + (WL_ROW_H - 3) / 2, F10, n.enc ? C_TXT : C_ORANGE, col, DT_MR);
      int bars = n.rssi > -55 ? 4 : n.rssi > -67 ? 3 : n.rssi > -77 ? 2 : 1;
      for (int b = 0; b < 4; b++) {
        int h = 4 + b * 4;
        lcd.fillRect(262 + b * 11, y + 24 - h, 8, h, b < bars ? C_TXT : RGB(90, 90, 90));
      }
    }
    int pages = ((int)g_wn.size() + WL_ROWS - 1) / WL_ROWS;
    txt(String(g_wnTop / WL_ROWS + 1) + "/" + String(pages), 316, 11, F14, C_DIM, C_BG, DT_MR);
  }
  button(4, 196, 84, 40, "Zurück", C_BTN, F14);
  button(92, 196, 104, 40, "Neu suchen", C_BTN, F14);
  button(200, 196, 56, 40, "", C_BTN, F18);
  lcd.fillTriangle(228, 207, 214, 225, 242, 225, C_TXT);      // hoch
  button(260, 196, 56, 40, "", C_BTN, F18);
  lcd.fillTriangle(288, 225, 274, 207, 302, 207, C_TXT);      // runter
}

static uint8_t g_wnTry = 0;             // automatische Wiederholungen, falls die Suche nichts liefert
static void wifiScanStart() {
  g_wn.clear(); g_wnTop = 0; g_wnScanning = true; g_wnScanAt = millis();
  WiFi.scanDelete();
  if (WiFi.getMode() == WIFI_AP) WiFi.mode(WIFI_AP_STA);
  // Solange das Terminal noch versucht, sich mit dem (nicht erreichbaren) WLAN zu verbinden, ist das Funkmodul belegt und
  // die Suche scheitert oder liefert nichts. Deshalb die Verbindungsversuche für die Dauer der Suche anhalten.
  if (WiFi.status() != WL_CONNECTED) { WiFi.setAutoReconnect(false); WiFi.disconnect(false, false); delay(400); }
  WiFi.scanNetworks(true, false, false, 360);                    // im Hintergrund, die Anzeige bleibt bedienbar
}
static void gotoWifi() {
  g_wnTry = 0;
  setScreen(S_WSCAN);
  wifiScanStart();
  drawWifiList();
}
static void wifiScanPoll() {
  if (!g_wnScanning) return;
  int n = WiFi.scanComplete();
  if (n == WIFI_SCAN_RUNNING && since(g_wnScanAt) < 15000) return;
  if (n <= 0 && g_wnTry < 6) { g_wnTry++; wifiScanStart(); return; }   // gescheitert oder leer: still neu suchen (Anzeige bleibt "Suche WLANs ...")
  WiFi.setAutoReconnect(true);                                         // Verbindungsversuche zum gespeicherten WLAN wieder erlauben
  if (WiFi.status() != WL_CONNECTED && g_cfg.ssid.length()) WiFi.begin(g_cfg.ssid.c_str(), g_cfg.pass.c_str());
  g_wn.clear();
  for (int i = 0; i < n; i++) {
    String s = WiFi.SSID(i);
    if (!s.length()) continue;                                   // versteckte Netze lassen sich so nicht wählen
    bool dup = false;
    for (auto& e : g_wn) if (e.ssid == s) { dup = true; if (WiFi.RSSI(i) > e.rssi) e.rssi = WiFi.RSSI(i); }
    if (!dup) g_wn.push_back({s, WiFi.RSSI(i), WiFi.encryptionType(i) != WIFI_AUTH_OPEN});
  }
  std::sort(g_wn.begin(), g_wn.end(), [](const WNet& a, const WNet& b) { return a.rssi > b.rssi; });
  WiFi.scanDelete();
  g_wnScanning = false;
  drawWifiList();
}

// Tastatur
static const char* const KB_LOW[4] = {"1234567890", "qwertyuiop", "asdfghjkl", "zxcvbnm"};
static const char* const KB_UP[4]  = {"1234567890", "QWERTYUIOP", "ASDFGHJKL", "ZXCVBNM"};
static const char* const KB_S1[4]  = {"1234567890", "!@#$%^&*()", "-_=+;:'\"/", ".,?\\|~`"};
static const char* const KB_S2[4]  = {"1234567890", "[]{}<>()`~", "\\|/;:,?'\"", "-_=+!@#"};
enum { KB_NONE = 0, KB_SHIFT = -1, KB_BACK = -2, KB_MODE = -3, KB_SHOW = -4, KB_CANCEL = -5, KB_OK = -6 };
#define KB_Y0 52
#define KB_PITCH 36
#define KB_H 34
#define KB_BOT_Y 196
static const char* const* kbRows() { return g_wSym ? (g_wSym2 ? KB_S2 : KB_S1) : (g_wShift ? KB_UP : KB_LOW); }
// Lage einer Taste in Reihe r (0..3) an Stelle i: x und Breite
static void kbGeom(int r, int i, int& x, int& w) {
  if (r == 2) { x = 16 + i * 32; w = 32; }
  else if (r == 3) { x = 46 + i * 32; w = 32; }
  else { x = i * 32; w = 32; }
}
static int kbHit(int px, int py) {
  if (py >= KB_BOT_Y && py < KB_BOT_Y + KB_H) {
    if (px < 57) return KB_MODE;
    if (px < 167) return ' ';
    if (px < 219) return KB_SHOW;
    if (px < 269) return KB_CANCEL;
    return KB_OK;
  }
  for (int r = 0; r < 4; r++) {
    int y = KB_Y0 + r * KB_PITCH;
    if (py < y || py >= y + KB_H) continue;
    if (r == 3) {
      if (px < 45) return KB_SHIFT;
      if (px >= 272) return KB_BACK;
    }
    const char* row = kbRows()[r];
    int n = (int)strlen(row);
    for (int i = 0; i < n; i++) { int x, w; kbGeom(r, i, x, w); if (px >= x && px < x + w) return (uint8_t)row[i]; }
    return KB_NONE;
  }
  return KB_NONE;
}
static void drawPwField() {
  lcd.fillRoundRect(4, 24, 312, 26, 5, RGB(30, 30, 30));
  lcd.drawRoundRect(4, 24, 312, 26, 5, C_DIM);
  String s = g_wShow ? g_wPw : String();
  if (!g_wShow) for (size_t i = 0; i < g_wPw.length(); i++) s += '*';
  lcd.setFont(&F14);
  bool cut = false;
  while (s.length() > 1 && lcd.textWidth(s) > 292) { s.remove(0, 1); cut = true; }
  txt((cut ? String("<") : String()) + s, 10, 37, F14, C_TXT, RGB(30, 30, 30), DT_ML);
  if (!g_wPw.length()) txt("Passwort eingeben", 10, 37, F14, C_DIM, RGB(30, 30, 30), DT_ML);
}
static void drawKeyboard() {
  lcd.fillRect(0, KB_Y0 - 2, 320, 240 - (KB_Y0 - 2), C_BG);
  const char* const* rows = kbRows();
  for (int r = 0; r < 4; r++) {
    int n = (int)strlen(rows[r]);
    for (int i = 0; i < n; i++) {
      int x, w; kbGeom(r, i, x, w);
      char c[2] = {rows[r][i], 0};
      button(x + 1, KB_Y0 + r * KB_PITCH, w - 2, KB_H, c, C_BTN, F18);
    }
  }
  button(1, KB_Y0 + 3 * KB_PITCH, 43, KB_H, g_wSym ? (g_wSym2 ? "2/2" : "1/2") : (g_wShift ? "ABC" : "abc"), g_wShift && !g_wSym ? C_BLUE : C_BTN, F14);
  button(273, KB_Y0 + 3 * KB_PITCH, 46, KB_H, "<-", C_BTN, F18);
  button(1, KB_BOT_Y, 55, KB_H, g_wSym ? "abc" : "?123", C_BTN, F14);
  button(59, KB_BOT_Y, 107, KB_H, "Leerzeichen", C_BTN, F14);
  button(169, KB_BOT_Y, 49, KB_H, g_wShow ? "Hide" : "Zeig", C_BTN, F14);
  button(221, KB_BOT_Y, 47, KB_H, "Abbr", C_RED, F14);
  button(271, KB_BOT_Y, 48, KB_H, "OK", C_DKGREEN, F14);
}
static void drawWifiPw() {
  lcd.fillScreen(C_BG);
  lcd.setFont(&F14);
  String s = g_wSsid;
  while (s.length() > 3 && lcd.textWidth(s) > 250) s.remove(s.length() - 1);
  txt("WLAN: " + s, 8, 11, F14, C_ORANGE, C_BG, DT_ML);
  drawPwField();
  drawKeyboard();
}
static void gotoWifiPw() {
  setScreen(S_WPW);
  g_wPw = ""; g_wShow = false; g_wShift = false; g_wSym = false; g_wSym2 = false;
  drawWifiPw();
}

static void drawWifiConn() {
  lcd.fillScreen(C_BG);
  txt("Verbinde mit", 160, 64, F18, C_DIM, C_BG, DT_MC);
  lcd.setFont(&F24);
  String s = g_wSsid;
  while (s.length() > 3 && lcd.textWidth(s) > 300) s.remove(s.length() - 1);
  txt(s, 160, 104, F24, C_TXT, C_BG, DT_MC);
  txt("Das Terminal startet neu und testet", 160, 150, F14, C_DIM, C_BG, DT_MC);
  txt("das WLAN (bis zu 40 Sekunden)", 160, 170, F14, C_DIM, C_BG, DT_MC);
}
static void wifiConnectStart() {
  // Live umschalten war unzuverlässig (das Funkmodul hängt noch im Verbindungsversuch zum alten WLAN). Deshalb: neues WLAN
  // vormerken und neu starten. Der Start verbindet sofort mit dem neuen WLAN; klappt das nicht, gilt nach 40 s wieder das alte.
  setScreen(S_WCONN);
  drawWifiConn();
  wifiTryAndRestart(g_wSsid, g_wEnc ? g_wPw : String());
}

static void gotoFree() {
  setScreen(S_FREE);
  lcd.fillScreen(C_BG);
  drawStatusBar(true);
  txt("Freibier-Bestand: " + String(g_freeLeft) + " von " + String(g_freeTotal), 160, 42, F18, C_TXT, C_BG, DT_MC);
  txt("Aufstocken um:", 160, 68, F14, C_DIM, C_BG, DT_MC);
  const char* L[4] = {"+1", "+5", "+10", "+20"};
  for (int i = 0; i < 4; i++) button(8 + i * 78, 82, 70, 50, L[i], C_BLUE, F24);
  button(8, 144, 304, 36, "Freibier beenden (Bestand 0)", C_RED, F14);
  button(8, 190, 120, 40, "Zurück", C_BTN, F18);
}

static void enterAdmin(bool viaChip, uint16_t id) {
  g_adminViaChip = viaChip;
  g_adminId = id;
  g_adminMode = true;
  gotoAdmin();
}

static void startJob(JobType t, uint16_t user, const String& uid, int n = 0) {
  g_jobN = n;
  g_jobType = t; g_jobUser = user; g_jobBy = g_adminId; g_jobUid = uid;
  g_jobState = 1;
  setScreen(S_BUSY);
  lcd.fillScreen(C_BG);
  drawStatusBar(true);
  txt("Bitte warten ...", 160, 120, F24, C_TXT, C_BG, DT_MC);
}

static void finishJob() {
  g_jobState = 0;
  String name = userName(g_jobUser);
  if (g_jobOk) {
    if (g_jobType == J_UNDO) { sndEvt(2); showMsg("Zurückgenommen", g_jobOpen < 0 ? name : name + ": " + String(g_jobOpen) + " offen", C_DKGREEN, 2500, S_HOME); }
    else if (g_jobType == J_STORNO) showMsg("Storniert", name + ": " + String(g_jobOpen) + " offen", C_DKGREEN, 3000, S_ADMIN);
    else if (g_jobType == J_FREEADD) showMsg(g_jobN ? "Freibier +" + String(g_jobN) : String("Freibier beendet"), "Bestand: " + String(g_freeLeft), C_DKGREEN, 2500, S_FREE);
    else showMsg("Chip zugewiesen", name, C_DKGREEN, 3000, S_ADMIN);
    return;
  }
  String why;
  if (g_jobErr == "offline") why = "Nur online möglich";
  else if (g_jobErr == "none") why = "Kein Strich vorhanden";
  else if (g_jobErr == "late") why = "Zu spät - bitte Admin fragen";
  else if (g_jobErr == "taken") why = "Chip gehört " + g_jobOther;
  else why = "Fehler: " + g_jobErr;
  showMsg("Nicht ausgeführt", why, C_RED, 4000, g_jobType == J_FREEADD ? S_FREE : (g_jobType == J_UNDO ? S_HOME : S_ADMIN));
}

// ---- PIN --------------------------------------------------------------------------
static const char* PINKEYS[12] = {"1", "2", "3", "4", "5", "6", "7", "8", "9", "<", "0", "OK"};
#define PIN_X 70
#define PIN_Y 84
#define PIN_W 60
#define PIN_H 38

#define PIN_TIMEOUT_MS 30000UL   // ohne Eingabe zurück zur Flasche
static int g_pinLeftShown = -1;
// Rückwärtszählender Balken und Restzeit unten: zeigt, wann das Terminal wieder zur Flasche zurückkehrt
static void drawPinCountdown(bool force) {
  uint32_t el = since(g_lastAct);
  int left = el >= PIN_TIMEOUT_MS ? 0 : (int)((PIN_TIMEOUT_MS - el + 999) / 1000);
  if (!force && left == g_pinLeftShown) return;
  g_pinLeftShown = left;
  lcd.fillRect(0, 236, 320, 4, RGB(40, 44, 56));
  int w = (int)((uint64_t)320 * (el >= PIN_TIMEOUT_MS ? 0 : PIN_TIMEOUT_MS - el) / PIN_TIMEOUT_MS);
  lcd.fillRect(0, 236, w, 4, left <= 8 ? C_RED : C_ORANGE);
  lcd.fillRect(254, 196, 66, 32, C_BG);
  txt(String(left) + " s", 316, 212, F18, left <= 8 ? C_RED : C_DIM, C_BG, DT_MR);
}
static void drawPin() {
  lcd.fillScreen(C_BG);
  drawStatusBar(true);
  txt("Admin-PIN eingeben oder Chip auflegen", 160, 34, F14, C_DIM, C_BG, DT_MC);
  String dots;
  for (size_t i = 0; i < g_pin.length(); i++) dots += "*";
  lcd.fillRect(60, 44, 200, 34, C_ROW_B);
  txt(dots, 160, 62, F24, C_TXT, C_ROW_B, DT_MC);
  for (int i = 0; i < 12; i++) {
    int x = PIN_X + (i % 3) * PIN_W, y = PIN_Y + (i / 3) * PIN_H;
    button(x + 2, y + 2, PIN_W - 4, PIN_H - 4, PINKEYS[i], i == 11 ? C_GREEN : C_BTN, F18);
  }
  button(4, 186, 62, 42, "Abbr.", C_BTN, F14);
  drawPinCountdown(true);
}

void gotoPin() {
  g_pin = "";
  setScreen(S_PIN);
  g_pinLeftShown = -1;
  drawPin();
}

static String sha256hex(const String& s) {
  uint8_t h[32];
  mbedtls_sha256_context c;
  mbedtls_sha256_init(&c);
  mbedtls_sha256_starts_ret(&c, 0);
  mbedtls_sha256_update_ret(&c, (const unsigned char*)s.c_str(), s.length());
  mbedtls_sha256_finish_ret(&c, h);
  mbedtls_sha256_free(&c);
  char b[65];
  for (int i = 0; i < 32; i++) snprintf(b + 2 * i, 3, "%02x", h[i]);
  return String(b);
}

static void pinEnter() {
  String salt, hash;
  { Lock l; salt = g_pinSalt; hash = g_pinHash; }
  if (!hash.length()) { showMsg("Kein PIN gesetzt", "Am Server einrichten", C_RED, 3000, S_HOME); return; }
  if (sha256hex(salt + g_pin) == hash) enterAdmin(false, 0);
  else { g_pin = ""; showMsg("Falsche PIN", "", C_RED, 1500, S_PIN); }
}

// ---- Chip gehört mehreren Personen: Auswahl "Wer bist du?" ------------------------
#define CS_MAX 4
static uint16_t g_csIds[CS_MAX];
static int g_csN = 0;
static void drawChipSel() {
  lcd.fillScreen(C_BG);
  drawStatusBar(true);
  txt("Wer bist du?", 160, 34, F18, C_ORANGE, C_BG, DT_MC);
  for (int i = 0; i < g_csN; i++) button(20, 52 + i * 36, 280, 32, userName(g_csIds[i]), C_BTN, F18);
  button(100, 200, 120, 36, "Abbrechen", C_BTN, F18);
}
static void gotoChipSel() {
  setScreen(S_CHIPSEL);
  drawChipSel();
}

// ---- Chip erkannt -----------------------------------------------------------------
static void onChip(const String& uid) {
  if (g_scr == S_PIN) {                                              // PIN-Anzeige: Chip von Admin oder Kassenwart öffnet das Admin-Menü
    int idx = -1; uint16_t id = 0, ids[CS_MAX]; int n = 0;
    { Lock l; n = usersByUid(uid, ids, CS_MAX); for (int i = 0; i < n; i++) { int k = idxById(ids[i]); if (k >= 0 && g_users[k].adm) { idx = k; id = ids[i]; break; } } }
    if (idx >= 0) { enterAdmin(true, id); return; }
    showMsg(n == 0 ? "Chip unbekannt" : "Kein Admin-Chip", "Nur Admin und Kassenwart", C_RED, 2000, S_PIN);
    return;
  }
  if (g_scr == S_WAIT) {
    int owner = -1;
    { Lock l; owner = idxByUid(uid); }
    if (owner >= 0) {
      String n; { Lock l; n = g_users[owner].name; }
      showMsg("Chip schon vergeben", n, C_RED, 3500, S_ADMIN);
    } else {
      startJob(J_ASSIGN, g_selUser, uid);
    }
    return;
  }
  if (g_scr != S_HOME && g_scr != S_IDLE && g_scr != S_RESULT && !(g_scr == S_MSG && g_msgChip)) return;
  int idx = -1, n = 0;
  uint16_t id = 0, ids[CS_MAX];
  bool adm = false;
  { Lock l; n = usersByUid(uid, ids, CS_MAX); if (n > 0) { idx = idxById(ids[0]); id = ids[0]; adm = g_users[idx].adm; } }
  if (n == 0) {
    { Lock l; g_seenUid = uid; }                                     // dem Server melden: dort lässt sich der Chip zuordnen
    showMsg("Chip unbekannt", "Admin kann ihn zuweisen", C_RED, 2500, S_HOME);
    g_msgChip = true;
    return;
  }
  if (n > 1) {                                                       // Chip gehört mehreren Personen: nachfragen
    g_csN = std::min(n, CS_MAX);
    for (int i = 0; i < g_csN; i++) g_csIds[i] = ids[i];
    gotoChipSel();
    return;
  }
  if (adm) enterAdmin(true, id);
  else bookFor(id, 'n');
}

// ---- Eingaben ---------------------------------------------------------------------
enum EvT : uint8_t { E_NONE, E_TAP, E_SCROLL };
struct Ev { EvT t = E_NONE; int x = 0, y = 0, rows = 0; };

#define TOUCH_REL_MS    80     // so lange muss der Finger weg sein, bis ein Tipp zählt (überbrückt Aussetzer)
#define TOUCH_LOCK_MS   250    // nach einem Bildschirmwechsel so lange keine Berührung annehmen
#define SCROLL_PX       20     // so viele Pixel Wischen = eine Zeile weiter
#define DRAG_PX         7      // ab dieser Bewegung zählt es als Wischen, nicht als Tipp
#define TAP_MAX_LIST    6      // Liste: ein Tipp darf höchstens so weit wandern (sonst Wischen ohne Wirkung statt falscher Name)
#define TAP_MAX_OTHER   12     // übrige Bildschirme
#define TAP_MIN_LIST    2      // Liste: so viele stabile Messwerte braucht ein Tipp (ein Tipp ist kurz, mehr würde echte Tipps verschlucken)
#define TAP_MIN_OTHER   1      // übrige Bildschirme (Flasche, Knöpfe)
#define BOOT_TAP_BLOCK  2500   // nach dem Einschalten keine Tipps annehmen (Störimpulse beim Start)

static Ev pollInput() {
  static bool down = false, drag = false, needRelease = true;
  static int cnt = 0, n0 = 0, x0 = 0, y0 = 0, fy = 0, fx = 0, ly = 0, acc = 0;
  static long sx = 0, sy = 0;
  static uint32_t lastTouch = 0;
  Ev e;
  uint32_t now = millis();
  if (g_touchReset) { g_touchReset = false; needRelease = true; down = false; drag = false; cnt = 0; lastTouch = now; }
  int32_t x, y;
  bool t = lcd.getTouch(&x, &y);

  // Nach einem Bildschirmwechsel muss der Finger erst weg sein, sonst trifft ein "Nachprellen" den neuen Bildschirm.
  if (needRelease) {
    if (t) lastTouch = now;
    else if (now - lastTouch >= TOUCH_LOCK_MS) needRelease = false;
    return e;
  }

  if (t) {
    lastTouch = now;
    if (cnt < 10000) cnt++;
    if (cnt <= 2) return e;                         // die ersten Messwerte sind oft ungenau
    down = true;
    if (n0 < 6) {                                   // Position = Mittelwert der ersten stabilen Messwerte
      sx += x; sy += y; n0++;
      x0 = sx / n0; y0 = sy / n0; fy = y0; fx = x0; ly = y0;
    } else {
      fy = (fy * 2 + y) / 3;                        // glätten
      fx = (fx * 2 + x) / 3;
      if (!drag && abs(fy - y0) > DRAG_PX && (g_scr == S_HOME || g_scr == S_PICK)) { drag = true; acc = fy - y0; ly = fy; }
      if (drag) {
        acc += fy - ly;
        ly = fy;
        while (acc >= SCROLL_PX) { e.rows--; acc -= SCROLL_PX; }
        while (acc <= -SCROLL_PX) { e.rows++; acc += SCROLL_PX; }
        if (e.rows) e.t = E_SCROLL;
      }
    }
  } else if (down && now - lastTouch >= TOUCH_REL_MS) {
    down = false;
    bool wasDrag = drag;
    int lim = (g_scr == S_HOME || g_scr == S_PICK) ? TAP_MAX_LIST : TAP_MAX_OTHER;
    bool steady = (n0 >= ((g_scr == S_HOME || g_scr == S_PICK) ? TAP_MIN_LIST : TAP_MIN_OTHER)) && now > BOOT_TAP_BLOCK && abs(fy - y0) <= lim && abs(fx - x0) <= lim + 8;
    drag = false; cnt = 0; n0 = 0; sx = sy = 0; acc = 0;
    if (!wasDrag && steady) { e.t = E_TAP; e.x = x0; e.y = y0; }
  } else if (!down) {
    cnt = 0;                                        // kurzer Störimpuls: verwerfen
  }
  return e;
}

static void onListTap(int x, int y) {
  if (x >= LETTER_X && y >= LIST_Y && y < LIST_Y + 8 * 24) {
    jumpToGroup((y - LIST_Y) / 24);
    drawListRows();
    return;
  }
  if (y >= LIST_Y && y < LIST_Y + ROWS * ROW_H && x < LETTER_X) {
    int r = (y - LIST_Y) / ROW_H;
    int id = -1;
    { Lock l; int i = g_scroll + r; if (i < (int)g_users.size()) id = g_users[i].id; }
    if (id < 0) return;
    g_selUser = (uint16_t)id;
    if (g_mode == P_VIEW) return;
    if (g_mode == P_ASSIGN) {
      setScreen(S_WAIT);
      lcd.fillScreen(C_BG);
      drawStatusBar(true);
      txt(userName(g_selUser), 160, 70, F24, C_TXT, C_BG, DT_MC);
      txt("Chip jetzt auflegen ...", 160, 120, F18, C_ORANGE, C_BG, DT_MC);
      button(100, 176, 120, 44, "Abbrechen", C_BTN, F18);
      return;
    }
    setScreen(S_CONFIRM);
    drawConfirm();
  }
}

static void handleTap(int x, int y) {
  switch (g_scr) {
    case S_IDLE:
      if (undoActive() && inRect(x, y, 0, 162, 230, 78)) { doUndo(); return; }                    // Rückgängig-Knopf (30 s nach dem Buchen)
      if (inRect(x, y, 230, 162, 90, 78)) { gotoPin(); return; }                   // Admin (großer Knopf unten rechts, großzügige Trefffläche)
      if (!g_nfcOk && inRect(x, y, 228, 0, 38, 22)) { gotoNfcTest(); return; }   // rotes "NFC?" antippen = Test
      if (y >= 24 && !g_maint) gotoList();                                       // Flasche / Fläche antippen = manuell buchen (nicht im Wartungsmodus)
      break;
    case S_CHIPSEL:
      for (int i = 0; i < g_csN; i++) if (inRect(x, y, 14, 48 + i * 36, 292, 38)) { bookFor(g_csIds[i], 'n'); return; }
      if (inRect(x, y, 84, 194, 152, 46)) gotoHome();
      break;
    case S_HOME:
      if (inRect(x, y, 0, BAR_Y, 104, 24)) { gotoHome(); return; }              // Zurück zur Flasche
      if (!g_nfcOk && inRect(x, y, 228, 0, 38, 22)) { gotoNfcTest(); return; }
      onListTap(x, y);
      break;
    case S_PICK:
      if (inRect(x, y, 232, 0, 40, 22)) { gotoInfo(); return; }
      if (inRect(x, y, 0, BAR_Y, 100, 24)) { gotoAdmin(); return; }
      onListTap(x, y);
      break;
    case S_CONFIRM:
      if (inRect(x, y, 20, 192, 120, 40)) { g_adminMode ? gotoAdmin() : gotoHome(); return; }
      if (inRect(x, y, 20, 112, 280, 70)) {
        if (g_mode == P_BOOK) bookFor(g_selUser, 't');
        else if (g_mode == P_STORNO) startJob(J_STORNO, g_selUser, "");
      }
      break;
    case S_RESULT:
      if (undoActive() && inRect(x, y, 70, 166, 180, 52)) { doUndo(); return; }
      if (since(g_scrSince) > 700) gotoHome();   // erst nach kurzer Anzeigezeit wegtippbar
      break;
    case S_PIN:
      if (inRect(x, y, 4, 190, 62, 44)) { gotoHome(); return; }
      if (inRect(x, y, PIN_X, PIN_Y, PIN_W * 3, PIN_H * 4)) {
        int i = (x - PIN_X) / PIN_W + ((y - PIN_Y) / PIN_H) * 3;
        if (i == 9) { if (g_pin.length()) g_pin.remove(g_pin.length() - 1); }
        else if (i == 11) { pinEnter(); return; }
        else if (g_pin.length() < 8) g_pin += PINKEYS[i];
        drawPin();
      }
      break;
    case S_ADMIN:
      if (inRect(x, y, 232, 0, 40, 22)) { gotoInfo(); return; }
      for (int i = 0; i < g_itemCnt; i++) {
        if (!inRect(x, y, g_itX[i], g_itY[i], g_itW[i], g_itH[i])) continue;
        switch (g_items[i].act) {
          case A_SELF: bookFor(g_adminId, 'n'); break;
          case A_STORNO: gotoPick(P_STORNO); break;
          case A_FREE: gotoFree(); break;
          case A_VIEW: gotoPick(P_VIEW); break;
          case A_ASSIGN: gotoPick(P_ASSIGN); break;
          case A_NFC: gotoNfcTest(); break;
          case A_WIFI: gotoWifi(); break;
          case A_EXIT: gotoHome(); break;
          case A_MAINT: setMaint(!g_maint); gotoAdmin(); break;
        }
        return;
      }
      break;
    case S_WAIT:
      if (inRect(x, y, 100, 176, 120, 44)) gotoAdmin();
      break;
    case S_WSCAN:
      if (inRect(x, y, 4, 196, 84, 40)) { gotoAdmin(); return; }
      if (inRect(x, y, 92, 196, 104, 40)) { gotoWifi(); return; }
      if (inRect(x, y, 200, 196, 56, 40)) { g_wnTop = std::max(0, g_wnTop - WL_ROWS); drawWifiList(); return; }
      if (inRect(x, y, 260, 196, 56, 40)) { if (g_wnTop + WL_ROWS < (int)g_wn.size()) g_wnTop += WL_ROWS; drawWifiList(); return; }
      if (!g_wnScanning)
        for (int i = 0; i < WL_ROWS; i++) {
          int k = g_wnTop + i;
          if (k >= (int)g_wn.size()) break;
          if (inRect(x, y, 4, WL_Y0 + i * WL_ROW_H, 312, WL_ROW_H - 3)) {
            g_wSsid = g_wn[k].ssid; g_wEnc = g_wn[k].enc; g_wPw = "";
            if (g_wEnc) gotoWifiPw(); else wifiConnectStart();
            return;
          }
        }
      break;
    case S_WPW: {
      int k = kbHit(x, y);
      if (k == KB_NONE) break;
      if (k == KB_CANCEL) { g_wPw = ""; gotoWifi(); return; }
      if (k == KB_OK) { if (g_wPw.length()) wifiConnectStart(); else drawWifiPw(); return; }
      if (k == KB_SHIFT) { if (g_wSym) g_wSym2 = !g_wSym2; else g_wShift = !g_wShift; drawKeyboard(); return; }
      if (k == KB_MODE) { g_wSym = !g_wSym; g_wSym2 = false; drawKeyboard(); return; }
      if (k == KB_SHOW) { g_wShow = !g_wShow; drawWifiPw(); return; }
      if (k == KB_BACK) { if (g_wPw.length()) g_wPw.remove(g_wPw.length() - 1); drawPwField(); return; }
      if (g_wPw.length() < 63) g_wPw += (char)k;
      if (g_wShift && !g_wSym) { g_wShift = false; drawKeyboard(); }
      drawPwField();
      break;
    }
    case S_FREE:
      if (inRect(x, y, 232, 0, 40, 22)) { gotoInfo(); return; }
      if (inRect(x, y, 8, 190, 120, 40)) { gotoAdmin(); return; }
      if (inRect(x, y, 8, 144, 304, 36)) { startJob(J_FREEADD, 0, "", 0); return; }
      for (int i = 0; i < 4; i++)
        if (inRect(x, y, 8 + i * 78, 82, 70, 50)) { static const int N[4] = {1, 5, 10, 20}; startJob(J_FREEADD, 0, "", N[i]); return; }
      break;
    case S_INFO:
      if (g_adminMode) gotoAdmin(); else gotoHome();
      break;
    case S_MSG:
      if (since(g_scrSince) > 500) leaveMsg();
      break;
    case S_NFCTEST:
      if (inRect(x, y, 170, 192, 142, 40)) { g_adminMode ? gotoAdmin() : gotoHome(); return; }
      if (inRect(x, y, 8, 192, 150, 40)) {
        { Lock l; g_nd = NfcDiag(); }
        g_nfcProbeReq = true;
        g_ntKey = "";
        drawNfcTest(true);
      }
      break;
    default:
      break;
  }
}

// ============================================================================
// Start
// ============================================================================
static void touchSetup() {
  Preferences p;
  p.begin("plopp", false);
  uint16_t cal[8];
  int32_t tx, ty;
  bool have = p.getBytesLength("cal") == sizeof(cal);
  bool force = lcd.getTouch(&tx, &ty);        // Finger beim Einschalten auf dem Display = neu kalibrieren
  if (have && !force) {
    p.getBytes("cal", cal, sizeof(cal));
    lcd.setTouchCalibrate(cal);
  } else {
    lcd.fillScreen(TFT_BLACK);
    txt("Touch-Kalibrierung", 160, 100, F18, C_TXT, TFT_BLACK, DT_MC);
    txt("Kreuze nacheinander antippen", 160, 130, F14, C_DIM, TFT_BLACK, DT_MC);
    delay(1500);
    lcd.calibrateTouch(cal, TFT_WHITE, TFT_BLACK, 20);
    p.putBytes("cal", cal, sizeof(cal));
  }
  p.end();
}

void setup() {
  Serial.begin(115200);
  Serial.printf("\n[BOOT] Plopp-Terminal FW %s startet\n", FW_VERSION);
  g_mx = xSemaphoreCreateMutex();
  g_apiMx = xSemaphoreCreateMutex();
  g_bootId = esp_random();
  loadCfg();
  LittleFS.begin(true);

  lcd.init();
  lcd.setRotation(1);
  lcd.setBrightness(255);
  lcd.fillScreen(C_BG);
  txt("Plopp-Terminal startet ...", 160, 120, F18, C_TXT, C_BG, DT_MC);
  touchSetup();
  sndInit();

  File f = LittleFS.open(UFILE, "r");
  if (f) { String s = f.readString(); f.close(); applySync(s, false); }
  queueLoad();

  Serial1.setRxBufferSize(256);
  Serial1.begin(9600, SERIAL_8N1, RDM_RX_PIN, -1);   // RDM6300 (nur Empfang)
  Serial.println("[BOOT] starte Tasks");
  xTaskCreatePinnedToCore(nfcTask, "nfc", 4096, nullptr, 2, nullptr, 0);
  xTaskCreatePinnedToCore(netTask, "net", 16384, nullptr, 1, nullptr, 0);
  xTaskCreatePinnedToCore(webTask, "web", 16384, nullptr, 1, nullptr, 0);
  gotoHome();
  {
    Preferences w; uint8_t res = 0;
    if (w.begin("plopp", false)) { res = w.getUChar("wres", 0); if (res) w.putUChar("wres", 0); w.end(); }
    if (res == 1) showMsg("WLAN gewechselt", g_cfg.ssid, C_DKGREEN, 4000, S_IDLE);
    else if (res == 2) showMsg("WLAN nicht erreichbar", "Altes WLAN bleibt aktiv", C_RED, 6000, S_IDLE);
  }
  if (!g_cfg.ssid.length() || !g_cfg.key.length()) { startSetupAp(); gotoInfo(); }   // noch nicht eingerichtet: Setup-Daten anzeigen
}

static int g_otaShown = -2;
static void drawOta() {
  int& shown = g_otaShown;
  if (shown == g_otaPct) return;
  if (shown == -2 || g_otaPct == 0) {
    lcd.fillScreen(C_BG);
    txt("Firmware-Update", 160, 70, F24, C_TXT, C_BG, DT_MC);
    txt("Nicht ausschalten!", 160, 110, F18, C_ORANGE, C_BG, DT_MC);
  }
  shown = g_otaPct;
  lcd.drawRect(20, 150, 280, 28, C_DIM);
  lcd.fillRect(22, 152, (276 * g_otaPct) / 100, 24, C_GREEN);
}

void loop() {
  uint32_t now = millis();
  static bool otaWas = false;
  if (g_otaBusy) { otaWas = true; g_nfcWanted = false; drawOta(); delay(30); return; }   // Update läuft: nichts anderes tun
  if (otaWas) { otaWas = false; g_otaShown = -2; gotoHome(); }                          // Update abgebrochen: zurück zur Startseite

  // Bildschirm-Spiegel: angeforderten Streifen auslesen (nur diese Task darf das Display ansprechen)
  if (g_snapY >= 0 && !g_snapDone) {
    if (!g_snapBuf) g_snapBuf = (uint16_t*)malloc(320 * SNAP_LINES * 2);
    if (g_snapBuf) lcd.readRect(0, g_snapY, 320, SNAP_LINES, g_snapBuf);
    g_snapDone = true;
  }

  sndTick();

  // Eingaben
  Ev e = pollInput();
  if (g_injKind) {                                   // Klick/Mausrad aus dem Webinterface
    int k = g_injKind; g_injKind = 0;
    if (k == 1) { e.t = E_TAP; e.x = g_injX; e.y = g_injY; }
    else if (k == 2) { e.t = E_SCROLL; e.rows = g_injRows; }
  }
  static bool dimmed = false;
  if (e.t != E_NONE && dimmed) { e.t = E_NONE; g_lastAct = now; }   // Display war abgedunkelt: Antippen weckt nur auf
  if (e.t != E_NONE) { g_lastAct = now; g_userMs = now; }
  {
    bool wantDim = g_dimMs > 0 && since(g_lastAct) > g_dimMs && (dimmed || g_scr != S_BUSY);   // laufenden Auftrag nicht unterbrechen
    if (wantDim != dimmed) {
      dimmed = wantDim;
      lcd.setBrightness(dimmed ? (uint8_t)((uint32_t)g_dimLvl * 255 / 100) : 255);
      if (dimmed) {                                       // Bildschirmschoner: Admin-Sitzung beenden, feste Bildelemente ausblenden
        if (g_scr != S_IDLE) { uint32_t la = g_lastAct; gotoHome(); g_lastAct = la; }
        saverStart();
      } else { saverStop(); drawHome(); }                 // Antippen: Startbildschirm wieder zeigen
    }
  }
  if (dimmed) {
    if (g_nfcHas) {                                       // Chip aufgelegt: aufwachen und den Chip wie sonst bearbeiten
      g_lastAct = millis(); g_userMs = g_lastAct; dimmed = false;
      saverStop(); lcd.setBrightness(255);
    } else { saverTick(); delay(5); return; }              // sonst nur die fallenden Flaschen zeichnen
  }
  if (g_scr == S_IDLE && g_homeUndo && !undoActive()) drawHome();   // Rückgängig-Zeit abgelaufen: wieder Hinweistext
  if (e.t == E_SCROLL && (g_scr == S_HOME || g_scr == S_PICK)) {
    int old = g_scroll;
    g_scroll = std::max(0, std::min(maxScroll(), g_scroll + e.rows));
    if (g_scroll != old) drawListRows();
  } else if (e.t == E_TAP) {
    handleTap(e.x, e.y);
  }

  // NFC-Ereignis der NFC-Task
  g_nfcWanted = (g_scr == S_HOME || g_scr == S_IDLE || g_scr == S_PIN || g_scr == S_RESULT || g_scr == S_WAIT || (g_scr == S_MSG && g_msgChip));
  if (g_nfcHas) {
    String uid;
    { Lock l; uid = g_nfcEvt; g_nfcHas = false; }
    if (g_nfcWanted) { g_userMs = now; onChip(uid); }
  }

  if (g_scr == S_NFCTEST) {
    static uint32_t lastNt = 0;
    if (now - lastNt > 150) { lastNt = now; drawNfcTest(false); }
  }

  if (g_scr == S_WSCAN) wifiScanPoll();      // WLAN-Suche läuft im Hintergrund

  // Auftrag der Netzwerkseite fertig?
  if (g_scr == S_BUSY && g_jobState == 2) finishJob();

  // Änderungen aus dem Netzwerk anzeigen
  if (g_rev != g_seenRev) {
    g_seenRev = g_rev;
    if (g_scr == S_HOME || g_scr == S_PICK) drawListRows();
  }
  if (g_scr == S_PIN) drawPinCountdown(false);
  if (g_maintRedraw) { g_maintRedraw = false; if (g_scr == S_IDLE) drawHome(); else if (g_scr == S_ADMIN) gotoAdmin(); }
  if (g_scr == S_RESULT) drawResult(false);   // Zustand (online/gespeichert) aktuell halten

  // Statusleiste
  static uint32_t lastBar = 0;
  if (now - lastBar > 250 && (g_scr == S_HOME || g_scr == S_IDLE || g_scr == S_ADMIN || g_scr == S_PICK || g_scr == S_WAIT || g_scr == S_FREE)) {
    lastBar = now;
    drawStatusBar();
  }

  // Zeitüberschreitungen. Wichtig: "since" holt die Zeit frisch. "now" stammt vom Schleifenanfang und ist
  // älter als g_lastAct/g_resStart, die beim Bildschirmwechsel in dieser Runde gesetzt wurden. Mit "now - ..."
  // käme dann eine riesige Zahl heraus und der neue Bildschirm würde sofort wieder verlassen.
  if (g_scr == S_RESULT && since(g_resStart) > g_resMs) gotoHome();
  else if (g_scr == S_MSG && (int32_t)(millis() - g_msgUntil) > 0) leaveMsg();
  else if (g_scr == S_CONFIRM && since(g_lastAct) > 30000) gotoHome();
  else if (g_scr == S_PIN && since(g_lastAct) > PIN_TIMEOUT_MS) gotoHome();
  else if (g_scr == S_CHIPSEL && since(g_lastAct) > 15000) gotoHome();   // keine Auswahl: zurück zur Flasche
  else if (g_scr == S_IDLE && g_swapMs > 0 && homeHasQr() && homeFlip() != g_homeFlip) drawHome();   // Seitenwechsel Flasche/QR (gegen Nachbilder)
  else if (g_scr == S_HOME && since(g_lastAct) > g_idleMs) gotoHome();   // Zeit ohne Eingabe (Standard 10 s): zurück zur Flasche
  else if (g_scr == S_NFCTEST && since(g_lastAct) > 300000) gotoHome();
  else if ((g_scr == S_WSCAN || g_scr == S_WPW) && since(g_lastAct) > 180000) { g_wPw = ""; gotoHome(); }
  else if ((g_scr == S_ADMIN || g_scr == S_PICK || g_scr == S_WAIT || g_scr == S_FREE || g_scr == S_INFO) && since(g_lastAct) > 60000) gotoHome();

  // Info-Seite aktuell halten (WLAN/Setup-Zugang ändern sich kurz nach dem Start)
  if (g_scr == S_INFO) {
    static uint32_t lastInfo = 0; static int infoKey = -1;
    int k = (WiFi.status() == WL_CONNECTED ? 1 : 0) + (g_apOn ? 2 : 0);
    if (now - lastInfo > 1000 && k != infoKey) { lastInfo = now; infoKey = k; drawInfo(); }
  }

  delay(5);
}
