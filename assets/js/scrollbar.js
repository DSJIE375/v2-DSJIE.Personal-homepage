/* gbar: 前后台通用滚动进度条（框架共享文件）。
   规则：前后台共用本文件，禁止在 app.js / 后台内联里再写一份。
   机制：为可见的滚动容器(.scroll)在父级自愈创建 .gbar，
   用容器 offsetLeft/offsetTop/offsetWidth 定位（内容区顶边贴合），
   父级无定位时自动补 position:relative；随滚动实时推进、无滚动量则隐藏。 */
function gScrollEls(){
  /* 后台（body.apage）任何宽度都只滚 .scroll，手机端 side/nav 是顶部结构、
     .winbody 本身不滚，不能套前台手机端的 .winbody 判定 */
  if (document.body && document.body.classList.contains("apage")) {
    return document.querySelectorAll(".scroll");
  }
  /* 前台手机端滚动容器是 .winbody（hero+内容一起滚）；桌面仍是 .scroll */
  var wb = document.querySelector(".winbody > .side") ? document.querySelector(".winbody") : null;
  if (wb && window.matchMedia && window.matchMedia("(max-width:767px)").matches) return [wb];
  return document.querySelectorAll(".scroll");
}
function gupNow(){
  var gs = gScrollEls();
  /* 跨断点残留的旧进度条清掉，避免两条叠着 */
  var stale = (gs[0] && gs[0].classList.contains("winbody"))
    ? document.querySelectorAll(".content > .gbar")
    : document.querySelectorAll(".window > .gbar");
  for (var q = 0; q < stale.length; q++) stale[q].parentNode.removeChild(stale[q]);
  for (var i = 0; i < gs.length; i++) {
    var el = gs[i];
    if (el.clientWidth < 1) { continue; }          // 隐藏容器不建条不更新
    var box = el.parentNode;
    if (box == null) { continue; }
    var gb = null;
    var cs = box.children;
    for (var j = 0; j < cs.length; j++) {
      if (cs[j].classList && cs[j].classList.contains("gbar")) { gb = cs[j]; break; }
    }
    if (gb == null) {                               // 自愈创建（后台若已内置同名条则复用）
      gb = document.createElement("div");
      gb.className = "gbar";
      gb.innerHTML = "<i></i>";
      box.insertBefore(gb, el);
    }
    var st = window.getComputedStyle(box);
    if (st && st.position === "static") { box.style.position = "relative"; }
    gb.style.left = el.offsetLeft + "px";
    gb.style.top = el.offsetTop + "px";
    gb.style.width = el.offsetWidth + "px";
    var m = el.scrollHeight - el.clientHeight;
    var w = (m > 0) ? Math.min(100, Math.max(0, el.scrollTop / m * 100)) : 0;
    var bi = gb.querySelector("i");
    /* 进度填充走 transform:scaleX，不改 width，避免滚动时逐帧布局 */
    if (bi) { bi.style.transform = "scaleX(" + (w / 100) + ")"; }
    gb.classList.toggle("on", w > 0);
  }
}
/* 滚动事件高频触发：合并到每帧最多算一次，避免逐事件读布局+写样式造成卡顿 */
var __gupQueued = false;
function gup(){
  if (__gupQueued) return;
  __gupQueued = true;
  (window.requestAnimationFrame || function(fn){ return setTimeout(fn, 16); })(function(){
    __gupQueued = false;
    gupNow();
  });
}
(function(){
  /* .winbody 与 .scroll 都绑上（各自只绑一次）：跨断点（旋转/缩放窗口）后
     滚动容器会换人，若只绑初始那个，换过去的容器滚动时进度条就不动了；
     gup() 内部按当前断点决定画哪条并清掉另一条的残留。 */
  function bind(el){
    if (!el || el.__gbarBound) return;
    el.__gbarBound = true;
    el.addEventListener("scroll", gup, {passive:true});
  }
  bind(document.querySelector(".winbody"));
  var all = document.querySelectorAll(".scroll");
  for (var k = 0; k < all.length; k++) bind(all[k]);
  /* 导航列滚动条：平时透明（CSS），用户正在滚动导航时加 .nav-scrolling
     淡淡显形，停下 700ms 后移除、靠 CSS transition 淡出；hover 显形
     纯 CSS。前后台共用本文件，行为统一。
     只认用户主动操作（滚轮/触摸/按下/按键）触发的滚动：页面打开或
     切板块时程序把选中项滚入可见区，不该让滚动条闪一下。触摸惯性
     滚动期间靠「已显形则续期」保持显示，直到真正停下。 */
  var navEls = document.querySelectorAll(".navcol > .navitems, .navcol .fav-list");
  for (var n = 0; n < navEls.length; n++) {
    (function(el){
      var intentUntil = 0, hideTimer = 0;
      function intent(){ intentUntil = Date.now() + 1500; }
      el.addEventListener("wheel", intent, {passive:true});
      el.addEventListener("touchstart", intent, {passive:true});
      el.addEventListener("touchmove", intent, {passive:true});
      /* 点击导航按钮不算滚动意图：点完程序把选中项滚入可见区，
         若把 pointerdown 记为意图，那次自动滚动会被误判成用户滚动而闪条。
         只有按在滚动容器本身（滚动条区域，target===el）才算。 */
      el.addEventListener("pointerdown", function(e){ if (e.target === el) intent(); }, {passive:true});
      /* 键盘只认滚动键，Enter/空格激活按钮同样不算 */
      el.addEventListener("keydown", function(e){
        if (e.key === "ArrowUp" || e.key === "ArrowDown" || e.key === "PageUp" || e.key === "PageDown" || e.key === "Home" || e.key === "End") intent();
      });
      el.addEventListener("scroll", function(){
        if (Date.now() > intentUntil && !el.classList.contains("nav-scrolling")) return;
        intent();
        el.classList.add("nav-scrolling");
        window.clearTimeout(hideTimer);
        hideTimer = window.setTimeout(function(){
          el.classList.remove("nav-scrolling");
        }, 700);
      }, {passive:true});
    })(navEls[n]);
  }
  /* 全站滚动条显形（与导航列同款，推广到所有滚动区）：
     CSS 负责悬停显形；这里负责「正在滚动」——用户主动滚动时给实际滚动的
     容器加 .dsj-scrolling，停下 700ms 后移除、靠 CSS transition 淡出。
     只认用户意图（滚轮/触摸/拖滚动条/滚动键），程序自动滚动（切板块回顶、
     选中项滚入可见区）不闪条；惯性滚动靠「已显形则续期」保持显示。
     scroll 事件不冒泡，用捕获阶段在 document 上统一收，弹窗内滚、后台表格、
     文本框、整页滚动（target 为 document，落到 <html>）都覆盖。
     手机端 CSS 不启用隐藏逻辑，本类名加了也无视觉变化，保持原样。 */
  document.documentElement.classList.add("dsj-js");
  var __dsjIntentUntil = 0;
  var __dsjTimers = (typeof WeakMap !== "undefined") ? new WeakMap() : null;
  function dsjIntent(){ __dsjIntentUntil = Date.now() + 1500; }
  document.addEventListener("wheel", dsjIntent, {capture:true, passive:true});
  document.addEventListener("touchstart", dsjIntent, {capture:true, passive:true});
  document.addEventListener("touchmove", dsjIntent, {capture:true, passive:true});
  /* 拖滚动条：按下点落在元素滚动条区域（超出 clientWidth/clientHeight）才算意图，
     普通点击按钮不算，避免点击后程序滚动误闪 */
  document.addEventListener("pointerdown", function(e){
    var t = e.target;
    if (t && t.nodeType === 1 && typeof e.offsetX === "number" &&
        (e.offsetX > t.clientWidth || e.offsetY > t.clientHeight)) dsjIntent();
    if (e.clientX >= window.innerWidth - 8) dsjIntent();   // 整页滚动条在视口右缘
  }, {capture:true, passive:true});
  document.addEventListener("keydown", function(e){
    if (e.key === "ArrowUp" || e.key === "ArrowDown" || e.key === "ArrowLeft" ||
        e.key === "ArrowRight" || e.key === "PageUp" || e.key === "PageDown" ||
        e.key === "Home" || e.key === "End" || e.key === " ") dsjIntent();
  }, {capture:true, passive:true});
  document.addEventListener("scroll", function(e){
    var el = (e.target === document) ? document.documentElement : e.target;
    if (!el || el.nodeType !== 1 || !el.classList) return;
    if (Date.now() > __dsjIntentUntil && !el.classList.contains("dsj-scrolling")) return;
    dsjIntent();
    el.classList.add("dsj-scrolling");
    if (__dsjTimers) {
      window.clearTimeout(__dsjTimers.get(el));
      __dsjTimers.set(el, window.setTimeout(function(){
        el.classList.remove("dsj-scrolling");
      }, 700));
    }
  }, {capture:true, passive:true});
  /* 整页滚动条：鼠标贴近视口右缘时显形，移开淡出（桌面才有意义） */
  if (window.matchMedia && window.matchMedia("(hover:hover) and (pointer:fine)").matches) {
    var __dsjEdgeQueued = false;
    document.addEventListener("mousemove", function(e){
      if (__dsjEdgeQueued) return;
      __dsjEdgeQueued = true;
      (window.requestAnimationFrame || function(fn){ return setTimeout(fn, 16); })(function(){
        __dsjEdgeQueued = false;
        document.documentElement.classList.toggle("dsj-edge", e.clientX >= window.innerWidth - 28);
      });
    }, {passive:true});
    document.addEventListener("mouseleave", function(){
      document.documentElement.classList.remove("dsj-edge");
    });
  }
  window.addEventListener("resize", gup);
  window.addEventListener("orientationchange", gup);
  gup();
  window.setTimeout(gup, 400);                      // 字体/布局稳定后重算
})();
