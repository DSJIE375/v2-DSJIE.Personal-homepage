/* ===== DSJIE v154.2 — hash 路由 + 键盘方向键导航 ===== */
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
    var deskMode = window.matchMedia && window.matchMedia('(min-width:768px)').matches;
    var host = deskMode ? deskScroll : mobScroll;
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
    else if(ae.classList.contains('mitem')) list = document.querySelectorAll('.mitem');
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

/* ===== v186 热力图交互：悬停浮层 + 点选读数 + 拖拽横向平移 =====
   修复：以前每 2 秒轮询 align()、鼠标一动也对齐，用户拖到 3 月松手就被拉回本月。
   现在只在新插入热力图时自动对齐一次；用户一旦拖过/滚过，就再也不自动拉回，
   直到换月或整块重绘。桌面支持按住拖动平移（配合 app.js 的滚轮横向滚动）。 */
(function(){
  var tip=document.createElement("div");
  tip.className="hm-tip";
  document.body.appendChild(tip);

  function monthKey(){
    var d=new Date();
    return d.getFullYear()+"-"+("0"+(d.getMonth()+1)).slice(-2);
  }

  /* 把格子区滚到本月；只有“没被用户动过”才执行 */
  function alignGrid(g, force){
    var s=g.closest(".hm-scroll");
    if(!s) return;
    var month=monthKey();
    if(!force && g.__hmUserMoved) return;
    if(g.__hmAlignedMonth===month && !force){
      /* 已经对齐过本月：仅在明显偏移（比如容器尺寸变化）时微调 */
      if(Math.abs(s.scrollLeft-(g.__hmTarget||0))<4) return;
    }
    var key=month+"-01";
    var c=g.querySelector("[data-d='"+key+"']");
    var mx=s.scrollWidth-s.clientWidth;
    if(mx<=0) return;
    var t;
    if(c){
      var cr=c.getBoundingClientRect();
      var sr=s.getBoundingClientRect();
      if(cr.width===0||sr.width===0) return;
      t=cr.left-sr.left+s.scrollLeft-s.clientLeft;
    }else{
      var w=g.closest(".hm-wrap");
      var m=w?w.querySelector(".hm-months [data-month='"+month+"']"):null;
      t=m?m.offsetLeft:mx;
    }
    if(t<0) t=0;
    if(t>mx) t=mx;
    if(Math.abs(s.scrollLeft-t)<4){ g.__hmAlignedMonth=month; g.__hmTarget=t; return; }
    var prev=g.__programmatic;
    g.__programmatic=true;
    s.scrollLeft=t;
    g.__hmAlignedMonth=month;
    g.__hmTarget=t;
    setTimeout(function(){ g.__programmatic=false; },0);
  }

  function seen(g){
    if(g.__hmBound) return;
    g.__hmBound=true;
    var s=g.closest(".hm-scroll");
    if(!s) return;
    /* 用户滚轮 / 触摸 / 拖动 / 滚动条：都算“用户动过” */
    ["wheel","touchstart","touchmove"].forEach(function(ev){
      s.addEventListener(ev,function(){ g.__hmUserMoved=true; },{passive:true});
    });
    s.addEventListener("scroll",function(){
      if(g.__programmatic) return;
      g.__hmUserMoved=true;
    },{passive:true});
    /* 桌面拖拽平移 */
    var drag=null;
    s.addEventListener("pointerdown",function(e){
      if(e.pointerType==="touch") return;              /* 触屏用原生惯性滚动 */
      drag={x:e.clientX,left:s.scrollLeft,moved:false};
      s.style.userSelect='none';
      g.__hmUserMoved=true;
      if(s.setPointerCapture){ try{ s.setPointerCapture(e.pointerId); }catch(err){} }
    });
    s.addEventListener("pointermove",function(e){
      if(!drag) return;
      var dx=e.clientX-drag.x;
      if(Math.abs(dx)>4) drag.moved=true;
      if(drag.moved){ s.scrollLeft=drag.left-dx; if(e.cancelable)e.preventDefault(); }
    });
    var endDrag=function(){ if(drag&&drag.moved) g.__hmUserMoved=true; drag=null; s.style.userSelect=''; };
    s.addEventListener("pointerup",endDrag);
    s.addEventListener("pointercancel",endDrag);
    s.addEventListener("pointerleave",endDrag);
  }

  function fmt(el){
    var d=el.getAttribute("data-d")||"";
    var n=el.getAttribute("data-n")||"0";
    var dt=new Date(d+"T00:00:00");
    var wk="日一二三四五六".charAt(dt.getDay());
    return d.slice(5)+" 周"+wk+" · "+n+" 次";
  }
  function cellOf(t){
    if(!t||t.nodeType!==1||!t.closest) return null;
    if(!t.closest(".hm-grid")) return null;
    return t.getAttribute("data-d")!==null?t:null;
  }
  function readOf(cell){
    var w=cell.closest(".hm-wrap");
    return w?w.querySelector(".hm-read"):null;
  }

  /* 悬停跟手浮层 —— 不再顺带触发对齐 */
  document.addEventListener("mousemove",function(e){
    if(window.__hmTipHold) return;            /* 点选后的 1.5 秒里固定显示，不跟着鼠标跑 */
    var t=cellOf(e.target);
    if(!t){
      if(tip.classList.contains("on")) tip.classList.remove("on");
      return;
    }
    tip.textContent=fmt(t);
    tip.style.left=e.clientX+"px";
    tip.style.top=e.clientY+"px";
    tip.classList.add("on");
  });

  /* 点选显示数值，气泡 1.5 秒后收起 */
  document.addEventListener("click",function(e){
    var t=cellOf(e.target);
    if(!t){
      if(e.target&&e.target.nodeType===1&&e.target.closest&&e.target.closest(".hm-grid")){
        tip.classList.remove("on");
        var g0=e.target.closest(".hm-grid");
        var w0=g0.closest(".hm-wrap");
        var rd0=w0?w0.querySelector(".hm-read"):null;
        if(rd0) rd0.textContent="";
      }
      return;
    }
    var txt=fmt(t);
    var rd=readOf(t);
    if(rd) rd.textContent=txt;
    var r=t.getBoundingClientRect();
    tip.textContent=txt;
    tip.style.left=(r.left+r.width/2)+"px";
    tip.style.top=r.top+"px";
    tip.classList.add("on");
    window.__hmTipHold=true;
    clearTimeout(window.__hmTipT);
    window.__hmTipT=setTimeout(function(){ window.__hmTipHold=false; tip.classList.remove("on"); },1500);
  });

  /* 指针离开窗口时收起浮层 */
  window.addEventListener("mouseout",function(e){
    if(!e.relatedTarget){ window.__hmTipHold=false; tip.classList.remove("on"); }
  });

  /* 新插入的热力图：绑定交互 + 自动对齐本月（每块只自动对齐一次） */
  function scan(){
    var grids=document.querySelectorAll(".hm-grid");
    for(var i=0;i<grids.length;i++){
      seen(grids[i]);
      alignGrid(grids[i], false);
    }
  }
  scan();
  if(window.MutationObserver){
    var mo=new MutationObserver(function(){ scan(); });
    mo.observe(document.body,{childList:true,subtree:true});
  }
  window.addEventListener("pageshow",function(){ setTimeout(scan,100); });
  window.addEventListener("resize",function(){ setTimeout(scan,150); });
  window.addEventListener("load",function(){ setTimeout(scan,120); });
  var _ht=[250,700,1500,3000];
  for(var _hn=0;_hn<_ht.length;_hn++){
    (function(ms){setTimeout(scan,ms);})(_ht[_hn]);
  }
})();
