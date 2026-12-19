/* ===== 热力图交互：悬停浮层 + 点选读数（整年一屏，不横滑） =====
   格子按容器宽自适应，手机上只有约 6px，手指很难正中格子：
   点在格子间隙/未来空格上时，按坐标就近找最近的可点格子，等于放大触摸热区。 */
(function(){
  var tip=document.createElement("div");
  tip.className="hm-tip";
  document.body.appendChild(tip);

  function fmt(el){
    var d=el.getAttribute("data-d")||"";
    var n=el.getAttribute("data-n")||"0";
    var dt=new Date(d+"T00:00:00");
    var wk="日一二三四五六".charAt(dt.getDay());
    /* 完整日期：跨年/截图时也看得懂是哪天（i18n 模板见 inc/i18n.php patterns） */
    return d+" 周"+wk+" · "+n+" 次访问";
  }

  /* 由坐标找格子：先按列/行算出落点格，落点不可点（跨年/未来空格）
     就向外逐圈找最近的可点格；点在网格外返回 null */
  function cellAt(grid,x,y){
    var r=grid.getBoundingClientRect();
    if(x<r.left||x>r.right||y<r.top||y>r.bottom) return null;
    var cells=grid.children;
    var cols=Math.max(1,Math.round(cells.length/7));
    var col=Math.min(cols-1,Math.max(0,Math.floor((x-r.left)/r.width*cols)));
    var row=Math.min(6,Math.max(0,Math.floor((y-r.top)/r.height*7)));
    for(var rad=0;rad<cols;rad++){
      var best=null,bestD=1e9;
      for(var dc=-rad;dc<=rad;dc++){
        for(var dr=-rad;dr<=rad;dr++){
          if(Math.max(Math.abs(dc),Math.abs(dr))!==rad) continue;
          var c=col+dc,w=row+dr;
          if(c<0||c>=cols||w<0||w>6) continue;
          var el=cells[c*7+w];
          if(!el||el.getAttribute("data-d")===null) continue;
          var d=dc*dc+dr*dr;
          if(d<bestD){ bestD=d; best=el; }
        }
      }
      if(best) return best;
    }
    return null;
  }
  function cellOfEvent(e){
    var t=e.target;
    if(!t||t.nodeType!==1||!t.closest) return null;
    var grid=t.closest(".hm-grid");
    if(!grid) return null;
    if(t.getAttribute&&t.getAttribute("data-d")!==null) return t;
    return cellAt(grid,e.clientX,e.clientY);
  }
  function readOf(cell){
    var w=cell.closest(".hm-wrap");
    return w?w.querySelector(".hm-read"):null;
  }

  /* 显示浮层：锚点在格子/光标处，浮层默认居中在锚点上方（CSS translate(-50%,-135%)）。
     中心点同时钳进视口和热力图卡片（.hm-wrap）边界：桌面卡片不在视口边缘，
     只钳视口时最右列提示框仍会探出卡片右界。卡片比提示框窄时退回钳视口。
     锚点太靠上、上方放不下时翻到锚点下方（.below）。 */
  function showTip(text,x,y,cell){
    tip.textContent=text;
    var w=tip.offsetWidth,h=tip.offsetHeight;
    var vw=document.documentElement.clientWidth||window.innerWidth;
    var half=w/2,margin=8;
    var lo=half+margin,hi=vw-half-margin;
    var wrap=cell&&cell.closest?cell.closest(".hm-wrap"):null;
    if(wrap){
      var wr=wrap.getBoundingClientRect();
      if(wr.width>w+margin*2){ lo=Math.max(lo,wr.left+half+margin); hi=Math.min(hi,wr.right-half-margin); }
    }
    var cx=(hi>=lo)?Math.max(lo,Math.min(hi,x)):vw/2;
    tip.classList.toggle("below",y-h*1.35<margin);
    tip.style.left=cx+"px";
    tip.style.top=y+"px";
    tip.classList.add("on");
  }

  /* 点选状态：选中格子 + 它所在卡片的读数行（读数行默认文案选中前先存下，取消时原样恢复） */
  var selected=null,selectedRead=null,readDefault="";

  /* 取消点选：收气泡、去选中圈、读数行恢复默认。
     点热力图外任意处 / 滚动 / 切板块 / 再点同一格都走这里，
     不然手机上点完格子选中圈和日期行会一直留着，点哪都消不掉。 */
  function clearSelection(){
    clearTimeout(window.__hmTipT);
    window.__hmTipHold=false;
    tip.classList.remove("on");
    tip.classList.remove("below");
    if(selected) selected.classList.remove("hm-sel");
    selected=null;
    if(selectedRead) selectedRead.textContent=readDefault||"点一个格子看那天的访问次数";
    selectedRead=null;
    readDefault="";
    /* 兜底清掉其他热力图（关于/回顾各一张）可能残留的选中圈 */
    var stray=document.querySelectorAll(".hm-grid .hm-sel");
    for(var i=0;i<stray.length;i++) stray[i].classList.remove("hm-sel");
  }

  /* 悬停跟手浮层（桌面行为不变） */
  document.addEventListener("mousemove",function(e){
    if(window.__hmTipHold) return;            /* 点选后的 1.5 秒里固定显示，不跟着鼠标跑 */
    var t=cellOfEvent(e);
    if(!t){
      if(tip.classList.contains("on")) tip.classList.remove("on");
      return;
    }
    showTip(fmt(t),e.clientX,e.clientY,t);
  });

  /* 点选/点按显示数值：下方读数行常驻（手机没有悬停，靠它看清），
     气泡 1.5 秒后收起，选中格子留描边。
     用捕获阶段监听：点到带 stopPropagation 的按钮/导航也照样能取消，不被吞掉。 */
  document.addEventListener("click",function(e){
    var t=cellOfEvent(e);
    if(!t){ clearSelection(); return; }       /* 点热力图外任意处：取消 */
    if(t===selected){ clearSelection(); return; } /* 再点同一格：取消 */
    clearSelection();                          /* 换格子：先清旧选中/旧读数行 */
    var txt=fmt(t);
    var rd=readOf(t);
    if(rd){
      readDefault=rd.textContent;
      selectedRead=rd;
      rd.textContent=txt;
    }
    selected=t;
    t.classList.add("hm-sel");
    var r=t.getBoundingClientRect();
    showTip(txt,r.left+r.width/2,r.top,t);
    window.__hmTipHold=true;
    clearTimeout(window.__hmTipT);
    window.__hmTipT=setTimeout(function(){ window.__hmTipHold=false; tip.classList.remove("on"); },1500);
  },true);

  /* 滚动即取消：气泡是 fixed 定位，滚动后位置就对不上格子了；
     捕获阶段监听，内层滚动容器（主内容区）滚也算。 */
  document.addEventListener("scroll",function(){
    if(selected||tip.classList.contains("on")) clearSelection();
  },{capture:true,passive:true});

  /* 切板块即取消：板块切换会改 <html data-section>（含滑到底自动切、点导航切），
     锚点直达走 hashchange；两条都盯，气泡不会飘到新板块上。 */
  window.addEventListener("hashchange",clearSelection);
  if(window.MutationObserver){
    new MutationObserver(clearSelection).observe(document.documentElement,{attributes:true,attributeFilter:["data-section"]});
  }

  /* 指针离开窗口时收起浮层 */
  window.addEventListener("mouseout",function(e){
    if(!e.relatedTarget){ window.__hmTipHold=false; tip.classList.remove("on"); }
  });
})();
