<?php
/* Service worker (PWA). Generuje sa cez PHP, aby sa názov cache menil s verziou aplikácie. */
header('Content-Type: application/javascript; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('X-Content-Type-Options: nosniff');
$ver = trim((string)@file_get_contents(__DIR__ . '/VERSION')) ?: 'dev';
$ver = preg_replace('/[^0-9A-Za-z._-]/', '', $ver);
?>
'use strict';
const VERSION = <?= json_encode($ver) ?>;
const STATIC = 'fs3-static-' + VERSION;
const PRECACHE = [
  'offline.html', 'assets/offline.js', 'assets/icon.svg', 'assets/icon-192.png',
  'assets/vendor/bootstrap.min.css', 'assets/vendor/bootstrap-icons.min.css', 'assets/vendor/bootstrap.bundle.min.js',
  'assets/vendor/jquery.min.js', 'assets/vendor/dataTables.min.js', 'assets/vendor/dataTables.bootstrap5.min.js',
  'assets/vendor/dataTables.bootstrap5.min.css', 'assets/vendor/select2.min.js', 'assets/vendor/select2.min.css',
];
// Nikdy necachovať: API, aktualizácia, inštalácia, overlay/live (musia byť vždy aktuálne)
const NO_CACHE = /\/(api|update|install|check|sw|logout)\.php|\/(overlay|live)\.php/;

self.addEventListener('install', (e) => {
  e.waitUntil(caches.open(STATIC).then(c => c.addAll(PRECACHE)).catch(() => {}));
});

self.addEventListener('activate', (e) => {
  e.waitUntil((async () => {
    const keys = await caches.keys();
    await Promise.all(keys.filter(k => k.startsWith('fs3-') && k !== STATIC).map(k => caches.delete(k)));
    await self.clients.claim();
  })());
});

self.addEventListener('message', (e) => {
  if (e.data === 'skipWaiting') self.skipWaiting();
});

self.addEventListener('fetch', (e) => {
  const req = e.request;
  if (req.method !== 'GET') return;
  const url = new URL(req.url);
  if (url.origin !== location.origin) return;
  const scope = new URL(self.registration.scope);
  if (!url.pathname.startsWith(scope.pathname)) return;
  if (NO_CACHE.test(url.pathname)) return;

  // Stránky: vždy zo siete (obsahujú osobné údaje a CSRF token), offline -> náhradná stránka
  if (req.mode === 'navigate') {
    e.respondWith(fetch(req).catch(async () => (await caches.match('offline.html')) || Response.error()));
    return;
  }

  // Statické súbory: z cache a na pozadí obnoviť (stale-while-revalidate)
  if (url.pathname.includes('/assets/') || url.pathname.endsWith('/manifest.json')) {
    e.respondWith((async () => {
      const cache = await caches.open(STATIC);
      const hit = await cache.match(req);
      const net = fetch(req).then(res => { if (res.ok && res.type === 'basic') cache.put(req, res.clone()); return res; }).catch(() => null);
      if (hit) { e.waitUntil(net); return hit; }
      return (await net) || Response.error();
    })());
  }
});
