/* gbar: 前后台通用滚动进度条（框架共享文件）。
   规则：前后台共用本文件，禁止在 app.js / 后台内联里再写一份。
   机制：为每个可见的滚动容器(.scroll/.mscroll)在父级自愈创建 .gbar，
   用容器 offsetLeft/offsetTop/offsetWidth 定位（内容区顶边贴合），
   父级无定位时自动补 position:relative；随滚动实时推进、无滚动量则隐藏。 */
function gup(){
  var gs = document.querySelectorAll(".scroll,.mscroll");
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
    if (bi) { bi.style.width = w + "%"; }
    gb.classList.toggle("on", w > 0);
  }
}
(function(){
  var gs = document.querySelectorAll(".scroll,.mscroll");
  for (var k = 0; k < gs.length; k++) {
    gs[k].addEventListener("scroll", gup, {passive:true});
  }
  window.addEventListener("resize", gup);
  gup();
  window.setTimeout(gup, 400);                      // 字体/布局稳定后重算
})();
