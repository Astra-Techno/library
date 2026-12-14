/* Library service worker: lets the app install on phones and open quickly.
   Pages come from the server first (data must be current). The book and member
   lists, and the pages opened from them, are also kept, so with no connection
   the last loaded copy shows, marked as saved earlier. Styles, scripts and
   icons are cached, with the app's own fonts and the library's colour and logo;
   any other page shows a friendly offline page.
   It also shows the library's reminders (web push) and opens the app when one is tapped. */
const VERSION = 'library-v7';
const PAGES = 'library-pages';
const MAX_PAGES = 60;
const SCOPE = self.registration.scope; // ends with '/'
const SHELL = ['offline.html', 'assets/app.css', 'assets/app.js', 'assets/desk.css', 'assets/desk.js', 'assets/fonts/inter-latin.woff2', 'assets/fonts/space-grotesk-latin.woff2',
  'icons/icon.svg', 'icons/icon-192.png', 'manifest.webmanifest']
  .map((p) => new URL(p, SCOPE).toString());

// Pages worth keeping for offline use, relative to the app's address.
const KEEP = [/^$/, /^books$/, /^books\/\d+$/, /^members$/, /^members\/\d+$/, /^late$/,
  /^me$/, /^me\/books$/, /^me\/books\/\d+$/, /^me\/card$/, /^me\/history$/, /^me\/messages$/];
const scopePath = new URL(SCOPE).pathname;
const keepable = (url) => url.origin === self.location.origin && url.pathname.startsWith(scopePath)
  && KEEP.some((re) => re.test(url.pathname.slice(scopePath.length).replace(/\/$/, '')));

self.addEventListener('install', (event) => {
  event.waitUntil(caches.open(VERSION).then((c) => c.addAll(SHELL)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys()
      .then((keys) => Promise.all(keys.filter((k) => k !== VERSION && k !== PAGES).map((k) => caches.delete(k))))
      .then(() => self.clients.claim())
  );
});

// Signing in or out, or the page saying someone else is using the phone, drops the kept pages.
const forgetPages = () => caches.delete(PAGES);
self.addEventListener('message', (event) => {
  if (event.data && event.data.type === 'forget-pages') event.waitUntil(forgetPages());
});

async function keepPage(req, res) {
  const cache = await caches.open(PAGES);
  const headers = new Headers({ 'Content-Type': 'text/html; charset=utf-8', 'x-library-saved': new Date().toISOString() });
  await cache.put(req.url, new Response(await res.text(), { status: 200, headers }));
  const keys = await cache.keys();
  for (const old of keys.slice(0, Math.max(0, keys.length - MAX_PAGES))) await cache.delete(old);
}

// The kept copy, marked so the page can say it was saved earlier.
async function keptPage(req) {
  const cache = await caches.open(PAGES);
  const hit = await cache.match(req.url) || await cache.match(req.url, { ignoreSearch: true });
  if (!hit) return null;
  const saved = (hit.headers.get('x-library-saved') || '').replace(/[^0-9TZ:.-]/g, '');
  const html = (await hit.text()).replace('<div id="shell"', '<div id="shell" data-offline-saved="' + saved + '"');
  return new Response(html, { status: 200, headers: { 'Content-Type': 'text/html; charset=utf-8' } });
}

// The offline page shows at whatever address was opened, so its links and styles are pinned to the app's own address.
async function offlinePage() {
  const hit = await caches.match(new URL('offline.html', SCOPE).toString());
  if (!hit) return Response.error();
  const html = (await hit.text()).replace('<head>', '<head><base href="' + SCOPE + '">');
  return new Response(html, { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8' } });
}

self.addEventListener('fetch', (event) => {
  const req = event.request;
  const url = new URL(req.url);
  if (url.origin !== self.location.origin) return;
  if (req.method !== 'GET') {
    if (req.method === 'POST' && /\/(login|logout)$/.test(url.pathname)) event.waitUntil(forgetPages());
    return;
  }

  if (req.mode === 'navigate' || (req.headers.get('accept') || '').includes('text/html')) {
    event.respondWith((async () => {
      try {
        const res = await fetch(req);
        const type = res.headers.get('content-type') || '';
        if (res.ok && !res.redirected && type.includes('text/html') && keepable(url)) {
          event.waitUntil(keepPage(req, res.clone()).catch(() => {}));
        }
        return res;
      } catch {
        if (keepable(url)) {
          const kept = await keptPage(req).catch(() => null);
          if (kept) return kept;
        }
        return offlinePage();
      }
    })());
    return;
  }

  // The library's look (/brand.css, /brand/..., the manifest) is asked for with ?v=..., which changes with the look.
  const look = /\/brand(\.css$|\/)/.test(url.pathname) || url.pathname.endsWith('.webmanifest');
  if (/\/(assets|icons)\//.test(url.pathname) || look) {
    // Cached copy straight away, refreshed in the background. A new look is fetched first, the old one is kept for offline.
    event.respondWith(
      caches.open(VERSION).then(async (cache) => {
        const hit = look ? await cache.match(req) : await cache.match(req, { ignoreSearch: true });
        const old = hit || (look ? await cache.match(req, { ignoreSearch: true }) : null);
        const fresh = fetch(req).then((res) => {
          if (res.ok) cache.put(req, res.clone());
          return res;
        }).catch(() => old);
        return hit || fresh;
      })
    );
  }
});

/* Reminders from the library: "book due tomorrow", "book is late". */
self.addEventListener('push', (event) => {
  let data = {};
  try { data = event.data ? event.data.json() : {}; } catch { data = { body: event.data ? event.data.text() : '' }; }
  const target = new URL(data.url || 'me', SCOPE);
  const url = target.origin === self.location.origin ? target.toString() : new URL('me', SCOPE).toString();
  event.waitUntil(self.registration.showNotification(data.title || 'Library', {
    body: data.body || '',
    icon: new URL('icons/icon-192.png', SCOPE).toString(),
    badge: new URL('icons/icon-192.png', SCOPE).toString(),
    tag: data.tag || 'library',
    renotify: true,
    data: { url },
  }));
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const url = (event.notification.data && event.notification.data.url) || new URL('me', SCOPE).toString();
  event.waitUntil((async () => {
    const wins = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
    for (const w of wins) {
      if (new URL(w.url).origin === self.location.origin) {
        await w.focus();
        if ('navigate' in w) await w.navigate(url).catch(() => {});
        return;
      }
    }
    await self.clients.openWindow(url);
  })());
});
