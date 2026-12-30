/* Only public static assets are cached. Never cache sessions, API data or HTML pages. */
const RELEASE = "0.2.27-rc1";
const CACHE = "senubia-static-v" + RELEASE;
const STATIC = ["./offline.html", "./assets/sitra.css", "./assets/senubia.css",
  "./assets/app.js", "./assets/parity.js", "./assets/workspace.js",
  "./assets/academic.js", "./pwa.js", "./icon.svg", "./icon-192.png",
  "./icon-512.png", "./manifest.webmanifest", "./assets/mercadopago.png"];
const canonical = new Map(STATIC.map(p => {
  const u = new URL(p, self.registration.scope);
  return [u.pathname, u.href];
}));
self.addEventListener("install", event => {
  event.waitUntil(caches.open(CACHE).then(cache =>
    cache.addAll([...canonical.values()].map(url => new Request(url, {cache:"reload"})))
  ).then(() => self.skipWaiting()));
});
self.addEventListener("activate", event => {
  event.waitUntil(caches.keys().then(keys => Promise.all(keys
    .filter(k => k.startsWith("senubia-static-") && k !== CACHE)
    .map(k => caches.delete(k)))).then(() => self.clients.claim()));
});
self.addEventListener("fetch", event => {
  const req = event.request, url = new URL(req.url);
  if (url.origin !== self.location.origin || req.method !== "GET") return;
  if (req.mode === "navigate") {
    event.respondWith(fetch(req).catch(() => caches.open(CACHE).then(c =>
      c.match(new URL("./offline.html", self.registration.scope).href))));
    return;
  }
  const key = canonical.get(url.pathname);
  // A previous application version should not get this release's cached resources.
  if (!key || (url.search && url.search !== "?v=" + RELEASE)) return;
  event.respondWith(caches.open(CACHE).then(async cache => {
    const hit = await cache.match(key);
    if (hit) return hit;
    return fetch(req);
  }));
});
