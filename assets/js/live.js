/* ===== DSJIE v154.4 → v154.5 — 实时更新：WS 广播 → 立即走站点原生无感补丁管线 ===== */
(function () {
  if (window.__dsjieLive) return; window.__dsjieLive = 1;

  var prim = (location.protocol === 'https:' ? 'wss://' : 'ws://') + location.host + '/live-ws';
  var fb   = 'ws://' + location.hostname + ':8787';
  var tries = 0, useFb = false, ws = null;

  /* 滚动位置保持：窗口 + 实际滚动容器（手机 .winbody / 桌面 .scroll，整页刷新兜底用） */
  function scrollEl() {
    var wb = document.querySelector('.winbody > .side') ? document.querySelector('.winbody') : null;
    if (wb && window.matchMedia && window.matchMedia('(max-width:767px)').matches) return wb;
    return document.querySelector('.scroll');
  }
  function saveY() {
    try {
      sessionStorage.setItem('liveYW', String(scrollY || 0));
      var d = scrollEl();   if (d) sessionStorage.setItem('liveYD', String(d.scrollTop || 0));
    } catch (e) {}
  }
  function restoreY() {
    try {
      var v;
      v = sessionStorage.getItem('liveYW'); if (v !== null) { scrollTo(0, +v); sessionStorage.removeItem('liveYW'); }
      v = sessionStorage.getItem('liveYD'); var d = scrollEl();
      if (v !== null && d) { d.scrollTop = +v; sessionStorage.removeItem('liveYD'); }
    } catch (e) {}
  }
  restoreY(); setTimeout(restoreY, 80); setTimeout(restoreY, 300);   // 覆盖 app.js 首帧渲染时序

  /* 收到变更广播：优先调用站点原生 checkContentUpdates（applyContentUpdate 原地补丁 = 无感），
     站点设置类变更它内部自己会整页刷新；拿不到钩子才退回手动刷新 */
  function kick() {
    if (typeof window.checkContentUpdates === 'function') {
      window.__dsjieForce = 1;                     // 越过"WS 在线跳过轮询"的守卫，强制检查这一次
      try { window.checkContentUpdates(); } finally { window.__dsjieForce = 0; }
    } else {
      saveY(); location.reload();
    }
  }

  function connect() {
    try { ws = new WebSocket(useFb ? fb : prim); } catch (e) { fail(); return; }
    ws.onopen = function () { tries = 0; window.__dsjieLiveWs = 1; };   // 通知 app.js：轮询让位
    ws.onmessage = function (ev) {
      var m = null; try { m = JSON.parse(ev.data); } catch (e) { return; }
      if (!m || m.t !== 'reload') return;
      kick();
    };
    ws.onclose = function () { fail(); };
    ws.onerror = function () { try { ws.close(); } catch (e) {} };
  }
  function fail() {
    window.__dsjieLiveWs = 0;                       // WS 不在线：app.js 恢复 15 秒轮询兜底
    tries++;
    // 未部署 WS 服务（宝塔默认环境）时不要无限重连刷错误日志：
    // 最多试 4 次就停，内容更新靠 15 秒轮询兜底，功能不受影响。
    if (tries >= 4) return;
    if (tries % 2 === 1) useFb = !useFb;            // 连续失败时在主通道/备用端口间交替
    setTimeout(connect, Math.min(30000, 2000 + tries * 4000));
  }
  connect();
})();
