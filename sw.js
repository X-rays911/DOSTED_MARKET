/* DOSTED MARKET Service Worker */
const CACHE_NAME = 'dosted-pwa-v2';

const scopeUrl = (path) => new URL(path, self.registration.scope).href;

const PRECACHE_ASSETS = [
  scopeUrl('offline.html'),
  scopeUrl('manifest.webmanifest'),
  scopeUrl('assets/style.css'),
  scopeUrl('assets/pwa.js'),
  scopeUrl('assets/shop.js'),
  scopeUrl('assets/images/hero-showcase.jpg'),
  scopeUrl('assets/icons/icon-192.png'),
  scopeUrl('assets/icons/icon-512.png'),
  scopeUrl('assets/icons/apple-touch-icon.png'),
  scopeUrl('assets/icons/favicon-32x32.png')
];

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE_NAME)
      .then((cache) => cache.addAll(PRECACHE_ASSETS))
      .then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys()
      .then((keys) => Promise.all(
        keys
          .filter((key) => key.startsWith('dosted-pwa-') && key !== CACHE_NAME)
          .map((key) => caches.delete(key))
      ))
      .then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (event) => {
  const { request } = event;
  if (request.method !== 'GET') {
    return;
  }

  const url = new URL(request.url);
  if (url.protocol !== 'http:' && url.protocol !== 'https:') {
    return;
  }

  // Never cache dynamic/authenticated PHP navigations; fall back cleanly to offline.html
  if (request.mode === 'navigate') {
    event.respondWith(
      fetch(request).catch(() => caches.match(scopeUrl('offline.html')))
    );
    return;
  }

  // Stale-while-revalidate for local static assets and CDN UI framework assets
  const isSameOriginStatic =
    url.origin === self.location.origin &&
    (url.pathname.includes('/assets/') ||
      url.pathname.endsWith('/manifest.webmanifest') ||
      url.pathname.endsWith('/offline.html'));

  const isTrustedCdn = url.hostname === 'cdn.jsdelivr.net';

  if (isSameOriginStatic || isTrustedCdn) {
    event.respondWith(
      caches.open(CACHE_NAME).then((cache) =>
        cache.match(request).then((cached) => {
          const networkFetch = fetch(request)
            .then((response) => {
              if (response && (response.ok || response.type === 'opaque')) {
                cache.put(request, response.clone());
              }
              return response;
            })
            .catch(() => cached);

          return cached || networkFetch;
        })
      )
    );
  }
});
