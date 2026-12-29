// Macht die Bilder der Anleitung aus der Demo-Installation.
// 1) php tools/doku-bilder/seed.php /tmp/gk-demo   2) php -S 127.0.0.1:8099 -t /tmp/gk-demo/inst
// 3) node tools/doku-bilder/shots.js <Ausgabeordner>     (braucht puppeteer-core und Google Chrome)
const puppeteer = require('puppeteer-core');
const fs = require('fs'), path = require('path');
const OUT = path.resolve(process.argv[2] || 'shots'); fs.mkdirSync(OUT, { recursive: true });
const BASE = 'http://127.0.0.1:8099/';
const sleep = ms => new Promise(r => setTimeout(r, ms));
(async () => {
  const br = await puppeteer.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', headless: 'new', args: ['--no-sandbox', '--disable-gpu'] });
  const pg = await br.newPage();
  await pg.setViewport({ width: 400, height: 780, deviceScaleFactor: 2, isMobile: true, hasTouch: true });
  pg.on('pageerror', e => console.log('Seitenfehler:', e.message));
  const snap = async (name, full) => { await sleep(900); if (full) { const H = await pg.evaluate(() => document.documentElement.scrollHeight); await pg.setViewport({ width: 400, height: H, deviceScaleFactor: 2, isMobile: true, hasTouch: true }); await sleep(500); } await pg.screenshot({ path: path.join(OUT, name + '.png') }); if (full) await pg.setViewport({ width: 400, height: 780, deviceScaleFactor: 2, isMobile: true, hasTouch: true }); console.log('Bild', name); };
  const go = async (hash, name, full, after) => { await pg.evaluate(h => { location.hash = h; }, hash); await sleep(800); if (after) { await after(); await sleep(500); } await snap(name, full); };
  const click = (sel, txt) => pg.evaluate((s, t) => { const e = [...document.querySelectorAll(s)].find(x => !t || x.textContent.trim().includes(t)); if (e) { e.click(); return true; } return false; }, sel, txt);
  const modalOff = async () => { await pg.keyboard.press('Escape'); await pg.evaluate(() => document.querySelectorAll('.modal-bg,.overlay,.modal').forEach(e => e.remove())); await sleep(300); };
  // Anmeldung
  await pg.goto(BASE, { waitUntil: 'networkidle0' });
  await snap('login');
  await pg.type('input', 'admin'); await pg.keyboard.press('Enter'); await sleep(900);
  await pg.type('input[type=password]', 'demo1234'); await snap('login-passwort'); await pg.keyboard.press('Enter'); await sleep(1800);
  await go('log', 'bier');
  await go('other', 'andere');
  await go('overview', 'uebersicht');
  await go('history', 'verlauf');
  await go('menu', 'menue', true);
  await go('kasse', 'kasse');
  await go('kasse/entries', 'alle-striche');
  await go('kasse/stats', 'statistik', true);
  await go('kasse/drinks', 'getraenke');
  await go('kasse/stock', 'bestand', true);
  await go('admin/free', 'freibier');
  await go('admin/chipmatrix', 'chip-zuordnung');
  await go('admin/chipmatrix', 'chip-editor', false, async () => { await pg.evaluate(() => { const r = [...document.querySelectorAll('tr')].find(x => x.textContent.includes('Lena')); r.querySelector('button, a, .btn').click(); }); });
  await modalOff();
  await go('admin/chips', 'chips-bekannt');
  await go('admin/users', 'benutzer');
  await go('admin/users', 'benutzer-bearbeiten', false, async () => { await click('button, .btn, tr, .row', 'Lena'); });
  await modalOff();
  await go('admin/requests', 'loeschantraege');
  await go('admin/backups', 'datensicherung', true);
  await go('admin/terminal', 'terminal', true);
  await go('admin/updates', 'updates');
  await go('admin/settings', 'einstellungen', true);
  await go('pw', 'passwort');
  await go('passkeys', 'passkeys');
  await go('help', 'hilfe');
  await go('changelog', 'was-ist-neu');
  await br.close();
})().catch(e => { console.error(e); process.exit(1); });
