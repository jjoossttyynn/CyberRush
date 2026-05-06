/* Service Worker - cache runtime des endpoints d'images */

const CACHE_NAME = 'cyberrush-images-v1';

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
    return (
      p.endsWith('/unit_image.php') ||
      p.endsWith('/avatar_image.php') ||
      p.endsWith('/enemy_image.php')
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
    // Met en cache seulement si OK
    if (res && res.ok) {
      cache.put(req, res.clone()).catch(() => {});
    }
    return res;
  })());
});

