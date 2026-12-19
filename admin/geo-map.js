/* 后台定位记录地图：点击「查看地图」在站内弹窗打开。
   访客与站长坐标均为 GCJ-02；有高德 Key 用高德 JS API，
   无 Key 或高德加载失败时用 Leaflet + OpenStreetMap（坐标换算为 WGS-84）。 */
(function () {
  'use strict';

  var cfg = window.ADMIN_GEO_MAP_CONFIG || {};
  var owner = cfg.owner && typeof cfg.owner.lat === 'number' && typeof cfg.owner.lng === 'number'
    ? cfg.owner : null;
  function T(zh) { return typeof window.__dsjieT === 'function' ? window.__dsjieT(zh) : zh; }

  /* ---------- 坐标换算：记录与站长位置是 GCJ-02，Leaflet/OSM 是 WGS-84 ---------- */
  var PI = Math.PI, A = 6378245.0, EE = 0.00669342162296594323;
  function outOfChina(lat, lng) {
    return lng < 72.004 || lng > 137.8347 || lat < 0.8293 || lat > 55.8271;
  }
  function tLat(x, y) {
    var r = -100 + 2 * x + 3 * y + 0.2 * y * y + 0.1 * x * y + 0.2 * Math.sqrt(Math.abs(x));
    r += (20 * Math.sin(6 * x * PI) + 20 * Math.sin(2 * x * PI)) * 2 / 3;
    r += (20 * Math.sin(y * PI) + 40 * Math.sin(y / 3 * PI)) * 2 / 3;
    r += (160 * Math.sin(y / 12 * PI) + 320 * Math.sin(y * PI / 30)) * 2 / 3;
    return r;
  }
  function tLng(x, y) {
    var r = 300 + x + 2 * y + 0.1 * x * x + 0.1 * x * y + 0.1 * Math.sqrt(Math.abs(x));
    r += (20 * Math.sin(6 * x * PI) + 20 * Math.sin(2 * x * PI)) * 2 / 3;
    r += (20 * Math.sin(x * PI) + 40 * Math.sin(x / 3 * PI)) * 2 / 3;
    r += (150 * Math.sin(x / 12 * PI) + 300 * Math.sin(x / 30 * PI)) * 2 / 3;
    return r;
  }
  function wgs2gcj(lat, lng) {
    if (outOfChina(lat, lng)) return { lat: lat, lng: lng };
    var dLat = tLat(lng - 105, lat - 35), dLng = tLng(lng - 105, lat - 35);
    var rad = lat / 180 * PI, magic = Math.sin(rad);
    magic = 1 - EE * magic * magic;
    var sq = Math.sqrt(magic);
    dLat = dLat * 180 / ((A * (1 - EE)) / (magic * sq) * PI);
    dLng = dLng * 180 / (A / sq * Math.cos(rad) * PI);
    return { lat: lat + dLat, lng: lng + dLng };
  }
  function gcj2wgs(lat, lng) {
    if (outOfChina(lat, lng)) return { lat: lat, lng: lng };
    var g = wgs2gcj(lat, lng);
    return { lat: lat * 2 - g.lat, lng: lng * 2 - g.lng };
  }
  function haversineKm(a, b) {
    var r = 6371, dLat = (b.lat - a.lat) * PI / 180, dLng = (b.lng - a.lng) * PI / 180;
    var s = Math.sin(dLat / 2) * Math.sin(dLat / 2)
      + Math.cos(a.lat * PI / 180) * Math.cos(b.lat * PI / 180)
      * Math.sin(dLng / 2) * Math.sin(dLng / 2);
    return 2 * r * Math.asin(Math.min(1, Math.sqrt(s)));
  }
  function formatDistance(km) {
    var meters = km * 1000;
    if (meters < 500) return T('就在身边');
    if (km < 1 && Math.round(meters) < 1000) {
      return T('{d} 米').replace('{d}', String(Math.round(meters)));
    }
    return T('{d} 公里').replace('{d}', km.toFixed(1));
  }
  function midpoint(a, b) {
    var lng = (a.lng + b.lng) / 2;
    if (Math.abs(a.lng - b.lng) > 180) lng = lng > 0 ? lng - 180 : lng + 180;
    return { lat: (a.lat + b.lat) / 2, lng: lng };
  }

  var root = null, canvasEl = null, statusEl = null, distanceEl = null, ownerMetaEl = null;
  var map = null, mapKind = '', tileLayer = null, loading = null;
  var overlayObjs = [], visitorGcj = null, lastFocus = null, themeObserver = null;

  function isDark() { return document.documentElement.getAttribute('data-theme') === 'dark'; }
  function ownerTitle() {
    return (owner && (owner.nickname || owner.name)) || T('站长位置');
  }
  function personAvatar(kind) {
    var wrap = document.createElement('span');
    wrap.className = 'admin-geo-avatar ' + kind;
    if (kind === 'owner' && owner && owner.avatar) {
      var img = document.createElement('img');
      img.src = owner.avatar;
      img.alt = '';
      img.dataset.fallback = (owner.avatar_text || ownerTitle() || '站').slice(0, 2);
      img.addEventListener('error', function () {
        wrap.textContent = img.dataset.fallback || '';
      });
      wrap.appendChild(img);
    } else if (kind === 'owner') {
      wrap.textContent = ((owner && owner.avatar_text) || ownerTitle() || '站').slice(0, 2);
    } else {
      wrap.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="3.6"/><path d="M5.5 20c.8-3.6 3.2-5.4 6.5-5.4s5.7 1.8 6.5 5.4"/></svg>';
    }
    return wrap;
  }
  function markerEl(kind, title, sub) {
    var el = document.createElement('div');
    el.className = 'admin-geo-marker ' + kind;
    el.appendChild(personAvatar(kind));
    var label = document.createElement('span');
    label.className = 'admin-geo-marker-label';
    var strong = document.createElement('b');
    strong.textContent = title;
    label.appendChild(strong);
    if (sub && sub !== title) {
      var small = document.createElement('small');
      small.textContent = sub;
      label.appendChild(small);
    }
    el.appendChild(label);
    return el;
  }
  function distanceElFor(km) {
    var el = document.createElement('div');
    el.className = 'admin-geo-distance-pin';
    el.textContent = formatDistance(km);
    if (km * 1000 < 500) el.classList.add('near');
    return el;
  }
  function routeNode() {
    var el = document.createElement('span');
    el.className = 'admin-geo-route-node';
    return el;
  }
  function routePoint(a, b, ratio) {
    var lngDelta = b.lng - a.lng;
    if (lngDelta > 180) lngDelta -= 360;
    if (lngDelta < -180) lngDelta += 360;
    var lng = a.lng + lngDelta * ratio;
    if (lng > 180) lng -= 360;
    if (lng < -180) lng += 360;
    return { lat: a.lat + (b.lat - a.lat) * ratio, lng: lng };
  }

  function build() {
    root = document.createElement('div');
    root.className = 'admin-geo-map';
    root.hidden = true;
    root.innerHTML =
      '<div class="admin-geo-backdrop" data-admin-geo-close></div>' +
      '<div class="admin-geo-dialog" role="dialog" aria-modal="true">' +
        '<div class="admin-geo-canvas"></div>' +
        '<div class="admin-geo-topbar">' +
          '<div class="admin-geo-person owner"><span class="admin-geo-person-copy"><strong></strong><small class="admin-geo-owner-meta"></small></span></div>' +
          '<div class="admin-geo-distance"><strong>—</strong><small></small></div>' +
          '<div class="admin-geo-person visitor"><span class="admin-geo-person-copy"><strong></strong><small></small></span></div>' +
        '</div>' +
        '<button type="button" class="admin-geo-x" data-admin-geo-close>×</button>' +
        '<div class="admin-geo-status" role="status"></div>' +
      '</div>';
    var ownerSection = root.querySelector('.admin-geo-person.owner');
    var visitorSection = root.querySelector('.admin-geo-person.visitor');
    ownerSection.insertBefore(personAvatar('owner'), ownerSection.firstChild);
    visitorSection.appendChild(personAvatar('visitor'));
    ownerSection.querySelector('strong').textContent = ownerTitle();
    visitorSection.querySelector('strong').textContent = T('访客位置');
    visitorSection.querySelector('small').textContent = T('定位记录');
    root.querySelector('.admin-geo-dialog').setAttribute('aria-label', T('查看地图'));
    root.querySelector('.admin-geo-x').setAttribute('aria-label', T('关闭'));
    canvasEl = root.querySelector('.admin-geo-canvas');
    statusEl = root.querySelector('.admin-geo-status');
    distanceEl = root.querySelector('.admin-geo-distance strong');
    root.querySelector('.admin-geo-distance small').textContent = T('直线距离');
    ownerMetaEl = root.querySelector('.admin-geo-owner-meta');
    ownerMetaEl.textContent = owner && owner.name ? owner.name : T('站长位置');
    root.querySelectorAll('[data-admin-geo-close]').forEach(function (el) {
      el.addEventListener('click', close);
    });
    document.body.appendChild(root);
    if (window.MutationObserver && !themeObserver) {
      themeObserver = new MutationObserver(applyMapTheme);
      themeObserver.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
    }
  }
  function setStatus(text) { if (statusEl) statusEl.textContent = text; }
  function distanceKm() {
    if (!owner || !visitorGcj) return null;
    return haversineKm(
      gcj2wgs(owner.lat, owner.lng),
      gcj2wgs(visitorGcj.lat, visitorGcj.lng)
    );
  }
  function refreshInfo() {
    var km = distanceKm();
    if (distanceEl) {
      distanceEl.textContent = km === null ? '—' : formatDistance(km);
      distanceEl.classList.toggle('near', km !== null && km * 1000 < 500);
    }
    if (!visitorGcj) return;
    var coord = visitorGcj.lat.toFixed(6) + ', ' + visitorGcj.lng.toFixed(6);
    setStatus(owner
      ? T('访客位置') + ' ' + coord + ' · ' + T('距站长') + ' ' + formatDistance(km)
      : T('未设置站长位置，仅显示访客位置。') + ' ' + coord);
  }
  function open(lat, lng, trigger) {
    if (!isFinite(lat) || !isFinite(lng)) return;
    if (!root) build();
    lastFocus = trigger || document.activeElement;
    visitorGcj = { lat: lat, lng: lng };
    root.hidden = false;
    root.classList.remove('closing');
    document.body.classList.add('admin-geo-open');
    document.addEventListener('keydown', onKey);
    refreshInfo();
    ensureMap().then(function () {
      applyMapTheme();
      if (mapKind === 'leaflet' && map) {
        setTimeout(function () { map.invalidateSize(); draw(); }, 60);
      } else {
        draw();
      }
    });
    var closeBtn = root.querySelector('.admin-geo-x');
    if (closeBtn) closeBtn.focus();
  }
  function close() {
    if (!root || root.hidden) return;
    document.removeEventListener('keydown', onKey);
    root.classList.add('closing');
    setTimeout(function () {
      root.hidden = true;
      root.classList.remove('closing');
      document.body.classList.remove('admin-geo-open');
      if (lastFocus && lastFocus.focus) lastFocus.focus();
    }, 180);
  }
  function onKey(e) { if (e.key === 'Escape') close(); }

  function loadScript(src) {
    return new Promise(function (resolve, reject) {
      var s = document.createElement('script');
      s.src = src;
      s.onload = resolve;
      s.onerror = reject;
      document.head.appendChild(s);
    });
  }
  function loadCss(href) {
    if (document.querySelector('link[href="' + href + '"]')) return;
    var l = document.createElement('link');
    l.rel = 'stylesheet';
    l.href = href;
    document.head.appendChild(l);
  }
  function ensureMap() {
    if (map) return Promise.resolve();
    if (loading) return loading;
    if (cfg.amap_key) {
      if (cfg.amap_security) {
        window._AMapSecurityConfig = { securityJsCode: cfg.amap_security };
      }
      loading = (window.AMap
        ? Promise.resolve()
        : loadScript('https://webapi.amap.com/maps?v=2.0&key=' + encodeURIComponent(cfg.amap_key)))
        .then(initAmap)
        .catch(function () { return initLeaflet(); });
    } else {
      loading = initLeaflet();
    }
    loading = loading.catch(function () {
      loading = null;
      map = null;
      mapKind = '';
      setStatus(T('地图加载失败，请检查网络后重试。'));
    });
    return loading;
  }
  function initialCenterGcj() {
    return owner ? { lat: owner.lat, lng: owner.lng } : visitorGcj;
  }
  function applyMapTheme() {
    if (!map) return;
    if (mapKind === 'amap' && map.setMapStyle) {
      map.setMapStyle(isDark() ? 'amap://styles/darkblue' : 'amap://styles/light');
    } else if (mapKind === 'leaflet' && window.L) {
      var url = isDark()
        ? 'https://{s}.basemaps.cartocdn.com/dark_all/{z}/{x}/{y}{r}.png'
        : 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
      var attribution = isDark()
        ? '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a> &copy; <a href="https://carto.com/attributions" target="_blank" rel="noopener">CARTO</a>'
        : '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>';
      if (tileLayer) map.removeLayer(tileLayer);
      tileLayer = window.L.tileLayer(url, { maxZoom: 19, attribution: attribution }).addTo(map);
      if (tileLayer.bringToBack) tileLayer.bringToBack();
    }
  }
  function initAmap() {
    if (!window.AMap) throw new Error('AMap missing');
    var center = initialCenterGcj();
    mapKind = 'amap';
    map = new window.AMap.Map(canvasEl, {
      zoom: 11,
      center: [center.lng, center.lat],
      viewMode: '2D',
      mapStyle: isDark() ? 'amap://styles/darkblue' : 'amap://styles/light'
    });
  }
  function initLeaflet() {
    loadCss('https://unpkg.com/leaflet@1.9.4/dist/leaflet.css');
    return (window.L
      ? Promise.resolve()
      : loadScript('https://unpkg.com/leaflet@1.9.4/dist/leaflet.js')).then(function () {
      if (!window.L) throw new Error('Leaflet missing');
      var centerGcj = initialCenterGcj();
      var center = gcj2wgs(centerGcj.lat, centerGcj.lng);
      mapKind = 'leaflet';
      map = window.L.map(canvasEl, { zoomControl: false }).setView([center.lat, center.lng], 11);
      applyMapTheme();
    });
  }
  function clearOverlay() {
    if (!map) return;
    overlayObjs.forEach(function (obj) {
      if (mapKind === 'amap') map.remove(obj);
      else if (mapKind === 'leaflet') map.removeLayer(obj);
    });
    overlayObjs = [];
  }
  function draw() {
    if (!map || !visitorGcj) return;
    clearOverlay();
    var km = distanceKm();
    if (mapKind === 'amap') {
      var objs = [];
      if (owner) {
        objs.push(new window.AMap.Marker({
          map: map,
          position: [owner.lng, owner.lat],
          content: markerEl('owner', ownerTitle(), owner.name),
          anchor: 'top-left',
          zIndex: 120
        }));
      }
      var visitor = new window.AMap.Marker({
        map: map,
        position: [visitorGcj.lng, visitorGcj.lat],
        content: markerEl('visitor', T('访客位置'), ''),
        anchor: 'top-left',
        zIndex: 120
      });
      objs.push(visitor);
      if (owner) {
        var glow = new window.AMap.Polyline({
          map: map,
          path: [[owner.lng, owner.lat], [visitorGcj.lng, visitorGcj.lat]],
          strokeColor: '#2dd4bf', strokeWeight: 10, strokeOpacity: 0.18,
          lineJoin: 'round', lineCap: 'round', zIndex: 40
        });
        var line = new window.AMap.Polyline({
          map: map,
          path: [[owner.lng, owner.lat], [visitorGcj.lng, visitorGcj.lat]],
          strokeColor: '#14b8a6', strokeWeight: 3, strokeOpacity: 0.95,
          strokeStyle: 'dashed', strokeDasharray: [8, 7],
          lineJoin: 'round', lineCap: 'round', zIndex: 50
        });
        objs.push(glow, line);
        [0.24, 0.76].forEach(function (ratio) {
          var point = routePoint(owner, visitorGcj, ratio);
          objs.push(new window.AMap.Marker({
            map: map,
            position: [point.lng, point.lat],
            content: routeNode(),
            anchor: 'top-left',
            zIndex: 60
          }));
        });
        var mid = midpoint(owner, visitorGcj);
        objs.push(new window.AMap.Marker({
          map: map,
          position: [mid.lng, mid.lat],
          content: distanceElFor(km),
          anchor: 'top-left',
          zIndex: 110
        }));
        overlayObjs = objs;
        map.setFitView(objs, false, [110, 60, 80, 60], 16);
      } else {
        overlayObjs = objs;
        map.setZoomAndCenter(15, [visitorGcj.lng, visitorGcj.lat]);
      }
    } else if (mapKind === 'leaflet') {
      var visitorWgs = gcj2wgs(visitorGcj.lat, visitorGcj.lng);
      var ownerWgs = owner ? gcj2wgs(owner.lat, owner.lng) : null;
      var layers = [];
      if (ownerWgs) {
        layers.push(window.L.marker([ownerWgs.lat, ownerWgs.lng], {
          icon: window.L.divIcon({
            className: 'admin-geo-pin-wrap',
            html: markerEl('owner', ownerTitle(), owner.name).outerHTML,
            iconSize: null, iconAnchor: [0, 0]
          }),
          zIndexOffset: 1000
        }).addTo(map));
      }
      layers.push(window.L.marker([visitorWgs.lat, visitorWgs.lng], {
        icon: window.L.divIcon({
          className: 'admin-geo-pin-wrap',
          html: markerEl('visitor', T('访客位置'), '').outerHTML,
          iconSize: null, iconAnchor: [0, 0]
        }),
        zIndexOffset: 1000
      }).addTo(map));
      if (ownerWgs) {
        var glowL = window.L.polyline(
          [[ownerWgs.lat, ownerWgs.lng], [visitorWgs.lat, visitorWgs.lng]],
          { color: '#2dd4bf', weight: 10, opacity: 0.18, lineJoin: 'round', lineCap: 'round' }
        ).addTo(map);
        var lineL = window.L.polyline(
          [[ownerWgs.lat, ownerWgs.lng], [visitorWgs.lat, visitorWgs.lng]],
          { color: '#14b8a6', weight: 3, opacity: 0.95, dashArray: '8 7', lineJoin: 'round', lineCap: 'round' }
        ).addTo(map);
        layers.push(glowL, lineL);
        [0.24, 0.76].forEach(function (ratio) {
          var point = routePoint(ownerWgs, visitorWgs, ratio);
          layers.push(window.L.marker([point.lat, point.lng], {
            interactive: false,
            icon: window.L.divIcon({
              className: 'admin-geo-pin-wrap',
              html: routeNode().outerHTML,
              iconSize: null, iconAnchor: [0, 0]
            })
          }).addTo(map));
        });
        var midL = midpoint(ownerWgs, visitorWgs);
        layers.push(window.L.marker([midL.lat, midL.lng], {
          interactive: false,
          icon: window.L.divIcon({
            className: 'admin-geo-pin-wrap',
            html: distanceElFor(km).outerHTML,
            iconSize: null, iconAnchor: [0, 0]
          })
        }).addTo(map));
        overlayObjs = layers;
        map.fitBounds(lineL.getBounds(), {
          paddingTopLeft: [60, 110],
          paddingBottomRight: [60, 80],
          maxZoom: 16
        });
      } else {
        overlayObjs = layers;
        map.setView([visitorWgs.lat, visitorWgs.lng], 15);
      }
    }
  }

  document.addEventListener('click', function (e) {
    var btn = e.target.closest && e.target.closest('[data-admin-geo-map]');
    if (!btn) return;
    e.preventDefault();
    open(parseFloat(btn.getAttribute('data-lat')), parseFloat(btn.getAttribute('data-lng')), btn);
  });
})();
