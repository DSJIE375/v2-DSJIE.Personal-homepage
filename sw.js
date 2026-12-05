/* DSJIE Service Worker v1
 * 导航页：network-first（离线回退缓存首页）
 * 静态资源 css/js/图：stale-while-revalidate（先用缓存、后台更新）
 * 统计与 API：不拦截，永远走网络
 */
var CACHE = 'dsjie-sw-v6';

self.addEventListener('install', function (e) {
  self.skipWaiting();
  e.waitUntil(
    caches.open(CACHE).then(function (c) {
      return c.addAll(['./', './manifest.json']);
    }).catch(function () {})
  );
});

self.addEventListener('activate', function (e) {
  e.waitUntil(
    caches.keys().then(function (keys) {
      return Promise.all(keys.filter(function (k) { return k !== CACHE; }).map(function (k) { return caches.delete(k); }));
    }).then(function () { return self.clients.claim(); })
  );
});

self.addEventListener('fetch', function (e) {
  var req = e.request;
  if (req.method !== 'GET') return;
  var url = new URL(req.url);
  if (url.origin !== self.location.origin) return;
  // 统计/接口：不碰，保证数据实时
  if (url.pathname.indexOf('analytics') !== -1 || url.pathname.indexOf('api.php') !== -1) return;

  if (req.mode === 'navigate') {
    e.respondWith(
      fetch(req).then(function (r) {
        var copy = r.clone();
        caches.open(CACHE).then(function (c) { c.put('./', copy); }).catch(function () {});
        return r;
      }).catch(function () {
        return caches.match('./');
      })
    );
    return;
  }

  if (/\.(css|js|png|jpg|jpeg|svg|webp|ico|woff2?|ttf)(\?|$)/.test(url.pathname + url.search)) {
    e.respondWith(
      caches.open(CACHE).then(function (c) {
        return c.match(req).then(function (hit) {
          var net = fetch(req).then(function (r) {
            if (r && r.ok) c.put(req, r.clone()).catch(function () {});
            return r;
          }).catch(function () { return hit; });
          return hit || net;
        });
      })
    );
  }
});