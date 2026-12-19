/* DSJIE Service Worker v3（白名单缓存）
 * 只缓存：站点首页（无查询参数的导航）、manifest、assets/ 下静态资源。
 * 永不缓存：后台、data/、API、隐私/友链申请等含个人信息的页面、带查询参数的页面。
 * 导航页 network-first（永远先拿新版，不卡旧版），离线回退缓存首页，
 * 连缓存都没有时给一页离线提示；静态资源 stale-while-revalidate，
 * 资源地址带 filemtime 版本号，更新后地址变化、不会吃旧缓存。
 * 版本号由页面按 sw.js + manifest.php 修改时间注入，文件一变旧缓存整表清掉。
 */
var SWV = new URL(self.location.href).searchParams.get('v') || 'v9';
var CACHE = 'dsjie-sw-' + SWV;
var STATIC_RE = /\.(css|js|png|jpg|jpeg|svg|webp|ico|woff2?|ttf)$/i;
/* 核心清单：每次都预缓存（首页本体由 precacheFromHome 顺手存，不在这里重复抓） */
var PRECACHE_CORE = ['./manifest.php',
  './assets/brand/dsjie-icon-192.png', './assets/brand/dsjie-icon-512.png'];
/* 兜底静态清单：只在首页 HTML 解析不到带版本号资源时才用。
   正常路径按首页实际引用的带版本号地址精确预缓存，不再把同一批 CSS/JS
   以无版本号地址再存一份（旧版两份共约 830KB）。 */
var PRECACHE_FALLBACK = [
  './assets/css/tokens.css', './assets/css/base.css', './assets/css/layout.css',
  './assets/css/components.css', './custom/custom.css',
  './assets/js/theme-init.js', './assets/js/home.js', './assets/js/runtime.js',
  './assets/js/navigation.js', './assets/js/enhancements.js', './assets/js/appearance.js',
  './assets/js/search.js', './assets/js/i18n.js', './assets/js/bg-rotate.js',
  './assets/js/map.js'];

/* 从首页 HTML 里抠出实际引用的 CSS/JS（带 ?v= 版本号，与页面请求地址完全一致，
   缓存才能命中；写死无版本号地址会和带参请求对不上，离线照样裸页） */
/* MiSans 是 98 个 woff2 分片（共约 5.5MB），全预缓存太重。
   只预缓存首页文字实际用到的分片：解析字体 CSS 的 unicode-range，
   与首页 HTML 里的字符求交集，命中的分片才存（通常十几片）。
   其余分片在线用到时由 fetch 的 stale-while-revalidate 顺手缓存。 */
function precacheFonts(cache, html, cssUrl) {
  return fetch(cssUrl, { credentials: 'same-origin' }).then(function (r) {
    if (!r || !r.ok) return null;
    return r.text().then(function (css) {
      var charSet = {};
      for (var i = 0; i < html.length; i++) charSet[html.codePointAt(i)] = true;
      var chars = Object.keys(charSet).map(Number).sort(function (x, y) { return x - y; });
      var wanted = {};
      var blockRe = /url\(["']?([^"')]+\.woff2)["']?\)[^}]*?unicode-range:([^;}]+)/gi;
      var m;
      while ((m = blockRe.exec(css)) !== null) {
        var ranges = m[2].split(',');
        var hit = false;
        for (var j = 0; j < ranges.length && !hit; j++) {
          var rm = /U\+([0-9a-f]+)(?:-([0-9a-f]+))?/i.exec(ranges[j].trim());
          if (!rm) continue;
          var lo = parseInt(rm[1], 16), hi = rm[2] ? parseInt(rm[2], 16) : lo;
          for (var k = 0; k < chars.length; k++) {
            if (chars[k] > hi) break;
            if (chars[k] >= lo) { hit = true; break; }
          }
        }
        if (hit) {
          try { wanted[new URL(m[1], cssUrl).href] = true; } catch (err) {}
        }
      }
      var list = Object.keys(wanted).slice(0, 48);
      return Promise.all(list.map(function (u) {
        return cache.add(u).catch(function () {});
      }));
    });
  }).catch(function () { return null; });
}

function precacheFromHome(cache) {
  return fetch('./', { credentials: 'same-origin' }).then(function (r) {
    if (!r || !r.ok) return 0;
    var copy = r.clone();
    return r.text().then(function (html) {
      var urls = {};
      var fontCss = null;
      var re = /(?:href|src)=["']([^"']+\.(?:css|js)(?:\?[^"']*)?)["']/gi;
      var m;
      while ((m = re.exec(html)) !== null) {
        try {
          var u = new URL(m[1], self.location.href);
          if (u.origin !== self.location.origin) continue;
          if (u.pathname.indexOf('/assets/') === -1 && u.pathname.indexOf('/custom/') === -1) continue;
          urls[u.href] = true;
          if (/misans[^/]*\.css$/i.test(u.pathname)) fontCss = u.href;
        } catch (err) {}
      }
      var list = Object.keys(urls).slice(0, 60);
      return Promise.all(list.map(function (u) {
        return cache.add(u).catch(function () {});
      })).then(function () {
        return cache.put('./', copy).catch(function () {});
      }).then(function () {
        return fontCss ? precacheFonts(cache, html, fontCss) : null;
      }).then(function () { return list.length; });
    });
  }).catch(function () { return 0; });
}

function isHomeNavigation(url) {
  if (url.search) return false;
  var path = url.pathname;
  return path.endsWith('/') || path.endsWith('/index.php');
}

function isManifest(url) {
  return url.pathname.endsWith('/manifest.php') || url.pathname.endsWith('/manifest.json');
}

function isWhitelistedStatic(url) {
  if (isManifest(url)) return true;
  if (url.pathname.indexOf('/assets/') === -1 && url.pathname.indexOf('/custom/') === -1) return false;
  return STATIC_RE.test(url.pathname);
}

function offlinePage() {
  var html = '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="UTF-8">'
    + '<meta name="viewport" content="width=device-width,initial-scale=1">'
    + '<title>离线中</title><style>'
    + 'body{font-family:system-ui,-apple-system,"PingFang SC","Microsoft YaHei",sans-serif;'
    + 'display:flex;flex-direction:column;align-items:center;justify-content:center;'
    + 'min-height:100vh;margin:0;padding:24px;box-sizing:border-box;text-align:center;'
    + 'background:#fff;color:#111827}'
    + '@media(prefers-color-scheme:dark){body{background:#0a0a0a;color:#f5f5f5}}'
    + 'h1{font-size:20px;margin:0 0 10px}p{font-size:14px;opacity:.65;margin:0 0 22px;line-height:1.7}'
    + 'button{height:42px;padding:0 26px;border:0;border-radius:980px;background:#111827;'
    + 'color:#fff;font-size:14px;cursor:pointer}'
    + '@media(prefers-color-scheme:dark){button{background:#f5f5f5;color:#111827}}'
    + '</style></head><body><h1>现在是离线状态</h1>'
    + '<p>网络恢复后点下面按钮，或者直接刷新页面，<br>就能继续逛了。</p>'
    + '<button onclick="location.reload()">重新连接</button></body></html>';
  return new Response(html, { headers: { 'Content-Type': 'text/html; charset=utf-8' } });
}

self.addEventListener('install', function (e) {
  self.skipWaiting();
  e.waitUntil(
    caches.open(CACHE).then(function (c) {
      // 先按首页实际引用（带版本号）预缓存；解析不到才退回无版本号兜底清单，
      // 两份只存一份。核心清单（manifest/图标）始终补齐，单个失败不拖垮整批。
      return precacheFromHome(c).then(function (count) {
        var list = PRECACHE_CORE.slice();
        if (!count) list = list.concat(PRECACHE_FALLBACK, ['./']);
        return Promise.all(list.map(function (u) {
          return c.add(u).catch(function () {});
        }));
      });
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

// 页面通知有新版本时立刻接管，避免等所有标签页关闭
self.addEventListener('message', function (e) {
  if (e.data && e.data.type === 'SKIP_WAITING') self.skipWaiting();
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
        // 只有首页离线回退缓存首页；后台/隐私等其它页离线给离线提示，不串成首页
        if (!isHomeNavigation(url)) return offlinePage();
        return caches.match('./').then(function (hit) {
          return hit || offlinePage();
        });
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
          // manifest 关系到安装名称/图标，优先拿新的；其余静态先给缓存再后台更新
          return isManifest(url) ? net.then(function (r) { return r || hit; }) : (hit || net);
        });
      })
    );
  }
  // 白名单之外的请求（API/统计/数据/后台资源）不拦截，永远走网络
});
