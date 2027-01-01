// Webinterface des Terminals: Einstellungen, Status und Firmware-Update (OTA).
// Wird von main.cpp eingebunden (nutzt dessen Variablen). Läuft in einer eigenen Task auf Kern 0.
//
// Anmeldung (eine Sitzung, 30 min Leerlauf):
//  1. "Mit Getränkekasse anmelden": Weiterleitung zur Getränkekasse (terminal_auth.php), dort Bestätigen als Kassenwart/Admin,
//     Rücksprung mit Einmal-Token, das hier per API (authcheck) eingelöst wird. Es laufen keine Passwörter über das Terminal.
//  2. Notfall ohne Internet: lokales Web-Passwort (selbst gesetzt) bzw. im Setup-WLAN das Passwort vom Display.
#pragma once

static WebServer g_web(80);
static String g_sessTok;
static uint32_t g_sessSeen = 0;
static uint8_t g_failN = 0;
static uint32_t g_lockUntil = 0;
static uint32_t g_restartAt = 0;
static bool g_otaOk = false;
static String g_otaErr;
static size_t g_otaWritten = 0;

static String hesc(const String& s) {
  String o;
  for (size_t i = 0; i < s.length(); i++) {
    char c = s[i];
    if (c == '&') o += "&amp;"; else if (c == '<') o += "&lt;"; else if (c == '>') o += "&gt;";
    else if (c == '"') o += "&quot;"; else if (c == '\'') o += "&#39;"; else o += c;
  }
  return o;
}
static String urlenc(const String& s) {
  String o; char b[4];
  for (size_t i = 0; i < s.length(); i++) {
    uint8_t c = s[i];
    if (isalnum(c) || c == '-' || c == '_' || c == '.') o += (char)c; else { snprintf(b, sizeof b, "%%%02X", c); o += b; }
  }
  return o;
}
static String randHex(int n) {
  String o; char b[3];
  for (int i = 0; i < n; i++) { snprintf(b, sizeof b, "%02x", (unsigned)(esp_random() & 0xFF)); o += b; }
  return o;
}

static bool authed() {
  if (!g_sessTok.length()) return false;
  if (millis() - g_sessSeen > 30UL * 60UL * 1000UL) { g_sessTok = ""; return false; }
  String c = g_web.header("Cookie");
  int i = c.indexOf("s=");
  if (i < 0) return false;
  String v = c.substring(i + 2);
  int e = v.indexOf(';');
  if (e >= 0) v = v.substring(0, e);
  if (v != g_sessTok) return false;
  g_sessSeen = millis();
  return true;
}
static void startSession() {
  g_sessTok = randHex(16);
  g_sessSeen = millis();
  g_web.sendHeader("Set-Cookie", "s=" + g_sessTok + "; Path=/; HttpOnly; SameSite=Lax");
}
static void redirect(const char* to) {
  g_web.sendHeader("Location", to);
  g_web.send(303, "text/plain", "");
}

static const char HTML_HEAD[] PROGMEM = R"HTML(<!doctype html><html lang="de"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1"><title>Plopp-Terminal</title>
<style>body{font:16px system-ui,sans-serif;max-width:34rem;margin:1.2rem auto;padding:0 1rem;color:#222}
h1{font-size:1.3rem}h2{font-size:1.05rem;margin:1.6rem 0 .4rem;border-bottom:1px solid #ddd}
label{display:block;margin:.6rem 0 .1rem;font-size:.9rem;color:#555}input[type=text],input[type=password],input[type=url]{width:100%;box-sizing:border-box;padding:.5rem;font:inherit}
button,a.b{font:inherit;padding:.6rem 1rem;border:0;border-radius:.4rem;background:#c62828;color:#fff;text-decoration:none;display:inline-block;margin:.3rem .3rem .3rem 0;cursor:pointer}
button.g{background:#666}table{border-collapse:collapse;width:100%}td{padding:.25rem 0;border-bottom:1px solid #eee}td:first-child{color:#666;width:45%}
.ok{color:#2e7d32}.bad{color:#c62828}progress{width:100%;height:1.2rem}small{color:#666}</style></head><body>)HTML";

static String page(const String& body) { return String(FPSTR(HTML_HEAD)) + body + "</body></html>"; }

static String loginPage(const String& err) {
  String host = g_web.hostHeader();
  bool hostOk = host.length() > 0;
  for (size_t i = 0; i < host.length(); i++) if (!(isalnum((uint8_t)host[i]) || host[i] == '.' || host[i] == '-')) hostOk = false;
  String base = g_cfg.api;
  int k = base.indexOf("terminal_api.php");
  String b = "<h1>Plopp-Terminal " + hesc(g_cfg.name) + "</h1>";
  if (err.length()) b += "<p class=bad>" + hesc(err) + "</p>";
  if (k > 0 && g_cfg.key.length() && hostOk && g_wifi) {
    String url = base.substring(0, k) + "terminal_auth.php?d=" + urlenc(g_cfg.name) + "&h=" + host;
    b += "<p><a class=b href=\"" + hesc(url) + "\">Mit Getränkekasse anmelden</a></p><small>Nur Kassenwart und Admin. Du bestätigst auf der Seite der Getränkekasse (dort musst du angemeldet sein).</small>";
  }
  if (g_cfg.webpw.length() || g_apOn) {
    b += "<h2>Lokales Passwort</h2><form method=post action=/login><input type=password name=pw autocomplete=current-password>"
         "<button>Anmelden</button></form><small>" + String(g_apOn ? "Im Setup-WLAN: Passwort steht auf dem Display des Terminals (Info)." : "Notfall, falls die Getränkekasse nicht erreichbar ist.") + "</small>";
  }
  return page(b);
}

static String uptimeStr() {
  uint32_t m = millis() / 60000;
  return String(m / 1440) + " d " + String((m / 60) % 24) + " h " + String(m % 60) + " min";
}

static String mainPage(const String& note) {
  int q, nu; { Lock l; q = (int)g_queue.size(); nu = (int)g_users.size(); }
  String st = !g_wifi ? "<span class=bad>kein WLAN</span>" : g_authErr ? "<span class=bad>Schlüssel falsch</span>" : g_online ? "<span class=ok>online</span>" : "<span class=bad>offline</span>";
  String b = "<h1>Plopp-Terminal " + hesc(g_cfg.name) + "</h1>";
  if (note.length()) b += "<p><b>" + hesc(note) + "</b></p>";
  b += "<h2>Status</h2><table>";
  b += "<tr><td>Firmware</td><td>" FW_VERSION "</td></tr>";
  b += "<tr><td>Getränkekasse</td><td>" + st + "</td></tr>";
  b += "<tr><td>WLAN</td><td>" + (WiFi.status() == WL_CONNECTED ? hesc(WiFi.SSID()) + " (" + String(WiFi.RSSI()) + " dBm), " + WiFi.localIP().toString() : String("nicht verbunden")) + "</td></tr>";
  b += "<tr><td>Wartende Striche</td><td>" + String(q) + "</td></tr>";
  b += "<tr><td>Benutzer / Freibier</td><td>" + String(nu) + " / " + String(g_freeLeft) + " von " + String(g_freeTotal) + "</td></tr>";
  b += "<tr><td>NFC-Leser</td><td>" + String(g_nfcOk ? "<span class=ok>ok</span>" : "<span class=bad>nicht gefunden</span>") + "</td></tr>";
  b += "<tr><td>Wartungsmodus</td><td>" + String(g_maint ? "<span class=bad>AN (keine Buchungen)</span>" : "<span class=ok>aus</span>") + "</td></tr>";
  b += "<tr><td>Laufzeit / freier Speicher</td><td>" + uptimeStr() + " / " + String(ESP.getFreeHeap() / 1024) + " KB</td></tr></table>";
  b += "<form method=post action=/maint><input type=hidden name=on value=" + String(g_maint ? "0" : "1") + "><button>" + String(g_maint ? "Wartungsmodus beenden" : "Wartungsmodus einschalten") + "</button></form>";
  b += "<p><a class=b href=/mirror>Bildschirm</a> <a class=b href=/nfcdbg>NFC-Debug</a></p>";
  {
    bool paired = g_cfg.key.length() > 0;
    b += "<h2>Mit Getränkekasse koppeln</h2>";
    b += String(paired ? "<p><small>Dieses Terminal ist bereits eingerichtet. Ein neuer Code ersetzt den bisherigen Geräteschlüssel.</small></p>"
                       : "<p><small>In der Getränkekasse: Menü → Plopp-Terminal → Terminal anlegen bzw. „Neu koppeln“. Dort erscheint ein Code.</small></p>");
    b += "<form method=post action=/pair><label>Adresse der Getränkekasse</label>"
         "<input type=url name=base placeholder=\"https://example.org/getraenkekasse/\" value=\"" + hesc(g_cfg.api.indexOf("terminal_api.php") > 0 ? g_cfg.api.substring(0, g_cfg.api.indexOf("terminal_api.php")) : String("")) + "\">"
         "<label>Kopplungscode</label><input type=text name=code placeholder=\"XXXX-XXXX\" maxlength=9 autocapitalize=characters autocomplete=off>"
         "<p><button>Koppeln</button></p></form>";
  }
  b += "<h2>Einstellungen</h2><form method=post action=/save>"
       "<label>WLAN-Name</label><input type=text name=ssid id=ssid value=\"" + hesc(g_cfg.ssid) + "\">"
       "<p><button type=button class=g id=wsb>WLANs suchen</button> <small id=wsn></small></p><div id=wsl></div>"
       "<label>WLAN-Passwort (leer = unverändert, bei neuem WLAN-Namen leer = offenes WLAN)</label><input type=password name=pass id=wpass autocomplete=new-password>"
       "<label>Adresse der Terminal-API</label><input type=url name=api value=\"" + hesc(g_cfg.api) + "\">"
       "<label>Geräteschlüssel (leer = unverändert)</label><input type=password name=key autocomplete=new-password>"
       "<label>Gerätename (wie in der Getränkekasse angelegt)</label><input type=text name=name value=\"" + hesc(g_cfg.name) + "\">"
       "<label>Lokales Web-Passwort für den Notfall (leer = unverändert, \"-\" = entfernen)</label><input type=password name=webpw autocomplete=new-password>"
       "<p><button>Speichern und neu starten</button></p></form>"
       "<script>(function(){var b=document.getElementById('wsb'),n=document.getElementById('wsn'),l=document.getElementById('wsl');"
       "b.onclick=function(){b.disabled=true;n.textContent='Suche läuft (ca. 5-10 Sekunden, die Verbindung kann kurz stocken) ...';l.innerHTML='';"
       "fetch('/wifiscan').then(function(r){return r.json()}).then(function(a){b.disabled=false;"
       "if(!a.length){n.textContent='Nichts gefunden. Nochmal versuchen.';return}n.textContent=a.length+' WLANs, zum Wählen antippen:';"
       "a.forEach(function(x){var e=document.createElement('button');e.type='button';e.className='g';"
       "e.textContent=x.s+'  ('+x.r+' dBm'+(x.e?'':', offen')+')';e.onclick=function(){document.getElementById('ssid').value=x.s;"
       "var p=document.getElementById('wpass');p.value='';p.focus();n.textContent='Gewählt: '+x.s+'. Jetzt das Passwort eingeben.'};l.appendChild(e)})})"
       ".catch(function(){b.disabled=false;n.textContent='Suche fehlgeschlagen. Nochmal versuchen.'})}})();</script>";
  {
    static const char* const SN[] = {"Plopp (wie die Webseite)", "Einfach", "Glocke", "Klick", "Melodie", "Zwitschern"};
    b += "<h2>Töne</h2><form method=post action=/snd id=sf>"
         "<label><input type=checkbox name=snd value=1" + String(g_sndOn ? " checked" : "") + "> Töne über den Lautsprecher</label>"
         "<label>Klangart</label><select name=st id=st style=\"width:100%;padding:.5rem;font:inherit\">";
    for (int i = 0; i < SND_STYLE_N; i++) b += "<option value=" + String(i) + (i == g_sndStyle ? " selected" : "") + ">" + SN[i] + "</option>";
    b += "</select><label>Lautstärke: <b id=vl>" + String(g_sndVol) + "</b> von 10</label>"
         "<input type=range name=vol id=vol min=1 max=10 step=1 value=" + String(g_sndVol) + " style=width:100% oninput=\"document.getElementById('vl').textContent=this.value\">"
         "<p><button class=g type=button onclick=\"tt(0)\">Test Buchung</button><button class=g type=button onclick=\"tt(1)\">Test Fehler</button>"
         "<button class=g type=button onclick=\"tt(2)\">Test Rückgängig</button></p>"
         "<p><button>Töne speichern</button></p></form>"
         "<small>Gilt sofort. Speichert man in der Terminal-Verwaltung der Getränkekasse, gelten wieder deren Werte.</small>"
         "<script>function tt(k){fetch('/sndtest',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'st='+document.getElementById('st').value+'&vol='+document.getElementById('vol').value+'&kind='+k})}</script>";
  }
  b += "<h2>Firmware-Update</h2><form onsubmit=\"return up(this)\"><input type=file name=fw accept=\".bin\" required>"
       "<p><button>Firmware hochladen</button></p><progress id=bar value=0 max=100 hidden></progress><p id=msg></p></form>"
       "<small>Datei <code>firmware.bin</code> aus PlatformIO (.pio/build/plopp). Einstellungen und wartende Striche bleiben erhalten. Nicht ausschalten!</small>";
  b += "<h2>Gerät</h2><form method=post action=/restart style=display:inline><button class=g>Neu starten</button></form>"
       "<form method=post action=/recal style=display:inline onsubmit=\"return confirm('Touch beim nächsten Start neu kalibrieren?')\"><button class=g>Touch neu kalibrieren</button></form>"
       "<a class=b style=background:#666 href=/logout>Abmelden</a>";
  b += F("<script>function up(f){var file=f.fw.files[0];if(!file)return false;var x=new XMLHttpRequest(),fd=new FormData(),bar=document.getElementById('bar'),m=document.getElementById('msg');"
         "fd.append('fw',file,file.name);bar.hidden=false;x.upload.onprogress=function(e){if(e.lengthComputable)bar.value=e.loaded*100/e.total};"
         "x.onload=function(){var r={};try{r=JSON.parse(x.responseText)}catch(e){}m.textContent=r.ok?'Update fertig, das Terminal startet neu ...':'Fehler: '+(r.err||x.status);if(r.ok)setTimeout(function(){location.href='/'},15000)};"
         "x.onerror=function(){m.textContent='Verbindung unterbrochen. Terminal prüfen (ggf. Update erneut starten).'};x.open('POST','/update');x.send(fd);return false}</script>");
  return page(b);
}

static void webRoot() {
  if (!authed()) { g_web.send(200, "text/html; charset=utf-8", loginPage("")); return; }
  g_web.send(200, "text/html; charset=utf-8", mainPage(""));
}

static void webAuth() { // Rücksprung von der Getränkekasse mit Einmal-Token
  String t = g_web.arg("t");
  bool hex = t.length() >= 16 && t.length() <= 96;
  for (size_t i = 0; i < t.length(); i++) if (!isxdigit((uint8_t)t[i])) hex = false;
  if (!hex) { g_web.send(400, "text/html; charset=utf-8", loginPage("Ungültige Anmeldung")); return; }
  JsonDocument d; d["t"] = t.c_str();
  String body, resp; serializeJson(d, body);
  int code = 0;
  bool ok = false;
  if (apiCall("?a=authcheck", &body, resp, code)) {
    JsonDocument r;
    if (!deserializeJson(r, resp) && r["ok"].as<int>() == 1) {
      String role = String(r["role"] | "");
      ok = (role == "kassenwart" || role == "admin");
    }
  }
  if (!ok) { g_web.send(403, "text/html; charset=utf-8", loginPage(code > 0 ? "Anmeldung abgelehnt oder abgelaufen." : "Getränkekasse nicht erreichbar.")); return; }
  startSession();
  redirect("/");
}

static void webLogin() {
  if (millis() < g_lockUntil) { g_web.send(429, "text/html; charset=utf-8", loginPage("Zu viele Versuche. Bitte kurz warten.")); return; }
  String pw = g_web.arg("pw");
  bool ok = pw.length() > 0 && ((g_cfg.webpw.length() && pw == g_cfg.webpw) || (g_apOn && pw == g_apPw));
  if (!ok) {
    if (++g_failN >= 5) { g_failN = 0; g_lockUntil = millis() + 60000; }
    delay(800);
    g_web.send(401, "text/html; charset=utf-8", loginPage("Passwort falsch"));
    return;
  }
  g_failN = 0;
  startSession();
  redirect("/");
}

static void webSave() {
  if (!authed()) { redirect("/"); return; }
  String nm = g_web.arg("name"), api = g_web.arg("api");
  bool nameOk = nm.length() >= 2 && nm.length() <= 24;
  for (size_t i = 0; i < nm.length(); i++) if (!(isalnum((uint8_t)nm[i]) || nm[i] == '-')) nameOk = false;
  if (!nameOk) { g_web.send(200, "text/html; charset=utf-8", mainPage("Name ungültig: 2-24 Zeichen (A-Z, a-z, 0-9, -)")); return; }
  if (api.length() && !(api.startsWith("http://") || api.startsWith("https://"))) { g_web.send(200, "text/html; charset=utf-8", mainPage("Adresse muss mit https:// beginnen")); return; }
  Preferences p;
  p.begin("plopp", false);
  String nSsid = g_web.arg("ssid"), nPass = g_web.arg("pass");
  bool tryWifi = false;
  if (nSsid.length() == 0) { p.putString("ssid", ""); p.putString("pass", ""); }
  else if (nSsid != g_cfg.ssid || nPass.length()) {            // neues WLAN: erst testen, bei Misserfolg gilt nach dem Neustart wieder das alte
    tryWifi = true;
    p.putString("tssid", nSsid); p.putString("tpass", nPass.length() ? nPass : (nSsid == g_cfg.ssid ? g_cfg.pass : String()));
    p.putUChar("wt", 1);
  }
  p.putString("api", api.length() ? api : String(API_URL));
  if (g_web.arg("key").length()) p.putString("key", g_web.arg("key"));
  p.putString("name", nm);
  String wp = g_web.arg("webpw");
  if (wp == "-") p.putString("webpw", ""); else if (wp.length()) p.putString("webpw", wp);
  p.end();
  g_web.send(200, "text/html; charset=utf-8", page("<h1>Gespeichert</h1><p>Das Terminal startet neu. Danach diese Seite neu laden (ggf. neue Adresse).</p>" +
    String(tryWifi ? "<p>Das neue WLAN wird beim Start getestet (bis zu 40 Sekunden). Klappt die Verbindung nicht, schaltet das Terminal von selbst zurück ins bisherige WLAN und zeigt das am Display.</p>" : "")));
  g_restartAt = millis() + 1000;
}

// WLAN-Suche für die Weboberfläche (blockiert den Web-Task für einige Sekunden)
static void webWifiScan() {
  if (!authed()) { g_web.send(401, "application/json", "[]"); return; }
  bool wasConn = WiFi.status() == WL_CONNECTED;
  if (!wasConn) { WiFi.setAutoReconnect(false); WiFi.disconnect(false, false); vTaskDelay(pdMS_TO_TICKS(400)); }   // laufende Verbindungsversuche blockieren die Suche
  if (WiFi.getMode() == WIFI_AP) WiFi.mode(WIFI_AP_STA);
  int n = 0;
  for (int t = 0; t < 4; t++) {
    WiFi.scanDelete();
    n = WiFi.scanNetworks(false, false, false, 360);
    if (n > 0) break;
    vTaskDelay(pdMS_TO_TICKS(300));
  }
  struct R { String s; int r; bool e; };
  std::vector<R> v;
  for (int i = 0; i < n; i++) {
    String s = WiFi.SSID(i);
    if (!s.length()) continue;
    bool dup = false;
    for (auto& x : v) if (x.s == s) { dup = true; if (WiFi.RSSI(i) > x.r) x.r = WiFi.RSSI(i); }
    if (!dup) v.push_back({s, WiFi.RSSI(i), WiFi.encryptionType(i) != WIFI_AUTH_OPEN});
  }
  WiFi.scanDelete();
  if (!wasConn) { WiFi.setAutoReconnect(true); if (g_cfg.ssid.length()) WiFi.begin(g_cfg.ssid.c_str(), g_cfg.pass.c_str()); }
  std::sort(v.begin(), v.end(), [](const R& a, const R& b) { return a.r > b.r; });
  JsonDocument d;
  JsonArray a = d.to<JsonArray>();
  for (size_t i = 0; i < v.size() && i < 25; i++) { JsonObject o = a.add<JsonObject>(); o["s"] = v[i].s; o["r"] = v[i].r; o["e"] = v[i].e ? 1 : 0; }
  String out; serializeJson(d, out);
  g_web.send(200, "application/json", out);
}

static void webMaint() {
  if (!authed()) { redirect("/"); return; }
  setMaint(g_web.arg("on") == "1");
  redirect("/");
}

static void webPair() {
  if (!authed()) { redirect("/"); return; }
  if (millis() < g_lockUntil) { g_web.send(429, "text/html; charset=utf-8", mainPage("Zu viele Versuche. Bitte kurz warten.")); return; }
  String code = g_web.arg("code"); code.toUpperCase();
  String clean; for (size_t i = 0; i < code.length(); i++) if (isalnum((uint8_t)code[i])) clean += code[i];
  if (clean.length() != 8) { g_web.send(200, "text/html; charset=utf-8", mainPage("Code ungültig: 8 Zeichen (XXXX-XXXX)")); return; }
  if (!g_wifi) { g_web.send(200, "text/html; charset=utf-8", mainPage("Kein WLAN – zuerst WLAN einrichten.")); return; }
  String name, key, api, err;
  if (!pairCall(g_web.arg("base"), clean, name, key, api, err)) {
    if (++g_failN >= 5) { g_failN = 0; g_lockUntil = millis() + 60000; }
    g_web.send(200, "text/html; charset=utf-8", mainPage("Kopplung fehlgeschlagen: " + err));
    return;
  }
  g_failN = 0;
  Preferences p;
  p.begin("plopp", false);
  p.putString("api", api);
  p.putString("key", key);
  p.putString("name", name);
  p.end();
  g_web.send(200, "text/html; charset=utf-8", page("<h1>Gekoppelt</h1><p>Das Terminal heißt jetzt <b>" + hesc(name) + "</b> und startet neu. Danach meldet es sich bei der Getränkekasse.</p>"));
  g_restartAt = millis() + 1500;
}

static void webRestart() {
  if (!authed()) { redirect("/"); return; }
  g_web.send(200, "text/html; charset=utf-8", page("<h1>Neustart ...</h1><p>Diese Seite in einer halben Minute neu laden.</p>"));
  g_restartAt = millis() + 800;
}
static void webSnd() {
  if (!authed()) { redirect("/"); return; }
  uint8_t st = constrain(g_web.arg("st").toInt(), 0, SND_STYLE_N - 1);
  uint8_t vol = constrain(g_web.arg("vol").toInt(), 1, 10);
  bool on = g_web.arg("snd") == "1";
  g_sndOn = on; g_sndVol = vol; g_sndStyle = st;
  Preferences p; if (p.begin("plopp", false)) { p.putBool("snd", on); p.putUChar("vol", vol); p.putUChar("sst", st); p.end(); }
  g_web.send(200, "text/html; charset=utf-8", mainPage("Töne gespeichert"));
}
static void webSndTest() {                     // spielt sofort, ohne zu speichern
  if (!authed()) { g_web.send(401, "text/plain", "nicht angemeldet"); return; }
  uint8_t st = constrain(g_web.arg("st").toInt(), 0, SND_STYLE_N - 1);
  uint8_t vol = constrain(g_web.arg("vol").toInt(), 1, 10);
  uint8_t kind = constrain(g_web.arg("kind").toInt(), 0, 2);
  sndPlayStyle(st, kind, vol, true);
  g_web.send(200, "text/plain", "ok");
}
static void webRecal() {
  if (!authed()) { redirect("/"); return; }
  Preferences p; p.begin("plopp", false); p.remove("cal"); p.end();
  g_web.send(200, "text/html; charset=utf-8", page("<h1>Neustart ...</h1><p>Am Display die Kreuze antippen.</p>"));
  g_restartAt = millis() + 800;
}
static const char DBG_PAGE[] PROGMEM = R"HTML(<h1>NFC-Debug</h1><p><a href="/">Zurück</a></p>
<p><input id=c type=text placeholder="Befehl, z. B. help" style="width:100%"></p>
<p><button onclick="run()">Senden</button><button class=g onclick="document.getElementById('o').textContent=''">Leeren</button></p>
<pre id=o style="background:#111;color:#0f0;padding:.6rem;min-height:12rem;white-space:pre-wrap"></pre>
<script>
async function dbg(cmd){const r=await fetch('/nfcdbg',{method:'POST',headers:{'Content-Type':'text/plain'},body:cmd});return r.text();}
async function run(){const i=document.getElementById('c');const o=document.getElementById('o');const cmd=i.value;o.textContent+='> '+cmd+'\n';o.textContent+=(await dbg(cmd))+'\n';i.value='';}
document.getElementById('c').addEventListener('keydown',e=>{if(e.key==='Enter')run();});
</script>)HTML";

static void webNfcDbgPage() {
  if (!authed()) { redirect("/"); return; }
  g_web.send(200, "text/html; charset=utf-8", page(String(FPSTR(DBG_PAGE))));
}
static void webNfcDbgRun() {   // POST: Befehl als Klartext, Antwort als Klartext
  if (!authed()) { g_web.send(401, "text/plain", "nicht angemeldet"); return; }
  String cmd = g_web.arg("plain");
  if (cmd.length() > 80) { g_web.send(400, "text/plain", "Befehl zu lang"); return; }
  { Lock l; g_dbgCmd = cmd; }
  g_dbgDone = false; g_dbgPend = true; g_dbgLast = millis();
  uint32_t t0 = millis();
  while (!g_dbgDone && millis() - t0 < 9000) vTaskDelay(pdMS_TO_TICKS(10));
  if (!g_dbgDone) { g_web.send(504, "text/plain", "keine Antwort (Zeitüberschreitung)"); return; }
  String out; { Lock l; out = g_dbgOut; }
  g_web.send(200, "text/plain; charset=utf-8", out);
}

// ---- Bildschirm-Spiegel (Debug) ----------------------------------------------------
static const char MIRROR_PAGE[] PROGMEM = R"HTML(<h1>Bildschirm</h1><p><a href="/">Zurück</a></p>
<p><label><input type=checkbox id=live checked> Live</label>
<label><input type=checkbox id=sw checked> Bytes tauschen</label>
<label><input type=checkbox id=rb> Rot/Blau tauschen</label>
<span id=st style="color:#888"></span></p>
<canvas id=cv width=320 height=240 style="width:640px;max-width:100%;image-rendering:pixelated;border:2px solid #444;cursor:pointer;touch-action:none"></canvas>
<p style="color:#888">Klick = Tipp am Display, Mausrad = Liste scrollen. Bild etwa jede Sekunde.</p>
<script>
const cv=document.getElementById('cv'),cx=cv.getContext('2d');
const L=30;
async function strip(y){
  const r=await fetch('/screen?y='+y,{cache:'no-store'});
  if(!r.ok)throw new Error(r.status);
  const d=new Uint8Array(await r.arrayBuffer());
  const sw=document.getElementById('sw').checked,rb=document.getElementById('rb').checked;
  const im=cx.createImageData(320,L);
  for(let i=0;i<320*L;i++){
    let v=sw?((d[2*i]<<8)|d[2*i+1]):(d[2*i]|(d[2*i+1]<<8));
    let R=(v>>11)&31,G=(v>>5)&63,B=v&31;
    if(rb){const t=R;R=B;B=t;}
    im.data[4*i]=(R<<3)|(R>>2);im.data[4*i+1]=(G<<2)|(G>>4);im.data[4*i+2]=(B<<3)|(B>>2);im.data[4*i+3]=255;
  }
  cx.putImageData(im,0,y);
}
let busy=false;
async function frame(){
  if(busy)return;busy=true;
  try{for(let y=0;y<240;y+=L)await strip(y);document.getElementById('st').textContent='';}
  catch(e){document.getElementById('st').textContent='Fehler: '+e.message;}
  busy=false;
}
async function loop(){if(document.getElementById('live').checked)await frame();setTimeout(loop,150);}
loop();
function pos(e){const b=cv.getBoundingClientRect();return[Math.round((e.clientX-b.left)/b.width*320),Math.round((e.clientY-b.top)/b.height*240)];}
cv.addEventListener('click',async e=>{const[x,y]=pos(e);await fetch('/mirror',{method:'POST',headers:{'Content-Type':'text/plain'},body:'t '+x+' '+y});setTimeout(frame,250);});
cv.addEventListener('wheel',async e=>{e.preventDefault();await fetch('/mirror',{method:'POST',headers:{'Content-Type':'text/plain'},body:'s '+(e.deltaY>0?1:-1)});setTimeout(frame,150);},{passive:false});
</script>)HTML";

static void webMirrorPage() {
  if (!authed()) { redirect("/"); return; }
  g_web.send(200, "text/html; charset=utf-8", page(String(FPSTR(MIRROR_PAGE))));
}
static void webScreen() {   // GET /screen?y=<Zeile>: ein Streifen, 320 x SNAP_LINES Pixel, RGB565 (little endian)
  if (!authed()) { g_web.send(401, "text/plain", "nicht angemeldet"); return; }
  int y = g_web.arg("y").toInt();
  if (y < 0 || y > 240 - SNAP_LINES) { g_web.send(400, "text/plain", "y ungueltig"); return; }
  g_snapDone = false; g_snapY = y;
  uint32_t t0 = millis();
  while (!g_snapDone && millis() - t0 < 1500) vTaskDelay(pdMS_TO_TICKS(5));
  bool ok = g_snapDone && g_snapBuf;
  g_snapY = -1;
  if (!ok) { g_web.send(503, "text/plain", g_snapBuf ? "Display antwortet nicht" : "Speicher knapp"); return; }
  g_web.sendHeader("Cache-Control", "no-store");
  g_web.setContentLength(320 * SNAP_LINES * 2);
  g_web.send(200, "application/octet-stream", "");
  g_web.sendContent((const char*)g_snapBuf, 320 * SNAP_LINES * 2);
}
static void webMirrorInput() {   // POST /mirror: "t x y" = Tipp, "s n" = n Zeilen scrollen
  if (!authed()) { g_web.send(401, "text/plain", "nicht angemeldet"); return; }
  String c = g_web.arg("plain");
  int a = 0, b = 0;
  if (sscanf(c.c_str(), "t %d %d", &a, &b) == 2 && a >= 0 && a < 320 && b >= 0 && b < 240) { g_injX = a; g_injY = b; g_injKind = 1; }
  else if (sscanf(c.c_str(), "s %d", &a) == 1) { g_injRows = a > 0 ? 1 : -1; g_injKind = 2; }
  else { g_web.send(400, "text/plain", "?"); return; }
  g_web.send(200, "text/plain", "ok");
}

static void webLogout() { g_sessTok = ""; redirect("/"); }

// ---- Firmware-Update (OTA) ----------------------------------------------------
static void otaFail(const String& why) {
  if (!g_otaErr.length()) g_otaErr = why;
  Update.abort();
  g_otaBusy = false;
}
static void webUpdateUpload() {
  HTTPUpload& u = g_web.upload();
  if (u.status == UPLOAD_FILE_START) {
    g_otaErr = ""; g_otaOk = false; g_otaWritten = 0;
    if (!authed()) { g_otaErr = "Nicht angemeldet"; return; }
    if (!u.filename.endsWith(".bin")) { g_otaErr = "Bitte die .bin-Datei wählen"; return; }
    g_otaPct = 0;
    g_otaBusy = true;                                   // Netz, NFC und Touch pausieren
    delay(150);
    if (!Update.begin(UPDATE_SIZE_UNKNOWN)) otaFail("Kein Platz für das Update");
  } else if (u.status == UPLOAD_FILE_WRITE) {
    if (g_otaErr.length() || !g_otaBusy) return;
    if (g_otaWritten == 0 && u.buf[0] != 0xE9) { otaFail("Keine gültige Firmware-Datei"); return; }
    if (Update.write(u.buf, u.currentSize) != u.currentSize) { otaFail("Schreiben fehlgeschlagen"); return; }
    g_otaWritten += u.currentSize;
    size_t total = g_web.clientContentLength();
    if (total) g_otaPct = (int)std::min<size_t>(99, (g_otaWritten * 100) / total);
  } else if (u.status == UPLOAD_FILE_END) {
    if (g_otaErr.length() || !g_otaBusy) return;
    if (g_otaWritten < 100000) { otaFail("Datei zu klein"); return; }
    if (Update.end(true)) { g_otaOk = true; g_otaPct = 100; } else otaFail("Update ungültig: " + String(Update.errorString()));
  } else if (u.status == UPLOAD_FILE_ABORTED) {
    otaFail("Abgebrochen");
  }
}
static void webUpdateDone() {
  if (g_otaOk) {
    g_web.send(200, "application/json", "{\"ok\":true}");
    g_restartAt = millis() + 1500;
  } else {
    g_web.send(200, "application/json", "{\"ok\":false,\"err\":\"" + String(g_otaErr.length() ? g_otaErr : String("Update fehlgeschlagen")) + "\"}");
    g_otaBusy = false;
  }
}

static void webTask(void*) {
  while (WiFi.getMode() == WIFI_OFF) vTaskDelay(pdMS_TO_TICKS(100));
  static const char* hdrs[] = {"Cookie"};
  g_web.collectHeaders(hdrs, 1);
  g_web.on("/", HTTP_GET, webRoot);
  g_web.on("/auth", HTTP_GET, webAuth);
  g_web.on("/login", HTTP_POST, webLogin);
  g_web.on("/save", HTTP_POST, webSave);
  g_web.on("/pair", HTTP_POST, webPair);
  g_web.on("/wifiscan", HTTP_GET, webWifiScan);
  g_web.on("/maint", HTTP_POST, webMaint);
  g_web.on("/restart", HTTP_POST, webRestart);
  g_web.on("/recal", HTTP_POST, webRecal);
  g_web.on("/snd", HTTP_POST, webSnd);
  g_web.on("/sndtest", HTTP_POST, webSndTest);
  g_web.on("/nfcdbg", HTTP_GET, webNfcDbgPage);
  g_web.on("/nfcdbg", HTTP_POST, webNfcDbgRun);
  g_web.on("/mirror", HTTP_GET, webMirrorPage);
  g_web.on("/mirror", HTTP_POST, webMirrorInput);
  g_web.on("/screen", HTTP_GET, webScreen);
  g_web.on("/logout", HTTP_GET, webLogout);
  g_web.on("/update", HTTP_POST, webUpdateDone, webUpdateUpload);
  g_web.onNotFound([]() { g_web.send(404, "text/plain", "nicht gefunden"); });
  g_web.begin();
  for (;;) {
    g_web.handleClient();
    if (g_restartAt && (int32_t)(millis() - g_restartAt) > 0) ESP.restart();
    vTaskDelay(pdMS_TO_TICKS(2));
  }
}
