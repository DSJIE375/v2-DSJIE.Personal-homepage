/* 背景图自动更换（装修中心「自动更换背景」开启时）：
   背景图链接若是随机图接口，每次请求返回一张新图；这里定时给链接
   加时间戳重新请求，预加载成功后淡入切换（走「背景切换」动画设置），
   加载失败跳过、等下一轮。页面切到后台暂停计时，回来继续。
   关闭时不运行，背景仍在刷新页面时更换。装修预览里不运行，避免干扰预览联动。 */
(function () {
  'use strict';
  var ui = window.__UI || {};
  if (String(ui.bg_auto) !== '1') return;
  var base = String(ui.bg_image || '').trim();
  if (!base || /[\u0000-\u001f'"\\]/.test(base)) return;
  if (/[?&]preview=/.test(location.search)) return;
  if (!document.getElementById('siteBgCss')) return;
  var interval = Math.max(10, Math.min(600, parseInt(ui.bg_auto_interval, 10) || 30)) * 1000;

  var layer = null, commitStyle = null, timer = null;
  var remain = interval, startedAt = 0, busy = false;

  function fadeMs() {
    var root = document.documentElement;
    if (root.getAttribute('data-anim-bg') === 'none') return 0;
    if (root.getAttribute('data-motion') === 'off') return 0;
    if (window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches) return 0;
    return 600;
  }
  function freshUrl() {
    var hash = '', u = base, i = u.indexOf('#');
    if (i >= 0) { hash = u.slice(i); u = u.slice(0, i); }
    return u + (u.indexOf('?') >= 0 ? '&' : '?') + '_dsj=' + Date.now() + hash;
  }
  function ensureLayer() {
    if (layer) return layer;
    layer = document.createElement('div');
    layer.setAttribute('aria-hidden', 'true');
    layer.style.cssText = 'position:fixed;inset:0;z-index:-2;pointer-events:none;' +
      'background-position:50% var(--img-focus-y,32%);background-size:cover;background-repeat:no-repeat;opacity:0;';
    document.body.appendChild(layer);
    return layer;
  }
  function commit(url) {
    if (!commitStyle) {
      commitStyle = document.createElement('style');
      commitStyle.id = 'dsjBgRotateCss';
      document.head.appendChild(commitStyle);
    }
    commitStyle.textContent = 'body::before{background-image:url("' +
      url.replace(/\\/g, '\\\\').replace(/"/g, '\\"') + '")!important;}';
  }
  function swap(url) {
    var ms = fadeMs(), el = ensureLayer();
    el.style.transition = ms ? 'opacity ' + ms + 'ms ease' : 'none';
    el.style.backgroundImage = 'url("' + url.replace(/\\/g, '\\\\').replace(/"/g, '\\"') + '")';
    // 强制回流后淡入，避免与上一次复位合并成一帧
    void el.offsetWidth;
    el.style.opacity = '1';
    setTimeout(function () {
      commit(url);            // 底层换成新图
      el.style.transition = 'none';
      el.style.opacity = '0'; // 与底层同图，复位无闪烁
      busy = false;
      schedule(interval);
    }, ms + 30);
  }
  function tick() {
    timer = null;
    if (busy) { schedule(interval); return; }
    busy = true;
    var url = freshUrl(), img = new Image();
    img.onload = function () { swap(url); };
    img.onerror = function () { busy = false; schedule(interval); };
    img.src = url;
  }
  function schedule(ms) {
    clearTimeout(timer);
    remain = ms; startedAt = Date.now();
    if (!document.hidden) timer = setTimeout(tick, ms);
  }
  document.addEventListener('visibilitychange', function () {
    if (document.hidden) {
      if (timer) { remain = Math.max(0, remain - (Date.now() - startedAt)); clearTimeout(timer); timer = null; }
    } else if (!timer && !busy) {
      schedule(remain);
    }
  });
  schedule(interval);
})();
