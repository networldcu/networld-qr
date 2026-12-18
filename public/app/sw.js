'use strict';
const APP_VERSION = '1.0.0-beta.3';
const CACHE_PREFIX = 'networld-personal-shell-';
const CACHE_NAME = `${CACHE_PREFIX}${APP_VERSION}`;
const SHELL = [
  '/app/',
  '/app/index.html',
  `/app/app.css?v=${APP_VERSION}`,
  `/app/app.js?v=${APP_VERSION}`,
  '/app/icons/icon-192.svg',
  '/app/icons/icon-512.svg',
  '/app/icons/icon-192.png',
  '/app/icons/icon-512.png',
  `/assets/vendor/qr-platform-encoder.js?v=${APP_VERSION}`
];

self.addEventListener('install', event => {
  event.waitUntil((async () => {
    const cache = await caches.open(CACHE_NAME);
    // Forzar descarga de cada recurso del release: evita reutilizar HTTP cache antiguo.
    await Promise.all(SHELL.map(async path => {
      const response = await fetch(new Request(path, {cache: 'reload'}));
      if (!response.ok) throw new Error(`No se pudo precargar ${path}: HTTP ${response.status}`);
      await cache.put(path, response);
    }));
  })());
});

self.addEventListener('message', event => {
  if (event.data && event.data.type === 'SKIP_WAITING') self.skipWaiting();
});

self.addEventListener('activate', event => {
  event.waitUntil(
    caches.keys()
      .then(keys => Promise.all(keys
        .filter(key => (key.startsWith(CACHE_PREFIX)) && key !== CACHE_NAME)
        .map(key => caches.delete(key))))
      .then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', event => {
  const request = event.request;
  if (request.method !== 'GET') return;
  const url = new URL(request.url);
  if (url.origin !== self.location.origin) return;
  // Never cache authenticated data, API responses, or dynamic QR redirects.
  if (url.pathname.startsWith('/api/') || url.pathname.startsWith('/r/')) return;
  if (!(url.pathname.startsWith('/app/') || url.pathname === '/assets/vendor/qr-platform-encoder.js')) return;

  event.respondWith(caches.match(request).then(cached => {
    if (cached) return cached;
    return fetch(request).then(response => {
      if (response.ok) {
        const copy = response.clone();
        caches.open(CACHE_NAME).then(cache => cache.put(request, copy));
      }
      return response;
    }).catch(() => caches.match('/app/'));
  }));
});
