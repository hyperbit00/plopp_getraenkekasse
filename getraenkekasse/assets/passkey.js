'use strict';
/* Getränkekasse – Anmeldung mit Fingerabdruck / Gesicht / Geräte-PIN (Passkeys, WebAuthn) */

const pkSupported = () => !!(window.PublicKeyCredential && navigator.credentials && window.isSecureContext);
const b64uToBuf = s => { s = s.replace(/-/g, '+').replace(/_/g, '/'); s += '='.repeat((4 - s.length % 4) % 4); const b = atob(s), a = new Uint8Array(b.length); for (let i = 0; i < b.length; i++) a[i] = b.charCodeAt(i); return a.buffer; };
const bufToB64u = buf => { const a = new Uint8Array(buf); let s = ''; for (const x of a) s += String.fromCharCode(x); return btoa(s).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, ''); };
const pkCancelled = e => e && (e.name === 'NotAllowedError' || e.name === 'AbortError');
function pkError(e) {
  if (pkCancelled(e)) return 'Abgebrochen.';
  if (e && e.name === 'InvalidStateError') return 'Dieses Gerät ist bereits eingerichtet.';
  if (e && e.name === 'NotSupportedError') return 'Dieses Gerät unterstützt das nicht. Ist eine Bildschirmsperre (Fingerabdruck, Gesicht oder PIN) eingerichtet?';
  return (e && e.message) || 'Fehler';
}

async function passkeyLogin() {
  const o = await api('passkey_login_options', {});
  let cred;
  try {
    const pk = o.publicKey; pk.challenge = b64uToBuf(pk.challenge);
    cred = await navigator.credentials.get({ publicKey: pk });
  } catch (e) { throw new Error(pkError(e)); }
  const r = cred.response;
  const j = await api('passkey_login_finish', { token: o.token, id: cred.id, clientDataJSON: bufToB64u(r.clientDataJSON), authenticatorData: bufToB64u(r.authenticatorData), signature: bufToB64u(r.signature) });
  try { localStorage.setItem(LAST_USER, j.username); } catch (e) { }
  await boot();
}

async function passkeyRegister(name) {
  const o = await api('passkey_reg_options', {});
  const pk = o.publicKey; pk.challenge = b64uToBuf(pk.challenge); pk.user.id = b64uToBuf(pk.user.id);
  pk.excludeCredentials = (pk.excludeCredentials || []).map(c => ({ ...c, id: b64uToBuf(c.id) }));
  let cred;
  try { cred = await navigator.credentials.create({ publicKey: pk }); } catch (e) { throw new Error(pkError(e)); }
  await api('passkey_reg_finish', { token: o.token, name, clientDataJSON: bufToB64u(cred.response.clientDataJSON), attestationObject: bufToB64u(cred.response.attestationObject) });
}

// Button für die Login-Seite
function passkeyLoginButton() {
  if (!pkSupported()) return null;
  const err = h('div', { class: 'bad small', style: 'min-height:1.2em;margin-top:6px' });
  const btn = h('button', { class: 'btn sec', type: 'button', onclick: async () => { btn.disabled = true; err.textContent = ''; try { await passkeyLogin(); } catch (e) { err.textContent = e.message; btn.disabled = false; } } }, '🔐 Mit Fingerabdruck / Face ID anmelden');
  return h('div', { style: 'text-align:center;margin-top:18px' }, btn, err);
}

function deviceGuess() {
  const ua = navigator.userAgent;
  if (/iPhone/.test(ua)) return 'iPhone'; if (/iPad/.test(ua)) return 'iPad'; if (/Android/.test(ua)) return 'Android-Handy';
  if (/Windows/.test(ua)) return 'Windows-PC'; if (/Mac/.test(ua)) return 'Mac'; return 'Mein Gerät';
}

async function viewPasskeys() {
  const box = h('div');
  const name = h('input', { type: 'text', value: deviceGuess(), maxlength: 40 });
  async function refresh() {
    const j = await api('passkeys_list');
    put(box,
      !pkSupported() ? h('div', { class: 'card bad' }, 'Dieser Browser unterstützt keine Anmeldung per Fingerabdruck / Face ID (oder die Seite läuft nicht über HTTPS).') : null,
      !j.allowed ? h('div', { class: 'card' }, 'Das Ändern deiner Anmeldung ist für dich gesperrt. Bitte Kassenwart oder Admin fragen.') : null,
      h('div', { class: 'card' },
        h('p', { style: 'margin-top:0' }, 'Melde dich mit Fingerabdruck, Gesichtserkennung oder der Bildschirmsperre deines Handys an – ohne Passwort. Deine biometrischen Daten bleiben auf dem Handy und werden nie an den Server gesendet.'),
        pkSupported() && j.allowed ? [h('label', { class: 'f' }, 'Name dieses Geräts'), name,
          h('button', { class: 'btn block', style: 'margin-top:12px', onclick: () => guard(async () => { await passkeyRegister(name.value.trim()); toast('✓ Eingerichtet. Ab jetzt: Login mit Fingerabdruck / Face ID'); refresh(); }) }, '➕ Dieses Gerät einrichten')] : null),
      h('h2', {}, 'Eingerichtete Geräte'),
      j.passkeys.length ? h('div', { class: 'list' }, j.passkeys.map(p => h('div', { class: 'item' },
        h('div', { class: 'grow' }, p.name, h('div', { class: 'mute small' }, 'eingerichtet ' + dDE(p.created_at.slice(0, 10)) + (p.last_used ? ' · zuletzt ' + dDE(p.last_used.slice(0, 10)) : ' · noch nicht genutzt'))),
        h('button', { class: 'btn ghost', onclick: () => { if (confirm('Dieses Gerät entfernen?')) guard(async () => { await api('passkey_delete', { id: p.id }); toast('Entfernt'); refresh(); }); } }, 'Entfernen'))))
        : h('p', { class: 'mute' }, 'Noch kein Gerät eingerichtet.'),
      h('p', { class: 'mute small' }, 'Passwort, PIN oder Wischmuster funktionieren weiterhin, falls du das Handy wechselst oder verlierst.'));
  }
  await refresh();
  return { el: [h('a', { href: '#/menu', style: 'color:var(--red);text-decoration:none;font-weight:600' }, '‹ Menü'), h('h2', {}, 'Fingerabdruck / Face ID'), box], refresh };
}
