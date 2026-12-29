'use strict';
/* Getränkekasse – Kern: Hilfsfunktionen, API, Login, Router, Benutzer-Ansichten */
const S = { me: null, csrf: null, settings: {}, drinks: [], version: '', pending: 0, free: { left: 0, total: 0 } };
const $root = document.getElementById('app');

// ---------- Hilfsfunktionen ----------
function h(tag, attrs, ...kids) {
  const el = document.createElement(tag);
  for (const [k, v] of Object.entries(attrs || {})) {
    if (v === false || v == null) continue;
    if (k === 'class') el.className = v;
    else if (k.startsWith('on')) el.addEventListener(k.slice(2), v);
    else if (k === 'html') el.innerHTML = v;
    else if (k === 'for') el.htmlFor = v;
    else if (k === 'style' || k === 'list' || k.startsWith('data-') || k.startsWith('aria-')) el.setAttribute(k, v);
    else if (k in el) el[k] = v;
    else el.setAttribute(k, v === true ? '' : v);
  }
  for (const kid of kids.flat(Infinity)) { if (kid == null || kid === false) continue; el.append(kid.nodeType ? kid : document.createTextNode(String(kid))); }
  return el;
}
const eur = c => (c / 100).toLocaleString('de-DE', { style: 'currency', currency: 'EUR' });
const pad = n => String(n).padStart(2, '0');
const todayStr = () => { const d = new Date(); return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); };
const WD = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];
function dDE(s, wd) { if (!s) return '–'; const [y, m, d] = s.split('-').map(Number); const dt = new Date(y, m - 1, d); return (wd ? WD[dt.getDay()] + ', ' : '') + pad(d) + '.' + pad(m) + '.' + y; }
function dRel(s) { const t = todayStr(); if (s === t) return 'Heute'; const y = new Date(); y.setDate(y.getDate() - 1); if (s === y.getFullYear() + '-' + pad(y.getMonth() + 1) + '-' + pad(y.getDate())) return 'Gestern'; return dDE(s, true); }
const norm = s => (s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
const put = (el, ...kids) => el.replaceChildren(h('div', { style: 'display:contents' }, kids));
const initials = n => (n || '?').split(/\s+/).filter(Boolean).slice(0, 2).map(w => w[0].toUpperCase()).join('');
const uuid = () => (crypto.randomUUID ? crypto.randomUUID().replace(/-/g, '') : Date.now().toString(36) + Math.random().toString(36).slice(2, 12));
const isKW = () => S.me && (S.me.role === 'kassenwart' || S.me.role === 'admin');
const isAdmin = () => S.me && S.me.role === 'admin';
const isUM = () => S.me && ['verwalter', 'kassenwart', 'admin'].includes(S.me.role); // Benutzerverwaltungsrecht
const isVerwalter = () => S.me && S.me.role === 'verwalter';
const ROLE = { user: 'Benutzer', verwalter: 'Benutzerverwalter', kassenwart: 'Kassenwart', admin: 'Server-Admin' };
function parseEuro(s) { const n = parseFloat(String(s).replace(',', '.')); return isFinite(n) ? Math.round(n * 100) : NaN; }
function genPassword() { const c = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789'; const a = new Uint32Array(8); crypto.getRandomValues(a); return Array.from(a, x => c[x % c.length]).join(''); }

const ICONS = {
  bottle: '<svg viewBox="0 0 64 128" aria-hidden="true"><rect x="25" y="2" width="14" height="7" rx="2" fill="#cfd3d6"/><path d="M26 9h12v22c0 7 13 14 13 32v54a8 8 0 0 1-8 8H21a8 8 0 0 1-8-8V63c0-18 13-25 13-32z" fill="#f5b83d"/><path d="M26 9h12v22c0 7 13 14 13 32v6H13v-6c0-18 13-25 13-32z" fill="#ffd36a" opacity=".6"/><rect x="13" y="78" width="38" height="30" fill="#fff8e6"/><circle cx="32" cy="93" r="8" fill="#c62828"/></svg>',
  glass: '<svg viewBox="0 0 64 128" aria-hidden="true"><path d="M10 14h44l-5 100a8 8 0 0 1-8 8H23a8 8 0 0 1-8-8z" fill="#f5b83d"/><path d="M10 14h44l-1 22H11z" fill="#fff"/><path d="M10 14h44l-.5 10h-43z" fill="#fff" opacity=".9"/></svg>',
  can: '<svg viewBox="0 0 64 128" aria-hidden="true"><rect x="12" y="10" width="40" height="110" rx="8" fill="#cfd3d6"/><rect x="12" y="40" width="40" height="50" fill="#c62828"/><rect x="12" y="6" width="40" height="8" rx="3" fill="#9aa0a4"/></svg>',
  cup: '<svg viewBox="0 0 64 128" aria-hidden="true"><path d="M8 30h40l-4 78a8 8 0 0 1-8 8H20a8 8 0 0 1-8-8z" fill="#8a5a3b"/><path d="M48 44h6a8 8 0 0 1 0 28h-8" fill="none" stroke="#8a5a3b" stroke-width="6"/><path d="M20 10c-4 6 4 8 0 14M32 8c-4 6 4 8 0 14" stroke="#aaa" stroke-width="3" fill="none"/></svg>',
};
const icon = n => ICONS[n] || ICONS.bottle;
const NAVI = {
  log: '<svg viewBox="0 0 24 24"><path d="M10 2h4v4l2 3v11a2 2 0 0 1-2 2h-4a2 2 0 0 1-2-2V9l2-3z"/></svg>',
  other: '<svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-4 3-6 6.5-6s6.5 2 6.5 6"/><path d="M17 5v6M14 8h6"/></svg>',
  overview: '<svg viewBox="0 0 24 24"><path d="M4 6h16M4 12h16M4 18h10"/></svg>',
  history: '<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>',
  menu: '<svg viewBox="0 0 24 24"><circle cx="5" cy="12" r="1.5"/><circle cx="12" cy="12" r="1.5"/><circle cx="19" cy="12" r="1.5"/></svg>',
};

// ---------- Rückmeldungen ----------
let toastTimer;
function toast(msg, o = {}) {
  document.querySelectorAll('.toast').forEach(t => t.remove());
  clearTimeout(toastTimer);
  const t = h('div', { class: 'toast' + (o.err ? ' err' : ''), role: 'status' }, h('span', {}, msg));
  if (o.action) t.append(h('button', { onclick: async () => { t.remove(); try { await o.fn(); } catch (e) { toast(e.message, { err: 1 }); } } }, o.action));
  document.body.append(t);
  toastTimer = setTimeout(() => t.remove(), o.ms || (o.err ? 5000 : 7000));
}
function modal(title, content, o = {}) {
  const close = () => { ovl.remove(); document.removeEventListener('keydown', esc); o.onclose && o.onclose(); };
  const esc = e => { if (e.key === 'Escape' && !o.sticky) close(); };
  const ovl = h('div', { class: 'ovl', onclick: e => { if (e.target === ovl && !o.sticky) close(); } }, // sticky: nur über die Schaltflächen schließbar (Tippen daneben schließt nicht)
    h('div', { class: 'sheet', role: 'dialog', 'aria-modal': 'true' },
      h('div', { class: 'row sp' }, h('h3', {}, title), h('button', { class: 'btn ghost', onclick: close, 'aria-label': 'Schließen' }, '✕')),
      content));
  document.addEventListener('keydown', esc);
  document.body.append(ovl);
  return close;
}
const modalOpen = () => !!document.querySelector('.ovl');
async function guard(fn) { try { return await fn(); } catch (e) { if (e && e.code === 'aborted') return; toast(e.message || 'Fehler', { err: 1 }); } }

// ---------- API ----------
// Beim Seitenwechsel werden noch laufende Ladeanfragen der vorherigen Seite abgebrochen (schnelles Hin- und Herspringen staut sonst den Server)
let navSeq = 0, navCtl = null, navLoading = false;
async function api(a, body, qs) {
  const url = 'api.php?a=' + a + (qs ? '&' + new URLSearchParams(qs) : '');
  let res;
  try {
    res = await fetch(url, body !== undefined
      ? { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF': S.csrf || '' }, body: JSON.stringify(body) }
      : { credentials: 'same-origin', cache: 'no-store', signal: navLoading && navCtl ? navCtl.signal : undefined });
  } catch (e) {
    if (e && e.name === 'AbortError') { const ab = new Error('abgebrochen'); ab.code = 'aborted'; throw ab; }
    throw new Error('Keine Verbindung zum Server. Bitte Internet prüfen.');
  }
  let j; try { j = await res.json(); } catch (e) { throw new Error('Unerwartete Serverantwort (' + res.status + ')'); }
  if (!j.ok) {
    const err = new Error(j.message || 'Fehler'); err.code = j.error;
    // Nur umschalten, wenn die Seite nicht schon angezeigt wird. Sonst baut jede Hintergrundanfrage den Bildschirm neu auf und die Eingabe geht verloren.
    if (j.error === 'auth') { if (S.me) { S.me = null; showLogin(); } }
    else if (j.error === 'must_change') { if (!document.querySelector('[data-forced]')) showForcedChange(); }
    throw err;
  }
  return j;
}

// ---------- Login / Passwort / PIN / Wischmuster ----------
const LAST_USER = 'gk_user';
function loginFrame(...kids) { $root.replaceChildren(h('div', { class: 'login' }, h('div', { class: 'logo', html: icon('bottle') }), h('h1', {}, S.settings.app_name || 'Getränkekasse'), ...kids, passkeyLoginButton(), canOfferInstall() ? h('div', { style: 'text-align:center;margin-top:18px' }, h('button', { class: 'btn sec sm', id: 'install-login', 'data-install': '1', onclick: installApp }, '📲 App installieren')) : null, S.version ? h('p', { class: 'mute small', style: 'text-align:center;margin-top:18px;opacity:.7' }, 'Version ' + S.version) : null)); }
function showLogin(msg) {
  document.title = S.settings.app_name || 'Getränkekasse';
  let u = ''; try { u = localStorage.getItem(LAST_USER) || ''; } catch (e) { }
  if (u) return loginSecret(u, msg); // zuletzt genutzten Benutzer merken: direkt zur PIN/Passwort-Eingabe
  loginUser(msg);
}
function loginUser(msg) {
  // Benutzername ohne Autofill-/Passwortmanager-Vorschläge (das Wegtippen der Vorschläge leerte sonst das Feld); der Passwortmanager greift erst im Passwort-Schritt
  const user = keepValue(h('input', { type: 'text', name: 'u' + Math.random().toString(36).slice(2, 8), autocomplete: 'off', autocapitalize: 'none', autocorrect: 'off', spellcheck: false, required: true, 'data-lpignore': 'true', 'data-1p-ignore': 'true', 'data-form-type': 'other' }));
  const err = h('div', { class: 'bad small', style: 'min-height:1.4em;margin-top:8px' }, msg || '');
  const btn = h('button', { class: 'btn block', type: 'submit', style: 'margin-top:12px' }, 'Weiter');
  loginFrame(h('form', { onsubmit: async e => {
    e.preventDefault(); const name = user.value.trim(); if (!name) return; btn.disabled = true; err.textContent = '';
    try { const j = await api('login_method', { username: name }); loginSecret(name, '', j.method); } catch (x) { err.textContent = x.message; btn.disabled = false; }
  } }, h('label', { class: 'f' }, 'Benutzername'), user, err, btn,
    h('p', { class: 'mute small', style: 'text-align:center;margin-top:18px' }, 'Du bleibst angemeldet, bis du dich selbst abmeldest.')));
  user.focus();
}
async function loginSecret(username, msg, method) {
  if (!method) { try { method = (await api('login_method', { username })).method; } catch (e) { method = 'password'; } }
  const err = h('div', { class: 'bad small', style: 'min-height:1.4em;text-align:center;margin:8px 0' }, msg || '');
  let busy = false, input;
  const submit = async secret => {
    if (busy || !secret) return; busy = true; err.textContent = '';
    try { await api('login', { username, password: secret }); try { localStorage.setItem(LAST_USER, username); } catch (e) { } await boot(); }
    catch (x) { err.textContent = x.message; busy = false; input.fail && input.fail(); input.clear && input.clear(); input.focus && input.focus(); }
  };
  input = secretInput(method, { onSubmit: submit });
  const other = h('button', { class: 'btn ghost block', type: 'button', style: 'margin-top:10px', onclick: () => { try { localStorage.removeItem(LAST_USER); } catch (e) { } loginUser(); } }, 'Nicht ' + username + '? Anderer Benutzer');
  const who = h('p', { style: 'text-align:center;margin:0 0 12px' }, 'Anmelden als ', h('b', {}, username), h('div', { class: 'mute small' }, method === 'pin' ? 'PIN eingeben' : method === 'pattern' ? 'Wischmuster zeichnen' : 'Passwort eingeben'));
  if (method === 'password') {
    const btn = h('button', { class: 'btn block', type: 'submit', style: 'margin-top:10px' }, 'Anmelden');
    loginFrame(h('form', { onsubmit: e => { e.preventDefault(); submit(input.value()); } },
      h('input', { type: 'text', name: 'username', autocomplete: 'username', value: username, hidden: true, readOnly: true }), who, input.el, err, btn), other);
  } else loginFrame(who, input.el, err, other);
  input.focus && input.focus();
}

// Anmeldung ändern: Passwort, PIN oder Wischmuster
function credForm(forced) {
  const curMethod = S.me.login_method || 'password'; let newMethod = curMethod, picker = null;
  const cur = secretInput(curMethod, { label: 'Aktuelles Passwort' });
  const err = h('div', { class: 'bad small', style: 'min-height:1.3em;margin:8px 0;text-align:center' });
  const btn = h('button', { class: 'btn block', type: 'button', disabled: true }, 'Speichern');
  const pickerBox = h('div');
  const TAB = { password: '🔑 Passwort', pin: '🔢 PIN', pattern: '✳ Wischmuster' };
  const tabs = h('div', { class: 'drinks' }, Object.keys(TAB).map(k => h('button', { type: 'button', 'data-k': k, class: 'chip' + (k === newMethod ? ' on' : ''), onclick: () => choose(k) }, TAB[k])));
  const upd = () => { btn.disabled = !(picker && picker.value()); };
  function choose(k) { newMethod = k; tabs.querySelectorAll('.chip').forEach(c => c.classList.toggle('on', c.dataset.k === k)); picker = newSecretPicker(k, upd); pickerBox.replaceChildren(picker.el); upd(); }
  btn.onclick = async () => {
    err.textContent = ''; const c = cur.value(); if (!c) { err.textContent = 'Bitte zuerst die aktuelle Anmeldung eingeben'; return; }
    btn.disabled = true;
    try { await api('change_password', { current: c, new: picker.value(), method: newMethod }); toast('✓ Gespeichert: ' + METHODS[newMethod]); S.me.login_method = newMethod; S.me.must_change_pw = 0; forced ? await boot() : history.back(); }
    catch (x) { err.textContent = x.message; upd(); if (/aktuelle/i.test(x.message)) { cur.clear(); } }
  };
  choose(newMethod);
  return h('div', {}, h('h3', { style: 'margin:0 0 6px' }, forced ? 'Aktuelles (temporäres) ' + METHODS[curMethod] : 'Aktuell: ' + METHODS[curMethod]), cur.el,
    h('h3', { style: 'margin:18px 0 8px' }, 'Neue Anmeldeart wählen'), tabs, pickerBox, err, btn);
}
// Erste Anmeldung: neue Anmeldung festlegen. Das vorläufige Passwort wurde gerade beim Login eingegeben und wird hier nicht noch einmal verlangt.
// Ablauf: Anmeldeart wählen → neu eingeben → Pop-up „Bitte zur Bestätigung wiederholen“ → gespeichert, die App öffnet.
function showForcedChange() {
  let method = 'password', main = null;
  const err = h('div', { class: 'bad small', style: 'min-height:1.3em;margin:8px 0;text-align:center' });
  const box = h('div');
  const TAB = { password: '🔑 Passwort', pin: '🔢 PIN', pattern: '✳ Wischmuster' };
  const HINT = { password: 'Wähle ein Passwort mit mindestens 6 Zeichen.', pin: 'Wähle eine PIN mit 4 bis 8 Ziffern.', pattern: 'Zeichne ein Muster aus mindestens 4 Punkten.' };
  const tabs = h('div', { class: 'drinks' }, Object.keys(TAB).map(k => h('button', { type: 'button', 'data-k': k, class: 'chip' + (k === method ? ' on' : ''), onclick: () => choose(k) }, TAB[k])));
  function choose(k) {
    method = k; err.textContent = ''; tabs.querySelectorAll('.chip').forEach(c => c.classList.toggle('on', c.dataset.k === k));
    main = entryPad(k, { onSubmit: first => step1(first) }); box.replaceChildren(h('p', { class: 'mute small', style: 'margin:0 0 8px' }, HINT[k]), main.el);
  }
  function step1(first) {
    err.textContent = '';
    const bad = method === 'password' ? (first.length < 6 ? 'Mindestens 6 Zeichen' : null) : method === 'pin' ? pinError(first) : null;
    if (bad) { err.textContent = bad; main.fail(); return; }
    askAgain(first);
  }
  function askAgain(first) {
    let close, busy = false;
    const msg = h('div', { class: 'small mute', style: 'text-align:center;min-height:1.4em;margin-top:8px' }, 'Gib dieselbe Eingabe noch einmal ein.');
    const finish = async again => {
      if (busy) return;
      if (again !== first) { msg.className = 'small bad'; msg.textContent = 'Stimmt nicht überein – bitte noch einmal eingeben.'; pad.fail(); return; }
      busy = true; msg.className = 'small ok'; msg.textContent = '✓ Passt – wird gespeichert …';
      try {
        await api('change_password', { new: first, method });
        S.me.login_method = method; S.me.must_change_pw = 0; close(); toast('✓ Gespeichert: ' + METHODS[method]); await boot();
      } catch (x) { busy = false; close(); err.textContent = x.message; }
    };
    const pad = entryPad(method, { onSubmit: finish, placeholder: 'Wiederholen', btn: 'Bestätigen' });
    close = modal('Bitte zur Bestätigung wiederholen', h('div', {}, pad.el, msg, h('button', { class: 'btn ghost block', type: 'button', style: 'margin-top:10px', onclick: () => close() }, 'Zurück und neu eingeben')), { sticky: true, onclose: () => { if (!busy) main.clear(); } });
    setTimeout(() => { main.clear(); pad.focus(); }, 60);
  }
  $root.replaceChildren(h('div', { class: 'login', 'data-forced': '1' }, h('h1', {}, 'Neue Anmeldung festlegen'),
    h('p', { class: 'mute' }, 'Willkommen! Bitte lege jetzt deine persönliche Anmeldung fest. Das vorläufige Passwort brauchst du dafür nicht noch einmal.'),
    h('h3', { style: 'margin:14px 0 8px' }, 'Anmeldeart wählen'), tabs, box, err,
    h('button', { class: 'btn ghost block', style: 'margin-top:12px', onclick: logout }, 'Abmelden')));
  choose(method);
}
async function logout() {
  if (!confirm('Wirklich abmelden? Danach musst du dich wieder mit Benutzername und Passwort anmelden.')) return;
  await guard(async () => { await api('logout', {}); S.me = null; S.csrf = null; showLogin(); });
}

// ---------- Rahmen & Router ----------
let cur = null; // aktuelle Ansicht {refresh}
function shell() {
  const tabs = [['log', 'Bier'], ['other', 'Andere'], ['overview', 'Übersicht'], ['history', 'Verlauf'], ['menu', 'Menü']];
  $root.replaceChildren(
    h('header', { class: 'top' }, h('div', { class: 't' }, S.settings.app_name),
      h('div', { class: 'u' }, S.me.display_name, h('br'), isUM() ? h('span', { class: 'badge' }, ROLE[S.me.role]) : null)),
    h('main', { id: 'view' }),
    h('nav', { class: 'bottom' }, tabs.map(([k, l]) => h('a', { href: '#/' + k, 'data-k': k, html: NAVI[k] + '<span>' + l + '</span>' }))));
}
function updatePendingDot() {
  const a = document.querySelector('nav.bottom a[data-k=menu]'); if (!a) return;
  a.querySelector('.dot')?.remove(); if (isKW() && S.pending > 0) a.append(h('i', { class: 'dot' }, S.pending));
}
async function route() {
  if (!S.me) return;
  if (S.me.must_change_pw) return showForcedChange();
  if (!document.getElementById('view')) shell();
  const parts = (location.hash.replace(/^#\/?/, '') || 'log').split('/');
  const top = parts[0];
  const active = ['log', 'other', 'overview', 'history'].includes(top) ? top : 'menu';
  document.querySelectorAll('nav.bottom a').forEach(a => a.classList.toggle('on', a.dataset.k === active)); updatePendingDot();
  const view = document.getElementById('view');
  const my = ++navSeq; if (navCtl) navCtl.abort(); navCtl = new AbortController(); navLoading = true;
  cur = null; window.scrollTo(0, 0);
  const V = { log: viewLog, other: viewOther, overview: viewOverview, history: viewHistory, menu: viewMenu, pw: viewPw, username: viewUsername, help: viewHelp, changelog: viewChangelog, passkeys: viewPasskeys,
    kasse: window.viewKasse, admin: window.viewAdmin };
  const fn = V[top] || viewLog;
  try {
    view.replaceChildren(h('p', { class: 'mute' }, 'Lade …'));
    const r = await fn(parts.slice(1));
    if (my !== navSeq) return; // inzwischen wurde eine andere Seite gewählt
    view.replaceChildren(h('div', { style: 'display:contents' }, r.el)); cur = r;
  } catch (e) {
    if (my !== navSeq || (e && e.code === 'aborted')) return;
    view.replaceChildren(h('div', { class: 'card bad' }, e.message));
  } finally { if (my === navSeq) navLoading = false; }
}
// Hinweise (Toasts) verschwinden beim Seitenwechsel und blockieren die Navigation nie
window.addEventListener('hashchange', () => document.querySelectorAll('.toast').forEach(t => t.remove()));
document.addEventListener('pointerdown', e => { if (e.target.closest && e.target.closest('nav.bottom')) document.querySelectorAll('.toast').forEach(t => t.remove()); }, true);
window.addEventListener('hashchange', route);
// Tabs der unteren Leiste ersetzen den Verlaufseintrag statt neue anzulegen: Schnelles Tippen belastet die installierte App (WebAPK) sonst
document.addEventListener('click', e => {
  const a = e.target.closest && e.target.closest('nav.bottom a[href^="#/"]'); if (!a) return;
  e.preventDefault(); document.querySelectorAll('.toast').forEach(t => t.remove());
  if (location.hash === a.getAttribute('href')) return;
  history.replaceState(null, '', a.getAttribute('href')); route();
});
setInterval(() => { if (!document.hidden && S.me && !S.me.must_change_pw && isKW()) api('requests_count').then(j => { if (j.pending !== S.pending) { S.pending = j.pending; updatePendingDot(); } }).catch(() => { }); }, 60000);
setInterval(() => { // automatische Aktualisierung (Mehrbenutzer): nur wenn nichts bearbeitet wird
  if (document.hidden || !S.me || S.me.must_change_pw || !cur || !cur.refresh || modalOpen()) return;
  const a = document.activeElement; if (a && /INPUT|SELECT|TEXTAREA/.test(a.tagName)) return;
  cur.refresh().catch(() => {});
}, 30000);
// Beim Zurückkehren in die App (Handy: App aus dem Hintergrund holen, Bildschirm entsperren, Netz wieder da) sofort neu laden.
// Direkt nach dem Aufwecken ist das Netz oft noch nicht bereit: dann bis zu 3× nach kurzer Pause erneut versuchen, statt still alte Daten zu zeigen.
let resumeAt = 0;
function resumeRefresh() {
  if (document.hidden || !S.me || S.me.must_change_pw || Date.now() - resumeAt < 800) return;
  resumeAt = Date.now();
  const run = async n => {
    try { await refreshFree(true); if (cur && cur.refresh && !modalOpen()) await cur.refresh(); }
    catch (e) { if (n < 3 && !(e && e.code === 'aborted')) setTimeout(() => { if (!document.hidden) run(n + 1); }, 1500 * (n + 1)); }
  };
  run(0);
}
document.addEventListener('visibilitychange', resumeRefresh);
window.addEventListener('pageshow', resumeRefresh);
window.addEventListener('focus', resumeRefresh);
window.addEventListener('online', resumeRefresh);

// ---------- Freibier-Anzeige ----------
function paintFree(el) {
  const f = S.free || { left: 0, total: 0 };
  el.replaceChildren(...(f.left > 0 ? [h('span', { class: 'fb-ico' }, '🎉'), h('span', {}, `Freibier! Noch ${f.left} von ${f.total} übrig`)] : []));
  el.style.display = f.left > 0 ? '' : 'none';
  if (el._upd) el._upd(); // Preis unter der Flasche anpassen
}
async function refreshFree(strict) { try { S.free = (await api('free_status')).free; document.querySelectorAll('.freebar').forEach(paintFree); } catch (e) { if (strict) throw e; } }

// ---------- Konfetti (kurz, berührungslos, bei „reduzierte Bewegung“ übersprungen) ----------
function confetti() {
  if (window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  const cv = document.createElement('canvas'), W = innerWidth, H = innerHeight, dpr = Math.min(devicePixelRatio || 1, 2);
  cv.width = W * dpr; cv.height = H * dpr; cv.style.cssText = 'position:fixed;inset:0;width:100%;height:100%;z-index:70;pointer-events:none';
  document.body.append(cv); const x = cv.getContext('2d'); x.scale(dpr, dpr);
  const cols = ['#e53935', '#fbc02d', '#43a047', '#1e88e5', '#8e24aa', '#fb8c00', '#fff'];
  const ps = Array.from({ length: 110 }, () => ({ x: W * (0.15 + Math.random() * 0.7), y: -20 - Math.random() * H * 0.5, vx: (Math.random() - 0.5) * 3, vy: 2 + Math.random() * 3.5,
    w: 6 + Math.random() * 6, h: 4 + Math.random() * 6, r: Math.random() * 6.28, vr: (Math.random() - 0.5) * 0.3, c: cols[(Math.random() * cols.length) | 0] }));
  const t0 = performance.now();
  (function frame(t) {
    const k = t - t0; x.clearRect(0, 0, W, H);
    ps.forEach(p => { p.x += p.vx + Math.sin((k + p.y) / 300); p.y += p.vy; p.r += p.vr; x.save(); x.translate(p.x, p.y); x.rotate(p.r); x.fillStyle = p.c; x.globalAlpha = k > 2000 ? Math.max(0, 1 - (k - 2000) / 600) : 1; x.fillRect(-p.w / 2, -p.h / 2, p.w, p.h); x.restore(); });
    if (k < 2600) requestAnimationFrame(frame); else cv.remove();
  })(t0);
}
let FREE_USE = true; // Schalter „Freibier einlösen“ (bleibt während der Sitzung wie eingestellt)

// ---------- Strich-Erfassung (wiederverwendbar: für sich selbst und für andere) ----------
function logger({ memberId, name, onDone }) {
  const st = { other: false, date: todayStr(), qty: 1, drink: S.drinks[0], busy: false };
  const wrap = h('div', { class: 'stage' });
  const capt = h('div', { class: 'cap' });
  const freeBar = h('div', { class: 'freebar' });
  const ico = h('span', { html: icon(st.drink.icon), style: 'display:contents' });
  const btn = h('button', { class: 'bigbtn', 'aria-label': 'Strich machen', onclick: add }, ico);
  const date = h('input', { type: 'date', max: todayStr(), value: st.date, onchange: () => { st.date = date.value || todayStr(); upd(); } });
  const qtyB = h('b', {}, '1');
  const opt = h('div', { class: 'opt', style: 'display:none' },
    h('label', { class: 'f', style: 'margin-top:0' }, 'Datum des Konsums'), date,
    h('label', { class: 'f' }, 'Anzahl'),
    h('div', { class: 'stepper' }, h('button', { type: 'button', onclick: () => { st.qty = Math.max(1, st.qty - 1); upd(); } }, '−'), qtyB,
      h('button', { type: 'button', onclick: () => { st.qty = Math.min(50, st.qty + 1); upd(); } }, '+')));
  const freeChk = h('input', { type: 'checkbox', checked: FREE_USE, onchange: () => { FREE_USE = freeChk.checked; upd(); } });
  const freeSw = h('label', { class: 'chk freesw', style: 'display:none' }, freeChk, h('span', {}, '🎉 Freibier einlösen'));
  const chk = h('input', { type: 'checkbox', onchange: () => { st.other = chk.checked; if (!st.other) { st.date = todayStr(); st.qty = 1; date.value = st.date; } opt.style.display = st.other ? '' : 'none'; upd(); } });
  const chips = S.drinks.length > 1 ? h('div', { class: 'drinks' }, S.drinks.map(d => h('button', { class: 'chip' + (d.id === st.drink.id ? ' on' : ''), onclick: e => { st.drink = d; chips.querySelectorAll('.chip').forEach(c => c.classList.remove('on')); e.currentTarget.classList.add('on'); upd(); } }, d.name))) : null;
  function upd() {
    ico.innerHTML = icon(st.drink.icon); qtyB.textContent = st.qty;
    const dt = st.other && st.date !== todayStr() ? ' am ' + dDE(st.date) : '';
    // Solange Freibier da ist (nur Striche für heute), wird der Preis um die freien Biere reduziert
    const canFree = (!st.other || st.date === todayStr()) && st.drink.price_cents > 0 && ((S.free && S.free.left) || 0) > 0;
    freeSw.style.display = canFree ? '' : 'none'; freeChk.checked = FREE_USE;
    const fl = canFree && FREE_USE ? Math.min(st.qty, S.free.left) : 0;
    const cost = st.drink.price_cents * (st.qty - fl);
    capt.replaceChildren(...[`${st.qty}× ${st.drink.name} · `, fl > 0 ? h('b', { class: 'ok' }, eur(cost)) : eur(cost), fl > 0 && fl < st.qty ? h('span', { class: 'mute small' }, ` (${fl}× Freibier)`) : null, dt].filter(x => x));
  }
  async function add() {
    if (st.busy) return; st.busy = true; btn.disabled = true; unlockAudio();
    try {
      const date_ = st.other ? st.date : todayStr();
      const gift = !FREE_USE && date_ === todayStr() && st.drink.price_cents > 0 && ((S.free && S.free.left) || 0) > 0; // bewusst bezahlt, obwohl Freibier da war
      const j = await api('entry_add', { member_id: memberId, drink_id: st.drink.id, qty: st.qty, date: date_, client_id: uuid(), no_free: gift ? 1 : 0 });
      btn.classList.remove('pop'); void btn.offsetWidth; btn.classList.add('pop'); navigator.vibrate && navigator.vibrate(30); playPop();
      if (j.free) { S.free = j.free; document.querySelectorAll('.freebar').forEach(paintFree); }
      const who = memberId === S.me.id ? '' : ' für ' + name;
      const fu = j.free_used || 0, rest = st.qty - fu;
      const msg = gift && fu === 0
        ? `🎉 Du gönnst jemand anderem ein Freigetränk mehr, Danke! (${st.qty}× ${st.drink.name}${who} · offen: ${j.member_open_strokes})`
        : fu > 0
        ? `🎉 ${memberId === S.me.id ? 'Du hast' : name + ' hat'} ${fu === 1 ? 'ein Freibier' : fu + ' Freibier'} eingelöst!` + (rest > 0 ? ` (+ ${rest} normal)` : '') + (j.free && j.free.left > 0 ? ` Noch ${j.free.left} übrig.` : '')
        : `✓ ${st.qty}× ${st.drink.name}${who}${date_ !== todayStr() ? ' (' + dDE(date_) + ')' : ''} · offen: ${j.member_open_strokes}`;
      if (gift && fu === 0) confetti();
      toast(msg, { ms: fu > 0 || gift ? 6000 : undefined, action: 'Rückgängig', fn: async () => { for (const id of (j.ids || [j.id])) await api('entry_void', { id }); await refreshFree(); toast('Strich zurückgenommen'); onDone && onDone(); } });
      if (st.other) { chk.checked = false; st.other = false; st.qty = 1; st.date = todayStr(); date.value = st.date; opt.style.display = 'none'; }
      upd(); onDone && onDone(j);
    } catch (e) { toast(e.message, { err: 1 }); }
    finally { st.busy = false; btn.disabled = false; }
  }
  freeBar._upd = upd; paintFree(freeBar); upd();
  wrap.append(...[freeBar, chips, btn, capt, freeSw, h('label', { class: 'chk', style: 'margin-top:10px' }, chk, 'Für einen anderen Tag / mehrere eintragen'), opt].filter(Boolean));
  return wrap;
}

// ---------- Ansicht: Bier loggen ----------
async function viewLog() {
  const info = h('div'); const today = h('div');
  const log = logger({ memberId: S.me.id, name: S.me.display_name, onDone: () => refresh() });
  async function refresh() {
    refreshFree();
    const j = await api('history', undefined, { limit: 60 });
    const t = todayStr(); const mine = j.entries.filter(e => !e.voided && e.consumed_on === t);
    const n = mine.reduce((a, e) => a + e.qty, 0);
    info.replaceChildren(...[h('div', { class: 'stats3' },
      h('div', { class: 'tile' }, h('b', {}, n), h('span', {}, 'heute')),
      h('div', { class: 'tile' }, h('b', {}, j.summary.open_strokes), h('span', {}, 'offene Striche')),
      h('div', { class: 'tile' }, h('b', { class: j.summary.open_cents > 0 ? 'warn' : 'ok' }, eur(Math.max(0, j.summary.open_cents))), h('span', {}, j.summary.open_cents < 0 ? 'Guthaben ' + eur(-j.summary.open_cents) : 'offen'))),
      j.summary.old_open_cents > 0 ? h('div', { class: 'mute small', style: 'text-align:center;margin-top:6px' }, 'darin enthalten: Altschuld ' + eur(j.summary.old_open_cents)) : null].filter(Boolean)); // null würde als Text „null“ erscheinen
    today.replaceChildren(...(mine.length ? [h('h2', {}, 'Heute eingetragen'), h('div', { class: 'list' }, mine.map(e => h('div', { class: 'item' },
      h('div', { class: 'grow' }, `${e.qty}× ${e.drink}`, e.by_other ? h('span', { class: 'tag by' }, 'durch ' + e.created_by_name) : null,
        h('div', { class: 'mute small' }, new Date(e.created_at.replace(' ', 'T')).toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit' }) + ' Uhr')),
      e.can_void ? h('button', { class: 'btn sec sm', onclick: () => guard(async () => { await api('entry_void', { id: e.id }); toast('Strich zurückgenommen'); refresh(); }) }, 'Zurück') : null)))] : []));
  }
  await refresh();
  if (!S.me.is_member) return { el: [h('div', { class: 'card' }, 'Du bist nicht als Mitglied der Bierliste geführt – du kannst aber Striche für andere machen.'), h('button', { class: 'btn block', onclick: () => location.hash = '#/other' }, '👥 Strich für jemand anderen machen')] };
  return { el: [info, h('div', { class: 'card', style: 'margin-top:12px' }, log),
    h('button', { class: 'btn sec block', onclick: () => location.hash = '#/other' }, '👥 Strich für jemand anderen machen'), today], refresh };
}

// ---------- Ansicht: Für andere ----------
const RECENT_KEY = 'gk_recent';
function recent() { try { return JSON.parse(localStorage.getItem(RECENT_KEY) || '[]'); } catch (e) { return []; } }
function pushRecent(id) { try { const r = [id, ...recent().filter(x => x !== id)].slice(0, 6); localStorage.setItem(RECENT_KEY, JSON.stringify(r)); } catch (e) { } }
function logFor(m, after) {
  let close; const lg = logger({ memberId: m.id, name: m.display_name, onDone: j => { if (j) { pushRecent(m.id); close(); } after && after(); } });
  close = modal('Strich für ' + m.display_name, lg);
}
async function viewOther() {
  const { members } = await api('members');
  const list = members.filter(m => m.id !== S.me.id);
  const q = h('input', { type: 'search', placeholder: '🔍 Name suchen …', autocomplete: 'off', oninput: draw });
  const out = h('div');
  const btn = m => h('button', { class: 'person', onclick: () => logFor(m) }, h('span', { class: 'av sm' }, initials(m.display_name)), h('span', { class: 'n' }, m.display_name));
  function draw() {
    const s = norm(q.value.trim()); out.replaceChildren();
    const f = list.filter(m => norm(m.display_name).includes(s));
    if (!f.length) { out.append(h('p', { class: 'mute' }, 'Niemand gefunden.')); return; }
    if (!s) {
      const rec = recent().map(id => list.find(m => m.id === id)).filter(Boolean);
      if (rec.length) out.append(h('div', { class: 'letter' }, '⏱ Zuletzt'), h('div', { class: 'people' }, rec.map(btn)));
    }
    let L = '', grid;
    for (const m of f) {
      const l = (m.display_name[0] || '#').toUpperCase();
      if (l !== L && !s) { L = l; out.append(h('div', { class: 'letter' }, l)); grid = h('div', { class: 'people' }); out.append(grid); }
      if (s && !grid) { grid = h('div', { class: 'people' }); out.append(grid); }
      grid.append(btn(m));
    }
  }
  draw();
  return { el: [h('h2', {}, 'Strich für andere'), h('p', { class: 'mute small', style: 'margin-top:0' }, 'Person antippen, dann Bier loggen. Es wird festgehalten, dass du den Strich gemacht hast.'), h('div', { class: 'search' }, q), out] };
}

// ---------- Ansicht: Übersicht ----------
async function viewOverview() {
  const box = h('div'); let sort = 'open', q = '';
  const search = h('input', { type: 'search', placeholder: '🔍 Name suchen …', oninput: () => { q = norm(search.value); draw(); } });
  let data;
  const sortBtn = h('button', { class: 'btn sec sm', onclick: () => { sort = sort === 'open' ? 'name' : 'open'; draw(); } });
  async function refresh() { data = await api('overview'); draw(); }
  function draw() {
    sortBtn.textContent = sort === 'open' ? '↓ nach Offen' : 'A–Z nach Name';
    let m = data.members.filter(x => norm(x.display_name).includes(q));
    if (sort === 'open') m.sort((a, b) => b.open_cents - a.open_cents || a.display_name.localeCompare(b.display_name, 'de')); else m.sort((a, b) => a.display_name.localeCompare(b.display_name, 'de'));
    const sumS = data.members.reduce((a, x) => a + Math.max(0, x.open_strokes), 0), sumC = data.members.reduce((a, x) => a + Math.max(0, x.open_cents), 0);
    put(box,
      h('div', { class: 'stats3' }, h('div', { class: 'tile' }, h('b', {}, sumS), h('span', {}, 'offene Striche')), h('div', { class: 'tile' }, h('b', {}, eur(sumC)), h('span', {}, 'offen gesamt')), h('div', { class: 'tile' }, h('b', {}, data.members.filter(x => x.open_cents > 0).length), h('span', {}, 'Personen mit offen'))),
      h('div', { class: 'row sp', style: 'margin:12px 0 4px' }, h('h2', { style: 'margin:0' }, 'Wer hat wie viel offen?'), sortBtn),
      h('div', { class: 'list' }, m.map(x => {
        const tag = h('div', { class: 'item', style: isKW() ? 'cursor:pointer' : '', onclick: isKW() ? () => location.hash = '#/kasse/m/' + x.id : null },
          h('span', { class: 'av sm' }, initials(x.display_name)),
          h('div', { class: 'grow' }, x.display_name, x.id === S.me.id ? h('span', { class: 'tag' }, 'du') : null, !x.active ? h('span', { class: 'tag off' }, 'inaktiv') : null,
            h('div', { class: 'mute small' }, x.last_entry ? 'zuletzt ' + dDE(x.last_entry) : 'noch kein Strich')),
          h('div', { class: 'right' }, h('div', { class: 'amt ' + (x.open_cents > 0 ? 'warn' : 'ok') }, x.open_cents < 0 ? '+' + eur(-x.open_cents) : eur(x.open_cents)),
            h('div', { class: 'mute small' }, x.open_strokes + (x.open_strokes === 1 ? ' Strich' : ' Striche'))));
        return tag;
      })), m.length ? null : h('p', { class: 'mute' }, 'Niemand gefunden.'));
  }
  await refresh();
  return { el: [h('div', { class: 'search', style: 'top:calc(48px + env(safe-area-inset-top))' }, search), box], refresh };
}

// ---------- Ansicht: Verlauf ----------
const voidInfo = (name, ts, reason) => 'storniert' + (name ? ' von ' + name : '') + (ts ? ' am ' + new Date(ts.replace(' ', 'T')).toLocaleString('de-DE', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' }) : '') + (reason ? ' · ' + reason : '');
function entriesList(entries, reload, canVoid = true) {
  const groups = {}; entries.forEach(e => (groups[e.consumed_on] = groups[e.consumed_on] || []).push(e));
  return Object.keys(groups).sort().reverse().map(d => h('div', {}, h('div', { class: 'letter', style: 'top:auto;position:static;background:none' }, dRel(d)),
    h('div', { class: 'list' }, groups[d].map(e => h('div', { class: 'item' },
      h('div', { class: 'grow' + (e.voided ? ' void' : '') }, `${e.qty}× ${e.drink} · ${eur(e.price_cents * e.qty)}`,
        e.by_other ? h('span', { class: 'tag by' }, 'durch ' + e.created_by_name) : null,
        e.voided ? h('span', { class: 'tag off' }, 'storniert') : (e.free === 2 ? h('span', { class: 'tag by' }, 'Kasse übernimmt') : e.free ? h('span', { class: 'tag by' }, '🎉 Freibier') : (e.open_qty === 0 ? h('span', { class: 'tag' }, 'bezahlt') : null)),
        h('div', { class: 'mute small' }, 'erfasst ' + new Date(e.created_at.replace(' ', 'T')).toLocaleString('de-DE', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' }) + (e.member_name ? ' · ' + e.member_name : '')),
        e.voided ? h('div', { class: 'small bad vinfo' }, voidInfo(e.voided_by_name, e.voided_at, e.void_reason)) : null),
      canVoid && e.can_void ? h('button', { class: 'btn sec sm', onclick: () => { if (!confirm('Strich wirklich zurücknehmen?')) return; guard(async () => { await api('entry_void', { id: e.id }); toast('Strich zurückgenommen'); reload(); }); } }, 'Zurücknehmen') : null)))));
}
async function viewHistory() {
  const box = h('div');
  async function refresh() {
    const j = await api('history', undefined, { limit: 300 }); const s = j.summary;
    put(box,
      h('div', { class: 'grid4' }, [['Striche gesamt', s.total_strokes], ['Offene Striche', s.open_strokes], ['Gesamtbetrag', eur(s.charged_cents)]].concat(s.old_cents > 0 ? [['Altschuld', eur(s.old_cents)]] : [], [['Offen', eur(s.open_cents)]]).map(([l, v]) => h('div', { class: 'tile' }, h('b', {}, v), h('span', {}, l)))),
      j.old_debts.some(o => !o.voided) ? [h('h2', {}, 'Altschulden'), h('div', { class: 'list' }, j.old_debts.filter(o => !o.voided).map(o => h('div', { class: 'item' }, h('div', { class: 'grow' }, dDE(o.booked_on, true), h('div', { class: 'mute small' }, o.note || '')), h('div', { class: 'amt warn' }, eur(o.amount_cents)))))] : null,
      h('h2', {}, 'Meine Striche'), entriesList(j.entries, refresh), j.entries.length ? null : h('p', { class: 'mute' }, 'Noch keine Striche.'),
      j.payments.length ? [h('h2', {}, 'Meine Zahlungen'), h('div', { class: 'list' }, j.payments.map(p => h('div', { class: 'item' }, h('div', { class: 'grow' + (p.voided ? ' void' : '') }, dDE(p.paid_on, true), p.strokes != null ? h('span', { class: 'tag' }, p.strokes + ' Striche') : null, p.note ? h('div', { class: 'mute small' }, p.note) : null, p.voided ? h('div', { class: 'small bad vinfo' }, voidInfo(p.voided_by_name, p.voided_at)) : null), h('div', { class: 'amt ok' + (p.voided ? ' void' : '') }, eur(p.amount_cents)))))] : null);
  }
  await refresh(); return { el: [box], refresh };
}


// ---------- App installieren (Android: Systemdialog, iPhone: Anleitung) ----------
let deferredInstall = null;
window.addEventListener('beforeinstallprompt', e => { e.preventDefault(); deferredInstall = e; try { const b = document.getElementById('install-login'); if (b) b.style.display = ''; } catch (x) { } });
window.addEventListener('appinstalled', () => { deferredInstall = null; try { localStorage.setItem('gk_installed', '1'); } catch (x) { } toast('✓ App installiert'); document.querySelectorAll('[data-install]').forEach(x => x.remove()); });
const isStandalone = () => window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
const isIOS = () => /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
const isIOSSafari = () => isIOS() && !/CriOS|FxiOS|EdgiOS|OPiOS|GSA|Instagram|FBAN|FBAV/.test(navigator.userAgent);
const isMobileDev = () => isIOS() || /Android/i.test(navigator.userAgent);
const canOfferInstall = () => !isStandalone() && isMobileDev();
async function installApp() {
  if (deferredInstall) { const d = deferredInstall; deferredInstall = null; d.prompt(); try { await d.userChoice; } catch (e) { } return; }
  const steps = isIOS()
    ? (isIOSSafari()
      ? ['Tippe unten in Safari auf das Teilen-Symbol (Quadrat mit Pfeil nach oben).', 'Scrolle nach unten und wähle „Zum Home-Bildschirm“.', 'Tippe oben rechts auf „Hinzufügen“.']
      : ['Auf dem iPhone geht die Installation nur in Safari. Öffne diese Seite in Safari (Link kopieren und dort einfügen).', 'Dort: Teilen-Symbol → „Zum Home-Bildschirm“ → „Hinzufügen“.'])
    : ['Öffne das Browser-Menü (drei Punkte oben rechts) in Chrome.', 'Wähle „App installieren“ oder „Zum Startbildschirm hinzufügen“.', 'Bestätige mit „Installieren“.'];
  modal('App installieren', h('div', {}, h('p', { class: 'mute' }, 'So kommt die Bierliste als App auf deinen Startbildschirm:'), h('ol', { style: 'padding-left:20px;line-height:1.6' }, steps.map(t => h('li', {}, t))),
    h('p', { class: 'mute small' }, 'Danach startest du die Bierliste direkt über das Symbol – wie eine normale App.')));
}

// ---------- Ansicht: Menü ----------
async function viewMenu() {
  const freeLink = () => h('a', { class: 'item', href: '#/admin/free', style: 'text-decoration:none;color:inherit' }, h('div', { class: 'grow' }, '🎉 Freibier', S.free.left > 0 ? h('span', { class: 'tag by' }, S.free.left + ' von ' + S.free.total) : null, h('div', { class: 'mute small' }, 'Freibier bereitstellen und verwalten')), h('span', { class: 'mute' }, '›'));
  const reqLink = () => h('a', { class: 'item', href: '#/admin/requests', style: 'text-decoration:none;color:inherit' }, h('div', { class: 'grow' }, '📨 Löschanträge', S.pending > 0 ? h('span', { class: 'tag by' }, S.pending + ' offen') : null, h('div', { class: 'mute small' }, 'Anträge der Benutzerverwalter prüfen')), h('span', { class: 'mute' }, '›'));
  const link = (href, t, sub) => h('a', { class: 'item', href, style: 'text-decoration:none;color:inherit' }, h('div', { class: 'grow' }, t, sub ? h('div', { class: 'mute small' }, sub) : null), h('span', { class: 'mute' }, '›'));
  return { el: [h('div', { class: 'card' }, h('div', { class: 'row' }, h('span', { class: 'av' }, initials(S.me.display_name)), h('div', {}, h('b', {}, S.me.display_name), h('div', { class: 'mute small' }, '@' + S.me.username + ' · ' + ROLE[S.me.role])))),
    isKW() ? [h('h2', {}, 'Kassenwart'), h('div', { class: 'list' }, link('#/kasse', '💶 Kasse & Zahlungen', 'Offene Beträge, Zahlungen, Abrechnung'), link('#/kasse/entries', '📋 Alle Striche', 'Auflistung, Filter, CSV-Export'), link('#/kasse/stats', '📊 Statistik', 'Gesamt, Monate, Rangliste'), link('#/kasse/drinks', '🍺 Getränke & Preis', 'Preis festlegen'), link('#/kasse/stock', '📦 Einkauf & Bestand', 'Einkäufe, Inventur, Schwund'), freeLink(), link('#/admin/chips', '📟 Bekannte NFC-Chips', 'Chips ansehen, Personen zuordnen'), link('#/admin/chipmatrix', '🧩 Chip-Zuordnung', 'Wer hat welchen Chip? Tabelle, Suche und Zuweisung'), isAdmin() ? null : link('#/admin/users', '👤 Benutzer verwalten', 'Anlegen, bearbeiten, Passwörter'), isAdmin() ? null : reqLink())] : null,
    isVerwalter() ? [h('h2', {}, 'Benutzerverwaltung'), h('div', { class: 'list' }, link('#/admin/users', '👤 Benutzer verwalten', 'Neue Benutzer anlegen, Passwörter zurücksetzen'), link('#/admin/requests', '📨 Meine Löschanträge', 'Stand der Anträge an Admin/Kassenwart'))] : null,
    isAdmin() ? [h('h2', {}, 'Server-Admin'), h('div', { class: 'list' }, freeLink(), link('#/admin/users', '👤 Benutzer verwalten', 'Anlegen, Rollen, Passwörter'), reqLink(), link('#/admin/backups', '💾 Datensicherung', 'Wöchentliche Backups, Download, Wiederherstellen'), link('#/admin/terminal', '📟 Plopp-Terminal', 'Geräte, Einstellungen, Admin-PIN, NFC-Chips'), link('#/admin/updates', '⬇️ Updates', 'Neue Version prüfen und mit einem Klick installieren'), link('#/admin/settings', '⚙️ Einstellungen & QR-Code', 'Adressen, Aushang, Protokoll'))] : null,
    h('h2', {}, 'Konto'), h('div', { class: 'list' },
      S.me.can_change_pw ? link('#/username', '👤 Benutzername ändern', 'Aktuell: @' + S.me.username + ' · angezeigt als ' + S.me.display_name) : null,
      S.settings.sound_enabled ? h('button', { class: 'item', onclick: () => guard(toggleSound) }, h('div', { class: 'grow' }, '🔊 Ton beim Anstreichen', h('div', { class: 'mute small' }, 'Plopp wie beim Öffnen eines Kronkorkens')), h('span', { class: 'tag' + (S.me.sound_on ? '' : ' off') }, S.me.sound_on ? 'an' : 'aus')) : null,
      S.me.can_change_pw && pkSupported() ? link('#/passkeys', '🔐 Fingerabdruck / Face ID', 'Mit dem Handy anmelden, ohne Passwort') : null,
      S.me.can_change_pw ? link('#/pw', '🔑 Passwort / PIN / Muster ändern', 'Aktuell: ' + METHODS[S.me.login_method || 'password']) : h('div', { class: 'item mute' }, '🔑 Anmeldung ändern nicht erlaubt (Kassenwart/Admin fragen)'),
      h('button', { class: 'item', onclick: logout }, h('div', { class: 'grow bad' }, '↩ Abmelden'))),
    h('h2', {}, 'Info'), h('div', { class: 'list' }, canOfferInstall() ? h('button', { class: 'item', 'data-install': '1', onclick: installApp }, h('div', { class: 'grow' }, '📲 App installieren', h('div', { class: 'mute small' }, 'Bierliste auf den Startbildschirm legen')), h('span', { class: 'mute' }, '›')) : null, link('#/help', '❓ Hilfe', 'So funktioniert die Bierliste'), link('#/changelog', '🆕 Was ist neu?', 'Änderungen in Version ' + S.version)),
    h('p', { class: 'mute small', style: 'text-align:center;margin-top:20px' }, 'Getränkekasse · Version ' + S.version + (S.versionDate ? ' vom ' + dDE(S.versionDate) : ''))] };
}
async function viewUsername() {
  if (!S.me.can_change_pw) return { el: [h('div', { class: 'card' }, 'Du darfst deine Zugangsdaten nicht selbst ändern. Bitte den Kassenwart oder Admin fragen.')] };
  const cur = secretInput(S.me.login_method || 'password', { label: 'Aktuelle Anmeldung' });
  const nu = h('input', { type: 'text', value: S.me.username, autocapitalize: 'none', autocomplete: 'off', autocorrect: 'off', maxLength: 32 });
  const err = h('div', { class: 'bad small', style: 'min-height:1.3em;margin:8px 0;text-align:center' });
  const btn = h('button', { class: 'btn block', type: 'button' }, 'Benutzernamen speichern');
  btn.onclick = async () => {
    err.textContent = ''; const name = nu.value.trim();
    if (!/^[\p{L}\p{N}._-]{2,32}$/u.test(name)) { err.textContent = 'Benutzername: 2–32 Zeichen (Buchstaben, Zahlen, . _ -)'; return; }
    if (!cur.value()) { err.textContent = 'Bitte zur Bestätigung die aktuelle Anmeldung eingeben'; return; }
    btn.disabled = true;
    try {
      const j = await api('change_username', { username: name, current: cur.value() });
      S.me.username = j.username; try { localStorage.setItem(LAST_USER, j.username); } catch (e) { }
      toast('✓ Benutzername geändert: ' + j.username); history.back();
    } catch (x) { err.textContent = x.message; btn.disabled = false; cur.clear(); }
  };
  return { el: [h('h2', {}, 'Benutzername ändern'), h('div', { class: 'card' },
    h('p', { class: 'mute small', style: 'margin-top:0' }, 'Mit dem Benutzernamen meldest du dich an. Der Name, der in der Liste angezeigt wird (', h('b', {}, S.me.display_name), '), bleibt unverändert – den kann nur der Admin ändern. Deine Striche und Zahlungen sind davon nicht betroffen.'),
    h('label', { class: 'f' }, 'Neuer Benutzername'), nu,
    h('label', { class: 'f' }, 'Zur Bestätigung: aktuelle(s) ' + METHODS[S.me.login_method || 'password']), cur.el, err, btn)] };
}
async function viewPw() { return { el: [h('h2', {}, 'Anmeldung ändern'), h('div', { class: 'card' }, credForm(false))] }; }

// ---------- Start ----------
async function boot() {
  const j = await api('me');
  S.settings = j.settings || {}; S.version = j.version || ''; S.versionDate = j.version_date || '';
  if (!j.user) { S.me = null; return showLogin(); }
  S.me = j.user; S.csrf = j.csrf; S.drinks = j.drinks || [];
  if (S.me.must_change_pw) return showForcedChange();
  if (location.search.includes('plopp')) { history.replaceState(null, '', location.pathname + '#/log'); }
  S.pending = j.pending_requests || 0; S.free = j.free || { left: 0, total: 0 };
  $root.replaceChildren(); route(); checkNewVersion(); promptRequests(); preloadSound();
}
// Beim Anmelden/App-Start: Kassenwart und Admin auf offene Löschanträge hinweisen
function promptRequests() {
  if (!isKW() || !(S.pending > 0)) return;
  try { if (sessionStorage.getItem('gk_req_prompt') === String(S.pending)) return; sessionStorage.setItem('gk_req_prompt', String(S.pending)); } catch (e) { }
  const close = modal('Anträge zur Prüfung', h('div', {}, h('p', { style: 'margin-top:0' }, S.pending === 1 ? 'Es liegt 1 Löschantrag eines Benutzerverwalters vor.' : 'Es liegen ' + S.pending + ' Löschanträge von Benutzerverwaltern vor.'), h('p', { class: 'mute small' }, 'Erst nach deiner Prüfung wird ein Benutzer entfernt.'),
    h('div', { class: 'btns' }, h('button', { class: 'btn', onclick: () => { close(); location.hash = '#/admin/requests'; } }, 'Jetzt prüfen'), h('button', { class: 'btn sec', onclick: () => close() }, 'Später'))));
}
if ('serviceWorker' in navigator) navigator.serviceWorker.register('sw.js').catch(() => { });
boot().catch(e => { $root.replaceChildren(h('div', { class: 'login' }, h('h1', {}, 'Offline?'), h('p', { class: 'mute' }, e.message), h('button', { class: 'btn block', onclick: () => location.reload() }, 'Erneut versuchen'))); });
