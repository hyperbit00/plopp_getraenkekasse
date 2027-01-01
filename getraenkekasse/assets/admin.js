'use strict';
/* Getränkekasse – Kassenwart- und Admin-Ansichten */

// ---------- Teilen (WhatsApp / Mail / Foto) ----------
function shareModal(title, text, { subject, canvas, filename } = {}) {
  const pre = h('pre', { class: 'txt' }, text);
  const btns = h('div', { class: 'btns' },
    h('a', { class: 'btn', target: '_blank', rel: 'noopener', href: 'https://wa.me/?text=' + encodeURIComponent(text) }, 'WhatsApp'),
    h('a', { class: 'btn sec', href: 'mailto:?subject=' + encodeURIComponent(subject || title) + '&body=' + encodeURIComponent(text) }, 'E-Mail'),
    navigator.share ? h('button', { class: 'btn sec', onclick: () => navigator.share({ title: subject || title, text }).catch(() => { }) }, 'Teilen …') : null,
    h('button', { class: 'btn sec', onclick: async () => { try { await navigator.clipboard.writeText(text); toast('Text kopiert'); } catch (e) { toast('Kopieren nicht möglich', { err: 1 }); } } }, 'Kopieren'));
  const body = h('div', {}, canvas ? h('img', { class: 'preview', src: canvas.toDataURL('image/png'), alt: 'Abrechnung als Bild' }) : null, pre, btns);
  if (canvas) {
    const blobP = new Promise(r => canvas.toBlob(r, 'image/png'));
    btns.append(h('button', { class: 'btn sec', onclick: async () => {
      const blob = await blobP; const file = new File([blob], filename || 'abrechnung.png', { type: 'image/png' });
      if (navigator.canShare && navigator.canShare({ files: [file] })) { navigator.share({ files: [file], title: subject || title }).catch(() => { }); }
      else { const a = h('a', { href: URL.createObjectURL(blob), download: file.name }); document.body.append(a); a.click(); a.remove(); toast('Bild gespeichert'); }
    } }, '🖼 Als Bild'));
  }
  return modal(title, body);
}

function statementText(st) {
  const L = [`🍺 ${st.app_name}`, `Abrechnung für ${st.member.display_name}`, `Stand: ${dDE(st.date)}`, ''];
  if (st.open_cents > 0) {
    const oo = st.old_open_cents || 0;
    if (oo > 0) { L.push(`Offen insgesamt: ${eur(st.open_cents)}`); if (st.open_cents - oo > 0) L.push(`• ${st.open_strokes} ${st.open_strokes === 1 ? 'Strich' : 'Striche'} = ${eur(st.open_cents - oo)}`); L.push(`• Altschuld = ${eur(oo)}`); }
    else L.push(`Offen: ${st.open_strokes} ${st.open_strokes === 1 ? 'Strich' : 'Striche'} = ${eur(st.open_cents)}`);
    const per = {}; st.open_entries.forEach(e => { const k = e.date.slice(0, 7); per[k] = (per[k] || 0) + e.qty; });
    L.push('', 'Offene Striche:'); st.open_entries.slice(0, 40).forEach(e => L.push(`• ${dDE(e.date)}: ${e.qty}× ${e.drink} (${eur(e.price_cents)})`));
    if (st.open_entries.length > 40) L.push(`… und ${st.open_entries.length - 40} weitere Einträge`);
  } else if (st.open_cents < 0) L.push(`Guthaben: ${eur(-st.open_cents)} – nichts offen. Danke!`);
  else L.push('Es ist nichts offen. Danke! 👍');
  if (st.last_payments.length) L.push('', `Zuletzt bezahlt: ${dDE(st.last_payments[0].paid_on)} (${eur(st.last_payments[0].amount_cents)})`);
  L.push('', `Insgesamt bisher: ${st.total_strokes} Striche`);
  return L.join('\n');
}
function statementCanvas(st) {
  const W = 800, rows = st.open_entries.slice(0, 22), H = 330 + rows.length * 34 + (st.open_entries.length > 22 ? 40 : 0) + 70;
  const c = document.createElement('canvas'); c.width = W; c.height = H; const x = c.getContext('2d');
  x.fillStyle = '#fff'; x.fillRect(0, 0, W, H);
  x.fillStyle = '#c62828'; x.fillRect(0, 0, W, 110);
  x.fillStyle = '#fff'; x.font = 'bold 34px system-ui,sans-serif'; x.fillText('🍺 ' + st.app_name, 30, 52);
  x.font = '24px system-ui,sans-serif'; x.fillText('Abrechnung · Stand ' + dDE(st.date), 30, 88);
  x.fillStyle = '#111'; x.font = 'bold 38px system-ui,sans-serif'; x.fillText(st.member.display_name, 30, 170);
  const open = st.open_cents; x.font = 'bold 64px system-ui,sans-serif'; x.fillStyle = open > 0 ? '#b26a00' : '#2e7d32';
  x.fillText(open >= 0 ? eur(open) : 'Guthaben ' + eur(-open), 30, 245);
  x.fillStyle = '#555'; x.font = '24px system-ui,sans-serif'; x.fillText(open > 0 ? (st.old_open_cents > 0 ? `${st.open_strokes} offene Striche + Altschuld ${eur(st.old_open_cents)}` : `${st.open_strokes} offene Striche`) : 'nichts offen', 30, 285);
  let y = 335; x.font = '24px system-ui,sans-serif';
  rows.forEach(e => { x.fillStyle = '#222'; x.fillText(dDE(e.date, true), 30, y); x.fillText(`${e.qty}× ${e.drink}`, 330, y); x.textAlign = 'right'; x.fillText(eur(e.price_cents * e.qty), W - 30, y); x.textAlign = 'left'; y += 34; });
  if (st.open_entries.length > 22) { x.fillStyle = '#777'; x.fillText(`… und ${st.open_entries.length - 22} weitere`, 30, y + 10); }
  x.fillStyle = '#888'; x.font = '20px system-ui,sans-serif'; x.fillText(`Gesamt bisher: ${st.total_strokes} Striche`, 30, H - 28);
  return c;
}
async function openStatement(memberId) {
  const st = await api('statement', undefined, { member_id: memberId });
  const fn = 'abrechnung_' + st.member.display_name.replace(/[^\wäöüÄÖÜß]+/g, '_') + '_' + st.date + '.png';
  shareModal('Abrechnung: ' + st.member.display_name, statementText(st), { subject: 'Getränkeabrechnung ' + st.member.display_name, canvas: statementCanvas(st), filename: fn });
}

// ---------- Passwort zurücksetzen ----------
function resetPwModal(user) {
  const pw = h('input', { type: 'text', value: genPassword(), autocapitalize: 'none', spellcheck: false });
  const must = h('input', { type: 'checkbox', checked: true });
  const done = h('div');
  const close = modal('Passwort zurücksetzen', h('div', {}, h('p', { class: 'mute small', style: 'margin-top:0' }, 'Neues Passwort für ' + user.display_name + '. Eine eingestellte PIN bzw. ein Wischmuster wird durch dieses Passwort ersetzt. Alle bisherigen Anmeldungen und eingerichteten Fingerabdruck-/Face-ID-Geräte dieser Person werden entfernt.'),
    h('label', { class: 'f' }, 'Neues Passwort'), h('div', { class: 'row' }, h('div', { class: 'grow' }, pw), h('button', { class: 'btn sec', onclick: () => pw.value = genPassword() }, '🎲')),
    h('label', { class: 'chk' }, must, 'Muss Passwort bei der nächsten Anmeldung ändern'), done,
    h('div', { class: 'btns' }, h('button', { class: 'btn', onclick: () => guard(async () => {
      await api('user_reset_pw', { id: user.id, password: pw.value, must_change_pw: must.checked ? 1 : 0 });
      done.replaceChildren(h('div', { class: 'card ok' }, '✓ Gespeichert. Zugangsdaten weitergeben: ', h('b', {}, user.username + ' / ' + pw.value)));
      toast('Passwort zurückgesetzt');
    }) }, 'Passwort setzen'), h('button', { class: 'btn sec', onclick: () => close() }, 'Schließen'))));
}

// ---------- Kassenwart-Router ----------
window.viewKasse = async function (p) {
  if (!isKW()) throw new Error('Keine Berechtigung');
  if (p[0] === 'm') return kasseMember(+p[1]);
  if (p[0] === 'drinks') return kasseDrinks();
  if (p[0] === 'entries') return kasseEntries();
  if (p[0] === 'stats') return kasseStats();
  if (p[0] === 'stock') return kasseStock();
  return kasseList();
};
const back = (href, t) => h('a', { href, style: 'color:var(--red);text-decoration:none;font-weight:600' }, '‹ ' + t);

async function kasseList() {
  let data, q = '';
  const box = h('div');
  const search = h('input', { type: 'search', placeholder: '🔍 Name suchen …', oninput: () => { q = norm(search.value); draw(); } });
  async function refresh() { data = await api('overview'); draw(); }
  function draw() {
    const m = data.members.filter(x => norm(x.display_name).includes(q)).sort((a, b) => b.open_cents - a.open_cents || a.display_name.localeCompare(b.display_name, 'de'));
    box.replaceChildren(h('div', { class: 'list' }, m.map(x => h('button', { class: 'item', onclick: () => location.hash = '#/kasse/m/' + x.id },
      h('span', { class: 'av sm' }, initials(x.display_name)),
      h('div', { class: 'grow' }, x.display_name, !x.active ? h('span', { class: 'tag off' }, 'inaktiv') : null,
        h('div', { class: 'mute small' }, `${x.open_strokes} offen · gesamt ${x.total_strokes} · bezahlt ${eur(x.paid_cents)}` + (x.last_payment ? ' (zuletzt ' + dDE(x.last_payment) + ')' : ''))),
      h('div', { class: 'amt ' + (x.open_cents > 0 ? 'warn' : 'ok') }, x.open_cents < 0 ? '+' + eur(-x.open_cents) : eur(x.open_cents))))));
  }
  await refresh();
  const debtShare = () => {
    const d = data.members.filter(x => x.open_cents > 0).sort((a, b) => b.open_cents - a.open_cents);
    const t = [`🍺 ${S.settings.app_name} – offene Posten (${dDE(todayStr())})`, ''].concat(d.map(x => `• ${x.display_name}: ${x.open_strokes} Striche = ${eur(x.open_cents)}`), ['', `Summe: ${eur(d.reduce((a, x) => a + x.open_cents, 0))}`]).join('\n');
    shareModal('Offene Posten', t);
  };
  return { el: [back('#/menu', 'Menü'), h('h2', {}, 'Kasse & Zahlungen'),
    h('div', { class: 'btns', style: 'margin:0 0 8px' }, h('button', { class: 'btn sec sm', onclick: debtShare }, '📤 Offene Posten teilen'),
      h('a', { class: 'btn sec sm', href: 'api.php?a=export&type=balances', style: 'text-decoration:none' }, '⬇ CSV Übersicht')),
    h('div', { class: 'search' }, search), box], refresh };
}

async function kasseMember(id) {
  const box = h('div');
  const users = (await api('users_list')).users; const user = users.find(u => u.id === id);
  if (!user) throw new Error('Mitglied nicht gefunden');
  async function refresh() {
    const j = await api('history', undefined, { member_id: id, limit: 500 }); const s = j.summary;
    const amt = h('input', { type: 'text', inputMode: 'decimal', placeholder: '0,00', autocomplete: 'off' });
    const str = h('input', { type: 'number', min: 0, max: 999, placeholder: 'optional' });
    const dt = h('input', { type: 'date', value: todayStr(), max: todayStr() });
    const note = h('input', { type: 'text', placeholder: 'z. B. bar / Überweisung', maxLength: 200 });
    str.oninput = () => { const n = parseInt(str.value || '0', 10); if (!n) return; let rem = n, sum = 0;
      for (const e of [...j.entries].reverse()) { if (e.voided || !(e.open_qty > 0)) continue; const t = Math.min(rem, e.open_qty); sum += t * e.price_cents; rem -= t; if (!rem) break; }
      sum += rem * (S.drinks[0] ? S.drinks[0].price_cents : 0); amt.value = (sum / 100).toFixed(2).replace('.', ','); };
    const all = () => { str.value = s.open_strokes; amt.value = (Math.max(0, s.open_cents) / 100).toFixed(2).replace('.', ','); };
    const cid = uuid();
    const pay = h('div', { class: 'card' }, h('h3', { style: 'margin:0 0 4px' }, 'Zahlung erfassen'),
      h('div', { class: 'grid2' }, h('div', {}, h('label', { class: 'f' }, 'Datum der Zahlung'), dt), h('div', {}, h('label', { class: 'f' }, 'Bezahlte Striche'), str)),
      h('label', { class: 'f' }, 'Betrag in €'), amt, h('label', { class: 'f' }, 'Notiz'), note,
      h('div', { class: 'btns' }, h('button', { class: 'btn', onclick: () => guard(async () => {
        const c = parseEuro(amt.value); if (!(c > 0)) throw new Error('Bitte einen Betrag eingeben');
        await api('payment_add', { member_id: id, date: dt.value, amount: c / 100, strokes: str.value === '' ? null : +str.value, note: note.value, client_id: cid });
        toast('✓ Zahlung gespeichert'); refresh();
      }) }, 'Zahlung speichern'), h('button', { class: 'btn sec', onclick: all }, 'Alles bezahlt')));
    const oAmt = h('input', { type: 'text', inputMode: 'decimal', placeholder: '0,00', autocomplete: 'off' });
    const oDt = h('input', { type: 'date', value: todayStr(), max: todayStr() });
    const oNote = h('input', { type: 'text', placeholder: 'z. B. aus alter Bierkasse 2025', maxLength: 200 });
    const ocid = uuid();
    const oldCard = h('details', { class: 'card', style: 'margin-top:12px' }, h('summary', { style: 'cursor:pointer;font-weight:600' }, '➕ Altschuld buchen (z. B. aus einer früheren Kasse)'),
      h('p', { class: 'mute small', style: 'margin:8px 0 0' }, 'Bucht einen Eurobetrag als offene Schuld. Er zählt zum offenen Betrag, erscheint in der Abrechnung und wird von Zahlungen zuerst abgedeckt. Es entstehen keine Striche.'),
      h('div', { class: 'grid2' }, h('div', {}, h('label', { class: 'f' }, 'Betrag in €'), oAmt), h('div', {}, h('label', { class: 'f' }, 'Stand / Datum'), oDt)),
      h('label', { class: 'f' }, 'Notiz (Pflicht)'), oNote,
      h('div', { class: 'btns' }, h('button', { class: 'btn', onclick: () => guard(async () => {
        const c = parseEuro(oAmt.value); if (!(c > 0)) throw new Error('Bitte einen Betrag eingeben');
        if (!oNote.value.trim()) throw new Error('Bitte eine Notiz angeben');
        if (!confirm(`Altschuld ${eur(c)} für ${user.display_name} buchen?`)) return;
        await api('old_debt_add', { member_id: id, date: oDt.value, amount: c / 100, note: oNote.value, client_id: ocid });
        toast('✓ Altschuld gebucht'); refresh();
      }) }, 'Altschuld buchen')));
    put(box,
      h('div', { class: 'grid4' }, [['Offene Striche', s.open_strokes], ['Offen', eur(s.open_cents)], ['Striche gesamt', s.total_strokes], ['Bezahlt', eur(s.paid_cents)]].concat(s.old_cents > 0 ? [['Altschuld', eur(s.old_cents)]] : []).map(([l, v]) => h('div', { class: 'tile' }, h('b', {}, v), h('span', {}, l)))),
      h('div', { class: 'btns' }, h('button', { class: 'btn sec', onclick: () => guard(() => openStatement(id)) }, '📤 Abrechnung teilen'),
        user.active && user.is_member ? h('button', { class: 'btn sec', onclick: () => logFor({ id, display_name: user.display_name }, refresh) }, '🍺 Strich machen') : null,
        (user.role !== 'admin' || isAdmin()) ? h('button', { class: 'btn sec', onclick: () => resetPwModal(user) }, '🔑 Passwort') : null),
      h('div', { style: 'margin-top:12px' }, pay), oldCard,
      j.old_debts.length ? [h('h2', {}, 'Altschulden'), h('div', { class: 'list' }, j.old_debts.map(o => h('div', { class: 'item' },
        h('div', { class: 'grow' + (o.voided ? ' void' : '') }, dDE(o.booked_on, true), h('div', { class: 'mute small' }, (o.note ? o.note + ' · ' : '') + 'erfasst von ' + o.by), o.voided ? h('div', { class: 'small bad' }, 'storniert' + (o.voided_by_name ? ' von ' + o.voided_by_name : '') + (o.void_reason ? ': ' + o.void_reason : '')) : null),
        h('div', { class: 'amt warn' + (o.voided ? ' void' : '') }, eur(o.amount_cents)),
        !o.voided ? h('button', { class: 'btn sec sm', onclick: () => { const r = prompt('Altschuld stornieren? Grund (optional):', ''); if (r !== null) guard(async () => { await api('old_debt_void', { id: o.id, reason: r }); toast('Altschuld storniert'); refresh(); }); } }, 'Storno') : null)))] : null,
      h('h2', {}, 'Zahlungen'), j.payments.length ? h('div', { class: 'list' }, j.payments.map(p => h('div', { class: 'item' },
        h('div', { class: 'grow' + (p.voided ? ' void' : '') }, dDE(p.paid_on, true), p.strokes != null ? h('span', { class: 'tag' }, p.strokes + ' Striche') : null, h('div', { class: 'mute small' }, (p.note ? p.note + ' · ' : '') + 'erfasst von ' + p.by), p.voided ? h('div', { class: 'small bad vinfo' }, voidInfo(p.voided_by_name, p.voided_at)) : null),
        h('div', { class: 'amt ok' + (p.voided ? ' void' : '') }, eur(p.amount_cents)),
        !p.voided ? h('button', { class: 'btn sec sm', onclick: () => { if (confirm('Zahlung stornieren?')) guard(async () => { await api('payment_void', { id: p.id }); refresh(); }); } }, 'Storno') : null))) : h('p', { class: 'mute' }, 'Noch keine Zahlungen.'),
      h('h2', {}, 'Striche'), entriesList(j.entries, refresh), j.entries.length ? null : h('p', { class: 'mute' }, 'Noch keine Striche.'));
  }
  await refresh();
  return { el: [back('#/kasse', 'Kasse'), h('h2', {}, user.display_name, !user.active ? h('span', { class: 'tag off' }, 'inaktiv') : null), box], refresh };
}

async function kasseStock() {
  const box = h('div');
  const pcid = { v: uuid() }, scid = { v: uuid() };
  const stk = n => n + ' Stück';
  async function refresh() {
    const j = await api('stock_overview');
    const dOpts = () => j.drinks.map(d => h('option', { value: d.id }, d.name + (d.active ? '' : ' (inaktiv)')));
    const pDrink = h('select', {}, dOpts()), pQty = h('input', { type: 'number', min: 1, max: 10000, inputMode: 'numeric', placeholder: 'z. B. 24' });
    const pSum = h('input', { type: 'text', inputMode: 'decimal', placeholder: 'z. B. 19,99' }), pDate = h('input', { type: 'date', value: todayStr(), max: todayStr() });
    const pNote = h('input', { type: 'text', maxLength: 200, placeholder: 'z. B. Getränkemarkt, inkl. Pfand' });
    const pDon = h('input', { type: 'checkbox' }), pFree = h('input', { type: 'checkbox' });
    const pSumBox = h('div', {}, h('label', { class: 'f' }, 'Gesamtpreis in €'), pSum), pNoteLbl = h('label', { class: 'f' }, 'Notiz (optional)');
    const pFreeBox = h('label', { class: 'chk', style: 'display:none' }, pFree, 'Gleich als Freibier zum Verschenken freigeben');
    pDon.onchange = () => { const d = pDon.checked; pSumBox.style.visibility = d ? 'hidden' : ''; pFreeBox.style.display = d ? '' : 'none'; pNoteLbl.textContent = d ? 'Von wem mitgebracht? (Pflicht)' : 'Notiz (optional)'; pNote.placeholder = d ? 'z. B. Max, Geburtstag' : 'z. B. Getränkemarkt, inkl. Pfand'; };
    const iDrink = h('select', {}, dOpts()), iQty = h('input', { type: 'number', min: 0, max: 100000, inputMode: 'numeric', placeholder: 'Gezählte Stückzahl' });
    const iNote = h('input', { type: 'text', maxLength: 200, placeholder: 'optional' });
    const saldo = j.paid_cents - j.spent_cents;
    const diffTxt = (d, price) => d === 0 ? 'stimmt genau' : (d < 0 ? 'Fehlbestand ' + (-d) + ' Stück' + (price ? ' (≈ ' + eur(-d * price) + ')' : '') : 'Überschuss ' + d + ' Stück');
    const cards = j.drinks.map(d => {
      const margin = d.avg_cost_cents != null ? d.price_cents - d.avg_cost_cents : null;
      return h('div', { class: 'card' },
        h('div', { class: 'row', style: 'justify-content:space-between;gap:8px' }, h('b', {}, d.name + (d.active ? '' : ' (inaktiv)')),
          h('b', { class: d.expected != null && d.expected < 0 ? 'bad' : '' }, d.expected != null ? 'Soll: ' + stk(d.expected) : 'Noch keine Inventur')),
        h('div', { class: 'mute small', style: 'margin-top:6px' },
          d.expected != null ? `Zuletzt gezählt: ${d.counted_qty} am ${dDE(d.counted_on)} · seitdem +${d.purchased_since} eingekauft, −${d.consumed_since} angestrichen` : 'Zähle den Bestand einmal durch („Inventur“), dann rechnet die App ab da mit.',
          h('br'), (d.donated_qty ? `Davon mitgebracht: ${d.donated_qty} Stück · ` : '') + (d.avg_cost_cents != null ? `Ø Einkauf ${eur(d.avg_cost_cents)} pro Stück · Verkauf ${eur(d.price_cents)}` + (margin != null ? ` · ${margin >= 0 ? 'Gewinn' : 'Verlust'} ${eur(Math.abs(margin))} pro Stück` : '') : 'Noch kein Einkauf erfasst · Verkauf ' + eur(d.price_cents))));
    });
    const pList = j.purchases.length ? h('div', { class: 'list' }, j.purchases.map(p => h('div', { class: 'item' },
      h('div', { class: 'grow' + (p.voided_at ? ' void' : '') }, `${p.qty}× ${p.drink}`, p.donated ? h('span', { class: 'mute small' }, ' · 🎁 mitgebracht') : null, h('div', { class: 'mute small' }, dDE(p.bought_on, true) + (p.note ? ' · ' + p.note : '') + ' · ' + p.by_name),
        p.voided_at ? h('div', { class: 'small bad' }, 'storniert' + (p.void_reason ? ': ' + p.void_reason : '')) : null),
      h('div', { class: 'amt' + (p.voided_at ? ' void' : '') }, p.donated ? 'gratis' : eur(p.total_cents)),
      !p.voided_at ? h('button', { class: 'btn sec sm', onclick: () => { const r = prompt('Eintrag stornieren? Grund (optional):', ''); if (r !== null) guard(async () => { await api('purchase_void', { id: p.id, reason: r }); toast('Storniert' + (p.donated ? ' (ein ggf. freigegebenes Freibier bitte unter „Freibier“ korrigieren)' : '')); refresh(); }); } }, 'Storno') : null)))
      : h('p', { class: 'mute small' }, 'Noch nichts erfasst.');
    const sList = j.stocktakes.length ? h('div', { class: 'list' }, j.stocktakes.map(t => {
      const price = (j.drinks.find(d => d.id === t.drink_id) || {}).price_cents;
      return h('div', { class: 'item' },
        h('div', { class: 'grow' + (t.voided_at ? ' void' : '') }, `${t.drink}: ${t.counted_qty} gezählt`,
          h('div', { class: 'mute small' }, dDE(t.counted_on, true) + (t.expected_qty != null ? ` · Soll war ${t.expected_qty} → ${diffTxt(t.counted_qty - t.expected_qty, price)}` : ' · Anfangsbestand') + (t.note ? ' · ' + t.note : '') + ' · ' + t.by_name),
          t.voided_at ? h('div', { class: 'small bad' }, 'storniert' + (t.void_reason ? ': ' + t.void_reason : '')) : null),
        !t.voided_at ? h('button', { class: 'btn sec sm', onclick: () => { const r = prompt('Inventur stornieren? Grund (optional):', ''); if (r !== null) guard(async () => { await api('stocktake_void', { id: t.id, reason: r }); toast('Inventur storniert'); refresh(); }); } }, 'Storno') : null);
    })) : h('p', { class: 'mute small' }, 'Noch keine Inventur erfasst.');
    put(box,
      h('div', { class: 'stats3' }, [['Eingenommen', eur(j.paid_cents)], ['Ausgaben', eur(j.spent_cents)], ['Saldo', eur(saldo)]].map(([l, v]) => h('div', { class: 'tile' }, h('b', {}, v), h('span', {}, l)))),
      j.absorbed_qty > 0 ? h('p', { class: 'small', style: 'text-align:center;margin:6px 0 0' }, 'Von der Kasse übernommen (Gäste): ' + j.absorbed_qty + ' Striche, Wert ' + eur(j.absorbed_cents) + '. Sie sind im Bestand abgezogen, aber keiner Person berechnet.') : null,
      h('p', { class: 'mute small', style: 'text-align:center;margin:6px 0 0' }, 'Eingenommen = bezahlte Beträge, Ausgaben = erfasste Einkäufe. Ein Anfangsbestand der Kasse ist nicht eingerechnet. Noch offen bei den Mitgliedern: ' + eur(Math.max(0, j.charged_cents - j.paid_cents)) + ' (ohne Altschulden).'),
      h('h2', {}, 'Bestand'), cards,
      h('h2', {}, 'Einkauf oder Mitgebrachtes buchen'),
      h('div', { class: 'card' }, h('label', { class: 'f', style: 'margin-top:0' }, 'Getränk'), pDrink,
        h('div', { class: 'grid2' }, h('div', {}, h('label', { class: 'f' }, 'Anzahl Stück'), pQty), pSumBox),
        h('label', { class: 'chk' }, pDon, 'Mitgebracht / gespendet (nicht aus der Kasse bezahlt)'), pFreeBox,
        h('label', { class: 'f' }, 'Datum'), pDate, pNoteLbl, pNote,
        h('p', { class: 'mute small', style: 'margin:8px 0 0' }, 'Ein Kasten mit 20 Flaschen: Anzahl 20, dazu der Gesamtpreis des Kastens. Pfand am besten extra in die Notiz schreiben oder vom Preis abziehen.'),
        h('div', { class: 'btns' }, h('button', { class: 'btn', onclick: () => guard(async () => {
          const don = pDon.checked, c = parseEuro(pSum.value), q = parseInt(pQty.value, 10);
          if (!(q >= 1)) throw new Error('Bitte die Anzahl Stück eingeben');
          if (don) { if (!pNote.value.trim()) throw new Error('Bitte eintragen, wer es mitgebracht hat'); } else if (!(c > 0)) throw new Error('Bitte den Gesamtpreis eingeben');
          const dn = pDrink.selectedOptions[0].textContent;
          const ask = don ? `Mitgebracht buchen: ${q}× ${dn} von ${pNote.value.trim()}. Kostet die Kasse nichts, zählt aber zum Bestand${pFree.checked ? ' und wird als Freibier freigegeben' : ''}.` : `Einkauf buchen: ${q}× ${dn} für ${eur(c)} (${eur(Math.round(c / q))} pro Stück)?`;
          if (!confirm(ask)) return;
          await api('purchase_add', { drink_id: +pDrink.value, qty: q, total: don ? 0 : c / 100, donated: don ? 1 : 0, to_free: don && pFree.checked ? 1 : 0, date: pDate.value, note: pNote.value, client_id: pcid.v });
          pcid.v = uuid(); toast(don ? '✓ Mitgebrachtes gebucht' : '✓ Einkauf gebucht'); refresh();
        }) }, 'Buchen'))),
      h('h2', {}, 'Inventur (Bestand zählen)'),
      h('div', { class: 'card' }, h('p', { class: 'mute small', style: 'margin:0 0 4px' }, 'Zähle, wie viele Stück wirklich im Kühlschrank und Lager sind. Die App vergleicht mit dem Soll und zeigt dir Fehlbestand oder Überschuss. Die erste Zählung ist der Anfangsbestand.'),
        h('label', { class: 'f' }, 'Getränk'), iDrink, h('label', { class: 'f' }, 'Gezählt (Stück)'), iQty, h('label', { class: 'f' }, 'Notiz (optional)'), iNote,
        h('div', { class: 'btns' }, h('button', { class: 'btn', onclick: () => guard(async () => {
          const q = parseInt(iQty.value, 10); if (!(q >= 0)) throw new Error('Bitte die gezählte Stückzahl eingeben');
          const r = await api('stocktake_add', { drink_id: +iDrink.value, counted: q, note: iNote.value, client_id: scid.v });
          scid.v = uuid(); const price = (j.drinks.find(d => d.id === +iDrink.value) || {}).price_cents;
          toast(r.diff == null ? '✓ Anfangsbestand gespeichert: ' + stk(q) : '✓ Inventur: ' + diffTxt(r.diff, price), { ms: 9000 }); refresh();
        }) }, 'Inventur speichern'))),
      h('h2', {}, 'Letzte Einkäufe und Mitgebrachtes'), pList, h('h2', {}, 'Letzte Inventuren'), sList);
  }
  await refresh();
  return { el: [back('#/menu', 'Menü'), h('h2', {}, 'Einkauf & Bestand'), box] };
}

async function kasseDrinks() {
  const box = h('div');
  async function refresh() {
    const { drinks } = await api('drinks_all');
    const form = d => {
      const name = h('input', { type: 'text', value: d.name || '', maxLength: 40 });
      const price = h('input', { type: 'text', inputMode: 'decimal', value: d.price_cents != null ? (d.price_cents / 100).toFixed(2).replace('.', ',') : '' });
      const ic = h('select', {}, [['bottle', 'Flasche'], ['glass', 'Glas'], ['can', 'Dose'], ['cup', 'Becher']].map(([v, l]) => h('option', { value: v, selected: (d.icon || 'bottle') === v }, l)));
      const act = h('input', { type: 'checkbox', checked: d.active !== 0 });
      return h('div', { class: 'card' }, h('div', { class: 'grid2' }, h('div', {}, h('label', { class: 'f', style: 'margin-top:0' }, 'Name'), name), h('div', {}, h('label', { class: 'f', style: 'margin-top:0' }, 'Preis pro Strich (€)'), price)),
        h('label', { class: 'f' }, 'Symbol'), ic, h('label', { class: 'chk' }, act, 'Aktiv (auswählbar)'),
        h('button', { class: 'btn', onclick: () => guard(async () => {
          const c = parseEuro(price.value); if (isNaN(c)) throw new Error('Preis ungültig');
          await api('drink_save', { id: d.id || 0, name: name.value, price: c / 100, icon: ic.value, active: act.checked ? 1 : 0 });
          toast('Gespeichert'); const me = await api('me'); S.drinks = me.drinks; refresh();
        }) }, d.id ? 'Speichern' : 'Getränk anlegen'),
        d.id ? (d.used > 0
          ? h('p', { class: 'mute small', style: 'margin:10px 0 0' }, d.used + ' Eintrag' + (d.used === 1 ? '' : 'e') + ' (Striche, Einkäufe, Inventuren) vorhanden – löschen nicht möglich, nur deaktivieren.')
          : h('button', { class: 'btn sec sm', style: 'margin-left:8px', onclick: () => {
            const close = modal('Getränk löschen?', h('div', {}, h('p', {}, '„' + d.name + '“ wird endgültig gelöscht. Es wurde noch nie angestrichen.'),
              h('div', { class: 'row', style: 'gap:8px;margin-top:12px' },
                h('button', { class: 'btn', onclick: () => guard(async () => { await api('drink_delete', { id: d.id }); close(); toast('Gelöscht'); const me = await api('me'); S.drinks = me.drinks; refresh(); }) }, 'Endgültig löschen'),
                h('button', { class: 'btn sec', onclick: () => close() }, 'Abbrechen'))));
          } }, 'Löschen')) : null);
    };
    box.replaceChildren(...drinks.map(form), h('h2', {}, 'Neues Getränk'), form({ price_cents: 150 }));
  }
  await refresh();
  return { el: [back('#/menu', 'Menü'), h('h2', {}, 'Getränke & Preis'), h('p', { class: 'mute small', style: 'margin-top:0' }, 'Eine Preisänderung gilt nur für neue Striche. Bereits erfasste Striche behalten ihren damaligen Preis.'), box] };
}

async function kasseEntries() {
  const users = (await api('users_list')).users;
  const mem = h('select', {}, h('option', { value: 0 }, 'Alle Personen'), users.map(u => h('option', { value: u.id }, u.display_name)));
  const from = h('input', { type: 'date' }), to = h('input', { type: 'date' }); const vd = h('input', { type: 'checkbox' });
  const res = h('div'); let off = 0;
  async function load(more) {
    if (!more) off = 0;
    const j = await api('all_entries', undefined, { member_id: mem.value, from: from.value, to: to.value, voided: vd.checked ? 1 : '', limit: 200, offset: off });
    const list = entriesList(j.entries, () => load(false));
    const head = h('div', { class: 'card' }, h('b', {}, `${j.sum_strokes} Striche · ${eur(j.sum_cents)}`), h('span', { class: 'mute small' }, ` (${j.count} Einträge)`));
    if (more) res.append(...list); else res.replaceChildren(head, ...list);
    off += j.entries.length;
    if (off < j.count) res.append(h('button', { class: 'btn sec block', style: 'margin-top:10px', onclick: e => { e.currentTarget.remove(); load(true); } }, 'Weitere laden'));
  }
  const go = h('button', { class: 'btn', onclick: () => guard(() => load(false)) }, 'Anzeigen');
  await load(false);
  return { el: [back('#/menu', 'Menü'), h('h2', {}, 'Alle Striche'),
    h('div', { class: 'card' }, h('label', { class: 'f', style: 'margin-top:0' }, 'Person'), mem, h('div', { class: 'grid2' }, h('div', {}, h('label', { class: 'f' }, 'Von'), from), h('div', {}, h('label', { class: 'f' }, 'Bis'), to)),
      h('label', { class: 'chk' }, vd, 'Stornierte anzeigen'), h('div', { class: 'btns' }, go,
        h('a', { class: 'btn sec', href: 'api.php?a=export&type=entries', style: 'text-decoration:none' }, '⬇ CSV Striche'), h('a', { class: 'btn sec', href: 'api.php?a=export&type=payments', style: 'text-decoration:none' }, '⬇ CSV Zahlungen'))), res] };
}

async function kasseStats() {
  const j = await api('stats');
  const mk = Object.entries(j.months); const max = Math.max(1, ...mk.map(x => x[1]));
  const MN = ['Jan', 'Feb', 'Mär', 'Apr', 'Mai', 'Jun', 'Jul', 'Aug', 'Sep', 'Okt', 'Nov', 'Dez'];
  const bars = h('div', { class: 'bars' }, mk.map(([k, v]) => h('div', {}, h('em', {}, v || ''), h('i', { style: `height:${Math.round(v / max * 100)}%` }), h('span', {}, MN[+k.slice(5) - 1]))));
  const sk = Object.entries(j.spend_months); const smax = Math.max(1, ...sk.map(x => x[1]));
  const sbars = h('div', { class: 'bars' }, sk.map(([k, v]) => h('div', {}, h('em', {}, v ? Math.round(v / 100) : ''), h('i', { style: `height:${Math.round(v / smax * 100)}%` }), h('span', {}, MN[+k.slice(5) - 1]))));
  const wmax = Math.max(1, ...j.weekdays);
  const wbars = h('div', { class: 'bars' }, j.weekdays.map((v, i) => h('div', {}, h('em', {}, v || ''), h('i', { style: `height:${Math.round(v / wmax * 100)}%` }), h('span', {}, ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'][i]))));
  const rank = (arr, f) => h('div', { class: 'list' }, arr.length ? arr.map((x, i) => h('div', { class: 'item' }, h('span', { class: 'mute', style: 'width:1.6em' }, (i + 1) + '.'), h('div', { class: 'grow' }, x.name), h('b', {}, f(x)))) : h('div', { class: 'item mute' }, 'Keine Daten'));
  return { el: [back('#/menu', 'Menü'), h('h2', {}, 'Statistik'),
    h('div', { class: 'grid4' }, [['Striche insgesamt', j.total_strokes], ['Umsatz gesamt', eur(j.charged_cents)]].concat(j.old_cents > 0 ? [['Altschulden', eur(j.old_cents)]] : [], [['Bereits bezahlt', eur(j.paid_cents)], ['Noch offen', eur(j.open_cents)], ['Offene Striche', j.open_strokes], ['Personen mit offen', j.debtors], ['Seit', j.since ? dDE(j.since) : '–'], ['Ø pro Monat', j.since ? Math.round(j.total_strokes / Math.max(1, mk.filter(x => x[1] > 0).length)) : 0]]).map(([l, v]) => h('div', { class: 'tile' }, h('b', {}, v), h('span', {}, l)))),
    h('h2', {}, 'Striche pro Monat (12 Monate)'), h('div', { class: 'card' }, bars),
    h('h2', {}, 'Nach Wochentag'), h('div', { class: 'card' }, wbars),
    j.spent_cents > 0 || j.donated_qty > 0 ? [h('h2', {}, 'Einkauf & Bestand'),
      h('div', { class: 'grid4' }, [['Ausgaben (Einkäufe)', eur(j.spent_cents)], ['Gewinn bisher (bezahlt − Ausgaben)', eur(j.paid_cents - j.spent_cents)], ['Eingekauft', j.bought_qty - j.donated_qty + ' Stück'], ['Mitgebracht', j.donated_qty + ' Stück']].concat(j.shrink_qty !== 0 ? [[j.shrink_qty < 0 ? 'Fehlbestand (Inventuren)' : 'Überschuss (Inventuren)', Math.abs(j.shrink_qty) + ' Stück · ≈ ' + eur(Math.abs(j.shrink_cents))]] : []).map(([l, v]) => h('div', { class: 'tile' }, h('b', {}, v), h('span', {}, l)))),
      h('h2', {}, 'Einkäufe pro Monat (€)'), h('div', { class: 'card' }, sbars),
      h('p', { class: 'mute small' }, 'Der Gewinn rechnet nur bezahlte Beträge gegen erfasste Einkäufe. Details unter „Einkauf & Bestand“.')] : null,
    h('h2', {}, 'Rangliste: meiste Striche'), rank(j.top, x => x.strokes),
    h('h2', {}, 'Höchste offene Beträge'), rank(j.top_debt, x => eur(x.cents))] };
}

// ---------- Admin ----------
window.viewAdmin = async function (p) {
  if (p[0] === 'users' || p.length === 0) { if (!isUM()) throw new Error('Keine Berechtigung'); return adminUsers(); }
  if (p[0] === 'free') { if (!isKW()) throw new Error('Keine Berechtigung'); return adminFree(); }
  if (p[0] === 'import') { if (!isKW()) throw new Error('Keine Berechtigung'); return adminImport(); }
  if (p[0] === 'requests') { if (!isUM()) throw new Error('Keine Berechtigung'); return adminRequests(); }
  if (p[0] === 'chips') { if (!isKW()) throw new Error('Keine Berechtigung'); return adminChips(); }
  if (p[0] === 'chipmatrix') { if (!isKW()) throw new Error('Keine Berechtigung'); return adminChipMatrix(); }
  if (!isAdmin()) throw new Error('Nur für Server-Admins');
  if (p[0] === 'backups') return adminBackups();
  if (p[0] === 'terminal') return adminTerminal();
  if (p[0] === 'updates') return adminUpdates();
  return p[0] === 'settings' ? adminSettings() : adminUsers();
};

async function adminUsers() {
  const box = h('div'); let q = '';
  const search = h('input', { type: 'search', placeholder: '🔍 Benutzer suchen …', oninput: () => { q = norm(search.value); draw(); } }); let users = [];
  async function refresh() { users = (await api('users_list')).users; draw(); }
  function draw() {
    const canEdit = u => isAdmin() || (isKW() && ['user', 'verwalter'].includes(u.role));
    box.replaceChildren(h('div', { class: 'list' }, users.filter(u => norm(u.display_name + ' ' + u.username).includes(q)).map(u => h('button', { class: 'item', style: (isKW() && !canEdit(u)) ? 'opacity:.6' : '', onclick: () => { if (!isUM()) return; if (!isKW()) return userActions(u); if (!canEdit(u)) { toast('Admins und Kassenwarte kann nur ein Server-Admin ändern'); return; } editUser(u); } },
      h('span', { class: 'av sm' }, initials(u.display_name)),
      h('div', { class: 'grow' }, u.display_name, u.role !== 'user' ? h('span', { class: 'tag' }, ROLE[u.role]) : null, !u.active ? h('span', { class: 'tag off' }, 'deaktiviert') : null, u.pending_delete ? h('span', { class: 'tag by' }, 'Löschantrag offen') : null, !u.is_member ? h('span', { class: 'tag' }, 'kein Mitglied') : null, +u.no_charge ? h('span', { class: 'tag by' }, 'Kasse zahlt') : null, +u.test_user ? h('span', { class: 'tag by' }, 'Testbenutzer') : null, u.login_method && u.login_method !== 'password' ? h('span', { class: 'tag' }, METHODS[u.login_method]) : null,
        h('div', { class: 'mute small' }, '@' + u.username + (u.last_login ? ' · zuletzt ' + dDE(u.last_login.slice(0, 10)) : ' · noch nie angemeldet'))),
      h('span', { class: 'mute' }, '›')))));
  }
  // Benutzerverwalter: Aktionen für einen Benutzer (Passwort zurücksetzen, Löschung beantragen)
  function userActions(u) {
    const higher = u.role !== 'user';
    const info = (t) => { const c = modal(u.display_name, h('div', {}, h('p', { style: 'margin-top:0' }, t), h('div', { class: 'btns' }, h('button', { class: 'btn', onclick: () => c() }, 'Verstanden')))); };
    const HIGHER = 'Dieser Benutzer hat selbst Verwaltungsrechte. Passwort zurücksetzen und Löschen kann nur ein Admin oder Kassenwart. Bitte frage einen Admin oder Kassenwart.';
    const close = modal(u.display_name, h('div', {},
      h('p', { class: 'mute small', style: 'margin-top:0' }, '@' + u.username + ' · ' + ROLE[u.role] + (u.active ? '' : ' · deaktiviert')),
      higher ? h('div', { class: 'card' }, HIGHER) : null,
      h('div', { class: 'btns', style: 'flex-direction:column' },
        h('button', { class: 'btn sec', onclick: () => { close(); if (higher || u.id === S.me.id) return info(u.id === S.me.id ? 'Dein eigenes Passwort änderst du unter Menü → Passwort / PIN / Muster ändern.' : HIGHER); resetPwModal(u); } }, '🔑 Passwort zurücksetzen'),
        u.active ? h('button', { class: 'btn sec', onclick: () => { close(); if (higher) return info(HIGHER); if (u.id === S.me.id) return info('Du kannst nicht deine eigene Löschung beantragen.'); if (u.pending_delete) return info('Für diesen Benutzer liegt bereits ein Löschantrag vor. Er wird von einem Admin oder Kassenwart geprüft.'); requestDeleteModal(u, refresh); } }, '🗑 Löschung beantragen') : null,
        h('button', { class: 'btn ghost', onclick: () => close() }, 'Schließen'))));
  }
  function requestDeleteModal(u, done) {
    const why = h('textarea', { rows: 3, maxlength: 300, placeholder: 'Grund (z. B. aus der Feuerwehr ausgetreten)' });
    const close = modal('Löschung beantragen', h('div', {},
      h('p', { style: 'margin-top:0' }, 'Du kannst Benutzer nicht selbst löschen. Dein Antrag für ', h('b', {}, u.display_name), ' geht an Admin und Kassenwart. Sie prüfen ihn und entscheiden. Erst danach wird der Benutzer entfernt.'),
      h('label', { class: 'f' }, 'Grund'), why,
      h('div', { class: 'btns' }, h('button', { class: 'btn', onclick: () => guard(async () => { await api('delete_request_create', { id: u.id, reason: why.value }); close(); toast('✓ Antrag gestellt. Admin/Kassenwart prüfen ihn.'); done && done(); }) }, 'Antrag senden'), h('button', { class: 'btn sec', onclick: () => close() }, 'Abbrechen'))));
  }
  // Endgültig entfernen (anonymisieren): nur wenn nichts mehr offen ist
  function delBox(u, closeFn) {
    const open = u.open_cents || 0;
    const blocked = open > 0 ? `Löschen erst möglich, wenn nichts mehr offen ist (aktuell ${eur(open)} offen).` : open < 0 ? `Löschen erst möglich, wenn das Guthaben (${eur(-open)}) ausgeglichen ist.` : '';
    return h('div', { class: 'card', style: 'margin-top:14px' },
      h('b', {}, 'Benutzer löschen'),
      h('div', { class: 'mute small', style: 'margin:4px 0 8px' }, blocked || 'Die Person wird aus allen Listen entfernt und kann sich nicht mehr anmelden. Ihre alten Striche und Zahlungen bleiben unter „Gelöschter Benutzer“ für Kassenabschluss und Statistik erhalten. Das lässt sich nur über eine Sicherung rückgängig machen.'),
      h('button', { class: 'btn sec', disabled: !!blocked, onclick: () => { if (confirm(`„${u.display_name}“ wirklich löschen?\n\nDas kann nicht rückgängig gemacht werden (nur über eine Datensicherung).`)) guard(async () => { await api('user_delete', { id: u.id }); closeFn(); toast('✓ Benutzer gelöscht'); refresh(); }); } }, '🗑 Benutzer löschen'));
  }
  // NFC-Chips eines Benutzers (Kassenwart/Admin): ansehen, ändern, entfernen, hinzufügen
  function chipBox(u) {
    const box = h('div', { class: 'card', style: 'margin-top:14px' });
    async function load(j) {
      j = j || await api('nfc_list');
      const mine = j.chips.filter(c => c.users.some(x => x.id === u.id));
      const fresh = j.chips.filter(c => !c.users.length);
      const uid = h('input', { type: 'text', placeholder: 'Kennung, z. B. 04A1B2C3', autocapitalize: 'characters', autocomplete: 'off', spellcheck: false, style: 'font-family:monospace' });
      const pick = fresh.length ? h('select', { onchange: () => { if (pick.value) uid.value = pick.value; } }, h('option', { value: '' }, '– zuletzt am Terminal gesehen –'), fresh.map(c => h('option', { value: c.uid }, c.uid + (c.seen ? ' (' + fmtTs(c.seen.last_seen) + ')' : '')))) : null;
      put(box, h('b', {}, '📟 NFC-Chips'),
        mine.length ? mine.map(c => { const others = c.users.filter(x => x.id !== u.id); return h('div', { class: 'row', style: 'margin:8px 0;gap:6px' },
          h('div', { class: 'grow' }, h('span', { style: 'font-family:monospace' }, c.uid), others.length ? h('div', { class: 'mute small' }, 'gehört auch: ' + others.map(x => x.name).join(', ')) : null),
          h('button', { class: 'btn sec sm', onclick: () => { const n = prompt('Neue Chipkennung für ' + u.display_name + ':', c.uid); if (n && n.trim()) guard(async () => { await load(await api('nfc_replace', { user_id: u.id, old: c.uid, new: n.trim() })); toast('✓ Geändert'); }); } }, 'Ändern'),
          h('button', { class: 'btn sec sm', 'aria-label': 'Chip entfernen', onclick: () => { if (confirm('Chip ' + c.uid + ' von ' + u.display_name + ' entfernen?')) guard(async () => { await load(await api('nfc_remove', { uid: c.uid, user_id: u.id })); toast('Chip entfernt'); }); } }, '🗑')); })
          : h('div', { class: 'mute small', style: 'margin:6px 0' }, 'Kein Chip zugeordnet.'),
        h('label', { class: 'f' }, 'Chip hinzufügen'), pick, uid,
        h('div', { class: 'btns' }, h('button', { class: 'btn sec', onclick: () => guard(async () => { await load(await api('nfc_assign', { uid: uid.value, user_id: u.id })); toast('✓ Chip zugeordnet'); }) }, '+ Zuordnen')),
        h('div', { class: 'mute small' }, 'Die Kennung steht unter „Bekannte NFC-Chips“ oder erscheint, wenn ein unbekannter Chip am Terminal aufgelegt wird. Ein Chip kann mehreren Personen gehören; das Terminal fragt dann, wer bucht.'));
    }
    load().catch(() => box.replaceChildren(h('div', { class: 'mute small' }, 'Chips konnten nicht geladen werden.')));
    return box;
  }
  function editUser(u) {
    const isNew = !u; u = u || { role: 'user', is_member: 1, must_change_pw: 1, can_change_pw: 1, active: 1 };
    const un = h('input', { type: 'text', value: u.username || '', autocapitalize: 'none', autocomplete: 'off' });
    const dn = h('input', { type: 'text', value: u.display_name || '' });
    const pw = h('input', { type: 'text', value: isNew ? genPassword() : '', placeholder: isNew ? '' : 'leer lassen = unverändert', autocomplete: 'off', autocapitalize: 'none', spellcheck: false });
    const roleOpts = isAdmin() ? Object.entries(ROLE) : Object.entries(ROLE).filter(([k]) => k === 'user' || k === 'verwalter');
    const role = h('select', {}, roleOpts.map(([k, l]) => h('option', { value: k, selected: u.role === k }, l)));
    const cb = (on, label) => { const i = h('input', { type: 'checkbox', checked: !!on }); return [i, h('label', { class: 'chk' }, i, label)]; };
    const [mem, memL] = cb(u.is_member, 'Mitglied der Bierliste (kann angestrichen werden)');
    const [must, mustL] = cb(u.must_change_pw, 'Muss Passwort bei der ersten Anmeldung ändern');
    const [nochg, nochgL] = cb(!u.can_change_pw, 'Benutzer kann Benutzername/Passwort/PIN/Muster nicht ändern');
    const [off, offL] = cb(!u.active, 'Benutzer deaktiviert (kein Login)');
    const [nocharge, nochargeL] = cb(+u.no_charge, 'Gast / Kostenstelle: bekommt keine Rechnung, die Kasse übernimmt die Striche');
    const [tst, tstL] = cb(+u.test_user, 'Testbenutzer (Debug): kein Login, bucht nur zum Ausprobieren');
    const [tstT, tstTL] = cb(u.test_terminal === undefined ? 1 : +u.test_terminal, 'am Terminal und per Chip wählbar');
    const [tstW, tstWL] = cb(u.test_web === undefined ? 1 : +u.test_web, 'in der App wählbar');
    const tstBox = h('div', { style: 'margin:-2px 0 8px 28px' }, tstTL, tstWL, h('div', { class: 'mute small' }, 'Buchungen des Testbenutzers sehen aus wie echte (Plopp, Meldung, Rückgängig), werden aber nicht gespeichert: kein Strich, kein Bestand, kein Freibier, keine Rechnung. Zum Abschalten: oben „Benutzer deaktiviert“.'));
    const showTst = () => { tstBox.style.display = tst.checked ? '' : 'none'; };
    tst.addEventListener('change', showTst); showTst();
    const close = modal(isNew ? 'Neuer Benutzer' : 'Benutzer bearbeiten', h('div', {},
      h('label', { class: 'f' }, 'Benutzername (Login – kann der Benutzer selbst ändern)'), un, h('label', { class: 'f' }, 'Anzeigename in der Liste (nur Admin/Kassenwart können ihn ändern)'), dn,
      h('label', { class: 'f' }, isNew ? 'Startpasswort' : 'Neues Passwort setzen'), h('div', { class: 'row' }, h('div', { class: 'grow' }, pw), h('button', { class: 'btn sec', onclick: () => pw.value = genPassword() }, '🎲')),
      isKW() ? [h('label', { class: 'f' }, 'Rolle'), role, h('div', { class: 'mute small' }, isAdmin() ? 'Ohne Rolle = normaler Benutzer. Benutzerverwalter dürfen Benutzer anlegen, Passwörter normaler Benutzer zurücksetzen und Löschungen beantragen. Kassenwart verwaltet zusätzlich Preis, Zahlungen und Abrechnung und entscheidet über Löschanträge. Server-Admin darf alles.' : 'Benutzerverwalter dürfen Benutzer anlegen, Passwörter zurücksetzen und Löschungen beantragen. Admin-/Kassenwart-Rollen vergibt nur der Server-Admin.')] : h('div', { class: 'mute small', style: 'margin-top:10px' }, 'Der neue Benutzer ist ein normaler Benutzer. Rollen vergeben Admin und Kassenwart.'),
      memL, isKW() ? [tstL, tstBox, nochargeL, h('div', { class: 'mute small', style: 'margin:-2px 0 8px 28px' }, 'Für Gäste und Ähnliches: Striche zählen für Bestand und Freibier, kosten die Person aber nichts. Der Wert steht unter Kasse → Einkauf & Bestand als „von der Kasse übernommen“. Gilt für neue Striche.')] : null, mustL, nochgL, isNew && !isKW() ? null : offL,
      isNew || !isKW() ? null : chipBox(u),
      isNew || u.id === S.me.id ? null : delBox(u, () => close()),
      h('div', { class: 'btns' }, h('button', { class: 'btn', onclick: () => guard(async () => {
        await api('user_save', { id: u.id || 0, username: un.value.trim(), display_name: dn.value.trim(), password: pw.value, role: isKW() ? role.value : 'user', is_member: mem.checked ? 1 : 0, must_change_pw: must.checked ? 1 : 0, can_change_pw: nochg.checked ? 0 : 1, no_charge: isKW() && nocharge.checked && !tst.checked ? 1 : 0, test_user: isKW() && tst.checked ? 1 : 0, test_terminal: tstT.checked ? 1 : 0, test_web: tstW.checked ? 1 : 0, active: isNew && !isKW() ? 1 : (off.checked ? 0 : 1) });
        close(); toast(isNew ? (tst.checked ? `Testbenutzer angelegt: ${un.value.trim()} (ohne Login)` : `Angelegt: ${un.value.trim()} / ${pw.value}`) : 'Gespeichert', { ms: 15000 }); refresh();
      }) }, 'Speichern'), h('button', { class: 'btn sec', onclick: () => close() }, 'Abbrechen'))));
  }
  await refresh();
  return { el: [back('#/menu', 'Menü'), h('div', { class: 'row sp' }, h('h2', {}, 'Benutzer'), h('div', { class: 'row', style: 'gap:6px' }, isKW() ? h('a', { class: 'btn sec sm', href: '#/admin/import', style: 'text-decoration:none' }, '📥 Import') : null, h('button', { class: 'btn sm', onclick: () => editUser(null) }, '+ Neu'))),
    !isKW() ? h('p', { class: 'mute small', style: 'margin-top:0' }, 'Tippe einen Benutzer an, um sein Passwort zurückzusetzen oder eine Löschung zu beantragen. Alles andere erledigen Admin und Kassenwart.') : null, h('div', { class: 'search' }, search), box], refresh };
}

// ---------- Bekannte NFC-Chips (Kassenwart/Admin) ----------
async function adminChips() {
  const box = h('div'); let q = ''; let j = null;
  const search = h('input', { type: 'search', placeholder: '🔍 Chip oder Name suchen …', oninput: () => { q = norm(search.value); draw(); } });
  async function refresh(x) { j = x || await api('nfc_list'); draw(); }
  const memberSelect = (c, onPick) => { const sel = h('select', {}, h('option', { value: '' }, '+ Person zuordnen …'), j.members.filter(m => !c || !c.users.some(x => x.id === m.id)).map(m => h('option', { value: m.id }, m.name))); sel.onchange = () => { if (sel.value) onPick(+sel.value); }; return sel; };
  function draw() {
    const chips = j.chips.filter(c => norm(c.uid + ' ' + c.users.map(u => u.name).join(' ')).includes(q));
    const fresh = chips.filter(c => !c.users.length), used = chips.filter(c => c.users.length);
    const card = c => h('div', { class: 'card', style: 'margin:8px 0' },
      h('div', { class: 'row sp' }, h('b', { style: 'font-family:monospace' }, c.uid), c.users.length > 1 ? h('span', { class: 'tag by' }, 'geteilt · ' + c.users.length + ' Personen') : null),
      c.users.map(u => h('div', { class: 'row', style: 'margin:6px 0;gap:6px' }, h('div', { class: 'grow' }, u.name, h('span', { class: 'mute small' }, ' · seit ' + dDE(String(u.created_at).slice(0, 10)))),
        h('button', { class: 'btn sec sm', 'aria-label': 'Zuordnung entfernen', onclick: () => { if (confirm('Chip ' + c.uid + ' von ' + u.name + ' lösen?')) guard(async () => { await refresh(await api('nfc_remove', { uid: c.uid, user_id: u.id })); toast('Zuordnung gelöst'); }); } }, '✕'))),
      c.seen ? h('div', { class: 'mute small' }, 'Am Terminal „' + c.seen.device + '“ zuletzt gesehen: ' + fmtTs(c.seen.last_seen) + ' (' + c.seen.cnt + '×)') : null,
      h('div', { style: 'margin-top:6px' }, memberSelect(c, id => guard(async () => { await refresh(await api('nfc_assign', { uid: c.uid, user_id: id })); toast('✓ Zugeordnet'); }))),
      !c.users.length ? h('div', { class: 'btns' }, h('button', { class: 'btn ghost sm', onclick: () => guard(async () => { await refresh(await api('nfc_seen_del', { uid: c.uid })); }) }, 'Vergessen')) : null);
    const uid = h('input', { type: 'text', placeholder: 'Kennung, z. B. 04A1B2C3', autocapitalize: 'characters', autocomplete: 'off', spellcheck: false, style: 'font-family:monospace' });
    put(box,
      fresh.length ? [h('h2', {}, 'Neu am Terminal gesehen (' + fresh.length + ')'), h('p', { class: 'mute small', style: 'margin-top:0' }, 'Diese Chips wurden aufgelegt, gehören aber noch niemandem. Wähle eine Person, um sie zuzuordnen.'), fresh.map(card)] : null,
      h('h2', {}, 'Zugeordnete Chips (' + used.length + ')'),
      used.length ? used.map(card) : h('p', { class: 'mute' }, q ? 'Nichts gefunden.' : 'Noch keine Chips zugeordnet.'),
      h('div', { class: 'card' }, h('b', {}, 'Chip von Hand eintragen'), h('label', { class: 'f' }, 'Kennung'), uid, h('label', { class: 'f' }, 'Person'),
        memberSelect(null, id => guard(async () => { await refresh(await api('nfc_assign', { uid: uid.value, user_id: id })); toast('✓ Zugeordnet'); }))),
      h('p', { class: 'mute small' }, 'Ein Chip kann mehreren Personen zugeordnet werden (zum Beispiel Familie oder gemeinsamer Chip). Beim Auflegen fragt das Terminal dann, wer gebucht werden soll, und zeigt nur diese Personen an.'));
  }
  await refresh();
  // Neu am Terminal gesehene Chips automatisch nachladen (alle 3 s), solange die Seite offen ist und niemand gerade etwas auswählt
  const sig = x => JSON.stringify(x.chips.map(c => [c.uid, c.users.length, c.seen ? c.seen.last_seen : 0]));
  const poll = setInterval(async () => {
    if (!box.isConnected) { clearInterval(poll); return; }
    if (document.hidden || box.contains(document.activeElement)) return;
    try { const x = await api('nfc_list'); if (sig(x) !== sig(j)) { j = x; draw(); } } catch (e) { /* naechster Versuch */ }
  }, 3000);
  return { el: [back('#/menu', 'Menü'), h('h2', { style: 'margin-bottom:0' }, '📟 Bekannte NFC-Chips'), h('div', { class: 'search' }, search), box], refresh };
}


// ---------- Chip-Matrix: Person x Chip (Kassenwart/Admin) ----------
async function adminChipMatrix() {
  const box = h('div'); let j = null, q = '';
  const search = h('input', { type: 'search', placeholder: '🔍 Person oder Chip (Hex oder Nummer) suchen …', oninput: () => { q = norm(search.value).replace(/\s+/g, ''); draw(); } });
  async function refresh(x) { j = x || await api('nfc_list'); draw(); }
  // Dezimale Seriennummer wie auf gaengigen Lesegeraeten: 4-Byte-UID (13,56 MHz) = Bytes rueckwaerts als Zahl,
  // 5-Byte-ID (125 kHz) = letzte 4 Bytes als Zahl; andere Laengen ohne Dezimalzahl.
  function dec(uid) {
    const b = (uid.match(/../g) || []).map(x => parseInt(x, 16));
    if (b.some(Number.isNaN)) return '';
    let n = null;
    if (b.length === 4) n = ((b[3] * 256 + b[2]) * 256 + b[1]) * 256 + b[0];
    else if (b.length === 5) n = ((b[1] * 256 + b[2]) * 256 + b[3]) * 256 + b[4];
    return n === null ? '' : String(n).padStart(10, '0');
  }
  const label = uid => { const d = dec(uid); return uid + (d ? ' (' + d + ')' : ''); };
  const matches = (c, s) => !s || norm(c.uid).includes(s) || dec(c.uid).includes(s) || dec(c.uid).replace(/^0+/, '').includes(s);
  // NFC-Symbol (Funkwellen), durchgestrichen = kein Chip zugeordnet
  const NFC = (has) => {
    const s = h('span', { title: has ? 'Chip zugeordnet' : 'Kein Chip zugeordnet', style: 'display:inline-block;line-height:0' });
    s.innerHTML = '<svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="' + (has ? '#2e7d32' : '#9aa') + '" stroke-width="2" stroke-linecap="round" aria-hidden="true">'
      + '<rect x="3" y="3" width="18" height="18" rx="3" stroke-width="1.6"/><path d="M8 8.5c2.2 2 2.2 5 0 7"/><path d="M11.5 7c3.2 3 3.2 7 0 10"/><path d="M15 5.5c4 3.8 4 9.2 0 13"/>'
      + (has ? '' : '<path d="M3 21 21 3" stroke="#c62828" stroke-width="2.4"/>') + '</svg>';
    return s;
  };
  // Dialog: Chips einer Person bearbeiten (loesen, bekannten Chip waehlen/suchen, per Terminal einlesen)
  function editor(m) {
    const body = h('div'); let timer = null, close = null, s = '';
    const stop = () => { if (timer) { clearInterval(timer); timer = null; } };
    const mine = () => j.chips.filter(c => c.users.some(u => u.id === m.id));
    const doAssign = (uid) => guard(async () => { await refresh(await api('nfc_assign', { uid, user_id: m.id })); stop(); toast('✓ ' + m.name + ': Chip ' + uid + ' zugeordnet'); menu(); });
    const doRemove = (uid) => guard(async () => { await refresh(await api('nfc_remove', { uid, user_id: m.id })); toast('Zuordnung gelöst'); menu(); });
    function menu() {
      stop();
      const own = mine();
      const find = h('input', { type: 'search', placeholder: '🔍 Chip suchen (Hex oder Nummer) …', value: s, oninput: () => { s = norm(find.value).replace(/\s+/g, ''); list(); } });
      const lst = h('div', { style: 'max-height:36vh;overflow:auto;margin:6px 0' });
      function list() {
        const ls = c => String(c.seen ? c.seen.last_seen : '');
        const cand = j.chips.filter(c => !c.users.some(u => u.id === m.id) && matches(c, s))
          .sort((a, b) => ((!a.users.length && a.seen) ? 0 : 1) - ((!b.users.length && b.seen) ? 0 : 1) || ls(b).localeCompare(ls(a)));
        put(lst, cand.length ? cand.slice(0, 60).map(c => h('div', { style: 'display:flex;gap:8px;align-items:center;justify-content:space-between;padding:6px 2px;border-bottom:1px solid #eee' },
          h('div', { style: 'min-width:0' }, h('div', { style: 'font-family:monospace;word-break:break-all' }, label(c.uid)),
            h('div', { class: 'mute small' }, (c.users.length ? 'zugeordnet: ' + c.users.map(u => u.name).join(', ') : (c.seen ? 'neu, noch niemandem zugeordnet' : 'noch niemandem zugeordnet')) + (c.seen ? ' · zuletzt gesehen: ' + fmtTs(c.seen.last_seen) : ''))),
          h('button', { class: 'btn sm', onclick: () => { if (confirm('Chip ' + label(c.uid) + ' ' + m.name + ' zuordnen?')) doAssign(c.uid); } }, 'Zuordnen')))
          : h('p', { class: 'mute small' }, s ? 'Kein passender Chip bekannt. Neue Chips unten am Terminal einlesen.' : 'Keine weiteren Chips bekannt. Neue Chips unten am Terminal einlesen.'));
      }
      put(body, [
        h('h4', { style: 'margin:0 0 4px' }, 'Zugeordnet'),
        own.length ? own.map(c => h('div', { style: 'display:flex;gap:8px;align-items:center;justify-content:space-between;padding:4px 0' },
          h('span', { style: 'font-family:monospace;word-break:break-all' }, label(c.uid)),
          h('button', { class: 'btn sec sm', onclick: () => { if (confirm('Chip ' + label(c.uid) + ' von ' + m.name + ' lösen?')) doRemove(c.uid); } }, 'Lösen')))
          : h('p', { class: 'mute small', style: 'margin:0' }, 'Noch kein Chip zugeordnet.'),
        h('h4', { style: 'margin:12px 0 4px' }, 'Bekannten Chip zuordnen'), find, lst,
        h('hr'), h('button', { class: 'btn sec', style: 'width:100%', onclick: read }, '📟 Chip am Terminal lesen')]);
      list();
      // Neue Chips, die jetzt am Terminal aufgelegt werden, erscheinen in der Liste, ohne die Seite neu zu laden
      timer = setInterval(async () => {
        if (!body.isConnected) { stop(); return; }
        try { const x = await api('nfc_list'); const ch = sig(x) !== sig(j); j = x; if (ch) list(); } catch (e) { /* naechster Versuch */ }
      }, 2000);
    }
    function read() {
      stop();
      const snap = new Map(j.chips.filter(c => c.seen).map(c => [c.uid, c.seen.last_seen + '|' + c.seen.cnt]));
      put(body, [h('p', {}, h('b', {}, 'Bitte den Chip jetzt am Terminal auflegen …')), h('p', { class: 'mute small' }, 'Es werden neue, noch unbekannte Chips erkannt. Das Terminal muss online sein. Bereits bekannte Chips wählst du in der Liste.'),
        h('div', { class: 'btns' }, h('button', { class: 'btn sec', onclick: menu }, 'Abbrechen'))]);
      timer = setInterval(async () => {
        if (!body.isConnected) { stop(); return; }
        try {
          const x = await api('nfc_list'); j = x;
          const hit = x.chips.find(c => !c.users.length && c.seen && snap.get(c.uid) !== c.seen.last_seen + '|' + c.seen.cnt);
          if (hit) {
            stop();
            put(body, [h('p', {}, 'Chip gefunden:'), h('p', {}, h('b', { style: 'font-family:monospace;font-size:1.1rem;word-break:break-all' }, label(hit.uid))),
              h('p', {}, 'Soll dieser Chip ' + m.name + ' zugeordnet werden?'),
              h('div', { class: 'btns' }, h('button', { class: 'btn', onclick: () => doAssign(hit.uid) }, 'Ja, zuordnen'), h('button', { class: 'btn sec', onclick: read }, 'Anderen Chip lesen'))]);
          }
        } catch (e) { /* naechster Versuch */ }
      }, 1500);
    }
    menu();
    close = modal('Chips von ' + m.name, body, { onclose: () => { stop(); draw(); } });
  }
  function draw() {
    const chipsOf = m => j.chips.filter(c => c.users.some(u => u.id === m.id));
    const rows = j.members.filter(m => !q || norm(m.name).includes(q) || chipsOf(m).some(c => matches(c, q)));
    const withChip = j.members.filter(m => chipsOf(m).length).length;
    const fresh = j.chips.filter(c => !c.users.length && c.seen).length;
    put(box, [
      h('p', { class: 'mute small' }, j.members.length + ' Personen, ' + withChip + ' mit Chip, ' + (j.members.length - withChip) + ' ohne Chip' + (fresh ? ', ' + fresh + ' neue Chips noch nicht zugeordnet' : '') + '. Mit dem Stift ✏️ Chips einer Person bearbeiten.'),
      h('div', { class: 'tblwrap' }, h('table', { class: 'imp' },
        h('thead', {}, h('tr', {}, h('th', { style: 'width:auto;padding-left:8px' }, 'Person'), h('th', { style: 'width:auto' }, 'Chip'), h('th', {}, ''))),
        h('tbody', {}, rows.map(m => {
          const cs = chipsOf(m);
          return h('tr', { class: cs.length ? '' : 'off' },
            h('td', { style: 'width:auto;padding-left:8px' }, m.name),
            h('td', { style: 'width:auto' }, h('div', { style: 'display:flex;gap:8px;align-items:flex-start' }, NFC(cs.length > 0),
              cs.length ? h('div', {}, cs.map(c => h('div', { style: 'font-family:monospace;word-break:break-all' }, c.uid, dec(c.uid) ? h('span', { class: 'mute small' }, ' (' + dec(c.uid) + ')') : null))) : null)),
            h('td', { style: 'white-space:nowrap;text-align:right' }, h('button', { class: 'btn sec sm', title: 'Chips bearbeiten', 'aria-label': 'Chips von ' + m.name + ' bearbeiten', onclick: () => editor(m) }, '✏️')));
        })))),
      j.members.length ? null : h('p', { class: 'mute' }, 'Keine Personen vorhanden.')]);
  }
  await refresh();
  const sig = x => JSON.stringify(x.chips.map(c => [c.uid, c.users.map(u => u.id), c.seen ? c.seen.last_seen : 0]));
  const poll = setInterval(async () => {
    if (!box.isConnected) { clearInterval(poll); return; }
    if (document.hidden || modalOpen() || box.contains(document.activeElement)) return;
    try { const x = await api('nfc_list'); if (sig(x) !== sig(j)) { j = x; draw(); } } catch (e) { /* naechster Versuch */ }
  }, 4000);
  return { el: [back('#/menu', 'Menü'), h('h2', { style: 'margin-bottom:0' }, '🧩 Chip-Zuordnung'), h('div', { class: 'search' }, search), box], refresh };
}

// ---------- Benutzer-Import (CSV) ----------
function downloadText(name, text) {
  const a = h('a', { href: URL.createObjectURL(new Blob(['﻿' + text], { type: 'text/csv;charset=utf-8' })), download: name });
  document.body.append(a); a.click(); setTimeout(() => { URL.revokeObjectURL(a.href); a.remove(); }, 1000);
}
async function readCsvFile(file) {
  const buf = await file.arrayBuffer();
  try { return new TextDecoder('utf-8', { fatal: true }).decode(buf); } catch (e) { return new TextDecoder('windows-1252').decode(buf); }
}
const rndDigits = n => { const a = new Uint32Array(n); crypto.getRandomValues(a); return [...a].map(x => x % 10).join(''); };

async function adminImport() {
  const box = h('div'), ctrl = h('div'), tblBox = h('div'), actBox = h('div');
  let people = [], rows = [], seq = 0, finished = false;
  const cfg = { mode: 'combo', same: '', base: 'last', num: 'none', fixed: '', digits: 4, start: 1, must: true };
  const NOTE = { vorhanden: 'gibt es schon – übersprungen', doppelt: 'doppelt in der Datei – übersprungen', fehler: 'Vor- oder Nachname fehlt – übersprungen' };
  const lastOf = p => p.last.replace(/\s+/g, '');
  const baseOf = p => (cfg.base === 'first' ? p.first.split(' ')[0] : lastOf(p));
  function pwOf(p, n) {
    if (cfg.mode === 'same') return cfg.same;
    if (cfg.mode === 'individual') return p.custom != null ? p.custom : lastOf(p);
    return baseOf(p) + (cfg.num === 'fixed' ? cfg.fixed : cfg.num === 'random' ? p.rnd : cfg.num === 'seq' ? String(cfg.start + n) : '');
  }
  // Passwort je Zeile (null = wird nicht importiert); Reihenfolge der laufenden Nummer = Reihenfolge der Liste
  function compute() { let n = 0; return rows.map((r, i) => (r.status === 'neu' && people[i] && people[i].on) ? pwOf(people[i], n++) : null); }
  const bad = pw => pw != null && (pw.length < 4 || pw.length > 72);

  const file = h('input', { type: 'file', accept: '.csv,.txt,text/csv,text/plain', onchange: () => guard(async () => {
    if (!file.files[0]) return;
    const r = await api('users_import_preview', { csv: await readCsvFile(file.files[0]) });
    people = r.rows.map(x => ({ first: x.first, last: x.last, on: true, custom: null, rnd: rndDigits(cfg.digits) })); rows = r.rows; buildAll();
  }) });
  async function refresh() {
    const my = ++seq;
    const r = await api('users_import_preview', { people: people.map(p => ({ first: p.first, last: p.last })), skip: people.flatMap((p, i) => p.on ? [] : [i]) });
    if (my !== seq) return; rows = r.rows; drawTable();
  }
  const reroll = () => people.forEach(p => p.rnd = rndDigits(cfg.digits));

  function drawCtrl() {
    const sel = (opts, val, fn) => h('select', { onchange: e => fn(e.target.value) }, opts.map(([v, l]) => h('option', { value: v, selected: val === v }, l)));
    const parts = [h('label', { class: 'f', style: 'margin-top:0' }, 'Standardpasswort'),
      sel([['combo', 'Kombination aus Name und Zahl'], ['same', 'Für alle gleich'], ['individual', 'Für jede Person einzeln']], cfg.mode, v => { cfg.mode = v; drawCtrl(); drawTable(); })];
    if (cfg.mode === 'combo') {
      parts.push(h('div', { class: 'grid2' },
        h('div', {}, h('label', { class: 'f' }, 'Name'), sel([['last', 'Nachname'], ['first', 'Vorname']], cfg.base, v => { cfg.base = v; drawTable(); })),
        h('div', {}, h('label', { class: 'f' }, 'Zahl dahinter'), sel([['none', 'keine'], ['fixed', 'feste Zahl'], ['random', 'zufällige Zahl'], ['seq', 'laufende Nummer']], cfg.num, v => { cfg.num = v; drawCtrl(); drawTable(); }))));
      if (cfg.num === 'fixed') parts.push(h('label', { class: 'f' }, 'Zahl (z. B. 2026)'), h('input', { type: 'text', inputMode: 'numeric', value: cfg.fixed, oninput: e => { cfg.fixed = e.target.value; drawTable(); } }));
      if (cfg.num === 'random') parts.push(h('label', { class: 'f' }, 'Stellen'), h('div', { class: 'row' }, h('div', { class: 'grow' }, sel([2, 3, 4, 5, 6].map(n => [String(n), n + ' Stellen']), String(cfg.digits), v => { cfg.digits = +v; reroll(); drawTable(); })), h('button', { class: 'btn sec', onclick: () => { reroll(); drawTable(); } }, '🎲 neu')));
      if (cfg.num === 'seq') parts.push(h('label', { class: 'f' }, 'Erste Nummer'), h('input', { type: 'number', min: 0, max: 9999, value: cfg.start, inputMode: 'numeric', oninput: e => { cfg.start = Math.max(0, Math.min(9999, parseInt(e.target.value || '0', 10) || 0)); drawTable(); } }));
    } else if (cfg.mode === 'same') {
      parts.push(h('label', { class: 'f' }, 'Passwort für alle (mind. 4 Zeichen)'), h('input', { type: 'text', value: cfg.same, autocapitalize: 'none', spellcheck: false, autocomplete: 'off', oninput: e => { cfg.same = e.target.value; drawTable(); } }));
    } else {
      parts.push(h('p', { class: 'mute small', style: 'margin:8px 0 0' }, 'In der Tabelle unten für jede Person eintragen. Vorbelegt ist der Nachname.'),
        h('button', { class: 'btn ghost', onclick: () => { people.forEach(p => p.custom = null); drawTable(); } }, 'Alle auf Nachname zurücksetzen'));
    }
    const mustCb = h('input', { type: 'checkbox', checked: cfg.must, onchange: e => { cfg.must = e.target.checked; } });
    parts.push(h('label', { class: 'chk', style: 'margin-top:12px' }, mustCb, 'Passwort muss beim ersten Login geändert werden (empfohlen)'));
    put(ctrl, h('div', { class: 'card' }, parts));
  }

  function drawTable() {
    const pws = compute();
    const go = rows.map((r, i) => pws[i] != null ? i : -1).filter(i => i >= 0);
    const badN = go.filter(i => bad(pws[i])).length, other = rows.length - rows.filter(r => r.status === 'neu').length;
    const sample = go.length ? pws[go[0]] : '';
    const tr = (r, i) => {
      const p = people[i], act = pws[i] != null, off = r.status !== 'neu' || !p.on;
      return h('tr', { class: off ? 'off' : '' },
        h('td', {}, r.status === 'neu' ? h('input', { type: 'checkbox', checked: p.on, 'aria-label': 'importieren', onchange: e => { p.on = e.target.checked; refresh(); drawTable(); } }) : ''),
        h('td', {}, r.first), h('td', {}, r.last),
        h('td', {}, act ? h('b', {}, r.username) : h('span', { class: 'mute small' }, r.status !== 'neu' ? NOTE[r.status] : 'abgewählt')),
        h('td', {}, !act ? '' : cfg.mode === 'individual'
          ? h('input', { type: 'text', class: 'pwin' + (bad(pws[i]) ? ' bad' : ''), value: pws[i], autocapitalize: 'none', spellcheck: false, oninput: e => { p.custom = e.target.value; e.target.classList.toggle('bad', bad(e.target.value)); updActions(); } })
          : h('span', { class: bad(pws[i]) ? 'bad' : '' }, pws[i])),
        h('td', {}, h('button', { class: 'xbtn', 'aria-label': 'Zeile entfernen', title: 'Zeile entfernen', onclick: () => { people.splice(i, 1); rows.splice(i, 1); drawTable(); if (rows.length) refresh(); } }, '✕')));
    };
    put(tblBox,
      h('div', { class: 'card' }, h('b', { id: 'imp-count' }, ''), other ? h('span', { class: 'mute small' }, ` · ${other} übersprungen`) : null,
        cfg.mode === 'combo' && sample ? h('div', { class: 'small', style: 'margin-top:4px' }, 'Beispiel: ', h('b', {}, sample)) : null,
        h('p', { class: 'mute small', style: 'margin:6px 0 0' }, 'Liste prüfen: Häkchen = wird importiert, ✕ = Zeile entfernen. Passwörter sind sichtbar, also nur ansehen, wenn niemand mitliest.')),
      rows.length ? h('div', { class: 'tblwrap' }, h('table', { class: 'imp' }, h('thead', {}, h('tr', {}, ['', 'Vorname', 'Nachname', 'Benutzername', 'Passwort', ''].map(t => h('th', {}, t)))), h('tbody', {}, rows.map(tr)))) : h('p', { class: 'mute' }, 'Keine Zeilen mehr in der Liste.'));
    updActions();
  }
  function updActions() {
    const pws = compute(), go = pws.filter(x => x != null), badN = go.filter(bad).length;
    const cnt = document.getElementById('imp-count'); if (cnt) cnt.textContent = go.length + ' Benutzer werden angelegt';
    const ok = go.length > 0 && badN === 0;
    put(actBox, badN ? h('div', { class: 'bad small' }, `${badN} Passwort${badN === 1 ? '' : 'wörter'} zu kurz oder leer (mindestens 4 Zeichen).`) : null,
      h('div', { class: 'btns' },
        h('button', { class: 'btn', disabled: !ok, onclick: e => { const b = e.currentTarget; b.disabled = true; b.textContent = 'Importiere … (kann einige Sekunden dauern)'; guard(() => run(b)).finally(() => { if (!finished) updActions(); }); } }, `Jetzt ${go.length} Benutzer importieren`),
        h('button', { class: 'btn sec', onclick: () => { people = []; rows = []; file.value = ''; put(ctrl); put(tblBox); put(actBox); } }, 'Abbrechen')));
  }
  async function run() {
    const pws = compute(), act = rows.map((r, i) => pws[i] != null ? i : -1).filter(i => i >= 0);
    const j = await api('users_import', { people: people.map((p, i) => ({ first: p.first, last: p.last, password: pws[i] == null ? '' : pws[i] })),
      skip: people.flatMap((p, i) => (rows[i].status === 'neu' && p.on) ? [] : [i]), expect: act.map(i => rows[i].username), must_change: cfg.must ? 1 : 0, confirm: 1 });
    const pwBy = {}; act.forEach(i => pwBy[rows[i].username] = pws[i]);
    done(j.created.map(c => ({ ...c, password: pwBy[c.username] || '' })), cfg.must);
  }
  const buildAll = () => { drawCtrl(); drawTable(); };

  // ---- Übersicht nach dem Import: Anzeige, Druck, Text (WhatsApp) ----
  function done(list, must) {
    let showPw = true; finished = true; put(ctrl); put(tblBox); put(actBox);
    const url = (S.settings.plopp_url || (location.origin + location.pathname)).replace(/\/$/, '');
    const text = () => ['🍺 ' + (S.settings.app_name || 'Getränkekasse') + ' – Zugangsdaten', 'Anmelden unter: ' + url, '',
      ...list.map(r => `• ${r.display_name}: ${r.username}` + (showPw ? ` / ${r.password}` : '')), '',
      must ? 'Beim ersten Anmelden muss das Passwort geändert werden.' : ''].join('\n').trim();
    const table = () => h('div', { class: 'tblwrap' }, h('table', { class: 'imp' }, h('thead', {}, h('tr', {}, ['Name', 'Benutzername', showPw ? 'Passwort' : null].filter(Boolean).map(t => h('th', {}, t)))),
      h('tbody', {}, list.map(r => h('tr', {}, h('td', {}, r.display_name), h('td', {}, h('b', {}, r.username)), showPw ? h('td', {}, r.password) : null)))));
    const paint = () => put(box,
      h('div', { class: 'card ok' }, h('b', {}, '✓ ' + list.length + ' Benutzer angelegt'), h('p', { class: 'mute small', style: 'margin:6px 0 0' }, 'Diese Übersicht wird nicht gespeichert. Bitte jetzt drucken, teilen oder herunterladen.')),
      h('label', { class: 'chk' }, h('input', { type: 'checkbox', checked: showPw, onchange: e => { showPw = e.target.checked; paint(); } }), 'Passwörter mit ausgeben'),
      h('div', { class: 'btns' },
        h('button', { class: 'btn', onclick: () => printCreds(list, showPw, url, must) }, '🖨 Drucken'),
        h('button', { class: 'btn', onclick: () => shareModal('Zugangsdaten', text(), { subject: 'Zugangsdaten ' + (S.settings.app_name || 'Getränkekasse') }) }, '💬 Als Text / WhatsApp'),
        h('button', { class: 'btn sec', onclick: () => downloadText('Zugangsdaten_Import.csv', 'Vorname;Nachname;Benutzername' + (showPw ? ';Passwort' : '') + '\r\n' + list.map(r => [r.first, r.last, r.username].concat(showPw ? [r.password] : []).join(';')).join('\r\n')) }, '⬇ CSV'),
        h('a', { class: 'btn ghost', href: '#/admin/users', style: 'text-decoration:none' }, 'Zur Benutzerliste')),
      showPw ? h('p', { class: 'mute small' }, 'Tipp: Passwörter besser nicht in eine große Gruppe schicken, sondern jeder Person einzeln mitteilen oder den Ausdruck zerschneiden.') : null,
      table());
    paint();
  }
  function printCreds(list, showPw, url, must) {
    const old = document.getElementById('printarea'); if (old) old.remove();
    document.body.append(h('div', { id: 'printarea' },
      h('div', { class: 'pa-head' }, h('h1', {}, '🍺 ' + (S.settings.app_name || 'Getränkekasse')), h('p', {}, 'Zugangsdaten · ' + dDE(todayStr()))),
      h('p', {}, 'Anmelden unter: ', h('b', {}, url.replace(/^https?:\/\//, ''))),
      h('table', { class: 'pa-tbl' }, h('thead', {}, h('tr', {}, ['Name', 'Benutzername', showPw ? 'Passwort' : null].filter(Boolean).map(t => h('th', {}, t)))),
        h('tbody', {}, list.map(r => h('tr', {}, h('td', {}, r.display_name), h('td', {}, h('b', {}, r.username)), showPw ? h('td', {}, r.password) : null)))),
      must ? h('p', { class: 'pa-foot' }, 'Das Passwort muss beim ersten Anmelden geändert werden.') : null));
    setTimeout(() => window.print(), 200);
  }

  const tpl = 'Vorname;Nachname\r\nMax;Mustermann\r\nErika;Musterfrau';
  return { el: [back('#/admin/users', 'Benutzer'), h('h2', {}, 'Benutzer importieren'),
    h('div', { class: 'card' },
      h('p', { style: 'margin-top:0' }, 'CSV-Datei mit zwei Spalten: ', h('b', {}, 'Vorname;Nachname'), ' (erste Zeile darf die Überschrift sein).'),
      h('ul', { class: 'small', style: 'margin:0 0 10px;padding-left:18px' },
        h('li', {}, 'Benutzername = Vorname. Ist er schon vergeben: Vorname + Anfangsbuchstabe des Nachnamens.'),
        h('li', {}, 'Das Standardpasswort wählst du gleich: Nachname/Vorname mit Zahl, für alle gleich oder einzeln.'),
        h('li', {}, 'Bei mehreren Vornamen zählt der erste. Wer schon existiert, wird übersprungen.')),
      h('label', { class: 'f', style: 'margin-top:0' }, 'CSV-Datei wählen'), file,
      h('div', { style: 'margin-top:10px' }, h('button', { class: 'btn ghost', onclick: () => downloadText('Benutzer_Import_Vorlage.csv', tpl) }, '⬇ Vorlage herunterladen'))),
    ctrl, tblBox, actBox, box] };
}

async function adminFree() {
  const box = h('div');
  const n = h('input', { type: 'number', min: 1, max: 9999, value: 10, inputMode: 'numeric' });
  async function set(mode, txt) { await api('free_set', { mode, count: +n.value }); toast(txt); refresh(); }
  async function refresh() {
    const j = await api('free_admin'); S.free = j.free;
    const f = j.free;
    put(box,
      h('div', { class: 'card', style: 'text-align:center' }, f.left > 0 ? [h('div', { style: 'font-size:2.4rem' }, '🎉'), h('b', { style: 'font-size:1.3rem' }, `Noch ${f.left} von ${f.total} Freibier übrig`)] : h('b', {}, 'Aktuell ist kein Freibier vorhanden'),
        h('div', { class: 'mute small', style: 'margin-top:6px' }, `Bisher eingelöst: ${j.used_total}`)),
      h('div', { class: 'card' }, h('label', { class: 'f', style: 'margin-top:0' }, 'Anzahl Freibier'), n,
        h('div', { class: 'btns' },
          h('button', { class: 'btn', onclick: () => guard(() => set('new', '✓ Freibier gesetzt')) }, 'Neu setzen'),
          h('button', { class: 'btn sec', onclick: () => guard(() => set('add', '✓ Aufgestockt')) }, '+ Aufstocken'),
          f.left > 0 || f.total > 0 ? h('button', { class: 'btn sec', onclick: () => { if (confirm('Freibier beenden? Der restliche Bestand verfällt.')) guard(() => set('end', 'Freibier beendet')); } }, 'Beenden') : null),
        h('p', { class: 'mute small', style: 'margin-bottom:0' }, '„Neu setzen“ ersetzt den Bestand (z. B. 20 spendierte Bier). „Aufstocken“ erhöht Bestand und Gesamtzahl. Solange Freibier da ist, erscheint beim Anstreichen 🎉 mit dem Rest. Jeder Strich für heute wird dann kostenlos gezählt.')),
      h('h2', {}, 'Letzte Einlösungen'),
      j.log.length ? h('div', { class: 'list' }, j.log.map(r => h('div', { class: 'item' }, h('div', { class: 'grow' + (r.voided_at ? ' void' : '') }, `${r.qty}× ${r.member_name}`, r.voided_at ? h('span', { class: 'tag off' }, 'storniert') : null,
        h('div', { class: 'mute small' }, new Date(r.created_at.replace(' ', 'T')).toLocaleString('de-DE', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' }) + (r.creator_name !== r.member_name ? ' · erfasst von ' + r.creator_name : '')))))) : h('p', { class: 'mute' }, 'Noch nichts eingelöst.'));
  }
  await refresh();
  return { el: [back('#/menu', 'Menü'), h('h2', { style: 'margin-bottom:0' }, '🎉 Freibier'), box], refresh };
}

const REQ_STATUS = { pending: ['wartet auf Prüfung', 'by'], approved: ['genehmigt', ''], rejected: ['abgelehnt', 'off'] };
async function adminRequests() {
  const box = h('div');
  const when = ts => ts ? dDE(ts.slice(0, 10)) : '';
  function decideModal(r, approve) {
    const note = h('textarea', { rows: 2, maxlength: 300, placeholder: approve ? 'Notiz (optional)' : 'Begründung (optional)' });
    const warn = approve && r.open_cents ? h('div', { class: 'card bad' }, `Achtung: ${r.target_name} hat noch ${eur(r.open_cents)} offen (${r.open_strokes} Striche). Der Betrag bleibt in der Kasse sichtbar, bis er bezahlt ist.`) : null;
    const close = modal(approve ? 'Löschung genehmigen' : 'Antrag ablehnen', h('div', {},
      h('p', { style: 'margin-top:0' }, approve ? [h('b', {}, r.target_name), ' wird entfernt: Das Konto wird deaktiviert, die Person verschwindet aus der Bierliste und kann sich nicht mehr anmelden. Striche und Zahlungen bleiben für Abrechnung und Statistik erhalten.'] : ['Antrag für ', h('b', {}, r.target_name), ' ablehnen? Der Benutzer bleibt unverändert.']),
      warn, h('label', { class: 'f' }, 'Notiz'), note,
      h('div', { class: 'btns' }, h('button', { class: 'btn' + (approve ? '' : ' sec'), onclick: () => guard(async () => { await api('delete_request_decide', { id: r.id, approve: approve ? 1 : 0, note: note.value }); close(); toast(approve ? '✓ Benutzer entfernt' : 'Antrag abgelehnt'); refresh(); }) }, approve ? 'Genehmigen und entfernen' : 'Ablehnen'), h('button', { class: 'btn sec', onclick: () => close() }, 'Abbrechen'))));
  }
  async function refresh() {
    const j = await api('delete_requests'); S.pending = j.can_decide ? j.pending.length : S.pending; updatePendingDot();
    const card = (r, decide) => h('div', { class: 'card' },
      h('div', { class: 'row sp' }, h('b', {}, r.target_name), h('span', { class: 'tag ' + REQ_STATUS[r.status][1] }, REQ_STATUS[r.status][0])),
      h('div', { class: 'mute small' }, '@' + r.target_username + ' · Löschung beantragt von ' + r.requested_by_name + ' am ' + when(r.created_at)),
      r.reason ? h('p', { style: 'margin:8px 0 0' }, 'Grund: ' + r.reason) : null,
      decide && r.open_cents ? h('p', { class: 'bad', style: 'margin:8px 0 0' }, 'Offen: ' + eur(r.open_cents) + ' (' + r.open_strokes + ' Striche)') : null,
      r.status !== 'pending' ? h('div', { class: 'mute small', style: 'margin-top:6px' }, (r.status === 'approved' ? 'Genehmigt' : 'Abgelehnt') + (r.decided_by_name ? ' von ' + r.decided_by_name : '') + ' am ' + when(r.decided_at) + (r.decision_note ? ' · ' + r.decision_note : '')) : null,
      decide ? h('div', { class: 'btns' }, h('button', { class: 'btn', onclick: () => decideModal(r, true) }, '✓ Genehmigen'), h('button', { class: 'btn sec', onclick: () => decideModal(r, false) }, 'Ablehnen')) : null);
    put(box,
      h('h2', {}, j.can_decide ? 'Offene Anträge' : 'Meine offenen Anträge'),
      j.pending.length ? j.pending.map(r => card(r, j.can_decide)) : h('p', { class: 'mute' }, 'Keine offenen Anträge.'),
      !j.can_decide && j.pending.length ? h('p', { class: 'mute small' }, 'Ein Admin oder Kassenwart prüft deine Anträge. Du siehst hier, sobald entschieden wurde.') : null,
      h('h2', {}, 'Erledigt'), j.done.length ? j.done.map(r => card(r, false)) : h('p', { class: 'mute' }, 'Noch nichts erledigt.'));
  }
  await refresh();
  return { el: [back('#/menu', 'Menü'), h('h2', { style: 'margin-bottom:0' }, 'Löschanträge'), box], refresh };
}

function qrCanvas(url, size = 1000, caption = '') {
  const qr = qrcode(0, 'M'); qr.addData(url, 'Byte'); qr.make();
  const n = qr.getModuleCount(), m = 4, cell = Math.floor(size / (n + 2 * m)), px = cell * (n + 2 * m), capH = caption ? 110 : 0;
  const c = document.createElement('canvas'); c.width = px; c.height = px + capH; const x = c.getContext('2d');
  x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height); x.fillStyle = '#000';
  for (let r = 0; r < n; r++) for (let k = 0; k < n; k++) if (qr.isDark(r, k)) x.fillRect((k + m) * cell, (r + m) * cell, cell, cell);
  if (caption) { x.fillStyle = '#000'; x.font = `bold ${Math.round(px / 14)}px system-ui,sans-serif`; x.textAlign = 'center'; x.fillText(caption, px / 2, px + capH * 0.6); }
  return c;
}

// ---------- Backup-Verwaltung ----------
const KIND = { auto: ['automatisch', ''], manuell: ['manuell', ''], 'vor-restore': ['vor Wiederherstellung', ''], 'vor-loeschen': ['vor Löschen der Striche', ''], extern: ['extern', ''] };
const fmtSize = b => b > 1048576 ? (b / 1048576).toFixed(1).replace('.', ',') + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB';
const fmtTs = t => { const [d, tm] = t.split(' '); return dDE(d, true) + ', ' + tm.slice(0, 5) + ' Uhr'; };
async function adminBackups() {
  const box = h('div');
  async function refresh() {
    const j = await api('backups_list');
    const auto = h('input', { type: 'checkbox', checked: !!j.auto });
    const keep = h('input', { type: 'number', min: 1, max: 100, value: j.keep });
    const thisWeekDone = j.done_week === j.week;
    put(box,
      h('div', { class: 'card' },
        h('div', { class: 'row sp' }, h('div', {}, h('b', {}, 'Letzte automatische Sicherung'), h('div', { class: thisWeekDone ? 'ok small' : 'warn small' }, j.last_auto ? fmtTs(j.last_auto) : 'noch keine')),
          h('div', { class: 'right small mute' }, 'Aktuelle Woche: ' + j.week.replace('-W', ' / KW '), h('br'), thisWeekDone ? '✓ gesichert' : 'folgt beim nächsten Login / App-Start')),
        h('label', { class: 'chk', style: 'margin-top:10px' }, auto, 'Automatisch jede Woche sichern (beim Login bzw. ersten App-Start der Woche)'),
        h('label', { class: 'f' }, 'Automatische Sicherungen behalten (Anzahl, ältere werden gelöscht)'), keep,
        h('div', { class: 'btns' }, h('button', { class: 'btn', onclick: () => guard(async () => { await api('backup_settings', { auto: auto.checked ? 1 : 0, keep: +keep.value }); toast('✓ Gespeichert'); refresh(); }) }, 'Speichern'),
          h('button', { class: 'btn sec', onclick: e => guard(async () => { e.currentTarget.disabled = true; await api('backup_create', {}); toast('✓ Sicherung erstellt'); refresh(); }) }, '💾 Jetzt sichern'))),
      h('h2', {}, 'Vorhandene Sicherungen (' + j.backups.length + ')'),
      j.backups.length ? h('div', { class: 'list' }, j.backups.map(b => h('div', { class: 'item', style: 'flex-wrap:wrap' },
        h('div', { class: 'grow', style: 'flex:1 1 100%' }, fmtTs(b.created), h('span', { class: 'tag' + (b.kind === 'vor-restore' || b.kind === 'vor-loeschen' ? ' by' : '') }, KIND[b.kind][0]),
          h('div', { class: 'mute small', style: 'word-break:break-all' }, b.name + ' · ' + fmtSize(b.size))),
        h('div', { class: 'btns', style: 'margin:0' },
          h('a', { class: 'btn sec sm', style: 'text-decoration:none', href: 'api.php?a=backup_download&file=' + encodeURIComponent(b.name) }, '⬇'),
          h('button', { class: 'btn sec sm', onclick: () => restore(b) }, 'Wiederherstellen'),
          h('button', { class: 'btn sec sm', 'aria-label': 'Löschen', onclick: () => { if (confirm('Sicherung vom ' + fmtTs(b.created) + ' wirklich löschen?')) guard(async () => { await api('backup_delete', { file: b.name }); toast('Sicherung gelöscht'); refresh(); }); } }, '🗑'))))) : h('p', { class: 'mute' }, 'Noch keine Sicherungen.'),
      h('p', { class: 'mute small' }, 'Gespeichert werden Benutzer, Striche, Zahlungen, Preise und Einstellungen. Die Dateien liegen auf dem Server im Ordner „backups“ neben der Datenbank und sind nicht per Browser abrufbar. Für echte Ausfallsicherheit gelegentlich eine Sicherung herunterladen (⬇) und extern aufbewahren. Eine fremde Sicherungsdatei (.sqlite) kannst du per FTP in den Ordner „backups“ legen, sie erscheint dann hier als „extern“.'));
  }
  function restore(b) {
    if (!confirm('Alle aktuellen Daten werden durch den Stand der Sicherung vom ' + fmtTs(b.created) + ' ersetzt.\n\nDavor wird automatisch eine Sicherheitskopie des jetzigen Stands angelegt.\n\nFortfahren?')) return;
    const w = prompt('Zur Bestätigung bitte WIEDERHERSTELLEN eingeben:'); if (w !== 'WIEDERHERSTELLEN') { toast('Abgebrochen – nichts verändert'); return; }
    guard(async () => { const j = await api('backup_restore', { file: b.name, confirm: w }); toast('✓ Wiederhergestellt. Sicherheitskopie des vorherigen Stands: ' + j.safety, { ms: 12000 }); const me = await api('me'); S.me = me.user; S.settings = me.settings; S.drinks = me.drinks; refresh(); });
  }
  await refresh();
  return { el: [back('#/menu', 'Menü'), h('h2', {}, 'Datensicherung'), box], refresh };
}

// ---------- Plopp-Terminal (ESP32 mit Touchdisplay + NFC) ----------
async function adminTerminal() {
  const box = h('div');
  let newKey = null; // Kopplungscode für ein Terminal ({code, minutes, name}), nur einmal sichtbar
  // Ein Gerät: Status, lokale IP als Link, Einstellungen (nur bei online)
  function deviceCard(d) {
    const c = d.cfg;
    const idle = h('input', { type: 'number', min: 5, max: 120, step: 1, value: c.idle, inputMode: 'numeric' });
    const res = h('input', { type: 'number', min: 1, max: 10, step: 0.5, value: c.res, inputMode: 'decimal' });
    const sync = h('input', { type: 'number', min: 2, max: 60, step: 1, value: c.sync, inputMode: 'numeric' });
    const swap = h('input', { type: 'number', min: 0, max: 60, step: 1, value: c.swap, inputMode: 'numeric' });
    const qr = h('input', { type: 'checkbox', checked: !!c.qr });
    const dim = h('input', { type: 'number', min: 0, max: 60, step: 1, value: c.dim, inputMode: 'numeric' });
    const snd = h('input', { type: 'checkbox', checked: !!c.snd });
    const vol = h('input', { type: 'range', min: 1, max: 10, step: 1, value: c.vol });
    const volLbl = h('b', {}, String(c.vol)); vol.oninput = () => { volLbl.textContent = vol.value; };
    const stl = h('select', {}, ['Plopp (wie die Webseite)', 'Einfach', 'Glocke', 'Klick', 'Melodie', 'Zwitschern'].map((n, i) => h('option', { value: i, selected: i === c.st }, n)));
    const test = (kind, label) => h('button', { class: 'btn sec sm', disabled: dis2, onclick: () => guard(async () => { await api('terminal_test', { id: d.id, type: +stl.value, vol: +vol.value, kind }); toast('♪ ' + label + ' – kommt beim nächsten Abgleich (wenige Sekunden)'); }) }, label);
    const dl = h('input', { type: 'number', min: 5, max: 60, step: 5, value: c.dl, inputMode: 'numeric' });
    const dis = !d.online || !d.active;
    const dis2 = dis;
    [idle, res, sync, swap, qr, dim, dl, snd, vol, stl].forEach(i => { if (dis) i.disabled = true; });
    const row = (label, inp, unit) => h('label', { class: 'f' }, label + ' (' + unit + ')', inp);
    return h('div', { class: 'card' },
      h('div', { style: 'display:flex;align-items:center;gap:8px;flex-wrap:wrap' },
        h('b', {}, d.name),
        d.active ? null : h('span', { class: 'tag off' }, 'gesperrt'),
        h('span', { class: d.online ? 'ok small' : 'mute small' }, d.online ? '● online' : '○ offline'),
        c.mt ? h('span', { class: 'tag off', style: 'background:#e08a00;color:#fff' }, '🔧 Wartungsmodus') : null,
        h('span', { class: 'grow' }),
        h('button', { class: 'btn sec sm', onclick: () => guard(async () => { if (d.active && !confirm('Terminal „' + d.name + '“ sperren? Es kann dann nichts mehr buchen.')) return; await api('terminal_toggle', { id: d.id, active: d.active ? 0 : 1 }); refresh(); }) }, d.active ? 'Sperren' : 'Aktivieren')),
      h('div', { class: 'btns', style: 'margin-top:6px' }, h('button', { class: 'btn sm' + (c.mt ? '' : ' sec'), disabled: !d.active, onclick: () => guard(async () => {
        if (!c.mt && !confirm('Wartungsmodus für „' + d.name + '“ einschalten? Am Terminal sind dann keine Buchungen mehr möglich (z. B. bei öffentlichen Veranstaltungen). Der Admin-Zugang am Terminal bleibt.')) return;
        const r = await api('terminal_maint', { id: d.id, on: c.mt ? 0 : 1 }); toast(c.mt ? 'Wartungsmodus beendet – kommt beim nächsten Abgleich' : 'Wartungsmodus an – kommt beim nächsten Abgleich'); refresh(r);
      }) }, c.mt ? '🔧 Wartung beenden' : '🔧 Wartungsmodus'), h('button', { class: 'btn sec sm', onclick: () => guard(async () => {
        if (!confirm('Terminal „' + d.name + '“ aus der Verwaltung löschen? Bereits gebuchte Striche bleiben erhalten. Das Gerät selbst kann sich danach nicht mehr melden.')) return;
        const r = await api('terminal_delete', { id: d.id }); toast('Terminal gelöscht'); refresh(r);
      }) }, '🗑 Löschen'), h('button', { class: 'btn sec sm', disabled: !d.active, onclick: () => guard(async () => {
        if (!confirm('Neuen Kopplungscode für „' + d.name + '“ erzeugen? Nach dem Koppeln wird der bisherige Geräteschlüssel dieses Terminals ungültig.')) return;
        const r = await api('terminal_pair_code', { id: d.id }); newKey = r.pair; refresh(r);
      }) }, '🔗 Neu koppeln (Code)')),
      h('div', { class: 'mute small' }, 'zuletzt gesehen: ' + (d.last_seen ? fmtTs(d.last_seen) : 'noch nie') + (d.fw ? ' · Firmware ' + d.fw : '')),
      fwBlock(d),
      d.ip ? h('div', { style: 'margin-top:6px' }, 'Lokale Adresse: ',
        h('a', { href: 'http://' + d.ip + '/', target: '_blank', rel: 'noopener' }, 'http://' + d.ip + '/'),
        h('div', { class: 'mute small' }, 'Zum Öffnen musst du im selben WLAN/Netzwerk wie das Terminal sein (die Adresse gilt nur dort, nicht von unterwegs).'))
        : h('div', { class: 'mute small', style: 'margin-top:6px' }, 'Lokale Adresse: wird angezeigt, sobald ein Terminal mit aktueller Firmware sich meldet.'),
      h('div', { style: 'margin-top:10px' }, h('b', { class: 'small' }, 'Einstellungen')),
      dis ? h('div', { class: 'warn small' }, d.active ? 'Das Terminal ist offline. Einstellungen sind nur möglich, solange es online ist.' : 'Gesperrte Terminals können nicht eingestellt werden.') : null,
      row('Zurück zur Flasche nach', idle, 'Sekunden ohne Eingabe'),
      row('Anzeige „+1 Strich“', res, 'Sekunden'),
      row('Abgleich mit dem Server alle', sync, 'Sekunden'),
      h('label', { class: 'chk' }, qr, ' QR-Code (Plopp-Link) auf dem Startbildschirm anzeigen'),
      row('Flasche und QR-Code tauschen die Seite alle', swap, 'Minuten, 0 = nie'),
      row('Display abdunkeln nach', dim, 'Minuten ohne Bedienung, 0 = nie'),
      h('label', { class: 'chk' }, snd, ' Töne über den Lautsprecher (Buchung, Fehler, Rückgängig)'),
      h('label', { class: 'f' }, 'Klangart', stl),
      h('label', { class: 'f' }, 'Lautstärke ', volLbl, ' (1 bis 10)', vol),
      h('div', { class: 'small mute' }, 'Testton (spielt mit den Werten oben, auch ungespeichert):'),
      h('div', { class: 'btns' }, test(0, 'Buchung'), test(1, 'Fehler'), test(2, 'Rückgängig')),
      row('Helligkeit im abgedunkelten Zustand', dl, 'Prozent, Antippen oder Chip weckt auf'),
      d.pending && d.cfg ? h('div', { class: 'warn small' }, 'Wartet auf Übernahme durch das Terminal …') : null,
      h('div', { class: 'btns' }, h('button', { class: 'btn', disabled: dis, onclick: () => guard(async () => {
        const r = await api('terminal_cfg', { id: d.id, idle: +idle.value, res: +res.value, sync: +sync.value, qr: qr.checked ? 1 : 0, swap: +swap.value, dim: +dim.value, dl: +dl.value, snd: snd.checked ? 1 : 0, vol: +vol.value, st: +stl.value });
        toast('✓ Gespeichert – das Terminal übernimmt es beim nächsten Abgleich'); refresh(r);
      }) }, 'Einstellungen senden')));
  }
  let fwLatest = '';
  // Firmware-Update je Gerät: Freigabe per Klick, das Terminal lädt die Datei vom Server und installiert sie
  function fwBlock(d) {
    if (d.fw_want) return h('div', { class: 'warn small', style: 'margin-top:6px' }, '⏳ Firmware-Update auf ' + d.fw_want + ' ist freigegeben – das Terminal installiert beim nächsten Abgleich (Anzeige „Firmware-Update“, nicht ausschalten). ',
      d.fw_err ? h('b', {}, 'Letzter Fehler am Terminal: ' + d.fw_err + '. ') : null,
      h('button', { class: 'btn sec sm', onclick: () => guard(async () => { const r = await api('terminal_fw_cancel', { id: d.id }); refresh(r); }) }, 'Zurücknehmen'));
    if (!fwLatest || fwLatest === d.fw) return fwLatest && d.fw ? h('div', { class: 'ok small', style: 'margin-top:6px' }, '✓ Firmware ist auf dem Stand des letzten Releases') : null;
    return h('div', { class: 'card', style: 'margin-top:8px;border:1px solid var(--red)' }, h('b', { class: 'small' }, 'Neue Firmware ' + fwLatest + ' verfügbar'),
      h('div', { class: 'mute small' }, 'Der Server lädt die Datei, prüft die Prüfsumme und gibt sie für dieses Terminal frei. Es installiert sie dann selbst (etwa eine Minute, danach Neustart). Es sollte währenddessen niemand buchen.'),
      h('div', { class: 'btns' }, h('button', { class: 'btn sm', disabled: !d.online || !d.active, onclick: () => guard(async () => {
        if (!confirm('Firmware ' + fwLatest + ' auf „' + d.name + '“ installieren?')) return;
        const r = await api('terminal_fw_install', { id: d.id }); toast('✓ Freigegeben – das Terminal installiert beim nächsten Abgleich', { ms: 6000 }); refresh(r);
      }) }, '⬇️ Installieren')), !d.online ? h('div', { class: 'mute small' }, 'Nur möglich, solange das Terminal online ist.') : null);
  }
  async function refresh(j) {
    j = j || await api('terminal_list');
    fwLatest = j.fw_latest || '';
    const name = h('input', { type: 'text', placeholder: 'z. B. Gerätehaus', maxLength: 24, autocapitalize: 'off' });
    const pin = h('input', { type: 'password', inputMode: 'numeric', placeholder: '4–8 Ziffern', maxLength: 8, autocomplete: 'off' });
    put(box,
      newKey ? h('div', { class: 'card', style: 'border:2px solid var(--red)' }, h('b', {}, 'Kopplungscode für „' + newKey.name + '“ – wird nur jetzt angezeigt'),
        h('div', { style: 'font-family:monospace;font-size:1.8em;letter-spacing:.1em;margin:8px 0;user-select:all' }, newKey.code),
        h('div', { class: 'mute small' }, 'Gültig ' + newKey.minutes + ' Minuten, einmal verwendbar. Am Terminal im Webinterface unter „Mit Server koppeln“ die Adresse dieser Getränkekasse und diesen Code eingeben.'),
        h('div', { class: 'btns' }, h('button', { class: 'btn sec sm', onclick: () => { navigator.clipboard && navigator.clipboard.writeText(newKey.code).then(() => toast('✓ Kopiert')); } }, 'Kopieren'),
          h('button', { class: 'btn ghost sm', onclick: () => { newKey = null; refresh(); } }, 'Fertig'))) : null,
      h('h2', {}, 'Geräte'),
      j.devices.length ? h('div', {}, j.devices.map(d => deviceCard(d))) : h('p', { class: 'mute' }, 'Noch kein Terminal angelegt.'),
      h('div', { class: 'card' }, h('label', { class: 'f', style: 'margin-top:0' }, 'Neues Terminal anlegen'), name,
        h('div', { class: 'btns' }, h('button', { class: 'btn', onclick: () => guard(async () => { const r = await api('terminal_add', { name: name.value }); const nd = r.devices.find(x => x.name === name.value.trim()); const pc = await api('terminal_pair_code', { id: nd.id }); newKey = pc.pair; refresh(pc); }) }, '+ Terminal anlegen'))),
      h('h2', {}, 'Admin-PIN am Terminal'),
      h('div', { class: 'card' }, h('div', { class: j.pin_set ? 'ok small' : 'warn small' }, j.pin_set ? '✓ PIN ist gesetzt' : 'Keine PIN gesetzt (Admin-Funktionen dann nur per Admin-Chip)'),
        h('label', { class: 'f' }, 'Neue PIN'), pin,
        h('div', { class: 'btns' }, h('button', { class: 'btn', onclick: () => guard(async () => { await api('terminal_pin', { pin: pin.value }); toast('✓ PIN gespeichert (gilt nach dem nächsten Abgleich am Terminal)'); refresh(); }) }, 'PIN speichern'),
          j.pin_set ? h('button', { class: 'btn sec', onclick: () => { if (confirm('PIN entfernen?')) guard(async () => { await api('terminal_pin', { pin: '' }); toast('PIN entfernt'); refresh(); }); } }, 'PIN entfernen') : null)),
      h('h2', {}, 'NFC-Chips (' + j.tokens.length + ')'),
      j.tokens.length ? h('div', { class: 'list' }, j.tokens.map(t => h('div', { class: 'item' },
        h('div', { class: 'grow' }, t.name, h('div', { class: 'mute small', style: 'font-family:monospace' }, t.uid)),
        h('button', { class: 'btn sec sm', 'aria-label': 'Chip entfernen', onclick: () => { if (confirm('Chip von ' + t.name + ' entfernen?')) guard(async () => { await api('terminal_token_del', { uid: t.uid, user_id: t.user_id }); toast('Chip entfernt'); refresh(); }); } }, '🗑')))) : h('p', { class: 'mute' }, 'Noch keine Chips zugewiesen.'),
      h('p', { class: 'mute small' }, 'Neue Chips weist du direkt am Terminal zu: Admin-Chip oder PIN → „NFC-Chip zuweisen“. Ein Benutzer kann mehrere Chips haben. Freibier verwaltest du unter „Freibier“, auch am Terminal gebuchte Striche nutzen automatisch den Freibier-Bestand.'));
  }
  await refresh();
  return { el: [back('#/menu', 'Menü'), h('h2', { style: 'margin-bottom:0' }, '📟 Plopp-Terminal'), box], refresh };
}

// ---------- Updates (GitHub-Releases) ----------
async function adminUpdates() {
  const box = h('div');
  const ago = ts => ts ? new Date(ts * 1000).toLocaleString('de-DE', { dateStyle: 'medium', timeStyle: 'short' }) : 'noch nie';
  async function refresh(j) {
    j = j || await api('update_status');
    const repo = h('input', { type: 'text', value: j.repo, placeholder: 'Besitzer/Repository', autocapitalize: 'off', spellcheck: false });
    const pre = h('input', { type: 'checkbox', checked: !!j.pre });
    put(box,
      h('div', { class: 'card' },
        h('div', { class: 'row sp' }, h('div', {}, h('b', {}, 'Installierte Version'), h('div', {}, j.app_version)),
          h('div', { class: 'right small mute' }, 'Zuletzt geprüft: ' + ago(j.checked))),
        j.have ? h('div', { style: 'margin-top:10px' },
          h('div', { class: j.app_new ? 'warn' : 'ok' }, j.app_new ? '⬇️ Neue Version ' + j.new_app_version + ' verfügbar' + (j.prerelease ? ' (Vorabversion)' : '') : '✓ Die App ist auf dem neuesten Stand'),
          j.name || j.tag ? h('div', { class: 'mute small' }, (j.name || j.tag) + (j.published ? ' · ' + j.published.slice(0, 10) : '')) : null,
          j.notes ? h('pre', { class: 'small', style: 'white-space:pre-wrap;max-height:12em;overflow:auto;margin:8px 0' }, j.notes) : null,
          h('div', { class: 'mute small' }, 'Dazu gehört Terminal-Firmware ' + j.fw_latest + ' (Installation je Gerät unter „Plopp-Terminal“).'))
          : h('div', { class: 'mute', style: 'margin-top:10px' }, j.none ? 'Es gibt noch kein veröffentlichtes Release.' : 'Noch nicht geprüft.'),
        h('div', { class: 'btns' },
          h('button', { class: 'btn sec', onclick: e => guard(async () => { e.currentTarget.disabled = true; const r = await api('update_check', {}); toast('✓ Geprüft'); refresh(r); }) }, '🔄 Jetzt prüfen'),
          j.app_new ? h('button', { class: 'btn', onclick: e => guard(async () => {
            if (!confirm('Version ' + j.new_app_version + ' installieren?\n\nDavor wird automatisch eine Sicherung der Datenbank angelegt. config.php und deine Daten bleiben unverändert. Die Seite lädt danach neu.')) return;
            const b = e.currentTarget; b.disabled = true; b.textContent = 'Installiere …';
            try { const r = await api('update_app_install', {}); toast('✓ Aktualisiert auf ' + r.to + ' (' + r.files + ' Dateien). Sicherung: ' + r.backup, { ms: 8000 }); setTimeout(() => location.reload(), 1500); }
            catch (x) { b.disabled = false; b.textContent = '⬇️ Jetzt installieren'; throw x; }
          }) }, '⬇️ Jetzt installieren') : null)),
      h('h2', {}, 'Quelle'),
      h('div', { class: 'card' },
        h('label', { class: 'f', style: 'margin-top:0' }, 'GitHub-Repository (öffentlich)'), repo,
        h('label', { class: 'chk' }, pre, ' Auch Vorabversionen anbieten (zum Testen)'),
        h('div', { class: 'mute small' }, 'Der Server fragt nur nach veröffentlichten Releases. Es wird nie von selbst installiert, nur auf deinen Klick.'),
        h('div', { class: 'btns' }, h('button', { class: 'btn sec', onclick: () => guard(async () => { const r = await api('update_settings', { repo: repo.value, pre: pre.checked ? 1 : 0 }); toast('✓ Gespeichert'); refresh(r); }) }, 'Speichern'))));
  }
  await refresh();
  return { el: [back('#/menu', 'Menü'), h('h2', { style: 'margin-bottom:0' }, '⬇️ Updates'), box], refresh };
}

// A4-Aushang: QR-Code + Kurzanleitung (passt auf eine Seite)
function printSheetEl(url, st) {
  const price = st.print_price && S.drinks.length ? S.drinks.map(d => (S.drinks.length > 1 ? d.name + ' ' : '') + eur(d.price_cents)).join(' · ') : '';
  const step = (title, text) => h('li', {}, h('div', {}, h('b', {}, title), ' ', text));
  const host = url.replace(/^https?:\/\//, '').replace(/\/$/, '');
  return h('div', { id: 'printarea' },
    h('div', { class: 'pa-head' }, h('h1', {}, '🍺 Bierliste'), h('p', {}, st.app_name || 'Getränkekasse')),
    h('div', { class: 'pa-qr' }, h('img', { src: qrCanvas(url, 1200).toDataURL('image/png'), alt: 'QR-Code' }),
      h('div', { class: 'scan' }, 'QR-Code mit der Handykamera scannen'), h('div', { class: 'url' }, host)),
    h('ol', { class: 'pa-steps' },
      step('Anmelden:', 'QR-Code scannen (oder die Adresse oben im Browser eingeben) und mit Benutzername und Passwort anmelden. Beim ersten Mal ggf. ein neues Passwort festlegen. Du bleibst angemeldet, bis du dich selbst abmeldest.'),
      step('Eigenes Bier anstreichen:', 'Nach dem Anmelden die große Bierflasche antippen – fertig, der Strich ist gespeichert. Vertippt? Unten in der Meldung auf „Rückgängig“ tippen.'),
      step('Bier für andere anstreichen:', 'Unten auf „Andere“ tippen, Namen suchen oder in der Liste wählen und die Flasche antippen. Es wird vermerkt, dass du den Strich gemacht hast.'),
      step('Anderer Tag oder mehrere:', 'Häkchen „Für einen anderen Tag / mehrere eintragen“ setzen, Datum und Anzahl wählen.'),
      step('Überblick:', 'Unter „Verlauf“ siehst du deine Striche und Kosten, unter „Übersicht“ wer wie viel offen hat.'),
      step('Tipp:', 'Im Browser-Menü „Zum Startbildschirm hinzufügen“ – dann startet die Bierliste wie eine App.')),
    (price || st.print_contact) ? h('div', { class: 'pa-foot' }, price ? h('div', {}, h('b', {}, 'Preis pro Strich: '), price) : null, st.print_contact ? h('div', {}, st.print_contact) : null) : null);
}
function printSheet(url, st) {
  const old = document.getElementById('printarea'); if (old) old.remove();
  document.body.append(printSheetEl(url, st));
  setTimeout(() => window.print(), 200);
}

// ---------- Alle Striche löschen (Admin, mit Sicherheitsabfrage, Passwort und automatischem Backup) ----------
async function deleteAllEntriesFlow() {
  const info = await api('entries_delete_info');
  if (!info.rows) { toast('Es gibt keine Striche zu löschen.'); return; }
  const withPay = h('input', { type: 'checkbox' });
  let close = modal('Alle Striche löschen?', h('div', {},
    h('div', { class: 'card bad', style: 'margin-top:0' }, h('b', {}, '⚠ Das kann nicht rückgängig gemacht werden (außer über die automatische Sicherung).')),
    h('p', {}, `Es werden ${info.rows} Einträge (${info.strokes} Striche, Wert ${eur(info.charged_cents)}) unwiderruflich gelöscht. Alle Personen stehen danach wieder bei 0 Strichen.`),
    h('p', { class: 'mute small' }, `Zahlungen: ${info.payments} erfasst (${eur(info.paid_cents)}). Bleiben Zahlungen bestehen, erscheinen sie danach bei den Personen als Guthaben.`),
    h('label', { class: 'chk' }, withPay, 'Auch alle Zahlungen löschen' + (info.old_debts ? ` (und ${info.old_debts} Altschulden, ${eur(info.old_cents)})` : '')),
    h('p', { class: 'mute small' }, 'Vor dem Löschen wird automatisch eine Sicherung angelegt.'),
    h('div', { class: 'btns' }, h('button', { class: 'btn', onclick: () => { const wp = withPay.checked; close(); step2(wp, info); } }, 'Ja, ich bin sicher – weiter'), h('button', { class: 'btn sec', onclick: () => close() }, 'Abbrechen'))));
  function step2(wp, info) {
    const method = S.me.login_method || 'password';
    const sec = secretInput(method, { label: 'Passwort' });
    const err = h('div', { class: 'bad small', style: 'min-height:1.4em;margin-top:8px' });
    const go = h('button', { class: 'btn', onclick: async () => {
      const pw = sec.value(); if (!pw) { err.textContent = 'Bitte ' + METHODS[method] + ' eingeben'; return; }
      go.disabled = true; err.textContent = '';
      try {
        const j = await api('entries_delete_all', { password: pw, confirm: 1, include_payments: wp ? 1 : 0 });
        c2(); modal('Gelöscht', h('div', {}, h('p', { style: 'margin-top:0' }, `✓ ${j.deleted_entries} Einträge` + (wp ? ` und ${j.deleted_payments} Zahlungen` : '') + ' wurden gelöscht.'),
          h('p', { class: 'mute small' }, 'Sicherung vorher: ' + j.backup + ' (zu finden unter Datensicherung).'), h('div', { class: 'btns' }, h('button', { class: 'btn', onclick: e => { document.querySelectorAll('.ovl').forEach(o => o.remove()); } }, 'Fertig'))));
      } catch (e) { err.textContent = e.message; go.disabled = false; sec.clear && sec.clear(); }
    } }, '🗑 Endgültig löschen');
    const c2 = modal('Mit Passwort bestätigen', h('div', {}, h('p', { style: 'margin-top:0' }, `Zur Bestätigung gib dein ${METHODS[method]} ein. Dann wird erst eine Sicherung angelegt und danach werden ${info.rows} Einträge${wp ? ' und ' + info.payments + ' Zahlungen' : ''} gelöscht.`),
      sec.el, err, h('div', { class: 'btns' }, go, h('button', { class: 'btn sec', onclick: () => c2() }, 'Abbrechen'))));
  }
}

// ---------- Bierliste zurücksetzen (Admin): Warnung, 2 Bestätigungen, Passwort und automatisches Backup ----------
async function resetBierlisteFlow() {
  const info = await api('reset_info');
  const understood = h('input', { type: 'checkbox' });
  const clearLog = h('input', { type: 'checkbox' });
  const go1 = h('button', { class: 'btn', disabled: true, onclick: () => { const cl = clearLog.checked; c1(); step2(cl); } }, '1. Bestätigung: Ja, weiter');
  understood.onchange = () => { go1.disabled = !understood.checked; };
  const li = t => h('li', {}, t);
  const c1 = modal('⚠ Bierliste zurücksetzen?', h('div', {},
    h('div', { class: 'card bad', style: 'margin-top:0' }, h('b', {}, 'Achtung: Das setzt die gesamte Bierliste auf null. Es kann nur über eine Datensicherung rückgängig gemacht werden.')),
    h('p', { style: 'margin:8px 0 4px' }, h('b', {}, 'Das wird gelöscht:')),
    h('ul', { style: 'margin:0 0 8px 18px' },
      li(`alle Striche: ${info.rows} Einträge (${info.strokes} Striche, Wert ${eur(info.charged_cents)})`),
      li(`alle Zahlungen: ${info.payments} (${eur(info.paid_cents)})`),
      info.old_debts ? li(`alle Altschulden: ${info.old_debts} Buchungen (${eur(info.old_cents)})`) : null,
      info.purchases || info.stocktakes ? li(`alle Einkäufe (${info.purchases}, ${eur(info.purchase_cents)}) und Inventuren (${info.stocktakes})`) : null,
      li(`offene Beträge: ${eur(info.open_cents)} gehen verloren, alle Personen stehen danach bei 0,00 €`),
      li(`Freibier-Bestand (aktuell ${info.free_left} von ${info.free_total}) wird auf 0 gesetzt`),
      li(`${info.anon_users} anonymisierte (gelöschte) Benutzer verschwinden vollständig`),
      li('abgeschlossene Löschanträge')),
    h('p', { style: 'margin:8px 0 4px' }, h('b', {}, 'Das bleibt erhalten:')),
    h('ul', { style: 'margin:0 0 8px 18px' }, li(`alle ${info.users} Benutzer mit Rollen und Anmeldung`), li('Getränke, Preise und Einstellungen'), li('die Datensicherungen')),
    h('label', { class: 'chk' }, clearLog, `Auch das Protokoll leeren (${info.audit} Einträge)`),
    h('label', { class: 'chk', style: 'margin-top:8px' }, understood, 'Ich habe verstanden, dass offene Beträge und alle Striche und Zahlungen gelöscht werden.'),
    h('p', { class: 'mute small' }, 'Vor dem Zurücksetzen wird automatisch eine Sicherung angelegt.'),
    h('div', { class: 'btns' }, go1, h('button', { class: 'btn sec', onclick: () => c1() }, 'Abbrechen'))));
  function step2(cl) {
    const method = S.me.login_method || 'password';
    const sec = secretInput(method, { label: 'Passwort' });
    const word = h('input', { type: 'text', autocomplete: 'off', autocapitalize: 'characters', spellcheck: false, placeholder: 'ZURÜCKSETZEN' });
    const err = h('div', { class: 'bad small', style: 'min-height:1.4em;margin-top:8px' });
    const go = h('button', { class: 'btn', onclick: async () => {
      if (word.value.trim() !== 'ZURÜCKSETZEN') { err.textContent = 'Bitte ZURÜCKSETZEN genau so eintippen'; return; }
      const pw = sec.value(); if (!pw) { err.textContent = 'Bitte ' + METHODS[method] + ' eingeben'; return; }
      go.disabled = true; err.textContent = '';
      try {
        const j = await api('bierliste_reset', { password: pw, word: word.value.trim(), confirm: 1, clear_log: cl ? 1 : 0 });
        c2(); modal('Zurückgesetzt', h('div', {}, h('p', { style: 'margin-top:0' }, `✓ Die Bierliste wurde auf null gesetzt (${j.deleted_entries} Einträge, ${j.deleted_payments} Zahlungen` + (j.removed_users ? `, ${j.removed_users} anonymisierte Benutzer entfernt` : '') + ').'),
          h('p', { class: 'mute small' }, 'Sicherung vorher: ' + j.backup + ' (zu finden unter Datensicherung).'),
          h('div', { class: 'btns' }, h('button', { class: 'btn', onclick: () => { document.querySelectorAll('.ovl').forEach(o => o.remove()); location.reload(); } }, 'Fertig'))));
      } catch (e) { err.textContent = e.message; go.disabled = false; sec.clear && sec.clear(); }
    } }, '2. Bestätigung: 💣 Jetzt zurücksetzen');
    const c2 = modal('Letzte Bestätigung', h('div', {},
      h('div', { class: 'card bad', style: 'margin-top:0' }, h('b', {}, `Es werden ${info.rows} Einträge und ${info.payments} Zahlungen endgültig gelöscht.`)),
      h('label', { class: 'f' }, 'Tippe zur Bestätigung ZURÜCKSETZEN ein'), word,
      h('label', { class: 'f' }, 'Dein ' + METHODS[method]), sec.el, err,
      h('div', { class: 'btns' }, go, h('button', { class: 'btn sec', onclick: () => c2() }, 'Abbrechen'))));
  }
}

async function adminSettings() {
  const T = S.settings;
  const mkInput = (v, o = {}) => h('input', Object.assign({ type: 'text', value: v == null ? '' : v }, o));
  const sn = mkInput(T.app_name);
  const tz = mkInput(T.timezone, { list: 'tzlist', placeholder: 'Europe/Berlin' });
  const tzl = h('datalist', { id: 'tzlist' }, (Intl.supportedValuesOf ? Intl.supportedValuesOf('timeZone') : ['Europe/Berlin', 'UTC']).filter(z => /^(Europe|UTC)/.test(z)).map(z => h('option', { value: z })));
  const um = mkInput(T.undo_minutes, { type: 'number', min: 0, max: 1440 });
  const ov = h('input', { type: 'checkbox', checked: !!T.overview_public });
  const snd = h('input', { type: 'checkbox', checked: T.sound_enabled !== 0 });
  const sd = mkInput(T.session_days, { type: 'number', min: 30, max: 3650 });
  const cu = mkInput(T.canonical_url, { type: 'url', placeholder: 'https://example.org/getraenkekasse/' });
  const here = location.origin + location.pathname.replace(/[^/]*$/, '');
  const pu = mkInput(T.plopp_url, { type: 'url', placeholder: 'https://plopp.example.org' });
  const pc = mkInput(T.print_contact, { maxLength: 120, placeholder: 'z. B. Fragen? Kassenwart: Name, Telefon' });
  const pp = h('input', { type: 'checkbox', checked: !!T.print_price });
  const qrBox = h('div', { style: 'text-align:center' });
  const cur = () => ({ app_name: sn.value, plopp_url: pu.value.trim(), print_contact: pc.value, print_price: pp.checked ? 1 : 0 });
  const drawQr = () => {
    const url = pu.value.trim(); if (!url) { qrBox.replaceChildren(h('p', { class: 'mute' }, 'Bitte oben den Plopp-Link eintragen.')); return; }
    const c = qrCanvas(url, 1000, '🍺 Bier anstreichen'); c.style.cssText = 'max-width:240px;width:100%;border:1px solid var(--line);border-radius:8px';
    qrBox.replaceChildren(c, h('div', { class: 'btns', style: 'justify-content:center' },
      h('button', { class: 'btn', onclick: () => printSheet(url, cur()) }, '🖨 A4-Aushang drucken'),
      h('button', { class: 'btn sec', onclick: () => { const a = h('a', { href: c.toDataURL('image/png'), download: 'bierliste-qr.png' }); document.body.append(a); a.click(); a.remove(); } }, '⬇ Nur QR als PNG')),
      h('p', { class: 'mute small' }, 'Der QR-Code führt auf ', h('b', {}, url)));
  };
  [pu, pc, pp, sn].forEach(e => e.addEventListener('input', () => { if (e === pu) drawQr(); }));
  drawQr();
  const save = h('button', { class: 'btn block', onclick: () => guard(async () => {
    await api('settings_save', { app_name: sn.value, timezone: tz.value.trim(), undo_minutes: +um.value, overview_public: ov.checked ? 1 : 0, sound_enabled: snd.checked ? 1 : 0, session_days: +sd.value,
      canonical_url: cu.value.trim(), plopp_url: pu.value.trim(), print_contact: pc.value, print_price: pp.checked ? 1 : 0 });
    const me = await api('me'); S.settings = me.settings; toast('✓ Einstellungen gespeichert'); }) }, 'Einstellungen speichern');
  const dangerBtn = h('button', { class: 'btn sec', style: 'color:var(--red);border-color:var(--red)', onclick: () => guard(deleteAllEntriesFlow) }, '🗑 Alle Striche löschen …');
  const resetBtn = h('button', { class: 'btn sec', style: 'color:var(--red);border-color:var(--red)', onclick: () => guard(resetBierlisteFlow) }, '💣 Bierliste zurücksetzen …');
  const logBox = h('div');
  const showLog = h('button', { class: 'btn sec', onclick: () => guard(async () => {
    const { log } = await api('audit_list');
    logBox.replaceChildren(h('div', { class: 'list', style: 'margin-top:10px' }, log.map(l => h('div', { class: 'item' }, h('div', { class: 'grow small' }, h('b', {}, l.action), ' · ', l.actor || '–', l.detail ? h('div', { class: 'mute' }, l.detail) : null), h('span', { class: 'mute small' }, l.ts.slice(5, 16).replace('-', '.')))))); }) }, 'Protokoll anzeigen');
  return { el: [back('#/menu', 'Menü'), h('h2', {}, 'Einstellungen'),
    h('div', { class: 'card' }, h('h3', { style: 'margin:0' }, 'Allgemein'),
      h('label', { class: 'f' }, 'Name der App'), sn,
      h('label', { class: 'f' }, 'Zeitzone'), tz, tzl,
      h('label', { class: 'f' }, 'Zeit zum Zurücknehmen eigener Striche (Minuten)'), um,
      h('label', { class: 'chk' }, ov, 'Übersicht „Wer hat wie viel offen“ für alle Benutzer sichtbar'),
      h('label', { class: 'chk' }, snd, '🔊 Plopp-Ton beim Anstreichen erlauben (jeder Benutzer kann ihn für sich im Menü aus- oder einschalten)')),
    h('div', { class: 'card' }, h('h3', { style: 'margin:0' }, 'Anmeldung'),
      h('label', { class: 'f' }, 'Anmeldung bleibt gültig (Tage, wird bei Nutzung verlängert)'), sd,
      h('p', { class: 'mute small', style: 'margin-bottom:0' }, 'Benutzer bleiben angemeldet, bis sie sich selbst abmelden. Die Dauer gilt für Geräte, die längere Zeit nicht genutzt werden.')),
    h('div', { class: 'card' }, h('h3', { style: 'margin:0' }, 'Adressen'),
      h('label', { class: 'f' }, 'Hauptadresse der App (Ziel der Plopp-Weiterleitung)'), cu,
      h('div', { class: 'btns', style: 'margin-top:6px' }, h('button', { class: 'btn sec sm', onclick: () => { cu.value = here; } }, 'Aktuelle Adresse übernehmen')),
      h('p', { class: 'mute small' }, 'Muss die Adresse sein, unter der du gerade angemeldet bist. Leer = keine Umleitung.'),
      h('label', { class: 'f' }, 'Plopp-Link (Inhalt des QR-Codes)'), pu),
    h('div', { class: 'card' }, h('h3', { style: 'margin:0' }, 'Aushang'),
      h('label', { class: 'f' }, 'Zusatzzeile auf dem Aushang (optional)'), pc,
      h('label', { class: 'chk' }, pp, 'Preis pro Strich auf dem Aushang anzeigen')),
    save,
    h('h2', {}, 'QR-Code & A4-Aushang'), h('div', { class: 'card' },
      h('p', { class: 'mute small', style: 'margin-top:0' }, 'Zuerst speichern, dann drucken. Der Aushang enthält den QR-Code und eine Kurzanleitung (Anmelden, eigenes Bier, Bier für andere) auf einer DIN-A4-Seite.'), qrBox),
    h('h2', {}, 'Datensicherung & Protokoll'), h('div', { class: 'card' },
      h('p', { class: 'mute small', style: 'margin-top:0' }, 'Automatische Wochen-Sicherung, Download und Wiederherstellung findest du in der Backup-Verwaltung. Der Speicherort der Datenbank (`db_path`) lässt sich aus Sicherheitsgründen nur in `config.php` ändern.'),
      h('div', { class: 'btns' }, h('a', { class: 'btn', href: '#/admin/backups', style: 'text-decoration:none' }, '💾 Backup-Verwaltung'), showLog), logBox),
    h('h2', { style: 'color:var(--red)' }, 'Gefahrenbereich'), h('div', { class: 'card', style: 'border-color:var(--red)' },
      h('p', { class: 'mute small', style: 'margin-top:0' }, '„Alle Striche löschen“ entfernt nur die Striche (optional auch die Zahlungen). Vorher kommt eine Sicherheitsabfrage, die Bestätigung mit deinem Passwort und eine automatische Sicherung.'), dangerBtn,
      h('hr', { style: 'margin:14px 0;border:0;border-top:1px solid var(--red)' }),
      h('p', { class: 'mute small', style: 'margin-top:0' }, '„Bierliste zurücksetzen“ ist der komplette Neustart, z. B. zum Jahreswechsel: Striche, Zahlungen und Freibier werden auf null gesetzt, anonymisierte Benutzer verschwinden. Alle anderen Benutzer, Preise und Einstellungen bleiben. Zwei Bestätigungen, Passwort und automatische Sicherung sind vorgeschrieben.'), resetBtn)] };
};
