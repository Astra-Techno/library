/* Library service worker: lets the app install on phones and open quickly.
   Pages always come from the server (data must be current); styles, scripts and
   icons are cached; with no connection a friendly offline page is shown. */
const VERSION = 'library-v2';
const SCOPE = self.registration.scope; // ends with '/'
const SHELL = ['offline.html', 'assets/app.css', 'assets/app.js', 'icons/icon.svg', 'icons/icon-192.png', 'manifest.webmanifest']
  .map((p) => new URL(p, SCOPE).toString());

self.addEventListener('install', (event) => {
  event.waitUntil(caches.open(VERSION).then((c) => c.addAll(SHELL)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys()
      .then((keys) => Promise.all(keys.filter((k) => k !== VERSION).map((k) => caches.delete(k))))
      .then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') return;
  const url = new URL(req.url);
  if (url.origin !== self.location.origin) return;

  if (req.mode === 'navigate' || (req.headers.get('accept') || '').includes('text/html')) {
    event.respondWith(fetch(req).catch(() => caches.match(new URL('offline.html', SCOPE).toString())));
    return;
  }

  if (/\/(assets|icons)\//.test(url.pathname) || url.pathname.endsWith('.webmanifest')) {
    // Cached copy straight away, refreshed in the background.
    event.respondWith(
      caches.open(VERSION).then(async (cache) => {
        const hit = await cache.match(req, { ignoreSearch: true });
        const fresh = fetch(req).then((res) => {
          if (res.ok) cache.put(req, res.clone());
          return res;
        }).catch(() => hit);
        return hit || fresh;
      })
    );
  }
});
