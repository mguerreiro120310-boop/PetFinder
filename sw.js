const CACHE_VERSION = 'petfinder-pwa-v1';

function scopeUrl(path) {
  return new URL(path, self.registration.scope).toString();
}

const PRECACHE_PATHS = [
  'offline.php',
  'assets/css/style.css',
  'assets/js/app.js',
  'assets/img/favicon.svg',
  'assets/img/icon-192.png',
  'assets/img/icon-512.png',
  'assets/img/banner-pet.jpg',
];

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches
      .open(CACHE_VERSION)
      .then((cache) => cache.addAll(PRECACHE_PATHS.map(scopeUrl)))
      .then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches
      .keys()
      .then((keys) =>
        Promise.all(
          keys
            .filter((key) => key !== CACHE_VERSION)
            .map((oldKey) => caches.delete(oldKey))
        )
      )
      .then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (event) => {
  const { request } = event;
  if (request.method !== 'GET') return;

  const url = new URL(request.url);
  if (url.origin !== self.location.origin) return;

  // Nunca interceptar o painel interno /admin nem endpoints de API
  if (url.pathname.includes('/admin') || url.pathname.includes('/api/')) {
    return;
  }

  // Navegação de páginas HTML: sempre busca versão ao vivo e cai para offline.php sem rede
  if (request.mode === 'navigate') {
    event.respondWith(
      fetch(request).catch(() => caches.match(scopeUrl('offline.php')))
    );
    return;
  }

  // Arquivos estáticos e fotos do banco (foto.php): Stale-While-Revalidate rápido
  if (url.pathname.includes('/assets/') || url.pathname.endsWith('/foto.php')) {
    event.respondWith(
      caches.open(CACHE_VERSION).then(async (cache) => {
        const cached = await cache.match(request);
        const networkPromise = fetch(request)
          .then((response) => {
            if (response && response.status === 200) {
              cache.put(request, response.clone());
            }
            return response;
          })
          .catch(() => cached);
        return cached || networkPromise;
      })
    );
  }
});
