'use strict';
/* Getränkekasse – Eingabe-Komponenten für Passwort, PIN-Feld und 3×3-Wischmuster */
const METHODS = { password: 'Passwort', pin: 'PIN', pattern: 'Wischmuster' };

// Schutz gegen das „Verschwinden“ der Eingabe: Schließt der Nutzer die Vorschläge des Handys (Google Passwortmanager/Autofill) durch Tippen daneben,
// leert der Browser manchmal das Feld, ohne dass ein Tastaturereignis passiert. Ein vom Nutzer gelöschtes Feld meldet sich dagegen per „input“.
// Darum merken wir uns den letzten vom Nutzer getippten Wert und stellen ihn wieder her, wenn das Feld still leer wurde.
// Eigenes Leeren im Code bitte mit clearField() machen.
function keepValue(inp) {
  let last = inp.value;
  inp.addEventListener('input', () => { last = inp.value; });
  const fix = () => { if (inp.value === '' && last !== '') inp.value = last; };
  const later = () => { setTimeout(fix, 0); setTimeout(fix, 300); };
  ['focus', 'blur', 'change'].forEach(ev => inp.addEventListener(ev, later));
  document.addEventListener('visibilitychange', later); window.addEventListener('focus', later);
  return inp;
}
function clearField(inp) { inp.value = ''; inp.dispatchEvent(new Event('input')); }

// ---------- PIN-Feld (Ziffernblock) ----------
function pinPad({ onSubmit, onChange, submitLabel = '✓', min = 4, max = 8 } = {}) {
  let v = '';
  const dots = h('div', { class: 'pin-dots', 'aria-live': 'polite' });
  const draw = () => { dots.replaceChildren(...Array.from({ length: Math.max(4, v.length) }, (_, i) => h('i', { class: i < v.length ? 'on' : '' }))); onChange && onChange(v); };
  const add = d => { if (v.length < max) { v += d; draw(); } };
  const del = () => { v = v.slice(0, -1); draw(); };
  const ok = () => { if (v.length < min) { dots.classList.add('shake'); setTimeout(() => dots.classList.remove('shake'), 400); return; } onSubmit && onSubmit(v); };
  const key = (label, fn, cls) => h('button', { type: 'button', class: 'key ' + (cls || ''), onclick: fn, 'aria-label': label }, label);
  const keys = [1, 2, 3, 4, 5, 6, 7, 8, 9].map(n => key(String(n), () => add(String(n)))).concat([key('⌫', del, 'fn'), key('0', () => add('0')), onSubmit ? key(submitLabel, ok, 'go') : h('span')]);
  const el = h('div', { class: 'pinpad', tabindex: 0, onkeydown: e => {
    if (/^\d$/.test(e.key)) { add(e.key); e.preventDefault(); } else if (e.key === 'Backspace') { del(); e.preventDefault(); } else if (e.key === 'Enter') { ok(); e.preventDefault(); } } },
    dots, h('div', { class: 'keys' }, keys));
  draw();
  return { el, value: () => v, clear() { v = ''; draw(); }, focus() { el.focus({ preventScroll: true }); } };
}

// ---------- 3×3-Wischmuster ----------
function patternPad({ onDone, min = 4 } = {}) {
  let seq = [], drawing = false, pointer = null, locked = false;
  const NS = 'http://www.w3.org/2000/svg';
  const svg = document.createElementNS(NS, 'svg'); svg.setAttribute('viewBox', '0 0 100 100'); svg.setAttribute('class', 'pat-svg');
  const line = document.createElementNS(NS, 'polyline'); svg.append(line);
  const dots = Array.from({ length: 9 }, (_, i) => h('div', { class: 'pdot', 'data-i': i + 1 }, h('span')));
  const el = h('div', { class: 'pat', role: 'application', 'aria-label': 'Wischmuster zeichnen' }, svg, ...dots);
  const center = i => [((i - 1) % 3 + 0.5) * 100 / 3, (Math.floor((i - 1) / 3) + 0.5) * 100 / 3];
  function render() {
    const pts = seq.map(center); if (drawing && pointer) pts.push(pointer);
    line.setAttribute('points', pts.map(p => p.join(',')).join(' '));
    dots.forEach((d, k) => d.classList.toggle('on', seq.includes(k + 1)));
  }
  function posOf(e) { const r = el.getBoundingClientRect(); return [(e.clientX - r.left) / r.width * 100, (e.clientY - r.top) / r.height * 100]; }
  function hit([x, y]) { for (let i = 1; i <= 9; i++) { const [cx, cy] = center(i); if (Math.hypot(x - cx, y - cy) < 13) return i; } return 0; }
  function addNode(n) {
    if (!n || seq.includes(n)) return;
    if (seq.length) { // Punkt dazwischen automatisch mitnehmen (wie bei Android), z. B. 1→3 nimmt 2 mit
      const a = seq[seq.length - 1] - 1, b = n - 1, ra = Math.floor(a / 3), ca = a % 3, rb = Math.floor(b / 3), cb = b % 3;
      if ((ra + rb) % 2 === 0 && (ca + cb) % 2 === 0) { const mid = ((ra + rb) / 2) * 3 + (ca + cb) / 2 + 1; if (!seq.includes(mid)) seq.push(mid); }
    }
    seq.push(n); navigator.vibrate && navigator.vibrate(8);
  }
  el.addEventListener('pointerdown', e => { if (locked) return; e.preventDefault(); el.setPointerCapture(e.pointerId); seq = []; drawing = true; el.classList.remove('err', 'ok'); pointer = posOf(e); addNode(hit(pointer)); render(); });
  el.addEventListener('pointermove', e => { if (!drawing) return; pointer = posOf(e); addNode(hit(pointer)); render(); });
  const end = () => {
    if (!drawing) return; drawing = false; pointer = null; render();
    if (seq.length < min) { el.classList.add('err'); locked = true; setTimeout(() => { locked = false; api_clear(); }, 700); onDone && onDone(null, 'Mindestens ' + min + ' Punkte verbinden'); return; }
    onDone && onDone(seq.join(''));
  };
  el.addEventListener('pointerup', end); el.addEventListener('pointercancel', end);
  function api_clear() { seq = []; drawing = false; pointer = null; el.classList.remove('err', 'ok'); render(); }
  return { el, clear: api_clear, value: () => seq.length >= min ? seq.join('') : '', fail() { el.classList.add('err'); locked = true; setTimeout(() => { locked = false; api_clear(); }, 700); }, ok() { el.classList.add('ok'); } };
}

// ---------- Eingabe der aktuellen Anmeldung (für Login und "aktuell") ----------
// onSubmit(secret) wird bei Enter / ✓ / fertigem Muster aufgerufen. value() liefert das zuletzt Eingegebene.
function secretInput(method, { onSubmit, label, autocomplete = 'current-password' } = {}) {
  if (method === 'pin') {
    const p = pinPad({ onSubmit, submitLabel: onSubmit ? '✓' : '' , min: 4 });
    return { el: p.el, value: p.value, clear: p.clear, focus: p.focus, method };
  }
  if (method === 'pattern') {
    let val = ''; const msg = h('div', { class: 'small mute', style: 'text-align:center;min-height:1.4em' }, 'Muster zeichnen');
    const p = patternPad({ onDone: (s, err) => { if (err) { val = ''; msg.textContent = err; return; } val = s; msg.textContent = onSubmit ? '' : '✓ Muster erfasst'; onSubmit && onSubmit(s); } });
    return { el: h('div', { class: 'patwrap' }, p.el, msg), value: () => val, clear() { val = ''; p.clear(); msg.textContent = 'Muster zeichnen'; }, fail: p.fail, focus() { }, method };
  }
  const pw = keepValue(h('input', { type: 'password', autocomplete, autocapitalize: 'none', 'aria-label': label || 'Passwort', onkeydown: e => { if (e.key === 'Enter' && onSubmit) { e.preventDefault(); onSubmit(pw.value); } } }));
  const show = h('input', { type: 'checkbox', onchange: () => pw.type = show.checked ? 'text' : 'password' });
  return { el: h('div', {}, pw, h('label', { class: 'chk' }, show, 'Anzeigen')), value: () => pw.value, clear() { clearField(pw); }, focus() { pw.focus(); }, method };
}

// ---------- Passwortfeld ohne Autofill ----------
// type=password löst auf dem Handy Passwortmanager und „Starkes Passwort vorschlagen“ aus; das Überspringen dieser Vorschläge leert oft das Feld.
// Darum ein normales Textfeld, das per CSS als Punkte erscheint. Der Passwortmanager greift dort nicht ein.
const MASKABLE = !!(window.CSS && CSS.supports && CSS.supports('-webkit-text-security', 'disc'));
function secretField(placeholder, extra = {}) {
  const inp = keepValue(h('input', Object.assign({ type: MASKABLE ? 'text' : 'password', class: MASKABLE ? 'secret' : '', autocomplete: 'off', autocapitalize: 'none', autocorrect: 'off', spellcheck: false,
    name: 'f' + Math.random().toString(36).slice(2, 8), placeholder, 'data-lpignore': 'true', 'data-1p-ignore': 'true', 'data-form-type': 'other', 'aria-label': placeholder }, extra)));
  const show = h('input', { type: 'checkbox', onchange: () => { if (MASKABLE) inp.classList.toggle('shown', show.checked); else inp.type = show.checked ? 'text' : 'password'; } });
  return { input: inp, el: h('div', {}, inp, h('label', { class: 'chk' }, show, 'Anzeigen')) };
}
// Einmalige Eingabe einer neuen Anmeldung (Passwort, PIN oder Muster). onSubmit(wert) kommt bei „Weiter“, ✓ oder fertigem Muster.
function entryPad(method, { onSubmit, placeholder = 'Neues Passwort (mind. 6 Zeichen)', btn = 'Weiter' } = {}) {
  if (method === 'pin') {
    const p = pinPad({ onSubmit, submitLabel: '✓' });
    return { el: h('div', { class: 'patwrap' }, p.el), clear: p.clear, focus: p.focus, fail() { p.clear(); } };
  }
  if (method === 'pattern') {
    const msg = h('div', { class: 'small mute', style: 'text-align:center;min-height:1.4em;margin-top:6px' }, 'Muster zeichnen (mind. 4 Punkte)');
    const p = patternPad({ onDone: (s, err) => { if (err) { msg.textContent = err; return; } msg.textContent = ''; onSubmit(s); } });
    return { el: h('div', { class: 'patwrap' }, p.el, msg), clear: () => { p.clear(); }, fail: () => p.fail(), focus() { } };
  }
  const f = secretField(placeholder, { onkeydown: e => { if (e.key === 'Enter') { e.preventDefault(); onSubmit(f.input.value); } } });
  const go = h('button', { class: 'btn block', type: 'button', style: 'margin-top:10px', onclick: () => onSubmit(f.input.value) }, btn);
  return { el: h('div', {}, f.el, go), clear() { clearField(f.input); }, fail() { clearField(f.input); f.input.focus(); }, focus() { f.input.focus(); } };
}

// ---------- Neues Geheimnis festlegen (mit Wiederholung) ----------
// Gibt { el, value() } zurück. value() ist null, solange nichts Gültiges bestätigt wurde.
function newSecretPicker(method, onChange) {
  let val = null; const set = v => { val = v; onChange && onChange(v); };
  const msg = h('div', { class: 'small', style: 'text-align:center;min-height:1.5em;margin-top:6px' });
  const info = (t, cls) => { msg.className = 'small ' + (cls || 'mute'); msg.textContent = t; msg.style.textAlign = 'center'; };
  if (method === 'password') {
    const fa = secretField('Neues Passwort (mind. 6 Zeichen)'), fb = secretField('Wiederholen'); const a = fa.input, b = fb.input; fb.input.style.marginTop = '8px';
    const chk = () => { if (!a.value && !b.value) { info(''); return set(null); } if (a.value.length < 6) { info('Mindestens 6 Zeichen', 'warn'); return set(null); }
      if (a.value !== b.value) { info('Die Passwörter stimmen noch nicht überein', 'warn'); return set(null); } info('✓ Passwort passt', 'ok'); set(a.value); };
    a.oninput = b.oninput = chk;
    return { el: h('div', {}, fa.el, fb.el, msg), value: () => val, method };
  }
  let first = null;
  const reset = (text, cls) => { first = null; set(null); pad.clear && pad.clear(); info(text, cls); };
  const submit = s => {
    if (first === null) {
      first = s; set(null);
      info('Bitte zur Bestätigung noch einmal eingeben', 'mute'); setTimeout(() => pad.clear(), 250); return;
    }
    if (s === first) { info('✓ ' + METHODS[method] + ' bestätigt', 'ok'); set(s); if (method === 'pattern') pad.ok && pad.ok(); return; }
    setTimeout(() => reset('Eingaben stimmen nicht überein – bitte neu beginnen', 'bad'), method === 'pattern' ? 750 : 0); if (method === 'pattern') pad.fail();
  };
  const pad = method === 'pin'
    ? pinPad({ onSubmit: s => { const e = pinError(s); if (e) { info(e, 'warn'); pad.clear(); return; } submit(s); }, submitLabel: '✓' })
    : patternPad({ onDone: (s, err) => { if (err) { info(err, 'warn'); return; } submit(s); } });
  const hint = h('div', { class: 'small mute', style: 'text-align:center;margin-bottom:6px' }, method === 'pin' ? 'Neue PIN (4–8 Ziffern) eingeben, dann ✓' : 'Neues Muster zeichnen (mind. 4 Punkte)');
  info('');
  return { el: h('div', { class: 'patwrap' }, hint, pad.el, msg), value: () => val, method, reset: () => reset('', '') };
}
function pinError(s) {
  if (!/^\d{4,8}$/.test(s)) return 'PIN: 4 bis 8 Ziffern';
  if (/^(\d)\1+$/.test(s)) return 'PIN zu einfach (gleiche Ziffern)';
  let asc = true, desc = true; for (let i = 1; i < s.length; i++) { const d = +s[i] - +s[i - 1]; if (d !== 1) asc = false; if (d !== -1) desc = false; }
  if (asc || desc) return 'PIN zu einfach (Zahlenfolge)';
  return null;
}
