/* DSJIE 导航（navigation）：hash 路由 + 键盘方向键切换板块（原 patch.js 前半） */
(function(){
  function idxFromHash(){
    var h = (location.hash || '').replace(/^#/, '').toLowerCase();
    if(!h) return -1;
    try { h = decodeURIComponent(h); } catch(e) { /* 原样匹配 */ }
    for(var i = 0; i < SECTIONS.length; i++){
      if((SECTIONS[i].id || '').toLowerCase() === h) return i;
    }
    return -1;
  }
  function markSectionId(){
    var id = SECTIONS[cur] && SECTIONS[cur].id;
    if(!id) return;
    var host = mainScroll;
    var el = host ? host.querySelector('.sect') : null;
    if(el) el.id = id;
  }
  function syncHash(){
    var id = SECTIONS[cur] && SECTIONS[cur].id;
    /* 用 replaceState 不用 pushState：切板块不往浏览器历史里塞记录，
       返回键还是回上一页，不会被一串板块切换堵住；URL 里的 #板块 照样可复制分享 */
    if(id && history.replaceState && location.hash !== '#' + id){
      history.replaceState(null, '', '#' + id);
    }
  }
  /* 导航选中态对齐当前板块（runtime.js 在 DOMContentLoaded 才重排 data-i，
     首屏按 hash 定位时按钮索引可能还是旧的，这里补一次对齐） */
  function syncNavActive(){
    document.querySelectorAll('.navbtn').forEach(function(b){
      var active = !b.hidden && b.style.display !== 'none'
        && parseInt(b.getAttribute('data-i'), 10) === cur;
      b.classList.toggle('on', active);
      if(active) b.setAttribute('aria-current', 'page');
      else b.removeAttribute('aria-current');
    });
    if(typeof navPos === 'function') navPos();
    if(typeof gup === 'function') gup();
  }
  /* 包装 render：切换后同步 URL hash + 给当前分区挂 id（锚点可分享、刷新不丢位置） */
  var _render = render;
  render = function(i, forceTop){
    _render(i, forceTop);
    markSectionId();
    syncHash();
  };
  /* 按 hash 定位板块。关键一步是先立刻退出开场两栏态：
     开场态下内容区透明且不可点（components.css .window.intro .content），
     只 render 不退出的话板块切过去了也看不见，表现就是「刷新没回到对应板块」。 */
  function goToHash(){
    var i = idxFromHash();
    if(i < 0) return false;
    if(window.dsjieIntroExitInstant) window.dsjieIntroExitInstant();
    else if(window.dsjieIntroExit) window.dsjieIntroExit();
    if(i !== cur) render(i, true);
    else {
      markSectionId(); syncHash();
      /* 已在该板块时点锚点也要回标题处，不停在上次滚到的位置 */
      if(mainScroll) mainScroll.scrollTop = 0;
      if(typeof winBody !== 'undefined' && winBody) winBody.scrollTop = 0;
    }
    syncNavActive();
    return true;
  }
  /* 直接带 #锚点 打开/刷新：home.js 首屏已按 hash 渲染对应板块（不闪关于），
     这里负责退出开场 + 对齐选中态；hash 无效（板块被隐藏/写错）→ 回默认板块，
     并把 URL 里的无效锚点换成默认板块的，免得复制出去还是错的。
     没带 hash 时什么都不动，保留原来的开场。 */
  if(location.hash){
    if(!goToHash()){
      if(window.dsjieIntroExitInstant) window.dsjieIntroExitInstant();
      if(cur !== 0) render(0); else { markSectionId(); syncHash(); }
      syncNavActive();
    }
  } else {
    markSectionId();
  }
  if(document.readyState === 'loading'){
    document.addEventListener('DOMContentLoaded', syncNavActive);
  }
  window.addEventListener('hashchange', function(){
    /* 只认板块锚点：#dsjieMain（跳到主要内容）等页内锚点不触发切板块 */
    goToHash();
  });
  /* 浏览器返回（bfcache 恢复）：过渡可能卡在中间帧、内容空白/导航塌缩，
     按当前 hash 重新渲染对应板块并清掉残留过渡类 */
  window.addEventListener('pageshow', function(e){
    if(!e.persisted) return;
    document.querySelectorAll('.sec-in').forEach(function(el){ el.classList.remove('sec-in'); });
    var i = idxFromHash();
    if(i > 0 && window.dsjieIntroExitInstant) window.dsjieIntroExitInstant();
    render(i >= 0 ? i : cur);
    if(typeof navPos === 'function') navPos();
    if(typeof gup === 'function') gup();
  });
  /* 键盘：焦点在导航/进度点上时方向键切换分区（不抢内容区滚动） */
  document.addEventListener('keydown', function(e){
    var t = e.target;
    if(t && t.closest && t.closest('input,textarea,select,[contenteditable="true"]')) return;
    if(window.__dsjieTourOn) return;
    if(typeof lb !== 'undefined' && lb && lb.classList.contains('on')) return;
    if(typeof eReader !== 'undefined' && eReader && eReader.classList.contains('on')) return;
    var k = e.key;
    if(k !== 'ArrowDown' && k !== 'ArrowUp' && k !== 'ArrowLeft' && k !== 'ArrowRight') return;
    var ae = document.activeElement;
    if(!ae || !ae.classList) return;
    var list = null;
    if(ae.classList.contains('navbtn')) list = document.querySelectorAll('.navbtn');
    else if(ae.classList.contains('pd')) list = document.querySelectorAll('.prog .pd');
    if(!list) return;
    var pos = Array.prototype.indexOf.call(list, ae);
    if(pos < 0) return;
    e.preventDefault();
    var fwd = (k === 'ArrowDown' || k === 'ArrowRight');
    var np = pos + (fwd ? 1 : -1);
    if(np < 0 || np >= list.length) return;
    list[np].focus();
    var tgt = parseInt(list[np].getAttribute('data-i'), 10);
    if(!isNaN(tgt)){
      if(window.dsjieIntroExit) window.dsjieIntroExit();
      render(tgt);
    }
  });
})();

