/* 第 N 位访客小提示：首次打开主页时底部小胶囊「您是第 xxx 位访问的访客」，
   同一访客只提示第一次（清空本地记录后会再提示），可关闭、自动消失。
   序号由服务端下发 window.__VISITOR_NO（累计访问计数含本次）。 */
(function () {
  'use strict';
  var n = window.__VISITOR_NO;
  if (!n || typeof n !== 'number' || n < 1) return;
  function T(zh) { return typeof window.__dsjieT === 'function' ? window.__dsjieT(zh) : zh; }
  try {
    /* 沿用旧 key：已有任何值（含旧版日期）都算提示过，不再弹 */
    if (localStorage.getItem('dsjie_visitor_no_day')) return;
    localStorage.setItem('dsjie_visitor_no_day', '1');
  } catch (e) { /* 存不了就照常提示 */ }

  function show() {
    var el = document.createElement('div');
    el.className = 'visitor-no';
    el.setAttribute('role', 'status');
    var text = document.createElement('span');
    text.textContent = T('您是第 {n} 位访问的访客')
      .replace('{n}', n.toLocaleString('zh-CN'));
    var x = document.createElement('button');
    x.type = 'button';
    x.className = 'visitor-no-x';
    x.setAttribute('aria-label', T('关闭'));
    x.textContent = '×';
    el.appendChild(text);
    el.appendChild(x);
    document.body.appendChild(el);
    requestAnimationFrame(function () { el.classList.add('show'); });
    var timer = setTimeout(hide, 6000);
    function hide() {
      clearTimeout(timer);
      el.classList.remove('show');
      setTimeout(function () { el.remove(); }, 300);
    }
    x.addEventListener('click', hide);
  }
  /* 等加载屏过去再提示，别和 loader 抢眼 */
  if (document.readyState === 'complete') setTimeout(show, 900);
  else window.addEventListener('load', function () { setTimeout(show, 900); });
})();
