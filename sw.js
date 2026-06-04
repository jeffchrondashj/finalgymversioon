// sw.js – very simple cache-first for static assets

const CACHE_NAME = 'srm-fitness-v1';
const urlsToCache = [
  '/',
  '/index.php',
  '/assets/logo/icon.png',
  // Add more critical assets here (CSS, JS from CDN are usually not cached)
  // You can add local JS/CSS later if you extract them
];

self.addEventListener('install', event => {
  event.waitUntil(
    caches.open(CACHE_NAME)
      .then(cache => {
        console.log('Opened cache');
        return cache.addAll(urlsToCache);
      })
  );
  // Skip waiting so new service worker activates immediately
  self.skipWaiting();
});

self.addEventListener('activate', event => {
  event.waitUntil(
    caches.keys().then(cacheNames => {
      return Promise.all(
        cacheNames.filter(name => name !== CACHE_NAME)
          .map(name => caches.delete(name))
      );
    })
  );
  // Take control of the page immediately
  self.clients.claim();
});

self.addEventListener('fetch', event => {
  event.respondWith(
    caches.match(event.request)
      .then(response => {
        // Cache hit – return response
        if (response) {
          return response;
        }
        return fetch(event.request).catch(() => {
          // Optional: fallback page / offline.html
          // return caches.match('/offline.html');
        });
      })
  );
});
self.addEventListener('fetch', event => {
  event.respondWith(
    fetch(event.request).catch(() => {
      // If offline or blocked by maintenance, show maintenance page
      return caches.match('/maintenance.php');
    })
  );
});