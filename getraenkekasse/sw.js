// Service Worker: App-Hülle offline verfügbar machen. Daten (api.php) werden NIE gecacht.
const CACHE = 'getraenkekasse-1.26.2'; // bei jedem Release mit lib/version.php hochzählen
self.addEventListener('install', e => { self.skipWaiting(); });
self.addEventListener('activate', e => {
  e.waitUntil(caches.keys().then(ks => Promise.all(ks.filter(k => k !== CACHE).map(k => caches.delete(k)))).then(() => self.clients.claim()));
});
self.addEventListener('fetch', e => {
  const req = e.request; const url = new URL(req.url);
  if (req.method !== 'GET' || url.origin !== location.origin) return;
  if (url.pathname.endsWith('/api.php') || url.pathname.endsWith('/install.php') || url.pathname.endsWith('/plopp.php')) return; // immer Netzwerk
  if (req.mode === 'navigate') { // Seite: erst Netzwerk, bei Offline die zuletzt gespeicherte Hülle
    e.respondWith(fetch(req).then(r => { const c = r.clone(); caches.open(CACHE).then(ch => ch.put('./', c)); return r; }).catch(() => caches.match('./')));
    return;
  }
  e.respondWith(caches.match(req).then(hit => {
    const net = fetch(req).then(r => { if (r.ok) { const c = r.clone(); caches.open(CACHE).then(ch => ch.put(req, c)); } return r; }).catch(() => hit);
    return hit || net;
  }));
});
