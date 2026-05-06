/* Préchargement d'images + attente du service worker (sw.js) pour le Cache Storage */
(function (global) {
  'use strict';

  async function ensureSwControllingForImageCache() {
    if (!('serviceWorker' in navigator)) return;
    try {
      await navigator.serviceWorker.register('sw.js');
      await navigator.serviceWorker.ready;
      if (navigator.serviceWorker.controller) return;
      await new Promise((resolve) => {
        const ms = 1500;
        const t = setTimeout(resolve, ms);
        navigator.serviceWorker.addEventListener('controllerchange', () => {
          clearTimeout(t);
          resolve();
        }, { once: true });
      });
    } catch (e) {}
  }

  async function preloadImageUrls(urls, onProgress, options) {
    const opts = options || {};
    const timeoutPer = opts.timeoutPerMs != null ? opts.timeoutPerMs : 5000;
    const globalTimeoutMs = opts.globalTimeoutMs != null ? opts.globalTimeoutMs : 20000;
    const concurrency = opts.concurrency != null ? opts.concurrency : 6;

    const unique = Array.from(new Set((urls || []).filter(Boolean)));
    const total = unique.length || 1;
    let done = 0;

    const loadOne = (url) => new Promise((resolve) => {
      const img = new Image();
      let finished = false;
      const t = setTimeout(() => {
        if (finished) return;
        finished = true;
        resolve(false);
      }, timeoutPer);
      img.onload = () => {
        if (finished) return;
        finished = true;
        clearTimeout(t);
        resolve(true);
      };
      img.onerror = () => {
        if (finished) return;
        finished = true;
        clearTimeout(t);
        resolve(false);
      };
      img.src = url;
    }).finally(() => {
      done++;
      if (typeof onProgress === 'function') {
        onProgress(Math.round((done / total) * 100));
      }
    });

    const queue = unique.slice();
    const workers = Array.from({ length: Math.min(concurrency, queue.length || 1) }, async () => {
      while (queue.length) {
        const u = queue.shift();
        await loadOne(u);
      }
    });

    await Promise.race([
      Promise.all(workers),
      new Promise((resolve) => setTimeout(resolve, globalTimeoutMs))
    ]);
  }

  global.CyberRushImageCache = {
    ensureSw: ensureSwControllingForImageCache,
    preloadUrls: preloadImageUrls
  };
})(typeof window !== 'undefined' ? window : this);
