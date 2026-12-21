/* 地图距离：左侧资料栏「看看我们相距多远」→ 弹窗地图。
   站长位置在装修中心「地图」区设置（高德坐标 GCJ-02）；
   有高德 Key 用高德 JS API，无 Key 用免费地图 Leaflet + OpenStreetMap。
   访客同意定位后，经纬度（GCJ-02）上报存入访问记录（隐私页已说明）；
   不同意、退出统计或预览模式均不上报。 */
(function () {
  'use strict';

  var cfg = window.MAP_CONFIG;
  var selfSrc = (document.currentScript && document.currentScript.src) || '';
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
  /* 访客足迹模式：window.FOOTPRINTS 为 null = 后台关了开关，不显示切换按钮 */
  var footData = (window.FOOTPRINTS && typeof window.FOOTPRINTS === 'object') ? window.FOOTPRINTS : null;
  var mode = 'distance', footPanelEl = null, footTitleEl = null, chinaLoading = null, chinaProvLoading = null, worldLoading = null;
  var footObjs = [], footLabelObjs = [], footPolys = [], footProvPolys = [], footWorldPolys = [], footLevel = '', footDrawn = false, footEventsBound = false, ownerObj = null;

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
  function fetchVisitorPlace(lat, lng) {
    var lang = (document.documentElement.lang || 'zh').slice(0, 2);
    if (['zh', 'en', 'ja', 'ko'].indexOf(lang) < 0) lang = 'zh';
    var url = 'https://api.bigdatacloud.net/data/reverse-geocode-client?latitude=' + lat.toFixed(3)
      + '&longitude=' + lng.toFixed(3) + '&localityLanguage=' + lang;
    return fetch(url).then(function (r) { return r.json(); }).then(function (data) {
      data = data || {};
      return {
        city: (data.city || data.locality || '').trim(),
        province: (data.principalSubdivision || '').trim(),
        country: (data.countryCode || '').trim().toUpperCase()
      };
    }).catch(function () { return { city: '', province: '', country: '' }; });
  }
  function fetchVisitorCity(lat, lng) {
    return fetchVisitorPlace(lat, lng).then(function (place) {
      return place.city || place.province || '';
    });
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
        '<div class="map-foot-title" hidden></div>' +
        '<div class="map-foot-panel" hidden></div>' +
        '<div class="map-foot">' +
          (footData ? '<div class="map-tabs" role="tablist">' +
            '<button type="button" class="map-tab on" data-map-mode="distance"></button>' +
            '<button type="button" class="map-tab" data-map-mode="footprints"></button></div>' : '') +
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
    footPanelEl = root.querySelector('.map-foot-panel');
    footTitleEl = root.querySelector('.map-foot-title');
    if (footData) {
      var tabs = root.querySelectorAll('.map-tab');
      tabs[0].textContent = T('距离');
      tabs[1].textContent = T('访客足迹');
      tabs.forEach(function (tab) {
        tab.addEventListener('click', function () { setMode(tab.getAttribute('data-map-mode')); });
      });
      renderFootPanel();
    }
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

  /* ---------- 访客足迹：高德地图上按市填色，路况式色阶 ----------
     像导航路况：浏览少绿色，越多越黄/橙，只有最高档（最多城市附近）才红色。
     分档按 count/max 比例：<2% 浅绿，<8% 绿，<20% 黄绿，<35% 黄，<65% 橙，>=65% 红。 */
  var HEAT_TIERS = [
    { limit: 0.02, fill: '#bbf7d0', stroke: '#16a34a', ink: '#14532d' },
    { limit: 0.08, fill: '#4ade80', stroke: '#15803d', ink: '#14532d' },
    { limit: 0.20, fill: '#a3e635', stroke: '#65a30d', ink: '#365314' },
    { limit: 0.35, fill: '#facc15', stroke: '#ca8a04', ink: '#713f12' },
    { limit: 0.65, fill: '#fb923c', stroke: '#ea580c', ink: '#ffffff' },
    { limit: Infinity, fill: '#dc2626', stroke: '#991b1b', ink: '#ffffff' }
  ];
  function heatTier(count, max) {
    if (!count || max <= 0) return null;
    var r = count / max;
    for (var i = 0; i < HEAT_TIERS.length; i++) {
      if (r < HEAT_TIERS[i].limit) return HEAT_TIERS[i];
    }
    return HEAT_TIERS[HEAT_TIERS.length - 1];
  }
  function heatColor(count, max) {
    var tier = heatTier(count, max);
    return tier ? tier.fill : '#f3f4f6';
  }
  function cityKey(name) {
    return String(name || '').replace(/(特别行政区|自治州|地区|盟|省|市)$/, '');
  }
  /* 足迹数据 → 城市形状浏览次数：精确名/去后缀匹配；直辖市、港澳台的区县名归到整市 */
  function footCounts() {
    var counts = {};
    var cities = (footData && footData.cities) || [];
    var shapes = window.CHINA_CITIES || [];
    var byKey = {};
    shapes.forEach(function (sh) { if (sh.n) byKey[sh.p + '|' + cityKey(sh.n)] = sh.n; });
    cities.forEach(function (c) {
      var name = byKey[(c.province || '') + '|' + cityKey(c.city)];
      if (!name) { // 省份缺失/对不上时按城市名全图找
        for (var i = 0; i < shapes.length; i++) {
          if (shapes[i].n && cityKey(shapes[i].n) === cityKey(c.city)) { name = shapes[i].n; break; }
        }
      }
      if (!name && ['北京', '天津', '上海', '重庆', '香港', '澳门', '台湾'].indexOf(c.province) >= 0) {
        name = byKey[c.province + '|' + c.province];
      }
      if (name) counts[name] = (counts[name] || 0) + c.count;
    });
    return counts;
  }
  /* 省级聚合：全国/小缩放时按省汇总浏览次数，标签只标省，避免市名挤成一团 */
  function footProvinceCounts() {
    var counts = {};
    ((footData && footData.cities) || []).forEach(function (c) {
      var prov = c.province || '';
      if (!prov) { // 省份缺失时按城市名找所属省
        var shapes = window.CHINA_CITIES || [];
        for (var i = 0; i < shapes.length; i++) {
          if (shapes[i].n && cityKey(shapes[i].n) === cityKey(c.city)) { prov = shapes[i].p; break; }
        }
      }
      if (prov) counts[prov] = (counts[prov] || 0) + c.count;
    });
    return counts;
  }
  /* 海外国家标签大致位置（国家级视角用，[lng,lat]） */
  var COUNTRY_CENTERS = {
    US: [-98, 39], JP: [138, 37], RU: [90, 60], NL: [5.5, 52.2], DE: [10, 51],
    SG: [103.8, 1.35], FR: [2.5, 47], PH: [122, 13], GB: [-2, 54], IN: [79, 22],
    FI: [26, 64], CZ: [15.5, 49.8], BR: [-52, -10], BE: [4.5, 50.5], AE: [54, 24],
    SE: [15, 62], CH: [8, 47], AD: [1.5, 42.5], KR: [128, 37], RO: [25, 46],
    PL: [19, 52], IE: [-8, 53], SI: [15, 46], CA: [-106, 57], MX: [-102, 23],
    IS: [-18, 65], KZ: [67, 48], CO: [-74, 4], TH: [101, 15.5], IR: [53, 32],
    EE: [25, 59], TR: [35, 39], AU: [134, -25], NZ: [172, -42], IT: [12.5, 42.8],
    ES: [-3.5, 40], PT: [-8, 39.5], AT: [14, 47.5], DK: [10, 56], NO: [8, 62],
    UA: [32, 49], VN: [106, 16], MY: [102, 4], ID: [107, -6], PK: [70, 30],
    BD: [90, 24], LK: [81, 8], NP: [84, 28], MM: [96, 21], KH: [105, 12.5],
    LA: [104, 18], MN: [105, 47], KP: [127, 40], SA: [45, 24], IL: [35, 31],
    EG: [30, 27], ZA: [25, -29], NG: [8, 10], KE: [38, 1], AR: [-64, -35],
    CL: [-71, -33], PE: [-75, -9], GR: [22, 39], HU: [19.5, 47], SK: [19.5, 48.7],
    HR: [16, 45], BG: [25.5, 42.7], LT: [24, 56], LV: [25, 57], LU: [6, 49.8],
    QA: [51, 25], KW: [47, 29], IQ: [44, 33], AF: [67, 34], UZ: [64, 41],
    GE: [43.5, 42], AM: [45, 40], AZ: [47.5, 40.5], BY: [28, 53.5], RS: [21, 44]
  };
  /* 海外按国家拆分（服务端 countries；老数据缺失时退回笼统海外一条） */
  function footCountries() {
    var list = (footData && footData.countries) || [];
    if (list.length) return list;
    return (footData && footData.overseas)
      ? [{ code: '', name: T('海外'), count: footData.overseas }] : [];
  }
  /* 省标签锚点：有浏览城市按次数加权平均中心（贴近数据集中处），
     无匹配城市时退回全省城市中心平均。 */
  function provinceCenter(prov, cityCounts) {
    var lng = 0, lat = 0, w = 0, n = 0, slng = 0, slat = 0;
    (window.CHINA_CITIES || []).forEach(function (sh) {
      if (!sh.n || sh.p !== prov) return;
      var c = shapeCenter(sh);
      slng += c.lng; slat += c.lat; n++;
      var cnt = cityCounts[sh.n] || 0;
      if (cnt) { lng += c.lng * cnt; lat += c.lat * cnt; w += cnt; }
    });
    if (w) return { lng: lng / w, lat: lat / w };
    return n ? { lng: slng / n, lat: slat / n } : { lng: 104.5, lat: 36.5 };
  }
  /* 缩放分级：<=3.5 级国家级（整中国一块+「中国 · N 次」），4-5 级省级，>=6 级市级。
     填色对象在 drawFootprints 时登记，缩放变化时只改样式不重画。 */
  function footLevelOf(zoom) { return zoom <= 3.5 ? 'country' : zoom <= 5 ? 'province' : 'city'; }
  /* 国内总浏览 = 各城市汇总（不含海外/内网/未知，与排行口径一致） */
  function footDomesticTotal(provCounts) {
    var total = 0;
    Object.keys(provCounts || {}).forEach(function (k) { total += provCounts[k]; });
    return total;
  }
  /* 国家级色阶满档（唯一口径）：国家填色/国家标签/国家排行色块共用，
     = max(国内总浏览, 最高海外国家)。海外标签在省级视角也用这个满档，
     不能拿省最大值（如广西）当满档，否则美国标签会比填色深一档。 */
  function footCountryMax(provCounts) {
    var top = footCountries().reduce(function (m, c) { return Math.max(m, c.count); }, 0);
    return Math.max(footDomesticTotal(provCounts || footProvinceCounts()), top);
  }
  /* 环的经纬跨度：微小岛礁环（南海诸岛等）在国家级整片红色时，
     1px 红描边会把亚像素小环放大成红点，散在菲律宾/印尼一带易误读。 */
  function ringSpan(ring) {
    var minLng = 999, maxLng = -999, minLat = 999, maxLat = -999;
    ring.split(' ').forEach(function (pt) {
      var xy = pt.split(','), lng = parseFloat(xy[0]), lat = parseFloat(xy[1]);
      if (lng < minLng) minLng = lng; if (lng > maxLng) maxLng = lng;
      if (lat < minLat) minLat = lat; if (lat > maxLat) maxLat = lat;
    });
    return Math.max(maxLng - minLng, maxLat - minLat);
  }
  /* 直辖市/小省区面积小，省级填色容易被邻省吞掉，描边加粗+标签大圆点 */
  var SMALL_PROVS = ['北京', '天津', '上海', '香港', '澳门'];
  function setPolyVisible(obj, vis) {
    if (mapKind === 'amap') { if (vis && obj.show) obj.show(); else if (!vis && obj.hide) obj.hide(); }
    else if (mapKind === 'leaflet') {
      var on = map.hasLayer && map.hasLayer(obj);
      if (vis && !on) obj.addTo(map);
      else if (!vis && on) map.removeLayer(obj);
    }
  }
  /* 国家/省/市图层切换：<=3.5级整中国一块（省块同色、描边同填色，
     内部省界消失），4-5级整省块，>=6级市级。缩放只切换显隐/样式，不重画。 */
  function restyleFootPolys(level, cityCounts, provCounts) {
    if (level === footLevel) return;
    footLevel = level;
    var showProv = level !== 'city';
    var domestic = footDomesticTotal(provCounts);
    var countryMax = footCountryMax(provCounts);
    var provMax = 0;
    Object.keys(provCounts || {}).forEach(function (k) { if (provCounts[k] > provMax) provMax = provCounts[k]; });
    footProvPolys.forEach(function (item) {
      setPolyVisible(item.obj, showProv);
      if (!showProv) return;
      var style;
      if (level === 'country') {
        style = item.sh.n
          ? { strokeColor: heatColor(domestic, countryMax),
              strokeWeight: item.tiny ? 0.5 : 1, strokeOpacity: item.tiny ? 0 : 0.9,
              fillColor: heatColor(domestic, countryMax),
              fillOpacity: domestic ? (item.tiny ? 0.4 : 0.72) : 0.05 }
          : { strokeColor: '#9aa3b2', strokeWeight: 1, strokeOpacity: 0.6,
              fillColor: '#f3f4f6', fillOpacity: 0 }; // 南海九段线
      } else {
        var pcount = item.sh.n ? (provCounts[item.sh.n] || 0) : 0;
        var ptier = heatTier(pcount, provMax);
        var small = SMALL_PROVS.indexOf(item.sh.n) >= 0;
        style = { strokeColor: ptier ? ptier.stroke : '#9aa3b2',
          strokeWeight: small && pcount ? 2.5 : item.tiny ? 0.5 : 1.2,
          strokeOpacity: item.tiny && !small ? 0 : pcount ? 0.9 : 0.5,
          fillColor: heatColor(pcount, provMax),
          fillOpacity: pcount ? (item.tiny && !small ? 0.4 : 0.72) : 0.05 };
      }
      if (mapKind === 'amap' && item.obj.setOptions) item.obj.setOptions(style);
      else if (mapKind === 'leaflet' && item.obj.setStyle) {
        item.obj.setStyle({ color: style.strokeColor, weight: style.strokeWeight,
          opacity: style.strokeOpacity, fillColor: style.fillColor, fillOpacity: style.fillOpacity });
      }
    });
    footPolys.forEach(function (item) { setPolyVisible(item.obj, !showProv); });
    /* 海外国家块：各级别都按该国浏览次数路况色阶填色（放大到海外也看得到） */
    var countryCounts = {};
    footCountries().forEach(function (c) { countryCounts[c.code] = c.count; });
    footWorldPolys.forEach(function (item) {
      var ccount = countryCounts[item.sh.c] || 0;
      var ctier = heatTier(ccount, countryMax);
      var wstyle = { strokeColor: ctier ? ctier.stroke : '#9aa3b2', strokeWeight: 1.1,
        strokeOpacity: ccount ? 0.9 : 0.45,
        fillColor: heatColor(ccount, countryMax), fillOpacity: ccount ? 0.72 : 0.04 };
      if (mapKind === 'amap' && item.obj.setOptions) item.obj.setOptions(wstyle);
      else if (mapKind === 'leaflet' && item.obj.setStyle) {
        item.obj.setStyle({ color: wstyle.strokeColor, weight: wstyle.strokeWeight,
          opacity: wstyle.strokeOpacity, fillColor: wstyle.fillColor, fillOpacity: wstyle.fillOpacity });
      }
    });
  }
  function loadChinaCities() {
    if (window.CHINA_CITIES) return Promise.resolve();
    if (chinaLoading) return chinaLoading;
    var src = selfSrc ? selfSrc.replace(/map\.js(\?|$)/, 'china-cities.js$1')
      : 'assets/js/china-cities.js';
    chinaLoading = loadScript(src).catch(function () { chinaLoading = null; });
    return chinaLoading;
  }
  function loadChinaProvinces() {
    if (window.CHINA_PROVINCES) return Promise.resolve();
    if (chinaProvLoading) return chinaProvLoading;
    var src = selfSrc ? selfSrc.replace(/map\.js(\?|$)/, 'china-provinces.js$1')
      : 'assets/js/china-provinces.js';
    chinaProvLoading = loadScript(src).catch(function () { chinaProvLoading = null; });
    return chinaProvLoading;
  }
  function loadWorldCountries() {
    if (window.WORLD_COUNTRIES) return Promise.resolve();
    if (worldLoading) return worldLoading;
    var src = selfSrc ? selfSrc.replace(/map\.js(\?|$)/, 'world-countries.js$1')
      : 'assets/js/world-countries.js';
    worldLoading = loadScript(src).catch(function () { worldLoading = null; });
    return worldLoading;
  }
  /* 海外城市坐标兜底（老缓存无经纬度时用，[lng,lat]；新解析带坐标优先） */
  var WORLD_CITY_CENTERS = {
    'Ashburn': [-77.49, 39.04], '洛杉矶': [-118.24, 34.05], '纽约市': [-74.01, 40.71],
    '圣克拉拉': [-121.96, 37.35], '希尔斯伯勒': [-122.99, 45.52], 'Boardman': [-119.70, 45.84],
    '莫斯科': [37.62, 55.76], '伯尔尼': [7.45, 46.95], '蒙特利尔': [-73.57, 45.50],
    '安卡拉': [32.86, 39.93], '东京': [139.69, 35.69], '大阪': [135.50, 34.69],
    '新加坡': [103.85, 1.29], '伦敦': [-0.13, 51.51], '巴黎': [2.35, 48.86],
    '柏林': [13.40, 52.52], '法兰克福': [8.68, 50.11], '阿姆斯特丹': [4.90, 52.37],
    '多伦多': [-79.38, 43.65], '悉尼': [151.21, -33.87], '首尔': [126.98, 37.57],
    '曼谷': [100.50, 13.76], '吉隆坡': [101.69, 3.14], '雅加达': [106.85, -6.21],
    '孟买': [72.88, 19.08], '新德里': [77.21, 28.61], '迪拜': [55.27, 25.20],
    '圣保罗': [-46.63, -23.55], '墨西哥城': [-99.13, 19.43], '马尼拉': [120.98, 14.60],
    '河内': [105.85, 21.03], '胡志明市': [106.66, 10.76], '斯德哥尔摩': [18.07, 59.33],
    '苏黎世': [8.54, 47.37], '维也纳': [16.37, 48.21], '马德里': [-3.70, 40.42],
    '罗马': [12.50, 41.89], '华沙': [21.01, 52.23], '布拉格': [14.42, 50.08],
    '赫尔辛基': [24.94, 60.17], '都柏林': [-6.26, 53.35], '布鲁塞尔': [4.35, 50.85]
  };
  function footWorldCities() { return (footData && footData.world_cities) || []; }
  /* 城市中心：最大环的包围盒中心（标签定位够用） */
  function shapeCenter(sh) {
    var best = null, bestLen = -1;
    sh.r.forEach(function (ring) {
      var pts = ring.split(' ');
      if (pts.length > bestLen) { bestLen = pts.length; best = pts; }
    });
    var minLng = 999, maxLng = -999, minLat = 999, maxLat = -999;
    (best || []).forEach(function (pt) {
      var xy = pt.split(',');
      var lng = parseFloat(xy[0]), lat = parseFloat(xy[1]);
      if (lng < minLng) minLng = lng;
      if (lng > maxLng) maxLng = lng;
      if (lat < minLat) minLat = lat;
      if (lat > maxLat) maxLat = lat;
    });
    return { lng: (minLng + maxLng) / 2, lat: (minLat + maxLat) / 2 };
  }
  function ringPath(ring, toWgs) {
    return ring.split(' ').map(function (pt) {
      var xy = pt.split(',');
      var lng = parseFloat(xy[0]), lat = parseFloat(xy[1]);
      if (toWgs) { var w = gcj2wgs(lat, lng); return [w.lat, w.lng]; }
      return [lng, lat];
    });
  }
  function clearFootprints() {
    if (!map) return;
    footObjs.concat(footLabelObjs).forEach(function (obj) {
      if (mapKind === 'amap') map.remove(obj);
      else if (mapKind === 'leaflet') map.removeLayer(obj);
    });
    footObjs = [];
    footLabelObjs = [];
    footPolys = [];
    footProvPolys = [];
    footWorldPolys = [];
    footLevel = '';
    footDrawn = false;
  }
  /* 标签锚在城市中心：小圆点标中心，标签只许在约 40px 内错开，
     错开时一条细引线连回中心，免得标签飘到别的城市/海里被误读。 */
  function cityLabelEl(text, strong, tier, off, small) {
    var wrap = document.createElement('span');
    wrap.className = 'map-city-label-wrap';
    var dx = off ? off[0] : 0, dy = off ? off[1] : 0;
    var dist = Math.sqrt(dx * dx + dy * dy);
    if (dist > 14) {
      var line = document.createElement('i');
      line.className = 'map-city-leader';
      line.style.width = dist + 'px';
      line.style.transform = 'rotate(' + (Math.atan2(dy, dx) * 180 / Math.PI) + 'deg)';
      wrap.appendChild(line);
    }
    var dot = document.createElement('i');
    dot.className = strong ? 'map-city-dot strong' : 'map-city-dot';
    if (strong && tier) dot.style.background = tier.fill;
    if (small && strong) { // 直辖市/小省区：大圆点色标，免得小块颜色看不见
      dot.style.width = '13px'; dot.style.height = '13px';
      dot.style.borderWidth = '2px';
      dot.style.boxShadow = '0 2px 8px rgba(3,25,32,.45)';
    }
    wrap.appendChild(dot);
    var el = document.createElement('span');
    el.className = strong ? 'map-city-label strong' : 'map-city-label';
    if (strong && tier) {
      el.style.background = tier.fill;
      el.style.color = tier.ink;
      el.style.boxShadow = '0 4px 14px rgba(3,25,32,.25)';
    }
    el.style.left = dx + 'px';
    el.style.top = dy + 'px';
    el.textContent = text;
    wrap.appendChild(el);
    return wrap;
  }
  /* 市名标签分级：全国视角只标浏览最多的前 5 个城市，放大后逐步补显；
     全部标签做像素避让（试几个偏移位），不出容器边界、不压排行面板。 */
  function refreshFootLabels() {
    if (!map || mode !== 'footprints' || !window.CHINA_CITIES) return;
    footLabelObjs.forEach(function (obj) {
      if (mapKind === 'amap') map.remove(obj);
      else if (mapKind === 'leaflet') map.removeLayer(obj);
    });
    footLabelObjs = [];
    var counts = footCounts();
    var provCounts = footProvinceCounts();
    var zoom = map.getZoom ? map.getZoom() : 4;
    var bounds = map.getBounds ? map.getBounds() : null;
    var level = footLevelOf(zoom);
    restyleFootPolys(level, counts, provCounts);
    if (footPanelLevel !== level) renderFootPanel(); // 排行跟随缩放级别
    var domestic = footDomesticTotal(provCounts);
    var labelCounts = level === 'province' ? provCounts : counts;
    if (level === 'country') {
      labelCounts = { '中国': domestic };
      footCountries().forEach(function (c) { labelCounts[c.name] = c.count; });
    }
    var labelMax = 0;
    Object.keys(labelCounts).forEach(function (k) { if (labelCounts[k] > labelMax) labelMax = labelCounts[k]; });
    var countryHeatMax = footCountryMax(provCounts); // 国家标签与国家填色/排行同一满档
    var ranked = Object.keys(labelCounts).sort(function (a, b) { return labelCounts[b] - labelCounts[a]; });
    /* 标签分级：<=5级只标省（前5省必显，其余避让不下就先不标）；
       6级过渡只标浏览最多的前8个市；>=7级全部有浏览城市+视野内市名 */
    var quota = level !== 'city' ? Infinity : zoom < 7 ? 8 : Infinity;
    var allowed = {};
    ranked.slice(0, quota).forEach(function (n) { allowed[n] = true; });
    /* 前 5 名标签必须显示：避让只调整位置，不许丢弃 */
    var mustShow = {};
    ranked.slice(0, 5).forEach(function (n) { mustShow[n] = true; });
    var candidates = [];
    if (level === 'country') {
      candidates.push({ name: T('中国'), count: domestic, heatMax: countryHeatMax,
        center: { lng: 104.5, lat: 35.5 }, must: true });
      /* 海外按国家分别标：主要国家（前 8 且有坐标）上图，其余只进排行 */
      footCountries().slice(0, 8).forEach(function (c, i) {
        var pos = COUNTRY_CENTERS[c.code];
        if (!pos) return;
        candidates.push({ name: T(c.name), count: c.count, heatMax: countryHeatMax,
          center: { lng: pos[0], lat: pos[1] }, must: i < 3 });
      });
    } else if (level === 'province') {
      ranked.forEach(function (prov) {
        candidates.push({ name: prov, count: provCounts[prov],
          center: provinceCenter(prov, counts), must: !!mustShow[prov],
          small: SMALL_PROVS.indexOf(prov) >= 0 });
      });
      /* 海外国家标签：放大到海外时按国家标（视野内才标） */
      footCountries().forEach(function (c) {
        var pos = COUNTRY_CENTERS[c.code];
        if (!pos) return;
        candidates.push({ name: T(c.name), count: c.count, heatMax: countryHeatMax,
          center: { lng: pos[0], lat: pos[1] }, must: false, world: true });
      });
    } else {
      window.CHINA_CITIES.forEach(function (sh) {
        if (!sh.n) return;
        var count = counts[sh.n] || 0;
        if (count && !allowed[sh.n]) return;
        if (!count && zoom < 7) return;
        var c = shapeCenter(sh);
        if (bounds && !mustShow[sh.n]) {
          var inside = mapKind === 'amap'
            ? bounds.contains([c.lng, c.lat])
            : bounds.contains([gcj2wgs(c.lat, c.lng).lat, gcj2wgs(c.lat, c.lng).lng]);
          if (!inside) return;
        }
        candidates.push({ name: sh.n, count: count, center: c, must: !!mustShow[sh.n] });
      });
    }
    if (level === 'city') {
      /* 海外城市标签：放大到海外国家显示城市+次数（坐标优先服务端，兜底表其次） */
      footWorldCities().forEach(function (c) {
        var lng = (typeof c.lng === 'number') ? c.lng : null;
        var lat = (typeof c.lat === 'number') ? c.lat : null;
        if (lng === null && WORLD_CITY_CENTERS[c.city]) {
          lng = WORLD_CITY_CENTERS[c.city][0]; lat = WORLD_CITY_CENTERS[c.city][1];
        }
        if (lng === null || lat === null) return;
        if (bounds) {
          var insideW = mapKind === 'amap'
            ? bounds.contains([lng, lat])
            : bounds.contains([lat, lng]);
          if (!insideW) return;
        }
        candidates.push({ name: c.city, count: c.count,
          center: { lng: lng, lat: lat }, must: false, world: true });
      });
    }
    candidates.sort(function (a, b) { return b.count - a.count; });
    var cw = canvasEl ? canvasEl.clientWidth : 0;
    var ch = canvasEl ? canvasEl.clientHeight : 0;
    /* 排行面板在容器内的矩形，标签不往里放 */
    var panelRect = null;
    if (footPanelEl && !footPanelEl.hidden && canvasEl) {
      var pr = footPanelEl.getBoundingClientRect();
      var cr = canvasEl.getBoundingClientRect();
      panelRect = { l: pr.left - cr.left, t: pr.top - cr.top, r: pr.right - cr.left, b: pr.bottom - cr.top };
    }
    var placed = []; // {l,t,r,b}
    /* 偏移封顶约 40px：标签必须贴着自己的城市，宁可轻微重叠也不许飘远 */
    var offsets = [[0, 0], [0, -18], [0, 18], [-34, 0], [34, 0], [-28, -15], [28, -15], [-28, 15], [28, 15], [0, -32], [0, 32], [-38, -8], [38, -8], [-38, 8], [38, 8]];
    candidates.forEach(function (cand) {
      if (footLabelObjs.length >= 80) return;
      var px = null;
      try {
        if (mapKind === 'amap' && map.lngLatToContainer) {
          var pt = map.lngLatToContainer([cand.center.lng, cand.center.lat]);
          px = [pt.getX(), pt.getY()];
        } else if (mapKind === 'leaflet' && map.latLngToContainerPoint) {
          var w = gcj2wgs(cand.center.lat, cand.center.lng);
          var cp = map.latLngToContainerPoint([w.lat, w.lng]);
          px = [cp.x, cp.y];
        }
      } catch (e) { px = null; }
      var text = cand.count
        ? cand.name + ' · ' + cand.count + ' ' + T('次')
        : cand.name;
      var off = [0, 0];
      if (px && cw && ch) {
        var hw = (text.length * (cand.count ? 12 : 11) + 20) / 2;
        var hh = cand.count ? 13 : 11;
        var ok = false;
        for (var oi = 0; oi < offsets.length && !ok; oi++) {
          var cx = px[0] + offsets[oi][0], cy = px[1] + offsets[oi][1];
          var rect = { l: cx - hw, t: cy - hh, r: cx + hw, b: cy + hh };
          if (rect.l < 4 || rect.t < 4 || rect.r > cw - 4 || rect.b > ch - 4) continue;
          if (panelRect && rect.l < panelRect.r && rect.r > panelRect.l &&
              rect.t < panelRect.b && rect.b > panelRect.t) continue;
          var clash = false;
          for (var i = 0; i < placed.length; i++) {
            var q = placed[i];
            if (rect.l < q.r + 4 && rect.r > q.l - 4 && rect.t < q.b + 3 && rect.b > q.t - 3) { clash = true; break; }
          }
          if (clash) continue;
          off = offsets[oi];
          placed.push(rect);
          ok = true;
        }
        if (!ok && cand.must) {
          /* 前 5 名必须显示：在 40px 偏移内挑重叠最少的位置，
             允许轻微重叠/压面板一角，绝不远离城市中心。 */
          var best = null, bestScore = Infinity;
          offsets.forEach(function (o) {
            var cx2 = px[0] + o[0], cy2 = px[1] + o[1];
            var r2 = { l: cx2 - hw, t: cy2 - hh, r: cx2 + hw, b: cy2 + hh };
            var score = Math.sqrt(o[0] * o[0] + o[1] * o[1]) * 2;
            placed.forEach(function (q) {
              var ox = Math.min(r2.r, q.r) - Math.max(r2.l, q.l);
              var oy = Math.min(r2.b, q.b) - Math.max(r2.t, q.t);
              if (ox > 0 && oy > 0) score += ox * oy;
            });
            if (panelRect) {
              var pxo = Math.min(r2.r, panelRect.r) - Math.max(r2.l, panelRect.l);
              var pyo = Math.min(r2.b, panelRect.b) - Math.max(r2.t, panelRect.t);
              if (pxo > 0 && pyo > 0) score += pxo * pyo * 2;
            }
            score += Math.max(0, 4 - r2.l) * 50 + Math.max(0, r2.r - (cw - 4)) * 50 +
                     Math.max(0, 4 - r2.t) * 50 + Math.max(0, r2.b - (ch - 4)) * 50;
            if (score < bestScore) { bestScore = score; best = o; }
          });
          off = best || [0, 0];
          placed.push({ l: px[0] + off[0] - hw, t: px[1] + off[1] - hh,
                        r: px[0] + off[0] + hw, b: px[1] + off[1] + hh });
          ok = true;
        }
        if (!ok) return; // 非前5没位置就先不标，放大后自然有位置
      }
      if (mapKind === 'amap') {
        footLabelObjs.push(new window.AMap.Marker({
          map: map,
          position: [cand.center.lng, cand.center.lat],
          content: cityLabelEl(text, !!cand.count, heatTier(cand.count, cand.heatMax || labelMax), off, cand.small),
          anchor: 'top-left',
          offset: window.AMap.Pixel ? new window.AMap.Pixel(0, 0) : undefined,
          zIndex: cand.count ? 90 : 60,
          bubble: true
        }));
      } else if (mapKind === 'leaflet') {
        var w2 = gcj2wgs(cand.center.lat, cand.center.lng);
        footLabelObjs.push(window.L.marker([w2.lat, w2.lng], {
          interactive: false,
          icon: window.L.divIcon({
            className: 'map-pin-wrap',
            html: cityLabelEl(text, !!cand.count, heatTier(cand.count, cand.heatMax || labelMax), off, cand.small).outerHTML,
            iconSize: null, iconAnchor: [0, 0]
          })
        }).addTo(map));
      }
    });
  }
  function drawFootprints() {
    if (!map || mode !== 'footprints' || !window.CHINA_CITIES) return;
    clearOverlay();
    clearFootprints();
    if (ownerObj) {
      if (mapKind === 'amap' && ownerObj.hide) ownerObj.hide();
      else if (mapKind === 'leaflet') map.removeLayer(ownerObj);
    }
    var counts = footCounts();
    var max = 0;
    Object.keys(counts).forEach(function (k) { if (counts[k] > max) max = counts[k]; });
    window.CHINA_CITIES.forEach(function (sh) {
      if (!sh.n) return;
      var count = counts[sh.n] || 0;
      var tier = heatTier(count, max);
      sh.r.forEach(function (ring) {
        if (mapKind === 'amap') {
          var poly = new window.AMap.Polygon({
            map: map,
            path: ringPath(ring, false),
            strokeColor: tier ? tier.stroke : '#9aa3b2',
            strokeWeight: 1,
            strokeOpacity: count ? 0.75 : 0.45,
            fillColor: heatColor(count, max),
            fillOpacity: count ? 0.72 : 0.05,
            zIndex: count ? 30 : 20,
            bubble: true
          });
          poly.on('click', function () {
            if (footLevel === 'province') {
              footTitleEl.textContent = sh.p + ' · ' + (footProvinceCounts()[sh.p] || 0) + ' ' + T('次浏览');
            } else {
              footTitleEl.textContent = sh.n + ' · ' + count + ' ' + T('次浏览');
            }
          });
          footObjs.push(poly);
          footPolys.push({ obj: poly, sh: sh });
        } else if (mapKind === 'leaflet') {
          var polyL = window.L.polygon(ringPath(ring, true), {
            color: tier ? tier.stroke : '#9aa3b2',
            weight: 1,
            opacity: count ? 0.75 : 0.45,
            fillColor: heatColor(count, max),
            fillOpacity: count ? 0.72 : 0.05
          }).addTo(map);
          polyL.on('click', function () {
            if (footLevel === 'province') {
              footTitleEl.textContent = sh.p + ' · ' + (footProvinceCounts()[sh.p] || 0) + ' ' + T('次浏览');
            } else {
              footTitleEl.textContent = sh.n + ' · ' + count + ' ' + T('次浏览');
            }
          });
          footObjs.push(polyL);
          footPolys.push({ obj: polyL, sh: sh });
        }
      });
    });
    /* 省级块：整省边界+省汇总填色，省级视角(<=5级)显示、市级视角隐藏 */
    var provCounts = footProvinceCounts();
    var provMax = 0;
    Object.keys(provCounts).forEach(function (k) { if (provCounts[k] > provMax) provMax = provCounts[k]; });
    (window.CHINA_PROVINCES || []).forEach(function (sh) {
      var pcount = sh.n ? (provCounts[sh.n] || 0) : 0;
      var ptier = heatTier(pcount, provMax);
      sh.r.forEach(function (ring) {
        var tinyRing = ringSpan(ring) < 0.6 && SMALL_PROVS.indexOf(sh.n) < 0;
        var onProvClick = function () {
          if (footLevel === 'country') {
            footTitleEl.textContent = T('中国') + ' · ' + footDomesticTotal(footProvinceCounts()) + ' ' + T('次浏览');
          } else if (sh.n) footTitleEl.textContent = sh.n + ' · ' + pcount + ' ' + T('次浏览');
        };
        if (mapKind === 'amap') {
          var pp = new window.AMap.Polygon({
            map: map,
            path: ringPath(ring, false),
            strokeColor: ptier ? ptier.stroke : '#9aa3b2',
            strokeWeight: SMALL_PROVS.indexOf(sh.n) >= 0 && pcount ? 2.5 : tinyRing ? 0.5 : 1.2,
            strokeOpacity: tinyRing ? 0 : pcount ? 0.9 : 0.5,
            fillColor: heatColor(pcount, provMax),
            fillOpacity: pcount ? (tinyRing ? 0.4 : 0.72) : 0.05,
            zIndex: pcount ? 30 : 20,
            bubble: true
          });
          pp.on('click', onProvClick);
          footObjs.push(pp);
          footProvPolys.push({ obj: pp, sh: sh, tiny: tinyRing });
        } else if (mapKind === 'leaflet') {
          var ppL = window.L.polygon(ringPath(ring, true), {
            color: ptier ? ptier.stroke : '#9aa3b2',
            weight: SMALL_PROVS.indexOf(sh.n) >= 0 && pcount ? 2.5 : tinyRing ? 0.5 : 1.2,
            opacity: tinyRing ? 0 : pcount ? 0.9 : 0.5,
            fillColor: heatColor(pcount, provMax),
            fillOpacity: pcount ? (tinyRing ? 0.4 : 0.72) : 0.05
          }).addTo(map);
          ppL.on('click', onProvClick);
          footObjs.push(ppL);
          footProvPolys.push({ obj: ppL, sh: sh, tiny: tinyRing });
        }
      });
    });
    /* 世界国家块（不含中国）：海外各国按浏览次数填色，放大到海外也显示 */
    var countryCounts2 = {};
    footCountries().forEach(function (c) { countryCounts2[c.code] = c.count; });
    var countryNameByCode = {};
    footCountries().forEach(function (c) { countryNameByCode[c.code] = c.name; });
    var worldMax = footCountryMax(provCounts);
    (window.WORLD_COUNTRIES || []).forEach(function (sh) {
      var ccount = countryCounts2[sh.c] || 0;
      var ctier = heatTier(ccount, worldMax);
      sh.r.forEach(function (ring) {
        var onCountryClick = function () {
          footTitleEl.textContent = T(countryNameByCode[sh.c] || sh.n) + ' · ' + ccount + ' ' + T('次浏览');
        };
        if (mapKind === 'amap') {
          var wp = new window.AMap.Polygon({
            map: map, path: ringPath(ring, false),
            strokeColor: ctier ? ctier.stroke : '#9aa3b2', strokeWeight: 1.1,
            strokeOpacity: ccount ? 0.9 : 0.45,
            fillColor: heatColor(ccount, worldMax), fillOpacity: ccount ? 0.72 : 0.04,
            zIndex: ccount ? 30 : 15, bubble: true
          });
          wp.on('click', onCountryClick);
          footObjs.push(wp);
          footWorldPolys.push({ obj: wp, sh: sh });
        } else if (mapKind === 'leaflet') {
          var wpL = window.L.polygon(ring.split(' ').map(function (pt) {
            var xy = pt.split(','); return [parseFloat(xy[1]), parseFloat(xy[0])];
          }), {
            color: ctier ? ctier.stroke : '#9aa3b2', weight: 1.1,
            opacity: ccount ? 0.9 : 0.45,
            fillColor: heatColor(ccount, worldMax), fillOpacity: ccount ? 0.72 : 0.04
          }).addTo(map);
          wpL.on('click', onCountryClick);
          footObjs.push(wpL);
          footWorldPolys.push({ obj: wpL, sh: sh });
        }
      });
    });
    footDrawn = true;
    /* 全国视图：固定中心 + 按容器宽高算缩放，中国完整居中（不用 setFitView，
       多边形太多时其范围计算会跑偏到世界视角）。中国经度跨度约 61.5°、
       墨卡托纬度跨度约占世界高 12.5%，据此反推能装下的最大缩放。 */
    var padBottom = (footPanelEl && !footPanelEl.hidden ? footPanelEl.offsetHeight : 0) + 86;
    var vw = canvasEl ? canvasEl.clientWidth : 800;
    var vh = canvasEl ? canvasEl.clientHeight : 600;
    var zoomW = Math.log(Math.max(120, vw - 36) / (256 * 61.5 / 360)) / Math.LN2;
    var zoomH = Math.log(Math.max(120, vh - 64 - padBottom) / (256 * 0.125)) / Math.LN2;
    var fitZoom = Math.max(3, Math.min(6, Math.floor(Math.min(zoomW, zoomH) * 2) / 2));
    if (mapKind === 'amap') {
      map.setZoomAndCenter(fitZoom, [104.5, 36.5], true);
    } else if (mapKind === 'leaflet') {
      map.setView([36.5, 104.5], Math.floor(fitZoom));
    }
    if (!footEventsBound) {
      footEventsBound = true;
      var labelTimer = null;
      var onViewChange = function () {
        if (mode !== 'footprints') return;
        clearTimeout(labelTimer);
        labelTimer = setTimeout(refreshFootLabels, 180);
      };
      if (mapKind === 'amap' && map.on) { map.on('zoomend', onViewChange); map.on('moveend', onViewChange); }
      else if (mapKind === 'leaflet' && map.on) map.on('zoomend moveend', onViewChange);
    }
    restyleFootPolys(footLevelOf(fitZoom), counts, provCounts);
    refreshFootLabels();
    setTimeout(refreshFootLabels, 350); // 全国视图落位后按实际缩放补标签
  }
  /* 排行条目点击定位：飞到该区域并切到能看清的缩放级别 */
  function footFlyTo(center, zoom) {
    if (!map || !center) return;
    if (mapKind === 'amap' && map.setZoomAndCenter) map.setZoomAndCenter(zoom, [center.lng, center.lat], false);
    else if (mapKind === 'leaflet' && map.flyTo) {
      var w = gcj2wgs(center.lat, center.lng);
      map.flyTo([w.lat, w.lng], Math.round(zoom));
    }
    setTimeout(refreshFootLabels, 450);
  }
  function footCityCenter(city, province) {
    var shapes = window.CHINA_CITIES || [];
    for (var i = 0; i < shapes.length; i++) {
      if (shapes[i].n && cityKey(shapes[i].n) === cityKey(city) &&
          (!province || shapes[i].p === province)) return shapeCenter(shapes[i]);
    }
    return null;
  }
  var footPanelOpen = false, footPanelLevel = '';
  function renderFootPanel() {
    if (!footPanelEl || !footData) return;
    var cities = footData.cities || [];
    footTitleEl.textContent = T('访客足迹') + (footData.total
      ? ' · ' + T('累计浏览') + ' ' + footData.total + ' ' + T('次') : '');
    footPanelEl.innerHTML = '';
    footPanelEl.classList.toggle('open', footPanelOpen);
    if (!cities.length && !footData.overseas) {
      var empty = document.createElement('p');
      empty.className = 'map-foot-empty';
      empty.textContent = T('还没有浏览记录。访客打开主页后，所在城市会在地图上按浏览次数变红（只显示城市汇总）。');
      footPanelEl.appendChild(empty);
      return;
    }
    /* 排行跟随当前级别：国家级中国+各海外国家、省级各省、市级各市 */
    var panelLevel = footLevel || 'province';
    footPanelLevel = panelLevel;
    var entries, panelTitle;
    if (panelLevel === 'country') {
      var domestic = footDomesticTotal(footProvinceCounts());
      entries = [{ name: T('中国'), count: domestic, center: { lng: 104.5, lat: 36.5 }, zoom: 4 }];
      footCountries().forEach(function (c) {
        var pos = COUNTRY_CENTERS[c.code];
        entries.push({ name: T(c.name), count: c.count,
          center: pos ? { lng: pos[0], lat: pos[1] } : null, zoom: 5 });
      });
      entries.sort(function (a, b) { return b.count - a.count; });
      panelTitle = T('国家排行');
    } else if (panelLevel === 'province') {
      var provCounts = footProvinceCounts();
      var cityCountsP = footCounts();
      entries = Object.keys(provCounts).map(function (k) {
        return { name: k, count: provCounts[k],
          center: provinceCenter(k, cityCountsP), zoom: 6 };
      }).sort(function (a, b) { return b.count - a.count; });
      panelTitle = T('省份排行');
    } else {
      entries = cities.map(function (c) {
          return { name: c.city, count: c.count,
            center: footCityCenter(c.city, c.province), zoom: 8 };
        })
        .concat(footWorldCities().map(function (c) {
          var lng = (typeof c.lng === 'number') ? c.lng
            : (WORLD_CITY_CENTERS[c.city] ? WORLD_CITY_CENTERS[c.city][0] : null);
          var lat = (typeof c.lat === 'number') ? c.lat
            : (WORLD_CITY_CENTERS[c.city] ? WORLD_CITY_CENTERS[c.city][1] : null);
          return { name: c.city, count: c.count,
            center: (lng !== null && lat !== null) ? { lng: lng, lat: lat } : null, zoom: 8 };
        }))
        .sort(function (a, b) { return b.count - a.count; });
      panelTitle = T('城市排行');
    }
    var max = panelLevel === 'country' ? footCountryMax()
      : entries.length ? entries[0].count : 1;
    /* 折叠头：点开展开/收起完整排行 */
    var head = document.createElement('button');
    head.type = 'button';
    head.className = 'map-foot-head';
    head.setAttribute('aria-expanded', footPanelOpen ? 'true' : 'false');
    var headText = document.createElement('span');
    headText.textContent = panelTitle;
    var headArrow = document.createElement('i');
    headArrow.textContent = footPanelOpen ? '▾' : '▸';
    head.appendChild(headText); head.appendChild(headArrow);
    head.addEventListener('click', function () {
      footPanelOpen = !footPanelOpen;
      renderFootPanel();
      refreshFootLabels();
    });
    footPanelEl.appendChild(head);
    var legend = document.createElement('div');
    legend.className = 'map-heat-legend';
    legend.innerHTML = '<span></span><i></i><span></span>';
    legend.children[0].textContent = T('少');
    legend.children[2].textContent = T('多');
    footPanelEl.appendChild(legend);
    var list = document.createElement('ul');
    list.className = 'map-foot-list';
    /* 默认只露前 3 名，展开看前 8 + 海外/内网/未知 */
    entries.slice(0, footPanelOpen ? 8 : 3).forEach(function (c) {
      var li = document.createElement('li');
      var dot = document.createElement('i');
      dot.style.background = heatColor(c.count, max);
      var name = document.createElement('span');
      name.textContent = c.name;
      var num = document.createElement('b');
      num.textContent = c.count + ' ' + T('次');
      li.appendChild(dot); li.appendChild(name); li.appendChild(num);
      if (c.center) {
        li.className = 'clickable';
        li.title = T('点击定位到') + c.name;
        li.addEventListener('click', function () { footFlyTo(c.center, c.zoom || 6); });
      }
      list.appendChild(li);
    });
    if (footPanelOpen) {
      (panelLevel === 'country'
        ? [['内网/本地', footData.local], ['未知地区', footData.unknown]]
        : [['海外', footData.overseas], ['内网/本地', footData.local], ['未知地区', footData.unknown]])
        .forEach(function (pair) {
          if (!pair[1]) return;
          var li = document.createElement('li');
          var dot = document.createElement('i');
          dot.style.background = '#e5e7eb';
          var name = document.createElement('span');
          name.textContent = T(pair[0]);
          var num = document.createElement('b');
          num.textContent = pair[1] + ' ' + T('次');
          li.appendChild(dot); li.appendChild(name); li.appendChild(num);
          list.appendChild(li);
        });
    }
    footPanelEl.appendChild(list);
    if (footPanelOpen) {
      var note = document.createElement('p');
      note.className = 'map-foot-note';
      note.textContent = T('按累计浏览次数统计，只显示地区汇总，绿色浏览少，越红浏览越多。');
      footPanelEl.appendChild(note);
    }
  }
  function setMode(next) {
    if (!footData) return;
    mode = next;
    root.classList.toggle('foot-mode', mode === 'footprints');
    root.querySelectorAll('.map-tab').forEach(function (tab) {
      tab.classList.toggle('on', tab.getAttribute('data-map-mode') === mode);
    });
    footPanelEl.hidden = mode !== 'footprints';
    footTitleEl.hidden = mode !== 'footprints';
    root.querySelector('.map-locate').hidden = mode === 'footprints';
    if (mode === 'footprints') {
      renderFootPanel();
      Promise.all([ensureMap(), loadChinaCities(), loadChinaProvinces(), loadWorldCountries()]).then(drawFootprints);
    } else {
      clearFootprints();
      if (ownerObj) {
        if (mapKind === 'amap' && ownerObj.show) ownerObj.show();
        else if (mapKind === 'leaflet' && map && !map.hasLayer(ownerObj)) ownerObj.addTo(map);
      }
      ensureMap().then(function () {
        if (!map) return;
        drawVisitor();
        if (!visitorWgs) flyToPoint(ownerGcj, ownerWgs, 11);
      });
    }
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
      if (mode === 'footprints') { Promise.all([ensureMap(), loadChinaCities(), loadChinaProvinces(), loadWorldCountries()]).then(drawFootprints); }
      else drawVisitor();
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
    ownerObj = new window.AMap.Marker({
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
      ownerObj = window.L.marker([ownerWgs.lat, ownerWgs.lng], {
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
    // 顺带把城市/省份/国家报上去（足迹热力图按市聚合）；取不到也不耽误定位记录
    return fetchVisitorPlace(gcj.lat, gcj.lng)
      .then(function (place) {
        if (place.city) payload.city = place.city;
        if (place.province) payload.province = place.province;
        if (place.country) payload.country = place.country;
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
      });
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
    if (!map || mode !== 'distance') return;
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
