/* DSJIE 导航（navigation）：hash 路由 + 键盘方向键切换板块（原 patch.js 前半） */
(function(){
  function idxFromHash(){
    var h = (location.hash || '').replace(/^#/, '').toLowerCase();
    if(!h) return -1;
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
  /* 包装 render：切换后同步 URL hash + 给当前分区挂 id（锚点可分享、刷新不丢位置） */
  var _render = render;
  render = function(i){
    _render(i);
    markSectionId();
    var id = SECTIONS[cur] && SECTIONS[cur].id;
    if(id && history.replaceState){
      history.replaceState(null, '', '#' + id);
    }
  };
  /* 直接带 #锚点 打开 → 定位到对应分区 */
  var hi = idxFromHash();
  if(hi > 0){ render(hi); } else { markSectionId(); }
  window.addEventListener('hashchange', function(){
    var i = idxFromHash();
    if(i >= 0 && i !== cur) render(i);
  });
  /* 浏览器返回（bfcache 恢复）：过渡可能卡在中间帧、内容空白/导航塌缩，
     按当前 hash 重新渲染对应板块并清掉残留过渡类 */
  window.addEventListener('pageshow', function(e){
    if(!e.persisted) return;
    document.querySelectorAll('.sec-in').forEach(function(el){ el.classList.remove('sec-in'); });
    var i = idxFromHash();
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

