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

  /* 悬停跟手浮层 */
  document.addEventListener("mousemove",function(e){
    if(window.__hmTipHold) return;            /* 点选后的 1.5 秒里固定显示，不跟着鼠标跑 */
    var t=cellOfEvent(e);
    if(!t){
      if(tip.classList.contains("on")) tip.classList.remove("on");
      return;
    }
    tip.textContent=fmt(t);
    tip.style.left=e.clientX+"px";
    tip.style.top=e.clientY+"px";
    tip.classList.add("on");
  });

  /* 点选/点按显示数值：下方读数行常驻（手机没有悬停，靠它看清），
     气泡 1.5 秒后收起，选中格子留描边 */
  document.addEventListener("click",function(e){
    var t=cellOfEvent(e);
    if(!t) return;
    var txt=fmt(t);
    var rd=readOf(t);
    if(rd) rd.textContent=txt;
    var grid=t.closest(".hm-grid");
    if(grid){
      var prev=grid.querySelector(".hm-sel");
      if(prev&&prev!==t) prev.classList.remove("hm-sel");
    }
    t.classList.add("hm-sel");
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
})();
