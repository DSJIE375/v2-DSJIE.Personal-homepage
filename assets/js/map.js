/* 地图距离：左侧资料栏「看看我们相距多远」→ 弹窗地图。
   站长位置在装修中心「地图」区设置（高德坐标 GCJ-02）；
   有高德 Key 用高德 JS API，无 Key 用免费地图 Leaflet + OpenStreetMap。
   访客同意定位后，经纬度（GCJ-02）上报存入访问记录（隐私页已说明）；
   不同意、退出统计或预览模式均不上报。 */
(function () {
  'use strict';

  var cfg = window.MAP_CONFIG;
  if (!cfg || typeof cfg.lat !== 'number' || typeof cfg.lng !== 'number') return;
  function T(zh) { return typeof window.__dsjieT === 'function' ? window.__dsjieT(zh) : zh; }

  /* ---------- 坐标换算：浏览器定位是 WGS-84，高德地图是 GCJ-02 ---------- */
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

  var ownerGcj = { lat: cfg.lat, lng: cfg.lng };
  var ownerWgs = gcj2wgs(cfg.lat, cfg.lng);
  var ownerNick = (cfg.nickname || window.__NICKNAME || '').trim();
  var ownerPlace = (cfg.name || '').trim();
  var ownerWeather = '', visitorCity = '', visitorWeather = '', ownerWeatherStarted = false;

  /* 距离文案：<500 米「就在身边」，<1 公里显示米，其余显示公里（一位小数） */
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

  /* ---------- 弹窗 ---------- */
  var root = null, canvasEl = null;
  var ownerMetaEl = null, visitorMetaEl = null, distanceMainEl = null, distanceSubEl = null;
  var map = null, mapKind = '', tileLayer = null, overlayObjs = [];
  var visitorWgs = null, loading = null, themeObserver = null;
  var routeLineObj = null, visitorObj = null, distanceObj = null;

  function isDark() { return document.documentElement.getAttribute('data-theme') === 'dark'; }
  function personAvatar(kind) {
    var wrap = document.createElement('span');
    wrap.className = 'map-person-avatar ' + kind;
    if (kind === 'owner' && cfg.avatar) {
      var img = document.createElement('img');
      img.src = cfg.avatar;
      img.alt = '';
      img.dataset.fallback = (cfg.avatar_text || ownerNick || '站').slice(0, 2);
      img.setAttribute('onerror', 'this.replaceWith(document.createTextNode(this.dataset.fallback||""))');
      wrap.appendChild(img);
    } else if (kind === 'owner') {
      wrap.textContent = (cfg.avatar_text || ownerNick || '站').slice(0, 2);
    } else {
      wrap.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="3.6"/><path d="M5.5 20c.8-3.6 3.2-5.4 6.5-5.4s5.7 1.8 6.5 5.4"/></svg>';
    }
    return wrap;
  }
  function metaText(place, weather, fallback) {
    var parts = [];
    if (place) parts.push(place);
    if (weather) parts.push(weather);
    return parts.length ? parts.join(' · ') : fallback;
  }
  function refreshTopbar() {
    if (ownerMetaEl) ownerMetaEl.textContent = metaText(ownerPlace, ownerWeather, T('站长位置'));
    if (visitorMetaEl) {
      visitorMetaEl.textContent = visitorWgs
        ? metaText(visitorCity, visitorWeather, T('当前位置'))
        : T('未定位');
    }
  }
  function setDistanceMain(km, sub) {
    if (!distanceMainEl) return;
    distanceMainEl.textContent = typeof km === 'number' ? formatDistance(km) : '—';
    distanceSubEl.textContent = sub || T('直线距离');
    distanceMainEl.classList.toggle('near', typeof km === 'number' && km * 1000 < 500);
  }
  function weatherLabel(code) {
    if (code === 0) return T('晴');
    if (code === 1 || code === 2) return T('多云');
    if (code === 3) return T('阴');
    if (code === 45 || code === 48) return T('雾');
    if (code >= 51 && code <= 57) return T('毛毛雨');
    if ((code >= 61 && code <= 67) || (code >= 80 && code <= 82)) return T('雨');
    if ((code >= 71 && code <= 77) || code === 85 || code === 86) return T('雪');
    if (code >= 95) return T('雷阵雨');
    return '';
  }
  function fetchWeather(lat, lng) {
    var url = 'https://api.open-meteo.com/v1/forecast?latitude=' + lat.toFixed(2)
      + '&longitude=' + lng.toFixed(2)
      + '&current=temperature_2m,weather_code&timezone=auto';
    return fetch(url).then(function (r) { return r.json(); }).then(function (data) {
      var cur = data && data.current;
      if (!cur || typeof cur.temperature_2m !== 'number') return '';
      var label = weatherLabel(cur.weather_code);
      return (label ? label + ' ' : '') + Math.round(cur.temperature_2m) + '°';
    }).catch(function () { return ''; });
  }
  function fetchVisitorCity(lat, lng) {
    var lang = (document.documentElement.lang || 'zh').slice(0, 2);
    if (['zh', 'en', 'ja', 'ko'].indexOf(lang) < 0) lang = 'zh';
    var url = 'https://api.bigdatacloud.net/data/reverse-geocode-client?latitude=' + lat.toFixed(3)
      + '&longitude=' + lng.toFixed(3) + '&localityLanguage=' + lang;
    return fetch(url).then(function (r) { return r.json(); }).then(function (data) {
      return ((data && (data.city || data.locality || data.principalSubdivision)) || '').trim();
    }).catch(function () { return ''; });
  }
  function loadOwnerWeather() {
    if (ownerWeatherStarted) return;
    ownerWeatherStarted = true;
    fetchWeather(ownerWgs.lat, ownerWgs.lng).then(function (text) {
      ownerWeather = text;
      refreshTopbar();
    });
  }
  function loadVisitorMeta() {
    if (!visitorWgs) return;
    var point = visitorWgs;
    Promise.all([
      fetchVisitorCity(point.lat, point.lng),
      fetchWeather(point.lat, point.lng)
    ]).then(function (values) {
      if (visitorWgs !== point) return;
      visitorCity = values[0];
      visitorWeather = values[1];
      refreshTopbar();
      var label = canvasEl && canvasEl.querySelector('.map-avatar-marker.visitor .map-marker-label');
      if (label && visitorCity) {
        var small = label.querySelector('small');
        if (!small) { small = document.createElement('small'); label.appendChild(small); }
        small.textContent = visitorCity;
      }
    });
  }

  function build() {
    root = document.createElement('div');
    root.className = 'map-root';
    root.hidden = true;
    root.innerHTML =
      '<div class="map-mask"></div>' +
      '<div class="map-box" role="dialog" aria-modal="true">' +
        '<div class="map-canvas"></div>' +
        '<div class="map-topbar">' +
          '<button type="button" class="map-person owner"><span class="map-person-copy"><strong></strong><small class="map-owner-meta"></small></span></button>' +
          '<button type="button" class="map-distance-main"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s6-5.4 6-11a6 6 0 1 0-12 0c0 5.6 6 11 6 11Z"/><circle cx="12" cy="10" r="2.2"/></svg><strong>—</strong><small></small></button>' +
          '<button type="button" class="map-person visitor"><span class="map-person-copy"><strong></strong><small class="map-visitor-meta"></small></span></button>' +
        '</div>' +
        '<button type="button" class="map-x" aria-label="关闭">×</button>' +
        '<div class="map-foot">' +
          '<button type="button" class="map-locate"></button></div>' +
      '</div>';
    var ownerSection = root.querySelector('.map-person.owner');
    var visitorSection = root.querySelector('.map-person.visitor');
    ownerSection.insertBefore(personAvatar('owner'), ownerSection.firstChild);
    visitorSection.appendChild(personAvatar('visitor'));
    ownerSection.querySelector('strong').textContent = ownerNick || T('站长位置');
    visitorSection.querySelector('strong').textContent = T('当前访客');
    root.querySelector('.map-box').setAttribute('aria-label', T('看看我们相距多远'));
    root.querySelector('.map-x').setAttribute('aria-label', T('关闭'));
    root.querySelector('.map-locate').textContent = T('重新定位');
    canvasEl = root.querySelector('.map-canvas');
    ownerMetaEl = root.querySelector('.map-owner-meta');
    visitorMetaEl = root.querySelector('.map-visitor-meta');
    distanceMainEl = root.querySelector('.map-distance-main strong');
    distanceSubEl = root.querySelector('.map-distance-main small');
    refreshTopbar();
    setDistanceMain(null, T('正在定位…'));
    root.querySelector('.map-mask').addEventListener('click', close);
    root.querySelector('.map-x').addEventListener('click', close);
    root.querySelector('.map-locate').addEventListener('click', locate);
    ownerSection.setAttribute('aria-label', T('查看站长位置'));
    ownerSection.title = T('查看站长位置');
    visitorSection.setAttribute('aria-label', T('查看你的位置'));
    visitorSection.title = T('查看你的位置');
    var distanceBtn = root.querySelector('.map-distance-main');
    distanceBtn.setAttribute('aria-label', T('查看两地全景'));
    distanceBtn.title = T('查看两地全景');
    ownerSection.addEventListener('click', focusOwner);
    visitorSection.addEventListener('click', focusVisitor);
    distanceBtn.addEventListener('click', focusOverview);
    document.body.appendChild(root);
    if (window.MutationObserver && !themeObserver) {
      themeObserver = new MutationObserver(applyMapTheme);
      themeObserver.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
    }
  }
  function setStatus(text) { /* 底部状态胶囊已移除，提示统一看顶部距离栏 */ }

  /* 顶部信息栏点击定位：左站长 / 右访客 / 中间两地全景。
     飞行时长跟随动画速度设置；关闭动画或系统减少动态时直接落位。 */
  function flightMs() {
    var d = document.documentElement;
    if (d.getAttribute('data-motion') === 'off' || d.getAttribute('data-anim-modal') === 'none') return 0;
    if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return 0;
    var speed = d.getAttribute('data-anim-speed');
    return speed === 'fast' ? 420 : speed === 'slow' ? 900 : 650;
  }
  function flyToPoint(gcj, wgs, zoom) {
    var ms = flightMs();
    if (mapKind === 'amap') {
      if (map.setZoomAndCenter) map.setZoomAndCenter(zoom, [gcj.lng, gcj.lat], ms === 0, ms || undefined);
      else { map.setCenter([gcj.lng, gcj.lat]); map.setZoom(zoom); }
    } else if (mapKind === 'leaflet') {
      if (ms && map.flyTo) map.flyTo([wgs.lat, wgs.lng], zoom, { duration: ms / 1000 });
      else map.setView([wgs.lat, wgs.lng], zoom);
    }
  }
  function focusOwner() {
    ensureMap().then(function () { if (map) flyToPoint(ownerGcj, ownerWgs, 15); });
  }
  function focusVisitor() {
    if (!visitorWgs) { setStatus(T('请先定位，再查看你的位置。')); return; }
    ensureMap().then(function () {
      if (map && visitorWgs) flyToPoint(wgs2gcj(visitorWgs.lat, visitorWgs.lng), visitorWgs, 15);
    });
  }
  function focusOverview() {
    ensureMap().then(function () {
      if (!map) return;
      if (!visitorWgs) { flyToPoint(ownerGcj, ownerWgs, 11); return; }
      var ms = flightMs();
      if (mapKind === 'amap') {
        var objs = [visitorObj, routeLineObj, distanceObj].filter(Boolean);
        if (objs.length) map.setFitView(objs, ms === 0, [130, 60, 85, 60], 16);
        else flyToPoint(ownerGcj, ownerWgs, 11);
      } else if (mapKind === 'leaflet' && routeLineObj) {
        map.fitBounds(routeLineObj.getBounds(), {
          paddingTopLeft: [60, 135], paddingBottomRight: [60, 85], maxZoom: 16,
          animate: ms > 0, duration: ms / 1000
        });
      }
    });
  }

  function open() {
    if (!root) build();
    root.hidden = false;
    root.classList.remove('closing');
    document.addEventListener('keydown', onKey);
    loadOwnerWeather();
    ensureMap().then(function () {
      applyMapTheme();
      /* 弹窗打开动画期间容器尺寸未定，动画后刷新地图尺寸补齐底部瓦片 */
      [60, 280, 600].forEach(function (ms) {
        setTimeout(function () {
          if (!map || !root || root.hidden) return;
          if (mapKind === 'leaflet' && map.invalidateSize) map.invalidateSize();
          if (mapKind === 'amap' && map.resize) map.resize();
        }, ms);
      });
      drawVisitor();
    });
    locate();
  }
  function close() {
    if (!root || root.hidden) return;
    document.removeEventListener('keydown', onKey);
    root.classList.add('closing');
    setTimeout(function () {
      root.hidden = true;
      root.classList.remove('closing');
    }, 220);
  }
  function onKey(e) { if (e.key === 'Escape') close(); }

  /* ---------- 地图加载：高德优先，失败回退免费地图 ---------- */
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
      loading = loadScript('https://webapi.amap.com/maps?v=2.0&key=' + encodeURIComponent(cfg.amap_key))
        .then(initAmap)
        .catch(function () { return initLeaflet(); });
    } else {
      loading = initLeaflet();
    }
    loading = loading.catch(function () {
      loading = null;
      setStatus(T('地图加载失败，请检查网络后重试。'));
    });
    return loading;
  }
  function avatarMarker(kind, title, sub) {
    var el = document.createElement('div');
    el.className = 'map-avatar-marker ' + kind;
    el.appendChild(personAvatar(kind));
    var label = document.createElement('span');
    label.className = 'map-marker-label';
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
  function ownerMarker() {
    return avatarMarker('owner', ownerNick || ownerPlace || T('站长位置'), ownerPlace);
  }
  function visitorMarker() {
    return avatarMarker('visitor', T('当前访客'), visitorCity);
  }
  function distancePin(km) {
    var el = document.createElement('div');
    el.className = 'map-pin distance';
    el.textContent = formatDistance(km);
    if (km * 1000 < 500) el.classList.add('near');
    return el;
  }
  function routeNode() {
    var el = document.createElement('span');
    el.className = 'map-route-node';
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
  function applyMapTheme() {
    if (!map) return;
    if (mapKind === 'amap' && map.setMapStyle) {
      map.setMapStyle(isDark() ? 'amap://styles/darkblue' : 'amap://styles/normal');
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
      scheduleCredit();
    }
  }

  /* 站长署名：拼到地图自带版权行后面（高德 .amap-copyright / 免费地图 attribution），
     跟随原文排版，不用固定偏移猜位置；地图版权行是异步生成的，轮询等它出现。 */
  function addCredit() {
    if (!root) return;
    var el = root.querySelector(".amap-copyright") || root.querySelector(".leaflet-control-attribution");
    if (!el || el.textContent.indexOf("DSJIE") !== -1) return;
    var span = document.createElement("span");
    span.className = "map-credit";
    /* 作者署名 logo 写死用程序自带文件，不读后台设置，不可替换 */
    var logo = document.createElement("img");
    logo.src = "assets/brand/dsjie-logo.svg";
    logo.alt = "";
    logo.className = "map-credit-logo";
    span.appendChild(document.createTextNode(" · "));
    span.appendChild(logo);
    span.appendChild(document.createTextNode(" DSJIE"));
    el.appendChild(span);
  }
  function scheduleCredit() {
    var tries = 0;
    var timer = setInterval(function () {
      addCredit();
      tries += 1;
      var el = root && (root.querySelector(".amap-copyright") || root.querySelector(".leaflet-control-attribution"));
      if ((el && el.textContent.indexOf("DSJIE") !== -1) || tries > 20) clearInterval(timer);
    }, 300);
  }
  function initAmap() {
    if (!window.AMap) throw new Error('AMap missing');
    mapKind = 'amap';
    map = new window.AMap.Map(canvasEl, {
      zoom: 11,
      center: [ownerGcj.lng, ownerGcj.lat],
      viewMode: '2D',
      mapStyle: isDark() ? 'amap://styles/darkblue' : 'amap://styles/normal'
    });
    new window.AMap.Marker({
      map: map,
      position: [ownerGcj.lng, ownerGcj.lat],
      content: ownerMarker(),
      anchor: 'top-left',
      zIndex: 120
    });
    scheduleCredit();
  }
  function initLeaflet() {
    loadCss('https://unpkg.com/leaflet@1.9.4/dist/leaflet.css');
    return loadScript('https://unpkg.com/leaflet@1.9.4/dist/leaflet.js').then(function () {
      if (!window.L) throw new Error('Leaflet missing');
      mapKind = 'leaflet';
      map = window.L.map(canvasEl, { zoomControl: false }).setView([ownerWgs.lat, ownerWgs.lng], 11);
      applyMapTheme();
      window.L.marker([ownerWgs.lat, ownerWgs.lng], {
        icon: window.L.divIcon({ className: 'map-pin-wrap', html: ownerMarker().outerHTML, iconSize: null, iconAnchor: [0, 0] }),
        zIndexOffset: 1000
      }).addTo(map);
      scheduleCredit();
    });
  }

  /* ---------- 访客定位与距离 ---------- */
  var reportedGeoKey = '';
  function reportGeo(gcj, accuracy) {
    // 退出统计 / 装修预览不上报；同一位置本次打开页面只报一次（重新定位同点不重复记）
    if (window.__PREVIEW_MODE__ || /[?&]preview=/.test(location.search)) return Promise.resolve(false);
    try { if (localStorage.getItem('dsjie_optout') === '1') return Promise.resolve(false); } catch (e) {}
    if (document.cookie.indexOf('dsjie_optout=1') >= 0) return Promise.resolve(false);
    var key = gcj.lat.toFixed(5) + ',' + gcj.lng.toFixed(5);
    if (key === reportedGeoKey) return Promise.resolve(true);
    var visitor = '';
    try { visitor = localStorage.getItem('dsjie_analytics_visitor') || ''; } catch (e) {}
    if (!/^[a-f0-9]{32}$/.test(visitor)) return Promise.resolve(false);
    var payload = {
      action: 'geo', visitor: visitor,
      lat: Math.round(gcj.lat * 1e6) / 1e6,
      lng: Math.round(gcj.lng * 1e6) / 1e6
    };
    if (typeof accuracy === 'number' && isFinite(accuracy) && accuracy >= 0) {
      payload.accuracy = Math.round(accuracy);
    }
    return fetch('analytics.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json;charset=utf-8' },
      body: JSON.stringify(payload),
      keepalive: true
    }).then(function (r) { return r.json(); }).then(function (data) {
      var ok = !!(data && data.ok && !data.optout);
      if (ok) reportedGeoKey = key;
      return ok;
    }).catch(function () { return false; });
  }
  function locate() {
    if (!navigator.geolocation) {
      visitorWgs = null;
      visitorCity = ''; visitorWeather = '';
      refreshTopbar();
      setDistanceMain(null, T('未定位'));
      setStatus(T('当前浏览器不支持定位，仅显示站长位置。'));
      return;
    }
    setStatus(T('正在定位…'));
    setDistanceMain(null, T('正在定位…'));
    navigator.geolocation.getCurrentPosition(function (pos) {
      visitorWgs = { lat: pos.coords.latitude, lng: pos.coords.longitude };
      visitorCity = ''; visitorWeather = '';
      refreshTopbar();
      loadVisitorMeta();
      var km = haversineKm(ownerWgs, visitorWgs);
      var near = km * 1000 < 500;
      setDistanceMain(km, T('直线距离'));
      setStatus(near ? T('你们就在身边') : T('你们相距约 {d}').replace('{d}', formatDistance(km)));
      ensureMap().then(drawVisitor);
      reportGeo(wgs2gcj(visitorWgs.lat, visitorWgs.lng), pos.coords.accuracy).then(function (recorded) {
        if (recorded) {
          setStatus(near
            ? T('你们就在身边，位置已记录。')
            : T('你们相距约 {d}，位置已记录。').replace('{d}', formatDistance(km)));
        }
      });
    }, function (err) {
      visitorWgs = null;
      visitorCity = ''; visitorWeather = '';
      refreshTopbar();
      setDistanceMain(null, T('未定位'));
      setStatus(err && err.code === 1
        ? T('未获得定位，仅显示站长位置。')
        : T('定位失败，仅显示站长位置。'));
      ensureMap().then(drawVisitor);
    }, { enableHighAccuracy: true, timeout: 10000, maximumAge: 60000 });
  }
  function clearOverlay() {
    if (!map) return;
    overlayObjs.forEach(function (obj) {
      if (mapKind === 'amap') map.remove(obj);
      else if (mapKind === 'leaflet') map.removeLayer(obj);
    });
    overlayObjs = [];
    routeLineObj = null; visitorObj = null; distanceObj = null;
  }
  function drawVisitor() {
    if (!map) return;
    clearOverlay();
    if (mapKind === 'amap') {
      if (!visitorWgs) { map.setCenter([ownerGcj.lng, ownerGcj.lat]); return; }
      var v = wgs2gcj(visitorWgs.lat, visitorWgs.lng);
      var visitor = new window.AMap.Marker({
        map: map,
        position: [v.lng, v.lat],
        content: visitorMarker(),
        anchor: 'top-left',
        zIndex: 120
      });
      var glow = new window.AMap.Polyline({
        map: map,
        path: [[ownerGcj.lng, ownerGcj.lat], [v.lng, v.lat]],
        strokeColor: '#2dd4bf', strokeWeight: 10, strokeOpacity: 0.18,
        lineJoin: 'round', lineCap: 'round', zIndex: 40
      });
      var line = new window.AMap.Polyline({
        map: map,
        path: [[ownerGcj.lng, ownerGcj.lat], [v.lng, v.lat]],
        strokeColor: '#14b8a6', strokeWeight: 3, strokeOpacity: 0.95,
        strokeStyle: 'dashed', strokeDasharray: [8, 7],
        lineJoin: 'round', lineCap: 'round', zIndex: 50
      });
      overlayObjs.push(glow, line, visitor);
      routeLineObj = line; visitorObj = visitor;
      [0.24, 0.76].forEach(function (ratio) {
        var point = routePoint(ownerGcj, v, ratio);
        overlayObjs.push(new window.AMap.Marker({
          map: map,
          position: [point.lng, point.lat],
          content: routeNode(),
          anchor: 'top-left',
          zIndex: 60
        }));
      });
      var midA = midpoint(ownerGcj, v);
      var dist = new window.AMap.Marker({
        map: map,
        position: [midA.lng, midA.lat],
        content: distancePin(haversineKm(ownerWgs, visitorWgs)),
        anchor: 'top-left',
        zIndex: 110
      });
      overlayObjs.push(dist);
      distanceObj = dist;
      map.setFitView([visitor, line, dist], flightMs() === 0, [130, 60, 85, 60], 16);
    } else if (mapKind === 'leaflet') {
      if (!visitorWgs) { map.setView([ownerWgs.lat, ownerWgs.lng], 11); return; }
      var glowL = window.L.polyline(
        [[ownerWgs.lat, ownerWgs.lng], [visitorWgs.lat, visitorWgs.lng]],
        { color: '#2dd4bf', weight: 10, opacity: 0.18, lineJoin: 'round', lineCap: 'round' }
      ).addTo(map);
      var lineL = window.L.polyline(
        [[ownerWgs.lat, ownerWgs.lng], [visitorWgs.lat, visitorWgs.lng]],
        { color: '#14b8a6', weight: 3, opacity: 0.95, dashArray: '8 7', lineJoin: 'round', lineCap: 'round' }
      ).addTo(map);
      var visitorL = window.L.marker([visitorWgs.lat, visitorWgs.lng], {
        icon: window.L.divIcon({ className: 'map-pin-wrap', html: visitorMarker().outerHTML, iconSize: null, iconAnchor: [0, 0] }),
        zIndexOffset: 1000
      }).addTo(map);
      overlayObjs.push(glowL, lineL, visitorL);
      routeLineObj = lineL; visitorObj = visitorL;
      [0.24, 0.76].forEach(function (ratio) {
        var point = routePoint(ownerWgs, visitorWgs, ratio);
        overlayObjs.push(window.L.marker([point.lat, point.lng], {
          interactive: false,
          icon: window.L.divIcon({ className: 'map-pin-wrap', html: routeNode().outerHTML, iconSize: null, iconAnchor: [0, 0] })
        }).addTo(map));
      });
      var midL = midpoint(ownerWgs, visitorWgs);
      var distL = window.L.marker([midL.lat, midL.lng], {
        interactive: false,
        icon: window.L.divIcon({
          className: 'map-pin-wrap',
          html: distancePin(haversineKm(ownerWgs, visitorWgs)).outerHTML,
          iconSize: null, iconAnchor: [0, 0]
        })
      }).addTo(map);
      overlayObjs.push(distL);
      distanceObj = distL;
      map.fitBounds(lineL.getBounds(), {
        paddingTopLeft: [60, 135],
        paddingBottomRight: [60, 85],
        maxZoom: 16,
        animate: flightMs() > 0,
        duration: flightMs() / 1000
      });
    }
  }

  document.addEventListener('click', function (e) {
    if (e.target.closest && e.target.closest('[data-map-open]')) open();
  });
})();
