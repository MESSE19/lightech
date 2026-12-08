/* Service worker: caches the app shell and gives an offline page. Paths are relative so a sub-folder install works. */
const CACHE_NAME = 'lyt-library-v2';
const BASE = new URL('./', self.location).pathname;
const SHELL = [
  'assets/css/app.css',
  'assets/js/app.js',
  'assets/icons/icon.svg',
  'assets/icons/icon-192.png',
  'assets/fonts/ibm-plex-sans-latin-400-normal.woff2',
  'assets/fonts/ibm-plex-sans-latin-500-normal.woff2',
  'assets/fonts/ibm-plex-sans-latin-600-normal.woff2',
  'assets/fonts/source-serif-4-latin-600-normal.woff2',
  'offline'
].map((p) => BASE + p);

self.addEventListener('install', (event) => {
  event.waitUntil(caches.open(CACHE_NAME).then((c) => c.addAll(SHELL)).catch(() => {}));
  self.skipWaiting();
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== CACHE_NAME).map((k) => caches.delete(k))))
  );
  self.clients.claim();
});

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') return;
  const url = new URL(req.url);
  if (url.origin !== self.location.origin) return;
  const path = url.pathname.slice(BASE.length - 1);

  // Never cache admin, installer, files, previews or APIs.
  if (/^\/(admin|install|download\/|preview\/|api\/)/.test(path)) return;

  // Static assets (incl. PDF.js and covers): cache first.
  if (path.startsWith('/assets/') || path.startsWith('/thumbnail/')) {
    event.respondWith(
      caches.match(req).then((hit) => hit || fetch(req).then((res) => {
        if (res && res.status === 200) {
          const copy = res.clone();
          caches.open(CACHE_NAME).then((c) => c.put(req, copy));
        }
        return res;
      }))
    );
    return;
  }

  // Pages: network first, offline page as fallback.
  if ((req.headers.get('accept') || '').includes('text/html')) {
    event.respondWith(
      fetch(req).catch(() => caches.match(BASE + 'offline').then((r) => r || new Response('Offline', { status: 503 })))
    );
  }
});
