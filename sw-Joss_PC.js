/* Service Worker - cache runtime des endpoints d'images */

const CACHE_NAME = 'cyberrush-images-v5';

self.addEventListener('install', (event) => {
  // Active rapidement (pas de précache obligatoire)
  self.skipWaiting();
});

self.addEventListener('activate', (event) => {
  event.waitUntil((async () => {
    // Nettoyage des anciens caches
    const keys = await caches.keys();
    await Promise.all(keys.map((k) => (k === CACHE_NAME ? Promise.resolve() : caches.delete(k))));
    await self.clients.claim();
  })());
});

function isCacheableImageRequest(requestUrl) {
  try {
    const u = new URL(requestUrl);
    const p = u.pathname.toLowerCase();
    // Endpoints dynamiques d'images
    // avatar_image.php : laisser le cache HTTP du navigateur (évite 304 + SW sans corps pour <img>)
    return (
      p.endsWith('/unit_image.php') ||
      p.endsWith('/enemy_image.php') ||
      p.endsWith('/legend_image.php')
    );
  } catch {
    return false;
  }
}

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') return;
  if (!isCacheableImageRequest(req.url)) return;

  event.respondWith((async () => {
    const cache = await caches.open(CACHE_NAME);
    const cached = await cache.match(req, { ignoreSearch: false });
    if (cached) return cached;

    const res = await fetch(req);
    const ct = (res && res.headers && res.headers.get('content-type')) ? String(res.headers.get('content-type')) : '';
    // Ne jamais mettre en cache une page HTML / erreur masquée en 200
    if (res && res.ok && ct.toLowerCase().indexOf('image/') === 0) {
      cache.put(req, res.clone()).catch(() => {});
    }
    return res;
  })());
});

