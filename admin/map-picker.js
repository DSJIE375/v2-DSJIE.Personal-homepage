/* 后台装修中心「地图」区：一键获取当前位置 + 地图选点 + 地名搜索。
   浏览器定位是 WGS-84，填写口径是高德坐标 GCJ-02，填入前自动换算；
   有高德 Key 用高德地图及地点搜索，无 Key 用免费地图 Leaflet + OpenStreetMap
   与 Nominatim 地理编码，高德加载失败自动回退免费地图。
   搜索选点、手动点选和拖动标记均同步更新位置名称；填完仍需点击「保存装修」生效。 */
(function () {
  'use strict';

  var nameIn = document.getElementById('fMapName');
  var latIn = document.getElementById('fMapLat');
  var lngIn = document.getElementById('fMapLng');
  var keyIn = document.getElementById('fMapKey');
  var secIn = document.getElementById('fMapSecurity');
  var locateBtn = document.getElementById('mapLocateBtn');
  var pickBtn = document.getElementById('mapPickBtn');
  var searchWrap = document.getElementById('mapSearchWrap');
  var searchIn = document.getElementById('mapSearchInput');
  var searchBtn = document.getElementById('mapSearchBtn');
  var searchResultsEl = document.getElementById('mapSearchResults');
  var box = document.getElementById('mapPicker');
  var statusEl = document.getElementById('mapPickStatus');
  var statusInEl = document.getElementById('mapPickStatusIn');
  var modal = document.getElementById('mapPickModal');
  if (modal && modal.parentNode !== document.body) document.body.appendChild(modal);
  if (!latIn || !lngIn || !locateBtn || !pickBtn || !box) return;
  function T(zh) { return typeof window.__dsjieT === 'function' ? window.__dsjieT(zh) : zh; }
  function setStatus(text) { if (statusEl) statusEl.textContent = text; if (statusInEl) statusInEl.textContent = text; }

  /* ---------- 坐标换算（与前台 assets/js/map.js 同口径） ---------- */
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

  /* ---------- 填写经纬度（GCJ-02） ---------- */
  function currentGcj() {
    var lat = parseFloat(latIn.value), lng = parseFloat(lngIn.value);
    if (isFinite(lat) && isFinite(lng) && Math.abs(lat) <= 90 && Math.abs(lng) <= 180) {
      return { lat: lat, lng: lng };
    }
    return null;
  }
  function dispatchInput(inp) {
    inp.dispatchEvent(new Event('input', { bubbles: true }));
    inp.dispatchEvent(new Event('change', { bubbles: true }));
  }
  function cleanPlaceName(name) {
    return String(name || '').replace(/\s+/g, ' ').trim().slice(0, 40);
  }
  function setPlaceName(name) {
    var clean = cleanPlaceName(name);
    if (!nameIn || !clean || nameIn.value === clean) return;
    nameIn.value = clean;
    dispatchInput(nameIn);
  }
  var suppressCoordSync = false;
  function fill(gcj, msg, opts) {
    opts = opts || {};
    latIn.value = gcj.lat.toFixed(6);
    lngIn.value = gcj.lng.toFixed(6);
    suppressCoordSync = true;
    [latIn, lngIn].forEach(dispatchInput);
    suppressCoordSync = false;
    if (opts.name) setPlaceName(opts.name);
    setStatus(msg || T('已填入经纬度，确认后点击「保存装修」。'));
    moveMarker(gcj, true, opts.zoom);
    if (opts.reverse) reverseGeocode(gcj);
  }

  /* ---------- 一键获取当前位置 ---------- */
  locateBtn.addEventListener('click', function () {
    if (!navigator.geolocation) {
      setStatus(T('当前浏览器不支持定位，请手动填写或使用地图选点。'));
      return;
    }
    locateBtn.disabled = true;
    setStatus(T('正在定位…'));
    navigator.geolocation.getCurrentPosition(function (pos) {
      locateBtn.disabled = false;
      fill(wgs2gcj(pos.coords.latitude, pos.coords.longitude),
        T('已获取当前位置并填入经纬度，确认后点击「保存装修」。'), { reverse: true });
    }, function (err) {
      locateBtn.disabled = false;
      setStatus(err && err.code === 1
        ? T('未获得定位权限，请手动填写或使用地图选点。')
        : T('定位失败，请手动填写或使用地图选点。'));
    }, { enableHighAccuracy: true, timeout: 10000, maximumAge: 60000 });
  });

  /* ---------- 地图选点 ---------- */
  var map = null, mapKind = '', marker = null, loading = null, open = false;
  var searchSeq = 0, reverseSeq = 0;
  var DEFAULT_GCJ = { lat: 39.904200, lng: 116.407400 }; // 未填坐标时默认北京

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
  function desiredKind() {
    return keyIn && keyIn.value.trim() ? 'amap' : 'leaflet';
  }
  function destroyMap() {
    if (mapKind === 'amap' && map && map.destroy) map.destroy();
    if (mapKind === 'leaflet' && map && map.remove) map.remove();
    map = null; mapKind = ''; marker = null; loading = null;
    box.innerHTML = '';
  }
  function ensureMap() {
    if (map && mapKind === desiredKind()) return Promise.resolve();
    if (map) destroyMap();
    if (loading) return loading;
    if (desiredKind() === 'amap') {
      if (secIn && secIn.value.trim()) {
        window._AMapSecurityConfig = { securityJsCode: secIn.value.trim() };
      }
      loading = loadScript('https://webapi.amap.com/maps?v=2.0&plugin=AMap.PlaceSearch,AMap.Geocoder&key=' + encodeURIComponent(keyIn.value.trim()))
        .then(initAmap)
        .catch(function () { return initLeaflet(); });
    } else {
      loading = initLeaflet();
    }
    loading = loading.then(function () { loading = null; }, function () {
      loading = null;
      setStatus(T('地图加载失败，请检查网络后重试，或手动填写经纬度。'));
    });
    return loading;
  }
  function initAmap() {
    if (!window.AMap) throw new Error('AMap missing');
    var c = currentGcj() || DEFAULT_GCJ;
    mapKind = 'amap';
    map = new window.AMap.Map(box, {
      zoom: currentGcj() ? 13 : 5,
      center: [c.lng, c.lat],
      viewMode: '2D'
    });
    marker = new window.AMap.Marker({
      map: map,
      position: [c.lng, c.lat],
      draggable: true,
      anchor: 'bottom-center'
    });
    map.on('click', function (e) {
      fill({ lat: e.lnglat.getLat(), lng: e.lnglat.getLng() }, null, { reverse: true });
    });
    scheduleCredit();
    marker.on('dragend', function () {
      var p = marker.getPosition();
      fill({ lat: p.getLat(), lng: p.getLng() }, null, { reverse: true });
    });
  }
  function initLeaflet() {
    loadCss('https://unpkg.com/leaflet@1.9.4/dist/leaflet.css');
    return loadScript('https://unpkg.com/leaflet@1.9.4/dist/leaflet.js').then(function () {
      if (!window.L) throw new Error('Leaflet missing');
      var gcj = currentGcj();
      var c = gcj ? gcj2wgs(gcj.lat, gcj.lng) : gcj2wgs(DEFAULT_GCJ.lat, DEFAULT_GCJ.lng);
      mapKind = 'leaflet';
      map = window.L.map(box).setView([c.lat, c.lng], gcj ? 13 : 5);
      window.L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>'
      }).addTo(map);
      marker = window.L.marker([c.lat, c.lng], { draggable: true }).addTo(map);
      map.on('click', function (e) {
        fill(wgs2gcj(e.latlng.lat, e.latlng.lng), null, { reverse: true });
      });
      scheduleCredit();
      marker.on('dragend', function () {
        var p = marker.getLatLng();
        fill(wgs2gcj(p.lat, p.lng), null, { reverse: true });
      });
    });
  }
  /* 作者署名：拼到版权行后面，logo 写死程序自带文件，不可替换 */
  function addCredit() {
    var el = box.querySelector('.amap-copyright') || box.querySelector('.leaflet-control-attribution');
    if (!el || el.textContent.indexOf('DSJIE') !== -1) return;
    var span = document.createElement('span');
    span.className = 'map-credit';
    var logo = document.createElement('img');
    logo.src = '../assets/brand/dsjie-logo.svg';
    logo.alt = '';
    logo.className = 'map-credit-logo';
    span.appendChild(document.createTextNode(' · '));
    span.appendChild(logo);
    span.appendChild(document.createTextNode(' DSJIE'));
    el.appendChild(span);
  }
  function scheduleCredit() {
    var tries = 0;
    var timer = setInterval(function () {
      addCredit(); tries += 1;
      var el = box.querySelector('.amap-copyright') || box.querySelector('.leaflet-control-attribution');
      if ((el && el.textContent.indexOf('DSJIE') !== -1) || tries > 20) clearInterval(timer);
    }, 300);
  }
  function moveMarker(gcj, pan, zoom) {
    if (!map || !marker) return;
    if (mapKind === 'amap') {
      marker.setPosition([gcj.lng, gcj.lat]);
      if (pan && zoom) map.setZoomAndCenter(zoom, [gcj.lng, gcj.lat]);
      else if (pan) map.setCenter([gcj.lng, gcj.lat]);
    } else if (mapKind === 'leaflet') {
      var w = gcj2wgs(gcj.lat, gcj.lng);
      marker.setLatLng([w.lat, w.lng]);
      if (pan && zoom) map.flyTo([w.lat, w.lng], zoom);
      else if (pan) map.panTo([w.lat, w.lng]);
    }
  }

  /* ---------- 地名搜索与逆地理 ---------- */
  function uniqueParts(parts) {
    var seen = {}, out = [];
    (parts || []).forEach(function (part) {
      part = String(part || '').trim();
      if (part && !seen[part]) {
        seen[part] = true;
        out.push(part);
      }
    });
    return out;
  }
  function hideSearchResults() {
    if (!searchResultsEl) return;
    searchResultsEl.hidden = true;
    searchResultsEl.innerHTML = '';
  }
  function renderSearchResults(results) {
    if (!searchResultsEl) return;
    searchResultsEl.innerHTML = '';
    results.forEach(function (result) {
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'map-search-result';
      btn.setAttribute('role', 'option');
      var title = document.createElement('b');
      title.textContent = result.name;
      btn.appendChild(title);
      if (result.detail && result.detail !== result.name) {
        var detail = document.createElement('small');
        detail.textContent = result.detail;
        btn.appendChild(detail);
      }
      btn.addEventListener('click', function () {
        hideSearchResults();
        if (searchIn) searchIn.value = result.name;
        fill(result.gcj, T('已选择地点并填入经纬度，确认后点击「保存装修」。'), {
          name: result.name,
          zoom: 15
        });
      });
      searchResultsEl.appendChild(btn);
    });
    searchResultsEl.hidden = !results.length;
  }
  function loadAmapPlugin(name) {
    if (!window.AMap) return Promise.reject(new Error('AMap missing'));
    if (window.AMap[name]) return Promise.resolve();
    if (!window.AMap.plugin) return Promise.reject(new Error('AMap plugin missing'));
    return new Promise(function (resolve, reject) {
      window.AMap.plugin('AMap.' + name, function () {
        if (window.AMap[name]) resolve();
        else reject(new Error('AMap plugin failed'));
      });
    });
  }
  function amapAddressName(component) {
    component = component || {};
    var city = Array.isArray(component.city) ? component.city[0] : component.city;
    return uniqueParts([
      city || component.province,
      component.district === '市辖区' ? '' : component.district,
      component.township
    ]).join('');
  }
  function searchAmapGeocoder(query) {
    return loadAmapPlugin('Geocoder').then(function () {
      return new Promise(function (resolve, reject) {
        var geocoder = new window.AMap.Geocoder({ city: '全国' });
        geocoder.getLocation(query, function (status, result) {
          if (status !== 'complete' || !result || !result.geocodes || !result.geocodes.length) {
            resolve([]);
            return;
          }
          resolve(result.geocodes.slice(0, 8).map(function (item) {
            var loc = item.location;
            return {
              name: cleanPlaceName(amapAddressName(item.addressComponent) || item.formattedAddress || query),
              detail: item.formattedAddress || '',
              gcj: { lat: loc.getLat(), lng: loc.getLng() }
            };
          }).filter(function (item) { return item.name; }));
        });
        setTimeout(function () { reject(new Error('AMap geocoder timeout')); }, 10000);
      });
    });
  }
  function searchAmap(query) {
    return loadAmapPlugin('PlaceSearch').then(function () {
      return new Promise(function (resolve) {
        var placeSearch = new window.AMap.PlaceSearch({
          pageSize: 8,
          pageIndex: 1,
          city: '全国',
          extensions: 'all'
        });
        var settled = false;
        function done(results) {
          if (settled) return;
          settled = true;
          resolve(results);
        }
        placeSearch.search(query, function (status, result) {
          var pois = status === 'complete' && result && result.poiList ? result.poiList.pois : null;
          if (!pois || !pois.length) {
            searchAmapGeocoder(query).then(done, function () { done([]); });
            return;
          }
          done(pois.map(function (poi) {
            var loc = poi.location;
            return {
              name: cleanPlaceName(poi.name),
              detail: uniqueParts([poi.pname, poi.cityname, poi.adname, poi.address]).join(' · '),
              gcj: { lat: loc.getLat(), lng: loc.getLng() }
            };
          }).filter(function (item) { return item.name; }));
        });
        setTimeout(function () {
          searchAmapGeocoder(query).then(done, function () { done([]); });
        }, 10000);
      });
    }).catch(function () {
      return searchAmapGeocoder(query);
    });
  }
  function fetchJson(url) {
    var controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
    var timer = controller ? setTimeout(function () { controller.abort(); }, 10000) : null;
    return fetch(url, {
      headers: { 'Accept': 'application/json' },
      signal: controller ? controller.signal : undefined
    }).then(function (res) {
      if (timer) clearTimeout(timer);
      if (!res.ok) throw new Error('HTTP ' + res.status);
      return res.json();
    }, function (err) {
      if (timer) clearTimeout(timer);
      throw err;
    });
  }
  function searchNominatim(query) {
    var url = 'https://nominatim.openstreetmap.org/search?format=jsonv2&limit=8&addressdetails=1&accept-language=zh-CN&q='
      + encodeURIComponent(query);
    return fetchJson(url).then(function (items) {
      return (Array.isArray(items) ? items : []).map(function (item) {
        var lat = parseFloat(item.lat), lng = parseFloat(item.lon);
        var display = String(item.display_name || '');
        return {
          name: cleanPlaceName(item.name || display.split(',')[0] || query),
          detail: display,
          gcj: wgs2gcj(lat, lng)
        };
      }).filter(function (item) {
        return item.name && isFinite(item.gcj.lat) && isFinite(item.gcj.lng);
      });
    });
  }
  function doSearch() {
    if (!searchIn || !searchBtn) return;
    var query = searchIn.value.trim();
    if (!query) {
      hideSearchResults();
      setStatus(T('请输入地名。'));
      searchIn.focus();
      return;
    }
    var seq = ++searchSeq;
    searchBtn.disabled = true;
    hideSearchResults();
    setStatus(T('正在搜索…'));
    ensureMap().then(function () {
      if (!map) throw new Error('Map unavailable');
      return mapKind === 'amap' ? searchAmap(query) : searchNominatim(query);
    }).then(function (results) {
      if (seq !== searchSeq) return;
      searchBtn.disabled = false;
      if (!results.length) {
        setStatus(T('未找到相关地点，请更换关键词。'));
        return;
      }
      renderSearchResults(results);
      setStatus(T('请选择搜索结果。'));
    }).catch(function () {
      if (seq !== searchSeq) return;
      searchBtn.disabled = false;
      setStatus(T('搜索失败，请稍后重试或手动选点。'));
    });
  }
  if (searchBtn && searchIn) {
    searchBtn.addEventListener('click', doSearch);
    searchIn.addEventListener('keydown', function (e) {
      if (e.key !== 'Enter') return;
      e.preventDefault();
      doSearch();
    });
    searchIn.addEventListener('input', hideSearchResults);
  }
  function reverseAmap(gcj) {
    return loadAmapPlugin('Geocoder').then(function () {
      return new Promise(function (resolve, reject) {
        var geocoder = new window.AMap.Geocoder({ city: '全国', extensions: 'all' });
        var settled = false;
        geocoder.getAddress([gcj.lng, gcj.lat], function (status, result) {
          if (settled) return;
          settled = true;
          var regeo = status === 'complete' && result ? result.regeocode : null;
          if (!regeo) {
            resolve('');
            return;
          }
          var poiName = regeo.pois && regeo.pois[0] ? regeo.pois[0].name : '';
          resolve(cleanPlaceName(poiName || amapAddressName(regeo.addressComponent) || regeo.formattedAddress));
        });
        setTimeout(function () {
          if (settled) return;
          settled = true;
          reject(new Error('AMap reverse timeout'));
        }, 10000);
      });
    });
  }
  function reverseNominatim(gcj) {
    var wgs = gcj2wgs(gcj.lat, gcj.lng);
    var url = 'https://nominatim.openstreetmap.org/reverse?format=jsonv2&zoom=14&addressdetails=1&accept-language=zh-CN&lat='
      + encodeURIComponent(wgs.lat) + '&lon=' + encodeURIComponent(wgs.lng);
    return fetchJson(url).then(function (item) {
      var a = item && item.address ? item.address : {};
      var locality = a.city || a.town || a.county || a.state_district;
      var area = a.suburb || a.neighbourhood || a.village || a.hamlet;
      var name = uniqueParts([a.state, locality, area]).join('');
      if (!name && item && item.display_name) name = String(item.display_name).split(',')[0];
      return cleanPlaceName(name);
    });
  }
  function reverseGeocode(gcj) {
    var seq = ++reverseSeq;
    var request = mapKind === 'amap' ? reverseAmap(gcj) : reverseNominatim(gcj);
    request.then(function (name) {
      if (!name || seq !== reverseSeq) return;
      var current = currentGcj();
      if (!current || Math.abs(current.lat - gcj.lat) > 0.00001 || Math.abs(current.lng - gcj.lng) > 0.00001) return;
      setPlaceName(name);
    }).catch(function () {
      /* 查询不到时保留原位置名称，不影响经纬度填写。 */
    });
  }

  function setOpen(v) {
    open = v;
    if (modal) modal.hidden = !open;
    document.body.style.overflow = open ? 'hidden' : '';
    if (!open) { hideSearchResults(); return; }
    setStatus(T('可搜索地名，或点击地图、拖动标记选择位置；确认后点击「保存装修」。'));
    ensureMap().then(function () {
      [60, 280, 600].forEach(function (ms) {
        setTimeout(function () {
          if (mapKind === 'leaflet' && map) map.invalidateSize();
          if (mapKind === 'amap' && map && map.resize) map.resize();
        }, ms);
      });
      var c = currentGcj();
      if (c) moveMarker(c, true);
    });
  }
  pickBtn.addEventListener('click', function () { setOpen(true); });
  var closeBtn = document.getElementById('mapPickClose');
  var doneBtn = document.getElementById('mapPickDone');
  if (closeBtn) closeBtn.addEventListener('click', function () { setOpen(false); });
  if (doneBtn) doneBtn.addEventListener('click', function () { setOpen(false); });
  if (modal) modal.addEventListener('click', function (e) { if (e.target === modal) setOpen(false); });
  document.addEventListener('keydown', function (e) { if (open && e.key === 'Escape') setOpen(false); });

  /* 手动改经纬度时，选点地图标记跟随 */
  var syncTimer = null;
  [latIn, lngIn].forEach(function (inp) {
    inp.addEventListener('input', function () {
      if (suppressCoordSync) return;
      clearTimeout(syncTimer);
      syncTimer = setTimeout(function () {
        var c = currentGcj();
        if (c && open) moveMarker(c, true);
      }, 400);
    });
  });
})();
