/* DSJIE Service Worker v2（白名单缓存）
 * 只缓存：站点首页（无查询参数的导航）、manifest、assets/ 下静态资源。
 * 永不缓存：后台、data/、API、隐私/友链申请等含个人信息的页面、带查询参数的页面。
 * 导航页 network-first，离线回退缓存首页；静态资源 stale-while-revalidate。
 */
var SWV = new URL(self.location.href).searchParams.get('v') || 'v8';
var CACHE = 'dsjie-sw-' + SWV;
var STATIC_RE = /\.(css|js|png|jpg|jpeg|svg|webp|ico|woff2?|ttf)$/i;

function isHomeNavigation(url) {
  if (url.search) return false;
  var path = url.pathname;
  return path.endsWith('/') || path.endsWith('/index.php');
}

function isWhitelistedStatic(url) {
  if (url.pathname.indexOf('/assets/') === -1 && !url.pathname.endsWith('/manifest.json')) {
    return false;
  }
  return STATIC_RE.test(url.pathname) || url.pathname.endsWith('/manifest.json');
}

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

  if (req.mode === 'navigate') {
    // 只有首页导航进缓存；其它页面（含后台/隐私/带参页）只走网络，离线回退首页
    e.respondWith(
      fetch(req).then(function (r) {
        if (r && r.ok && isHomeNavigation(url)) {
          var copy = r.clone();
          caches.open(CACHE).then(function (c) { c.put('./', copy); }).catch(function () {});
        }
        return r;
      }).catch(function () {
        return caches.match('./');
      })
    );
    return;
  }

  if (isWhitelistedStatic(url)) {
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
  // 白名单之外的请求（API/统计/数据/后台资源）不拦截，永远走网络
});
