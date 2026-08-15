const CACHE = 'pomobo-shell-v9';
const scoped = path => new URL(path, self.registration.scope).toString();
const SHELL = [
  scoped('offline'),
  scoped('css/pomobo.css'),
  scoped('js/pomobo.js'),
  scoped('images/pomobo-logo.png'),
  scoped('pomobo-assets/icons/icon-192.png'),
  scoped('pomobo-assets/icons/icon-512.png'),
  scoped('pomobo-assets/icons/maskable-192.png'),
  scoped('pomobo-assets/icons/maskable-512.png'),
  scoped('apple-touch-icon.png'),
];
self.addEventListener('install', event => event.waitUntil(
  caches.open(CACHE).then(cache => cache.addAll(SHELL)).then(() => self.skipWaiting()),
));
self.addEventListener('activate', event => event.waitUntil(Promise.all([
  self.clients.claim(),
  caches.keys().then(keys => Promise.all(keys.filter(key => key !== CACHE).map(key => caches.delete(key)))),
])));
self.addEventListener('fetch', event => {
  if (event.request.method !== 'GET') return;
  event.respondWith(fetch(event.request).catch(async () => {
    const cached = await caches.match(event.request, { ignoreSearch: true });
    if (cached) return cached;
    if (event.request.mode === 'navigate') return caches.match(scoped('offline'));
    return Response.error();
  }));
});
