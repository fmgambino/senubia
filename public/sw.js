const CACHE = "senubia-static-v0.2.3";
const STATIC = [
  "./offline.html",
  "./assets/sitra.css",
  "./assets/senubia.css",
  "./assets/app.js",
  "./assets/parity.js",
  "./assets/workspace.js",
  "./pwa.js",
  "./icon.svg",
  "./icon-192.png",
  "./icon-512.png",
  "./manifest.webmanifest",
  "./assets/mercadopago.png",
];
self.addEventListener("install", (e) => {
  e.waitUntil(caches.open(CACHE).then((c) => c.addAll(STATIC)));
  self.skipWaiting();
});
self.addEventListener("activate", (e) => {
  e.waitUntil(
    caches
      .keys()
      .then((keys) =>
        Promise.all(
          keys
            .filter((k) => k.startsWith("senubia-static-") && k !== CACHE)
            .map((k) => caches.delete(k)),
        ),
      )
      .then(() => self.clients.claim()),
  );
});
self.addEventListener("fetch", (e) => {
  const u = new URL(e.request.url);
  if (u.origin !== self.location.origin || e.request.method !== "GET") return;
  if (e.request.mode === "navigate") {
    e.respondWith(fetch(e.request).catch(() => caches.match("./offline.html")));
    return;
  }
  if (STATIC.some((p) => new URL(p, self.registration.scope).href === u.href))
    e.respondWith(caches.match(e.request).then((r) => r || fetch(e.request)));
});
