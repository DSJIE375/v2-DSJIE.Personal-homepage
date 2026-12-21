/* DSJIE 首页核心（home）：板块切换 / 留言 / 阅读器 / 灯箱 / 主题切换 / 实时更新。
   一套 DOM：桌面与手机共用 .scroll 与 .side，布局差异全在 assets/css/layout.css。 */
var SECTIONS = window.__SECTIONS || [];
var N = SECTIONS.length;
/* 一套响应式 DOM：桌面/手机共用同一个滚动容器 .scroll（旧 .desk/.mob 双套已合并） */
var mainScroll = document.querySelector('.scroll');
/* 手机端滚动容器是 .winbody（hero 与内容一起滚，见 layout.css ≤767px），
   桌面端仍是 .scroll。凡读/写滚动位置都走 scrollBox()，别写死 mainScroll。 */
var winBody = document.querySelector('.winbody');
var sideEl = document.querySelector('.side');
function isMobileView(){ return !!(window.matchMedia && window.matchMedia('(max-width:767px)').matches); }
function scrollBox(){ return (isMobileView() && winBody) ? winBody : mainScroll; }
var cur = 0, cooling = false;
/* 滚轮切板块状态（逻辑见下方 mainWheel）：累积位移 / 累积方向 / 上一滚轮事件时刻 /
   本轮滚动是否始于内容边缘（null = 待判定）/ 上次滚轮切换时刻 */
var wheelAcc = 0, wheelAccDir = 0, wheelLastAt = 0, wheelGestureFlip = null, wheelFlipAt = 0;
var latestOnlineCount = null;
function applyOnlineCount(){
  if(latestOnlineCount === null) return;
  document.querySelectorAll('[data-online-count]').forEach(function(el){
    el.textContent = String(latestOnlineCount);
  });
}
var analyticsKey = 'dsjie_analytics_visitor';
function getAnalyticsVisitor(){
  var id = '';
  try { id = localStorage.getItem(analyticsKey) || ''; } catch(e) {}
  if (!/^[a-f0-9]{32}$/.test(id)) {
    var bytes = new Uint8Array(16);
    if (window.crypto && window.crypto.getRandomValues) window.crypto.getRandomValues(bytes);
    else for (var i=0;i<bytes.length;i++) bytes[i] = Math.floor(Math.random()*256);
    id = Array.prototype.map.call(bytes,function(b){return b.toString(16).padStart(2,'0');}).join('');
    try { localStorage.setItem(analyticsKey,id); } catch(e) {}
  }
  return id;
}
var analyticsVisitor = getAnalyticsVisitor();
function analyticsTrack(type,label,module){
  if (window.__PREVIEW_MODE__) return;
  try { if (localStorage.getItem('dsjie_optout') === '1') return; } catch(e) {}
  if (document.cookie.indexOf('dsjie_optout=1') >= 0) return;
  var payload = JSON.stringify({action:'event',visitor:analyticsVisitor,type:type,module:module||'site',label:String(label||'').replace(/\s+/g,' ').trim().slice(0,80)});
  if (navigator.sendBeacon && navigator.sendBeacon('analytics.php',new Blob([payload],{type:'application/json'}))) return;
  fetch('analytics.php',{method:'POST',headers:{'Content-Type':'application/json;charset=utf-8'},body:payload,keepalive:true}).catch(function(){});
}
function analyticsHeartbeat(){
  /* 切后台也发心跳（浏览器会放慢定时器，服务端窗口 150 秒兜底），
     否则站长开着后台看时前台标签在后台，在线数恒为 0。预览模式不计。 */
  if (window.__PREVIEW_MODE__ || /[?&]preview=/.test(location.search)) return;
  fetch('analytics.php',{method:'POST',headers:{'Content-Type':'application/json;charset=utf-8'},body:JSON.stringify({action:'heartbeat',visitor:analyticsVisitor}),cache:'no-store'})
    .then(function(r){return r.json();})
    .then(function(data){
      if (!data || !data.ok) return;
      latestOnlineCount = Number(data.online) || 0;
      applyOnlineCount(); if(typeof data.visits==='number'){document.querySelectorAll('[data-visit-total]').forEach(function(el){el.textContent=String(data.visits);});}
    }).catch(function(){});
}
var pageSeen = false;
try { pageSeen = sessionStorage.getItem('dsjie_analytics_page') === '1'; if (!pageSeen) sessionStorage.setItem('dsjie_analytics_page','1'); } catch(e) {}
if (!pageSeen) analyticsTrack('page_view','网站访问','site');
analyticsHeartbeat();
setInterval(analyticsHeartbeat,20000);
document.addEventListener('visibilitychange',function(){ if(document.visibilityState==='visible') analyticsHeartbeat(); });
document.addEventListener('click',function(e){
  var control = e.target && e.target.closest ? e.target.closest('button,a,[role="button"]') : null;
  if (!control || control.closest('.dbtn')) return;
  var label = control.getAttribute('aria-label') || control.getAttribute('data-name') || control.textContent || '';
  label = label.replace(/\s+/g,' ').trim();
  if (label) {
    var section = control.closest('.sect');
    var module = section ? (SECTIONS[cur] && SECTIONS[cur].id || 'site') : (control.closest('.navitems,.navcol,.prog') ? 'navigation' : (control.closest('.side') ? 'profile' : 'site'));
    analyticsTrack(control.tagName === 'A' ? 'link_click' : 'button_click',label,module);
  }
},true);
var COOLDOWN = 800; /* 板块切换冷却 800ms，与后台一致（原 500 与滚轮 800 双轨） */
/* 首屏直接按 URL hash 定位板块（/#works 刷新/直达就停在作品，不先闪一下关于再跳）。
   hash 无效/没有 → 默认第一个板块。开场两栏态的取舍在 intro.js / navigation.js。 */
var __initialSection = 0;
(function(){
  var h = (location.hash || '').replace(/^#/, '').toLowerCase();
  if(!h) return;
  for(var i = 0; i < SECTIONS.length; i++){
    if((SECTIONS[i].id || '').toLowerCase() === h){ __initialSection = i; return; }
  }
})();
render(__initialSection);

var lb = document.getElementById('lb');
var lbList = [], lbIdx = 0, lbGuard = 0;
/* 灯箱缩放：双指捏合 / 双击放大 / 放大后拖动看细节 / 未放大时下滑关闭 / 桌面滚轮缩放 */
var lbZoom = {s:1, x:0, y:0};
function lbApply(animate){
  var img = lb.querySelector('.lbimg');
  if(!img) return;
  img.style.transition = animate ? 'transform .25s ease' : '';
  img.style.transform = 'translate(' + lbZoom.x + 'px,' + lbZoom.y + 'px) scale(' + lbZoom.s + ')';
  lb.classList.toggle('lb-zoomed', lbZoom.s > 1.01);
}
function lbResetZoom(animate){
  lbZoom = {s:1, x:0, y:0};
  lbApply(animate);
}
function lbClampPan(){
  var mx = Math.max(0, (lbZoom.s - 1) * window.innerWidth * 0.45);
  var my = Math.max(0, (lbZoom.s - 1) * window.innerHeight * 0.45);
  lbZoom.x = Math.max(-mx, Math.min(mx, lbZoom.x));
  lbZoom.y = Math.max(-my, Math.min(my, lbZoom.y));
}
function lbRender(){
  var c = lbList[lbIdx];
  if(!c) return;
  lb.querySelector('.lbimg').innerHTML = c.querySelector('.gimg').outerHTML;
  var cap = c.querySelector('p'), dt = c.querySelector('.gdate');
  var exif = c.getAttribute('data-exif') || '';
  lb.querySelector('.lbcap').innerHTML = (cap ? cap.textContent : '') + (dt ? '<i>' + dt.textContent + '</i>' : '')
    + (exif ? '<span class="lbexif"></span>' : '');
  if (exif) lb.querySelector('.lbexif').textContent = exif;
  lb.querySelector('.lbno').textContent = (lbIdx + 1) + ' / ' + lbList.length;
  lbResetZoom(false);
  var multi = lbList.length > 1;
  lb.querySelector('.lbprev').style.display = multi ? '' : 'none';
  lb.querySelector('.lbnext').style.display = multi ? '' : 'none';
}
function lbOpen(cell){
  var root = cell.closest('.scroll') || document;
  lbList = Array.prototype.slice.call(root.querySelectorAll('.gcell')).filter(function(x){ return x.style.display !== 'none'; });
  lbIdx = lbList.indexOf(cell);
  if(lbIdx < 0) lbIdx = 0;
  lbRender();
  lb.classList.add('on');
}
function lbGo(d){
  if(lbList.length < 2) return;
  lbIdx = (lbIdx + d + lbList.length) % lbList.length;
  lbRender();
}
function lbClose(){ lb.classList.remove('on'); lbResetZoom(false); }
document.addEventListener('click', function(e){
  if(Date.now() - lbGuard < 350) return;
  var t = e.target;
  if(t.closest && t.closest('.gcell')){ lbOpen(t.closest('.gcell')); return; }
  if(t.classList && t.classList.contains('lb')){ lbClose(); return; }
  if(t.classList && t.classList.contains('lbclose')){ lbClose(); return; }
  if(t.classList && t.classList.contains('lbprev')){ lbGo(-1); return; }
  if(t.classList && t.classList.contains('lbnext')){ lbGo(1); return; }
});
/* 手机点图开大图：板块下拉/上拉手势在 touchmove 里 preventDefault，
   手指轻微移动就会把合成 click 取消，桌面没事、手机点不开。
   这里在 touchend 按「轻点」判定（位移小、时长短）直接打开，
   并 preventDefault 抑制随后的合成 click，避免重复打开；
   正常滚动位移超阈值，不误开。 */
var gTap = null;
document.addEventListener('touchstart', function(e){
  if(e.touches.length !== 1 || lb.classList.contains('on')){ gTap = null; return; }
  var cell = e.target && e.target.closest ? e.target.closest('.gcell') : null;
  gTap = cell ? {cell: cell, x: e.touches[0].clientX, y: e.touches[0].clientY, t: Date.now()} : null;
}, {passive:true});
document.addEventListener('touchend', function(e){
  if(!gTap || e.changedTouches.length !== 1) { gTap = null; return; }
  var t = e.changedTouches[0];
  var dx = t.clientX - gTap.x, dy = t.clientY - gTap.y;
  var cell = gTap.cell;
  var isTap = Math.hypot(dx, dy) < 14 && Date.now() - gTap.t < 600;
  gTap = null;
  if(!isTap || lb.classList.contains('on')) return;
  e.preventDefault();
  lbGuard = Date.now();
  lbOpen(cell);
}, {passive:false});
document.addEventListener('touchcancel', function(){ gTap = null; }, {passive:true});
document.addEventListener('keydown', function(e){
  if(!lb.classList.contains('on')) return;
  if(e.key === 'Escape') lbClose();
  else if(e.key === 'ArrowLeft') lbGo(-1);
  else if(e.key === 'ArrowRight') lbGo(1);
});
var lbTx = 0, lbTy = 0, lbPinchDist = 0, lbStartZoom = null, lbLastTap = 0, lbMoved = false, lbPinched = false;
function lbTouchDist(e){
  var a = e.touches[0], b = e.touches[1];
  return Math.hypot(a.clientX - b.clientX, a.clientY - b.clientY);
}
lb.addEventListener('touchstart', function(e){
  lbMoved = false; lbPinched = e.touches.length === 2;
  if(e.touches.length === 2){
    lbPinchDist = lbTouchDist(e);
    lbStartZoom = {s:lbZoom.s, x:lbZoom.x, y:lbZoom.y};
  } else if(e.touches.length === 1){
    lbTx = e.touches[0].clientX; lbTy = e.touches[0].clientY;
    lbStartZoom = {s:lbZoom.s, x:lbZoom.x, y:lbZoom.y};
  }
}, {passive:true});
lb.addEventListener('touchmove', function(e){
  if(!lb.classList.contains('on')) return;
  if(e.touches.length === 2 && lbPinchDist > 0 && lbStartZoom){
    e.preventDefault();
    lbMoved = true;
    lbZoom.s = Math.max(1, Math.min(4, lbStartZoom.s * lbTouchDist(e) / lbPinchDist));
    if(lbZoom.s <= 1.01){ lbZoom.x = 0; lbZoom.y = 0; }
    lbClampPan();
    lbApply(false);
    return;
  }
  if(e.touches.length !== 1 || !lbStartZoom) return;
  var dx = e.touches[0].clientX - lbTx;
  var dy = e.touches[0].clientY - lbTy;
  if(Math.abs(dx) > 6 || Math.abs(dy) > 6) lbMoved = true;
  if(lbZoom.s > 1.01){
    e.preventDefault();
    lbZoom.x = lbStartZoom.x + dx;
    lbZoom.y = lbStartZoom.y + dy;
    lbClampPan();
    lbApply(false);
  } else if(dy > 0 && dy > Math.abs(dx)){
    /* 未放大下滑：图片跟手下移，松手过阈值关闭 */
    e.preventDefault();
    var img = lb.querySelector('.lbimg');
    if(img){ img.style.transition = ''; img.style.transform = 'translateY(' + dy + 'px)'; }
    lb.style.opacity = String(Math.max(0.35, 1 - dy / 420));
  }
}, {passive:false});
lb.addEventListener('touchend', function(e){
  lb.style.opacity = '';
  if(e.touches.length > 0) return;
  /* 关闭/上一张/下一张按钮：轻点直接响应，不等合成 click
     （滑动后 lbGuard 冷却期内点按钮也不会被吞） */
  var btn = e.target && e.target.closest ? e.target.closest('.lbclose,.lbprev,.lbnext') : null;
  if(btn && !lbMoved){
    e.preventDefault();
    lbGuard = Date.now();
    lbPinched = false; lbStartZoom = null;
    if(btn.classList.contains('lbclose')) lbClose();
    else lbGo(btn.classList.contains('lbprev') ? -1 : 1);
    return;
  }
  var t = e.changedTouches[0];
  var dx = t.clientX - lbTx;
  var dy = t.clientY - lbTy;
  if(lbMoved) lbGuard = Date.now();
  if(lbZoom.s > 1.01 || lbPinched){ lbPinched = false; lbStartZoom = null; if(lbZoom.s <= 1.01) lbResetZoom(true); return; }
  if(dy > 90 && dy > Math.abs(dx)){ lbClose(); return; }
  if(Math.abs(dx) > 50 && Math.abs(dx) > Math.abs(dy)){ lbGo(dx < 0 ? 1 : -1); return; }
  lbResetZoom(true);
  /* 双击放大/还原 */
  if(!lbMoved){
    var now = Date.now();
    if(now - lbLastTap < 320){
      lbLastTap = 0;
      lbGuard = now;
      if(lbZoom.s > 1.01) lbResetZoom(true);
      else { lbZoom.s = 2.5; lbZoom.x = 0; lbZoom.y = 0; lbApply(true); }
    } else lbLastTap = now;
  }
  lbStartZoom = null;
}, {passive:false});
lb.addEventListener('dblclick', function(e){
  if(e.target.closest && e.target.closest('button')) return;
  if(lbZoom.s > 1.01) lbResetZoom(true);
  else { lbZoom.s = 2.5; lbZoom.x = 0; lbZoom.y = 0; lbApply(true); }
});
lb.addEventListener('wheel', function(e){
  if(!lb.classList.contains('on')) return;
  e.preventDefault();
  lbZoom.s = Math.max(1, Math.min(4, lbZoom.s * (e.deltaY < 0 ? 1.12 : 0.89)));
  if(lbZoom.s <= 1.01){ lbZoom.x = 0; lbZoom.y = 0; }
  lbClampPan();
  lbApply(false);
}, {passive:false});

var GKEY = 'dsjie_guestbook_v1';
var gData = null;
var gTotal = (typeof window.GBOOK_TOTAL === 'number') ? window.GBOOK_TOTAL : null; /* 留言总数（服务端给），已加载的只是其中一页 */
var gLoadingMore = false;
function gTotalCount(){ return gTotal == null ? gAll().length : Math.max(gTotal, gAll().length); }
function gesc(s){ return String(s).replace(/[&<>"]/g, function(c){ return c==='&' ? '&amp;' : (c==='<' ? '&lt;' : (c==='>' ? '&gt;' : '&quot;')); }); }
function gmask(m){ var i=m.indexOf('@'); if(i<1) return m; return m.slice(0,1)+'***'+m.slice(i); }
function gnow(){ var d=new Date(); function p(x){ return (x<10?'0':'')+x; } return d.getFullYear()+'-'+p(d.getMonth()+1)+'-'+p(d.getDate())+' '+p(d.getHours())+':'+p(d.getMinutes()); }
function gload(){ try{ var a=JSON.parse(localStorage.getItem(GKEY)); if(Array.isArray(a)) return a; }catch(e){} return []; }
function gAll(){ if(!gData) gData = (window.GBOOK || []); return gData; }
(function(){ var tsEl=document.querySelector('.gform .gts'); if(tsEl){ var nowS=Math.floor(Date.now()/1000), tsV=parseInt(tsEl.value,10)||0; if(!tsV || nowS-tsV>1800) tsEl.value=String(nowS-5); } })();
function gpost(payload, okCb, submitButton){
  if (submitButton && submitButton.disabled) return;
  var submitLabel = submitButton ? submitButton.textContent : '';
  var form = submitButton ? submitButton.closest('form') : null;
  if (submitButton) {
    submitButton.disabled = true;
    submitButton.classList.add('is-sending');
    submitButton.setAttribute('aria-busy','true');
    submitButton.textContent = '正在发送';
  }
  if (form) form.setAttribute('aria-busy','true');
  // 反垃圾：蜜罐字段与表单加载时间（机器人会填隐藏字段或瞬间提交）
  var mainForm = document.querySelector('.gform');
  if (mainForm) {
    var hpEl = mainForm.querySelector('.ghp');
    if (hpEl) payload.hp = hpEl.value || '';
    var tsEl = mainForm.querySelector('.gts');
    if (tsEl) payload.ts = parseInt(tsEl.value, 10) || 0;
  }
  fetch('api.php', {method:'POST', headers:{'Content-Type':'application/json;charset=utf-8'}, body:JSON.stringify(payload)})
    .then(function(r){ return r.json(); })
    .then(function(j){ if(j && j.ok){
        if(typeof j.total === 'number') gTotal = j.total;
        if(j.message){
          /* 只合并刚动过的那一条，已加载的旧留言不丢 */
          var list = gAll(), idx = -1;
          for(var i=0;i<list.length;i++){ if(list[i].id === j.message.id){ idx = i; break; } }
          if(idx >= 0) list[idx] = j.message; else list.unshift(j.message);
          gData = list;
        } else if(j.messages) gData = j.messages;
        okCb && okCb(j);
      } else { showToast((j && j.msg) || '操作失败'); } })
    .catch(function(){ showToast('网络异常，请重试'); })
    .finally(function(){
      if (submitButton) {
        submitButton.disabled = false;
        submitButton.classList.remove('is-sending');
        submitButton.removeAttribute('aria-busy');
        submitButton.textContent = submitLabel;
      }
      if (form) form.removeAttribute('aria-busy');
    });
}
function gAv(qq){ var raw=String(qq==null?'':qq).trim(); if(/^\d{5,11}$/.test(raw)){ return '<span class="gavatar avimg"><img src="https://q1.qlogo.cn/g?b=qq&nk='+encodeURIComponent(raw)+'&s=100" alt="QQ头像" loading="lazy"></span>'; } return '<span class="gavatar">'+gesc(raw)+'</span>'; }
function gtag(role){ var seal='<svg class="gseal" viewBox="0 0 24 24" aria-hidden="true"><g transform="translate(0 1.5)"><path d="M12 1.8l2.5 1.9 3.1-.5 1 3 2.9 1.3-1.2 2.9 1.2 2.9-2.9 1.3-1 3-3.1-.5L12 19.2l-2.5-1.9-3.1.5-1-3L2.5 13.5l1.2-2.9L2.5 7.7l2.9-1.3 1-3 3.1.5z"/><path class="gcheck" d="M8.2 12.4l2.6 2.6 5-5.4"/></g></svg>'; if(role==='master') return '<span class="gbadge bmaster" title="站长认证">'+seal+'站长</span>'; if(role==='dev') return '<span class="gbadge bdev" title="开发者认证">'+seal+'开发者</span>'; return ''; }
function gReplyHTML(r){ return '<div class="greply"><div class="gmhead">'+gAv(r.qq)+gtag(r.role)+'<span class="gmtime">'+gesc(r.time)+'</span></div><p class="gmtext">'+gesc(r.text)+'</p><span class="gmmail">'+gesc(gmask(r.email))+'</span></div>'; }
function gMsgHTML(m){
  var replies = m.replies || [];
  var openReplies = !!(window.__gRepliesOpen && window.__gRepliesOpen[m.id]);
  var visibleReplies = openReplies ? replies : replies.slice(0, 3);
  var reps = replies.length ? '<div class="greplies">'+visibleReplies.map(gReplyHTML).join('')+
    (replies.length > 3 ? '<button class="showmore foldbtn" type="button" data-replies-toggle data-message-id="'+gesc(m.id)+'" data-open="'+(openReplies ? '1' : '0')+'">'+
    (openReplies ? '收起回复' : '查看更多回复（还有 '+(replies.length - 3)+' 条）')+'</button>' : '')+'</div>' : '';
  return '<div class="gmsg" data-id="'+gesc(m.id)+'"><div class="gmhead">'+gAv(m.qq)+gtag(m.role)+'<span class="gmtime">'+gesc(m.time)+'</span></div><p class="gmtext">'+gesc(m.text)+'</p><div class="gmact"><button class="gbtn gre-btn" type="button">回复</button><span class="gmmail">'+gesc(gmask(m.email))+'</span></div><form class="gres" autocomplete="off"><div class="grow"><input class="gif rqq" type="text" inputmode="numeric" maxlength="12" placeholder="你的 QQ 号（必填）" required><input class="gif remail" type="text" placeholder="你的邮箱（必填）" required></div><textarea class="gif rtext" rows="2" placeholder="回复内容（200 字内）"></textarea><input class="gif rpass" type="password" maxlength="30" placeholder="身份校验码（可选）"><button class="gsubmit2" type="submit">提交回复</button></form>'+reps+'</div>';
}
/* 切板块/热更新保留草稿与阅读位置：表单值（不含密码）、展开的回复框、折叠展开状态、滚动位置，
   按板块 id 存内存里，回来时恢复。留言列表重绘（查看更多等）也走同一套，不冲回复草稿。 */
var sectionState = {};
function draftFieldKey(el){
  var msg = el.closest ? el.closest('.gmsg') : null;
  var form = el.closest ? el.closest('form') : null;
  var cls = String(el.className || '').split(/\s+/).filter(Boolean).join('.');
  return (msg ? 'msg:' + msg.getAttribute('data-id') + ':' : (form ? 'form:' + String(form.className || '') + ':' : ''))
    + (el.name || cls || el.tagName);
}
function captureDrafts(root){
  var fields = {}, openReplies = [];
  if(!root || !root.querySelectorAll) return {fields:fields, openReplies:openReplies};
  root.querySelectorAll('input,textarea,select').forEach(function(el){
    if(el.type === 'password' || el.type === 'hidden' || el.type === 'file') return;
    var v = (el.type === 'checkbox' || el.type === 'radio') ? (el.checked ? '1' : '') : el.value;
    if(v) fields[draftFieldKey(el)] = v;
  });
  root.querySelectorAll('.gmsg .gres.open').forEach(function(f){
    var box = f.closest('.gmsg');
    if(box) openReplies.push(box.getAttribute('data-id'));
  });
  return {fields:fields, openReplies:openReplies};
}
function restoreDrafts(root, state){
  if(!root || !state) return;
  root.querySelectorAll('input,textarea,select').forEach(function(el){
    if(el.type === 'password' || el.type === 'hidden' || el.type === 'file') return;
    var v = state.fields[draftFieldKey(el)];
    if(v === undefined) return;
    if(el.type === 'checkbox' || el.type === 'radio') el.checked = v === '1';
    else el.value = v;
  });
  (state.openReplies || []).forEach(function(id){
    var box = root.querySelector('.gmsg[data-id="' + String(id).replace(/"/g, '') + '"] .gres');
    if(box) box.classList.add('open');
  });
  var ta = root.querySelector('.gtext'), cnt = root.querySelector('.gcount');
  if(ta && cnt) cnt.textContent = (window.__dsjieGraphemes ? window.__dsjieGraphemes(ta.value).length : Array.from(ta.value).length) + ' / 200';
}
function captureSectionState(){
  var sec = SECTIONS[cur];
  if(!sec || !mainScroll.querySelector('.sect')) return;
  if(!sectionState) sectionState = {};
  var drafts = captureDrafts(mainScroll);
  var foldOpen = [];
  mainScroll.querySelectorAll('[data-more-toggle],[data-fold]').forEach(function(b, i){
    if(b.getAttribute('data-open') === '1') foldOpen.push(i);
  });
  sectionState[sec.id] = {
    top: mainScroll.scrollTop,
    winTop: winBody ? winBody.scrollTop : 0,
    fields: drafts.fields, openReplies: drafts.openReplies, foldOpen: foldOpen
  };
}
function restoreSectionState(id){
  if(!sectionState) return false;
  var state = sectionState[id];
  if(!state) return false;
  restoreDrafts(mainScroll, state);
  mainScroll.querySelectorAll('[data-more-toggle],[data-fold]').forEach(function(b, i){
    if(state.foldOpen.indexOf(i) >= 0 && b.getAttribute('data-open') !== '1'){
      if(b.hasAttribute('data-more-toggle')) toggleFoldSection(b);
      else if(typeof window.fsmx === 'function') window.fsmx(b);
    }
  });
  mainScroll.scrollTop = state.top || 0;
  if(winBody) winBody.scrollTop = state.winTop || 0;
  return true;
}
function gPaint(){
  var keepDrafts = captureDrafts(mainScroll);
  var a = gAll();
  var total = gTotalCount();
  var visible = window.__gVisible || 5;
  var n = Math.min(visible, a.length);
  var html = a.length ? a.slice(0, n).map(gMsgHTML).join('') : '<div class="stbox st-empty" role="status"><span class="st-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5h16v11H9l-5 4z"/><path d="M8 10h8"/></svg></span><p class="st-title">还没有留言</p><p class="st-desc">欢迎发表留言。</p></div>';
  if (total > visible) {
    html += '<button class="showmore foldbtn" type="button" data-gfold data-open="0">'
      + (gLoadingMore ? '正在加载…' : '查看更多（还有 ' + (total - visible) + ' 条）') + '</button>';
  } else if (total > 5) {
    html += '<button class="showmore foldbtn" type="button" data-gfold data-open="1">收起</button>';
  }
  document.querySelectorAll('.gmsgs').forEach(function(el){ el.innerHTML = html; });
  document.querySelectorAll('.rpass').forEach(function(el){ el.hidden = true; });
  restoreDrafts(mainScroll, keepDrafts);
}

function toggleGuestbookMore(button){
  if (!button || gLoadingMore) return;
  if (button.getAttribute('data-open') === '1') {
    window.__gVisible = 5;
    gPaint();
    return;
  }
  window.__gVisible = (window.__gVisible || 5) + 10;
  var loaded = gAll().length;
  if (window.__gVisible <= loaded || loaded >= gTotalCount()) { gPaint(); return; }
  /* 已加载的不够显示了，向服务端拉下一页（首页只嵌入第一页） */
  gLoadingMore = true;
  gPaint();
  fetch('api.php', {method:'POST', headers:{'Content-Type':'application/json;charset=utf-8'},
    body: JSON.stringify({action:'list_msgs', offset: loaded, limit: 20})})
    .then(function(r){ return r.json(); })
    .then(function(j){
      gLoadingMore = false;
      if (j && j.ok && Array.isArray(j.messages)) {
        if (typeof j.total === 'number') gTotal = j.total;
        var seen = {};
        gAll().forEach(function(m){ seen[m.id] = 1; });
        j.messages.forEach(function(m){ if (!seen[m.id]) gAll().push(m); });
        if (!j.messages.length) gTotal = gAll().length;
      } else {
        window.__gVisible = Math.max(5, window.__gVisible - 10);
        showToast((j && j.msg) || '加载失败，请重试');
      }
      gPaint();
    })
    .catch(function(){
      gLoadingMore = false;
      window.__gVisible = Math.max(5, window.__gVisible - 10);
      showToast('加载失败，请重试');
      gPaint();
    });
}
function gOKqq(v){ return /^[0-9]{5,12}$/.test(v); }
function gOKmail(v){ return /^[^ @]+@[^ @]+[.][^ @]+$/.test(v); }
document.addEventListener('input',function(e){
  var qqField=e.target;
  if(!qqField.classList || !(qqField.classList.contains('gqq') || qqField.classList.contains('rqq'))) return;
  var form=qqField.closest('form');
  if(!form) return;
  var codeField=form.querySelector(qqField.classList.contains('gqq')?'.gpass':'.rpass');
  if(!codeField) return;
  clearTimeout(qqField._identityTimer);
  codeField.hidden=true;
  codeField.value='';
  var qq=qqField.value.trim();
  if(!gOKqq(qq)) return;
  qqField._identityTimer=setTimeout(function(){
    fetch('api.php',{method:'POST',headers:{'Content-Type':'application/json;charset=utf-8'},body:JSON.stringify({action:'check_identity',qq:qq})})
      .then(function(r){return r.json();})
      .then(function(result){
        if(qqField.value.trim()===qq && result && result.ok && result.required) codeField.hidden=false;
      }).catch(function(){});
  },250);
});
document.addEventListener('submit', function(e){
  var f = e.target;
  if(!f.classList) return;
  if(f.classList.contains('gform')){
    e.preventDefault();
    var submitButton=f.querySelector('.gsubmit');
    if(submitButton && submitButton.disabled) return;
    var qq=f.querySelector('.gqq').value.trim(), mail=f.querySelector('.gemail').value.trim(), txt=f.querySelector('.gtext').value.trim();
    var gpEl=f.querySelector('.gpass'), pw=gpEl?gpEl.value.trim():'';
    if(!gOKqq(qq)){ showToast('QQ 号需为 5-12 位数字'); f.querySelector('.gqq').focus(); return; }
    if(!gOKmail(mail)){ showToast('请填写正确的邮箱'); f.querySelector('.gemail').focus(); return; }
    if(!txt){ showToast('留言内容不能为空'); f.querySelector('.gtext').focus(); return; }
    if(gpEl && !gpEl.hidden && !pw){ showToast('请填写身份校验码'); gpEl.focus(); return; }
    gpost({action:'add_msg', qq:qq, email:mail, text:txt, pass:pw}, function(j){ analyticsTrack('guestbook_submit','发表留言','guestbook'); f.reset(); var _c=f.querySelector('.gcount'); if(_c) _c.textContent='0 / 200'; gPaint(); var _c2=f.querySelector('.gcount'); if(_c2) _c2.textContent='0 / 200'; showToast(j && j.pending ? (j.msg || '留言已提交，审核通过后显示') : '留言已发布'); }, submitButton);
    return;
  }
  if(f.classList.contains('gres')){
    e.preventDefault();
    var submitButton=f.querySelector('.gsubmit2');
    if(submitButton && submitButton.disabled) return;
    var box=f.closest('.gmsg'); if(!box) return;
    var id=box.getAttribute('data-id');
    var rq=f.querySelector('.rqq').value.trim(), rm=f.querySelector('.remail').value.trim(), rt=f.querySelector('.rtext').value.trim();
    var rpEl=f.querySelector('.rpass'), rpw=rpEl?rpEl.value.trim():'';
    if(!gOKqq(rq)){ showToast('QQ 号需为 5-12 位数字'); f.querySelector('.rqq').focus(); return; }
    if(!gOKmail(rm)){ showToast('请填写正确的邮箱'); f.querySelector('.remail').focus(); return; }
    if(!rt){ showToast('回复内容不能为空'); f.querySelector('.rtext').focus(); return; }
    if(rpEl && !rpEl.hidden && !rpw){ showToast('请填写身份校验码'); rpEl.focus(); return; }
    gpost({action:'add_reply', id:id, qq:rq, email:rm, text:rt, pass:rpw}, function(j){ analyticsTrack('guestbook_reply','提交回复','guestbook'); gPaint(); if(j && j.pending){ showToast(j.msg || '回复已提交，审核通过后显示'); } else { showToast('回复已发布'); } }, submitButton);
  }
});
document.addEventListener('click', function(e){
  var t=e.target;
  var repliesToggle = t && t.closest && t.closest('[data-replies-toggle]');
  if (repliesToggle) {
    e.preventDefault();
    e.stopPropagation();
    window.__gRepliesOpen = window.__gRepliesOpen || {};
    var messageId = repliesToggle.getAttribute('data-message-id');
    window.__gRepliesOpen[messageId] = repliesToggle.getAttribute('data-open') !== '1';
    gPaint();
    return;
  }
  if (t && t.closest && t.closest('[data-gfold]')) {
    e.preventDefault();
    e.stopPropagation();
    toggleGuestbookMore(t.closest('[data-gfold]'));
    return;
  }
  if(t.classList && t.classList.contains('gre-btn')){
    var box=t.closest('.gmsg'); if(!box) return;
    var fb=box.querySelector('.gres');
    if(fb){ fb.classList.toggle('open'); if(fb.classList.contains('open')){ var ta=fb.querySelector('.rtext'); if(ta) ta.focus(); } }
  }
});

function drawRadar(){
  var skills = (window.RADAR && window.RADAR.length) ? window.RADAR : [['PHP',0.85],['Laravel',0.75],['JS',0.7],['HTML/CSS',0.8],['MySQL',0.7],['Linux',0.65],['Git',0.7]];
  var n = skills.length, cx = 170, cy = 150, R = 95;
  function pt(i, r){ var a = -Math.PI/2 + i*2*Math.PI/n; return [cx + r*Math.cos(a), cy + r*Math.sin(a)]; }
  document.querySelectorAll('.radar').forEach(function(host){
    var grid = '', axes = '', labels = '';
    [0.33,0.66,1].forEach(function(k){
      var pts = [];
      for(var i=0;i<n;i++){ var p = pt(i, R*k); pts.push(p[0].toFixed(1)+','+p[1].toFixed(1)); }
      grid += '<polygon class="rdgrid" points="'+pts.join(' ')+'"/>';
    });
    for(var i=0;i<n;i++){ var p = pt(i, R); axes += '<line class="rdaxis" x1="'+cx+'" y1="'+cy+'" x2="'+p[0].toFixed(1)+'" y2="'+p[1].toFixed(1)+'"/>'; }
    var dp = [];
    for(var i=0;i<n;i++){ var p = pt(i, R*skills[i][1]); dp.push(p[0].toFixed(1)+','+p[1].toFixed(1)); }
    for(var i=0;i<n;i++){
      var lp = pt(i, R+22);
      var anc = lp[0] > cx+10 ? 'start' : (lp[0] < cx-10 ? 'end' : 'middle');
      labels += '<text class="rdlabel" x="'+lp[0].toFixed(1)+'" y="'+(lp[1]+4).toFixed(1)+'" text-anchor="'+anc+'">'+skills[i][0]+'</text>';
    }
    host.innerHTML = '<svg viewBox="0 0 340 310">'+grid+axes+'<polygon class="rdshape" points="'+dp.join(' ')+'"/>'+labels+'</svg>';
  });
}
(function(){
  var g = document.querySelector('.guide');
  if(!g) return;
  var seen = null;
  try{ seen = localStorage.getItem('dsjie_guide'); }catch(e){}
  if(seen) return;
  setTimeout(function(){
    var mob = window.matchMedia && window.matchMedia('(max-width:767px)').matches;
    g.textContent = mob ? '滑到底后继续上滑，可切换板块' : '滚到底后继续滚动，可切换板块';
    g.classList.add('show');
    setTimeout(function(){ g.classList.remove('show'); }, 4200);
    try{ localStorage.setItem('dsjie_guide','1'); }catch(e){}
  }, 1600);
})();

/* 动态正文超过 4 行时 CSS 截断带省略号（.tlbody p 的 line-clamp），
   这里只给真正被截断的条目补「展开/收起」，没截断的不加按钮；
   板块重渲染、折叠展开、窗口变窄后都要重新检查。 */
function applyTlClamp(){
  document.querySelectorAll('.tlbody p').forEach(function(p){
    if (p.classList.contains('tl-open')) return;
    var next = p.nextElementSibling;
    if (next && next.classList.contains('tlmore')) return;
    if (!p.getClientRects().length) return; /* 折叠隐藏中，展开时再查 */
    if (p.scrollHeight <= p.clientHeight + 1) return;
    var b = document.createElement('button');
    b.type = 'button';
    b.className = 'tlmore';
    b.textContent = '展开';
    b.setAttribute('aria-expanded', 'false');
    b.addEventListener('click', function(){
      var open = p.classList.toggle('tl-open');
      b.textContent = open ? '收起' : '展开';
      b.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    p.after(b);
  });
}
var tlResizeTimer = null;
window.addEventListener('resize', function(){
  clearTimeout(tlResizeTimer);
  tlResizeTimer = setTimeout(applyTlClamp, 200);
});

function applyShowMore(){
  applyTlClamp();
  [mainScroll].forEach(function(root){
    var sect = root.querySelector('.sect');
    if(!sect) return;
    var folded = sect.querySelectorAll('.folded');
    var hidN = folded.length;
    if (hidN > 0 && !sect.querySelector('[data-more-toggle]')) {
      var nb = document.createElement('button');
      nb.className = 'showmore foldbtn';
      nb.type = 'button';
      nb.setAttribute('data-more-toggle', '1');
      nb.setAttribute('data-total', String(hidN));
      nb.setAttribute('data-open', '0');
      nb.textContent = '查看更多（还有 ' + hidN + ' 条）';
      sect.appendChild(nb);
    }
  });
}

function toggleFoldSection(button){
  if (!button) return;
  var sect = button.closest('.sect');
  if (!sect) return;
  var hiddenItems = button._hiddenItems || Array.prototype.slice.call(sect.querySelectorAll('.folded'));
  if (!hiddenItems.length) return;
  var isOpen = button.getAttribute('data-open') === '1';
  if (!isOpen) {
    button._hiddenItems = hiddenItems;
    hiddenItems.forEach(function(el){
      el.classList.remove('folded');
      el.style.display = '';
    });
    button.setAttribute('data-open', '1');
    button.textContent = '收起';
    applyTlClamp();
  } else {
    (button._hiddenItems || hiddenItems).forEach(function(el){
      el.classList.add('folded');
      el.style.display = 'none';
    });
    button.setAttribute('data-open', '0');
    button.textContent = '查看更多（还有 ' + (button._hiddenItems ? button._hiddenItems.length : hiddenItems.length) + ' 条）';
  }
}

var progressClickSuppressUntil = 0;
document.addEventListener('click', function(e){
  var progressDot = e.target && e.target.closest ? e.target.closest('.prog .pd') : null;
  if (progressDot && progressDot.tagName === 'A') return; /* 自定义页面：正常跳转 */
  if (progressDot) {
    e.preventDefault();
    if (Date.now() < progressClickSuppressUntil) return;
    var targetIndex = parseInt(progressDot.getAttribute('data-i'),10);
    if (!isNaN(targetIndex) && targetIndex >= 0 && targetIndex < N) {
      if (window.dsjieIntroExit) window.dsjieIntroExit();
      render(targetIndex);
    }
    return;
  }
  var btn = e.target && e.target.closest ? e.target.closest('[data-more-toggle]') : null;
  if (btn) {
    e.preventDefault();
    e.stopPropagation();
    toggleFoldSection(btn);
    return;
  }
  var f = e.target && e.target.closest && e.target.closest('[data-fold]');
  if (f) { if (typeof window.fsmx === 'function') window.fsmx(f); return; }
  /* [data-gfold] 留言「查看更多」已由上面的监听处理（分页加载），这里不重复切换 */
});

function render(i, forceTop){
  var target = ((i % N) + N) % N;
  var switching = target !== cur;
  if(switching) captureSectionState();
  cur = target;
  var s = SECTIONS[cur].html;
  var sectionLabels = {about:'关于',works:'作品',essays:'笔记',gallery:'图库',updates:'动态',friends:'友链',downloads:'下载',guestbook:'留言',app:'App 下载',year:'回顾',copyright:'版权'};
  analyticsTrack('section_view',sectionLabels[SECTIONS[cur].id] || SECTIONS[cur].id,SECTIONS[cur].id);
  document.documentElement.setAttribute('data-section', SECTIONS[cur].id);
  mainScroll.innerHTML = s;
  mainScroll.querySelectorAll('img:not([loading])').forEach(function(im){ im.loading='lazy'; im.decoding='async'; });
  mainScroll.classList.remove("sec-in");void mainScroll.offsetWidth;mainScroll.classList.add("sec-in");
  applyOnlineCount();
  mainScroll.scrollTop = 0; if(winBody) winBody.scrollTop = 0;
  wheelAcc = 0; /* 切板块后旧累积作废，避免点导航后残留位移误触发下一次切换 */
  document.querySelectorAll('.navbtn').forEach(function(b){
    var active = !b.hidden && b.style.display !== 'none' && parseInt(b.getAttribute('data-i'),10) === cur;
    b.classList.toggle('on', active);
    if (active) b.setAttribute('aria-current', 'page');
    else b.removeAttribute('aria-current');
  });
  // 防止旧版本脚本遗留的 .on 状态：桌面主导航永远只有一个选中项。
  var desktopActive = document.querySelectorAll('.navcol .navbtn.on');
  if (desktopActive.length > 1) {
    desktopActive.forEach(function(b, i){
      if (i > 0) { b.classList.remove('on'); b.removeAttribute('aria-current'); }
    });
  }
  var dn = document.querySelector('.navbtn.on');
  if(typeof navPos==='function')navPos();if(typeof gup==='function')gup();
  if(dn){ var _nb=dn.closest('.navitems'); if(_nb){ var _nr=_nb.getBoundingClientRect(), _dr=dn.getBoundingClientRect(); if(_dr.top<_nr.top+8) _nb.scrollTop-=_nr.top+8-_dr.top; else if(_dr.bottom>_nr.bottom-8) _nb.scrollTop+=_dr.bottom-(_nr.bottom-8); } }
  document.querySelectorAll('.prog').forEach(function(p){
    var dots = p.querySelectorAll('.pd');
    var customPages = window.__CUSTOM_PAGES || [];
    if(dots.length !== N + customPages.length){
      var h = '<span class="pnum">' + (cur+1) + '/' + N + '</span>';
      for(var q=0;q<N;q++){
        var dotName = sectionLabels[SECTIONS[q].id] || SECTIONS[q].id;
        h += '<button type="button" class="pd' + (q===cur ? ' on' : '') + '" data-i="' + q + '"' + (q===cur ? ' aria-current="page"' : '') + ' aria-label="切换到' + dotName + '" title="' + dotName + '"><span>' + dotName + '</span></button>';
      }
      customPages.forEach(function(cp){
        var a = document.createElement('a');
        a.className = 'pd pdpage'; a.href = cp.href; a.title = cp.label;
        a.innerHTML = '<span></span>'; a.firstChild.textContent = cp.label;
        h += a.outerHTML;
      });
      p.innerHTML = h;
    } else {
      p.querySelector('.pnum').textContent = (cur+1)+'/'+N;
      dots.forEach(function(d,k){
        if(k>=N) return; /* 自定义页面链接不参与板块高亮 */
        d.classList.toggle('on', k===cur);
        if(k===cur) d.setAttribute('aria-current','page'); else d.removeAttribute('aria-current');
        d.setAttribute('data-i',k);
        d.setAttribute('aria-label','切换到' + (sectionLabels[SECTIONS[k].id] || SECTIONS[k].id));
        d.title = sectionLabels[SECTIONS[k].id] || SECTIONS[k].id;
      });
    }
  });

  document.querySelectorAll('.prog .pd.on').forEach(function(a){ if(a.scrollIntoView) a.scrollIntoView({inline:'center',block:'nearest',behavior:'smooth'}); }); applyShowMore();
  var _w=document.querySelector('.window'); if(_w){ _w.scrollTop=0; _w.scrollLeft=0; } window.scrollTo(0,0); gPaint();if(typeof navPos==='function')navPos();if(typeof gup==='function')gup();
  drawRadar();
  /* 回到之前看过的板块：恢复草稿与阅读位置（第一次来没有记录，保持顶部；同板块重渲染不恢复旧位置）。
     锚点直达（forceTop）例外：点 #about 就该落在标题处，不恢复上次滚到的技能区，
     但草稿仍要恢复，所以只跳过滚动位置那一步。 */
  if(switching && typeof checkContentUpdates==='function' && !window.__ccuSwitchT){
    window.__ccuSwitchT=setTimeout(function(){window.__ccuSwitchT=null;},3000);
    setTimeout(function(){ if(typeof checkContentUpdates==='function'){ window.__dsjieForce=1; try{checkContentUpdates();}finally{window.__dsjieForce=0;} } },50);
  }
  if(switching && forceTop){
    var _st = sectionState && sectionState[SECTIONS[cur].id];
    if(_st) restoreDrafts(mainScroll, _st);
    mainScroll.scrollTop = 0; if(winBody) winBody.scrollTop = 0;
  } else if(switching) restoreSectionState(SECTIONS[cur].id);
}

function go(dir){
  if(cooling) return;
  var t=cur+dir; if(t<0||t>=N) return; render(t);
  cooling = true;
  setTimeout(function(){ cooling = false; }, COOLDOWN);
}

var wheelRoot = document.querySelector('.winbody') || document.body;

/* v186 滚轮：指哪滚哪
   1. 指针落在横向滚动区（热力图 / 进度胶囊 / 手机菜单）→ 滚轮转成横向滚动
   2. 指针落在任意纵向可滚动元素上 → 交给它自己滚；滚到边界且是主内容区才切换板块
   3. 指针落在侧栏、导航、标题栏这类不可滚动的框架区域 → 不劫持，不误滚正文
   4. 浮层打开时（搜索 / 阅读器 / 灯箱 / 菜单 / 外观面板）完全不接管
   切板块手感与后台对齐：到边后累积 100px、单次事件最多计 50px、
   停顿超 220ms 视为新一轮滚动并清零累积、切换后冷却 800ms。
   在此之上按「一轮滚动」判定意图，修阈值不一致的两个毛病：
   - 大滚跳板块：从内容中间开始的一轮滚动，即使惯性冲到底，
     尾巴事件也不计入累积（停顿一下再滚才切），不会没看清底部就跳走；
     切换后冷却期内同一轮的惯性尾巴被吞掉，也不会把新板块滚到中间。
   - 小步不切：已在底/顶时小步连续滚动按实际位移累积，满 100px 即切，
     不要求单次滚多大；到边事件一律 preventDefault 防滚动链抢走事件。 */
var WHEEL_FLIP_PX = 100, WHEEL_EVENT_CAP = 50, WHEEL_RESET_MS = 220;
function wheelScrollAxis(node, axis){
  var el = node;
  while(el && el !== document.body && el !== document.documentElement){
    if(el.nodeType === 1 && el.nodeType !== 9){
      var st = window.getComputedStyle(el);
      if(axis === 'y'){
        if(/(auto|scroll|overlay)/.test(st.overflowY) && el.scrollHeight > el.clientHeight + 1) return el;
      }else{
        if(/(auto|scroll|overlay)/.test(st.overflowX) && el.scrollWidth > el.clientWidth + 1) return el;
      }
    }
    el = el.parentElement;
  }
  return null;
}
function wheelOverlayOpen(){
  return !!(document.querySelector('.srch-root.on') ||
            document.querySelector('.look-pop.show') ||
            (lb && lb.classList.contains('on')) || (eReader && eReader.classList.contains('on')) ||
            document.querySelector('.birthday-overlay'));
}
function wheelForget(){
  /* 指针离开主内容区 / 浮层接管等：累积作废，下一轮主内容滚轮重新判定 */
  wheelAcc = 0;
  wheelGestureFlip = null;
}
function mainAtEdge(dir){
  /* 到边容差 2px 与后台一致；内容短于一屏时上下都算到边 */
  if(dir > 0) return mainScroll.scrollTop + mainScroll.clientHeight >= mainScroll.scrollHeight - 2;
  return mainScroll.scrollTop <= 2;
}
/* 主内容区滚轮处理。manual=true 表示指针在 .content 空白/短内容上、
   没有原生滚动可交、需要手动滚主内容。返回 true 表示已接管（调用方 preventDefault），
   false 表示交给浏览器原生滚动。 */
function mainWheel(dy, manual){
  var now = Date.now();
  var dir = dy > 0 ? 1 : -1;
  var atEdge = mainAtEdge(dir);
  var canTarget = (dir > 0 && cur < N - 1) || (dir < 0 && cur > 0);
  var gap = now - wheelLastAt;
  if(wheelGestureFlip === null || gap > WHEEL_RESET_MS || dir !== wheelAccDir){
    /* 新一轮滚动（或反向）：只有始于边缘的一轮才有资格累积切板块 */
    wheelAcc = 0;
    wheelAccDir = dir;
    wheelGestureFlip = atEdge && canTarget;
  }
  wheelLastAt = now;
  if(!atEdge){
    /* 内容没到底/顶：绝不切板块，正常滚内容 */
    wheelAcc = 0;
    wheelGestureFlip = false;
    if(wheelFlipAt && now - wheelFlipAt < COOLDOWN && gap <= WHEEL_RESET_MS){
      return true; /* 刚切换完的惯性尾巴：吞掉，别把新板块滚到中间 */
    }
    if(manual) mainScroll.scrollTop += dy;
    return manual;
  }
  /* 已到边：一律吞掉事件（防滚动链/橡皮筋），切不切看累积与冷却 */
  if(cooling || now - wheelFlipAt < COOLDOWN){ wheelAcc = 0; return true; }
  if(!canTarget || !wheelGestureFlip){ wheelAcc = 0; return true; }
  wheelAcc += Math.min(Math.abs(dy), WHEEL_EVENT_CAP);
  if(wheelAcc < WHEEL_FLIP_PX) return true;
  wheelAcc = 0;
  wheelGestureFlip = false;
  wheelFlipAt = now;
  go(dir);
  return true;
}
wheelRoot.addEventListener('wheel', function(e){
  if(e.ctrlKey || e.metaKey) return; /* Ctrl/⌘+滚轮是浏览器缩放，不接管 */
  /* 导航列/侧栏内滚轮完全隔离：只滚它自己，到顶/底也不泄漏切板块 */
  if(e.target && e.target.closest && e.target.closest('.navcol,.side')){ wheelForget(); return; }
  if(window.matchMedia && window.matchMedia('(max-width:767px)').matches) return;
  if(document.querySelector('.window.intro')) return;
  if(wheelOverlayOpen()){ wheelForget(); return; }
  var rawDy = e.deltaY;
  if(!rawDy) return;
  var dy = rawDy;
  if(e.deltaMode === 1) dy *= 16;
  else if(e.deltaMode === 2) dy *= (mainScroll.clientHeight || 600);
  var target = e.target;
  var primaryH = target && target.closest ? target.closest('.prog') : null;
  var hx = primaryH || wheelScrollAxis(target, 'x');
  if(primaryH && hx){
    var beforeH = hx.scrollLeft;
    hx.scrollLeft += dy;
    if(hx.scrollLeft !== beforeH){ e.preventDefault(); wheelForget(); return; }
  }
  if(Math.abs(e.deltaX || 0) > Math.abs(rawDy)){ wheelForget(); return; } /* 横向为主不切板块，与后台一致 */
  var vy = wheelScrollAxis(target, 'y');
  if(vy){
    if(vy === mainScroll){
      if(mainWheel(dy, false)) e.preventDefault();
    }else{
      wheelForget(); /* 侧栏/导航/内层可滚元素：原生滚它自己，不切板块 */
    }
    return;
  }
  if(hx){
    var before = hx.scrollLeft;
    hx.scrollLeft += dy;
    if(hx.scrollLeft !== before){ e.preventDefault(); wheelForget(); return; }
  }
  /* 指针在主内容区的内边距 / 空白上，或内容短于一屏：手动滚主内容，到头累积切板块 */
  if(target && target.closest && target.closest('.content')){
    e.preventDefault();
    mainWheel(dy, true);
  }else{
    wheelForget();
  }
}, {passive:false});


/* 桌面导航所有按钮统一放在 .navitems 内；不再跨容器搬动 App / 版权按钮。 */

document.querySelectorAll('.navbtn').forEach(function(b){
  b.addEventListener('click', function(){
    var tgt = parseInt(b.getAttribute('data-i'),10);
    if(isNaN(tgt)) return; /* 自定义页面链接：正常跳转 */
    if(window.dsjieIntroExit) window.dsjieIntroExit();
    render(tgt);
  });
});

/* 随笔全文阅读器：点击卡片弹出整文 */
var eReader = null;
function eRp(){if(eReader){var sc=(eReader.scrollHeight>eReader.clientHeight+4)?eReader:eReader.querySelector(".epanel");if(sc){var m=sc.scrollHeight-sc.clientHeight;var w=(m>0)?Math.min(100,Math.max(0,sc.scrollTop/m*100)):100;var b=eReader.querySelector(".rbar i");if(b)b.style.transform="scaleX("+(w/100)+")";}}}function eClose(){if(eReader&&eReader.classList.contains("on")){eReader.classList.add("out");clearTimeout(eReader._ct);eReader._ct=setTimeout(function(){eReader.classList.remove("on","out");},200);}}function openEssay(title, date, html){
  if(!eReader){
    eReader = document.createElement('div');
    eReader.className = 'ereader';
    eReader.innerHTML = '<div class="rbar"><i></i></div><div class="epanel"><button class="eclose" aria-label="关闭">×</button><h3 class="etitle"></h3><span class="edate2"></span><div class="ebody"></div></div>';
    document.body.appendChild(eReader);eReader.addEventListener("scroll",eRp,{passive:true});eReader.querySelector(".epanel").addEventListener("scroll",eRp,{passive:true});
    eReader.addEventListener('click', function(ev){
      if(ev.target === eReader || ev.target.classList.contains('eclose')) eClose();
    });
  }
  eReader.querySelector('.etitle').textContent = title;
  eReader.querySelector('.edate2').textContent = date;
  eReader.querySelector('.ebody').innerHTML = html;
  var tg = document.querySelector('.guide'); if (tg) tg.classList.remove('show');
  eReader.classList.remove("out");clearTimeout(eReader._ct);eReader.classList.add("on");eReader.scrollTop=0;var ep0=eReader.querySelector(".epanel");if(ep0)ep0.scrollTop=0;eRp();
}
document.addEventListener('keydown', function(ev){ if(ev.key === 'Escape' && eReader) eClose(); });
document.addEventListener('click', function(ev){
  var t = ev.target && ev.target.closest && ev.target.closest('[data-toc]');
  if(!t) return;
  var el = document.getElementById(t.getAttribute('data-toc'));
  if(el){ ev.preventDefault(); el.scrollIntoView({behavior:'smooth', block:'start'}); }
});
document.addEventListener('click', function(ev){
  var c = ev.target && ev.target.closest && ev.target.closest('.ecard');
  if(!c) return;
  // 2.8.2：卡片里的点赞 / 独立页链接 / 按钮有自己的行为，别顺带把笔记也打开
  if(ev.target.closest && ev.target.closest('.likebtn, .sharebtn, .esolo, a, button')) return;
  var full = c.querySelector('.efull');
  if(!full) return;
  var th = c.querySelector('h3');
  var dt = c.querySelector('.edate');
  openEssay(th ? th.textContent : '', dt ? dt.textContent : '', full.innerHTML);
});

/* 手机端到边切板块：手势绑实际滚动容器 .winbody，hero 区与内容区同样生效。
   内容能滚时完全交给原生滚动；滚到顶/底（或内容短于一屏）继续拉才进入 pull，
   位移 1:1 跟手（上限 80px）+ 淡出，松手拉满 56px 切换、不足弹回。
   已在首/末板块无处可切时给橡皮筋反馈（阻尼位移后弹回），避免「滑不动」的错觉。 */
var SW = 56, ENTER = 6;
var st = {sx:0, sy:0, sTop:0, mode:'none', dir:1, os:0, target:null, ly:0, edgeOs:0, pullBase:0};

function pullTargets(){
  var out = [];
  if(sideEl) out.push(sideEl);
  if(mainScroll) out.push(mainScroll);
  return out;
}
function applyPull(ty, opacity){
  pullTargets().forEach(function(el){
    el.style.transition = '';
    el.style.transform = 'translateY(' + ty + 'px)';
    el.style.opacity = opacity;
  });
}
function resetPos(){
  pullTargets().forEach(function(el){
    el.style.transition = '';
    el.style.transform = '';
    el.style.opacity = '';
  });
}
function snapBack(){
  pullTargets().forEach(function(el){
    el.style.transition = 'transform .3s cubic-bezier(.28,.11,.32,1), opacity .3s';
    el.style.transform = 'translateY(0)';
    el.style.opacity = '1';
  });
  setTimeout(function(){ resetPos(); }, 320);
}
/* 手指落在内层可滚动元素（且该方向还能滚）时不接管，交给它自己滚 */
function innerCanScroll(node, dy){
  var el = node;
  while(el && el !== winBody && el !== document.body){
    if(el.nodeType === 1){
      var cs = window.getComputedStyle(el);
      if(/(auto|scroll|overlay)/.test(cs.overflowY) && el.scrollHeight > el.clientHeight + 1){
        if(dy < 0 && el.scrollTop + el.clientHeight < el.scrollHeight - 1) return true;
        if(dy > 0 && el.scrollTop > 0) return true;
      }
    }
    el = el.parentElement;
  }
  return false;
}

var touchRoot = winBody || mainScroll;
touchRoot.addEventListener('touchstart', function(e){
  if(!isMobileView()) return;
  if(cooling || e.touches.length > 1){ st.mode = 'ignore'; return; }
  var t = e.target;
  if(t && t.closest && t.closest('.prog,input,textarea,select,[contenteditable="true"],.ereader,.lb,.srch-root,.look-pop')){
    st.mode = 'ignore'; return;
  }
  st.sx = e.touches[0].clientX;
  st.sy = e.touches[0].clientY;
  st.ly = st.sy;
  st.sTop = scrollBox().scrollTop;
  st.target = t;
  st.mode = 'none';
  st.os = 0; st.dir = 1; st.edgeOs = 0; st.pullBase = 0;
}, {passive:true});

touchRoot.addEventListener('touchmove', function(e){
  if(cooling || st.mode === 'ignore') return;
  if(e.touches.length > 1){ if(st.mode === 'pull' || st.mode === 'rubber') snapBack(); st.mode = 'ignore'; return; }
  var dx = e.touches[0].clientX - st.sx;
  var dy = e.touches[0].clientY - st.sy;
  var step = e.touches[0].clientY - st.ly;
  st.ly = e.touches[0].clientY;
  if(st.mode === 'native'){
    /* 顺势切板块：一滑到底不松手继续拉，累积到边后的位移转入 pull（旧版 native 锁死整段手势） */
    var nbox = scrollBox();
    var nTop = nbox.scrollTop <= 0;
    var nBot = nbox.scrollTop >= nbox.scrollHeight - nbox.clientHeight - 4;
    var nShort = nbox.scrollHeight <= nbox.clientHeight + 4;
    if(Math.abs(dx) > 80 || innerCanScroll(st.target, step)){ st.edgeOs = 0; return; }
    if(step < 0 && (nShort || nBot)){
      st.dir = 1; st.edgeOs += -step;
      st.mode = cur < N - 1 ? 'pull' : 'rubber';
    } else if(step > 0 && (nShort || nTop)){
      st.dir = -1; st.edgeOs += step;
      st.mode = cur > 0 ? 'pull' : 'rubber';
    } else { st.edgeOs = 0; return; }
    if(st.edgeOs < ENTER){ st.mode = 'native'; return; }
    st.pullBase = st.dir === 1 ? dy + st.edgeOs : dy - st.edgeOs;
    /* 落到下面 pull 处理，os 从 edgeOs 起算，跟手不跳 */
  }
  if(st.mode === 'none'){
    if(Math.abs(dy) < ENTER && Math.abs(dx) < ENTER) return;
    if(Math.abs(dx) > 1.4 * Math.abs(dy)){ st.mode = 'native'; return; }
    if(innerCanScroll(st.target, dy)){ st.mode = 'native'; return; }
    var box = scrollBox();
    var atTop = st.sTop <= 0;
    var atBot = st.sTop >= box.scrollHeight - box.clientHeight - 4;
    var short = box.scrollHeight <= box.clientHeight + 4;
    var pullUp = (short || atBot) && dy < 0 && cur < N - 1;
    var pullDown = (short || atTop) && dy > 0 && cur > 0;
    var blocked = ((short || atTop) && dy > 0 && cur <= 0) || ((short || atBot) && dy < 0 && cur >= N - 1);
    if(pullUp || pullDown){
      st.mode = 'pull'; st.dir = dy < 0 ? 1 : -1; st.pullBase = 0;
    } else if(blocked){
      st.mode = 'rubber'; st.dir = dy < 0 ? 1 : -1; st.pullBase = 0;
    } else {
      st.mode = 'native'; st.edgeOs = 0; return;
    }
  }
  if(st.mode !== 'pull' && st.mode !== 'rubber') return;
  e.preventDefault();
  st.os = st.dir === 1 ? -(dy - st.pullBase) : (dy - st.pullBase);
  if(st.os < 0) st.os = 0;
  if(st.mode === 'rubber'){
    var rty = (st.dir === 1 ? -1 : 1) * Math.min(st.os * 0.35, 36);
    applyPull(rty, '');
  } else {
    var ty = st.dir === 1 ? -Math.min(st.os, 80) : Math.min(st.os, 80);
    applyPull(ty, Math.max(0, 1 - st.os / 160));
  }
}, {passive:false});

function touchFinish(cancelled){
  if(st.mode === 'pull' && !cancelled && st.os >= SW){
    var dir = st.dir;
    pullTargets().forEach(function(el){
      el.style.transition = 'transform .35s cubic-bezier(.28,.11,.32,1), opacity .35s';
      el.style.transform = 'translateY(' + (dir === 1 ? -80 : 80) + 'px)';
      el.style.opacity = '0';
    });
    setTimeout(function(){
      go(dir);
      resetPos();
    }, 300);
  } else if(st.mode === 'pull' || st.mode === 'rubber'){
    snapBack();
  }
  st.mode = 'none';
}
touchRoot.addEventListener('touchend', function(){ touchFinish(false); }, {passive:true});
touchRoot.addEventListener('touchcancel', function(){ touchFinish(true); }, {passive:true});

document.addEventListener('click', function(e){
  var b = e.target.closest('.dbtn');
  if(!b || b.classList.contains('loading')) return;
  var name = b.getAttribute('data-name') || '文件';
  var url = b.getAttribute('data-url') || '';
  if(!url || /^(javascript|data|vbscript):/i.test(url.trim())){ showToast('文件暂未上传'); return; }
  analyticsTrack('download',name,SECTIONS[cur] ? SECTIONS[cur].id : 'downloads');
  var a = document.createElement('a');
  a.href = url;
  if (/^https?:\/\//i.test(url) && new URL(url,window.location.href).origin !== window.location.origin) {
    a.target = '_blank';
    a.rel = 'noopener';
  } else {
    a.setAttribute('download','');
  }
  document.body.appendChild(a); a.click(); a.remove();
  b.classList.add('loading');
  b.innerHTML = '<svg style="width:16px;height:16px" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M12 3v12M7 10l5 5 5-5"/></svg>';
  var spin = b.querySelector('svg');
  spin.style.animation = 'spin .8s linear infinite';
  setTimeout(function(){
    b.classList.remove('loading');
    b.classList.add('done');
    b.innerHTML = '<svg style="width:16px;height:16px" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M4.5 12.5l5 5 10-11"/></svg>';
    showToast(name + ' 开始下载');
    setTimeout(function(){
      b.classList.remove('done');
      b.innerHTML = b.classList.contains('app-download') ? '立即下载' : '下载';
    }, 1000);
  }, 600);
});

var mode = window.__themeMode || 'system';
function applyTheme(m){
  var dark = m === 'dark' || (m === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
  document.documentElement.setAttribute('data-theme', dark ? 'dark' : 'light');
  if(window.__dsjieSyncThemeColor) window.__dsjieSyncThemeColor();
  if(window.__dsjieAccent&&typeof window.__dsjieApplyAccent==='function'){
    window.__dsjieApplyAccent(window.__dsjieAccent);
  }
}
function turn(btn){
  btn.classList.add('turn');
  setTimeout(function(){ btn.classList.remove('turn'); }, 420);
}
var themeBtn = document.getElementById('themeBtn');
function cycle(e){
  if(e) e.stopPropagation();
  mode = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
  applyTheme(mode);
  try{ localStorage.setItem('dsjie_theme', mode); }catch(e){}
  if(themeBtn){ turn(themeBtn); themeBtn.setAttribute('aria-pressed', mode === 'dark' ? 'true' : 'false'); }
}
if(themeBtn){ themeBtn.setAttribute('aria-pressed', document.documentElement.getAttribute('data-theme') === 'dark' ? 'true' : 'false'); themeBtn.addEventListener('click', cycle); }
if(window.matchMedia){
  var colorScheme = window.matchMedia('(prefers-color-scheme: dark)');
  var followSystem = function(){ if(mode === 'system') applyTheme('system'); };
  if(colorScheme.addEventListener) colorScheme.addEventListener('change', followSystem);
  else if(colorScheme.addListener) colorScheme.addListener(followSystem);
}

/* toast 队列：连发逐条显示（每条约 2.6s），不再互相覆盖；
   与当前/队尾相同文案去重，队列最多积压 3 条，多的丢最旧的待显条。 */
var toastQueue = [], toastShowing = false;
function showToast(msg){
  msg = String(msg == null ? '' : msg);
  if (!msg) return;
  var t = document.getElementById('toast');
  if (!t) return;
  if ((toastShowing && t.textContent === msg) || toastQueue[toastQueue.length - 1] === msg) return;
  toastQueue.push(msg);
  if (toastQueue.length > 3) toastQueue.splice(0, toastQueue.length - 3);
  if (!toastShowing) nextToast();
}
function nextToast(){
  var t = document.getElementById('toast');
  if (!t || !toastQueue.length) { toastShowing = false; return; }
  toastShowing = true;
  t.textContent = toastQueue.shift();
  t.classList.add('show');
  clearTimeout(t._h);
  t._h = setTimeout(function(){
    t.classList.remove('show');
    /* 等淡出（.3s 过渡）过半再显下一条，两条之间有呼吸感不粘连 */
    setTimeout(nextToast, 180);
  }, 2600);
}
window.showToast = showToast;

/* 首屏揭幕：脚本在 body 末尾，执行到这里 DOM 已就绪，不再写死等 900ms。
   双 rAF 等浏览器画完第一帧（loader）再揭幕，保留 .6s fadeup 淡入、不闪；
   后台标签页 rAF 可能被节流，350ms 定时器兜底。JS 整体失败时 base.css
   的 CSS 动画兜底（2.5s）也会把内容显示出来。 */
(function revealStage(){
  var done = false;
  function reveal(){
    if (done) return;
    done = true;
    document.documentElement.setAttribute('data-loaded','');
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', reveal);
  } else if (window.requestAnimationFrame) {
    requestAnimationFrame(function(){ requestAnimationFrame(reveal); });
    setTimeout(reveal, 350);
  } else {
    reveal();
  }
})();

document.addEventListener('click', function(e){
  /* 只认带 data-curl 的联系/博客按钮；地图入口同为 .contact 样式但无 data-curl，由 map.js 处理 */
  var b = e.target && e.target.closest && (e.target.closest('.contact[data-curl]'));
  if(!b) return;
  var u = (b.getAttribute('data-curl') || '').trim();
  if(!u){ showToast('链接暂未设置'); return; }
  /* mailto: 在没有邮件应用的设备上点了毫无反应：改复制邮箱并明确提示，
     访客粘贴到任意邮箱即可联系；复制失败才回退到打开邮件应用。 */
  var mail = u.match(/^mailto:([^?]+)/i);
  if(mail){
    var addr = mail[1];
    try { addr = decodeURIComponent(addr); } catch(err) { /* 原样用 */ }
    var copied = function(){ showToast('邮箱已复制：' + addr); };
    var fallback = function(){
      var ta = document.createElement('textarea');
      ta.value = addr;
      ta.style.position = 'fixed';
      ta.style.opacity = '0';
      document.body.appendChild(ta);
      ta.select();
      var ok = false;
      try { ok = document.execCommand('copy'); } catch(err) { ok = false; }
      ta.remove();
      if(ok) copied();
      else { showToast('联系邮箱：' + addr); location.href = u; }
    };
    if(navigator.clipboard && navigator.clipboard.writeText){
      navigator.clipboard.writeText(addr).then(copied, fallback);
    } else fallback();
    return;
  }
  if(/^tel:/i.test(u)){ showToast('正在打开拨号…'); location.href = u; return; }
  showToast('正在打开链接…');
  setTimeout(function(){ location.href = u; }, 180);
});

var contentVersion = window.__CONTENT_VERSION || '';
var siteVersion = window.__SITE_VERSION || '';
function applyContentUpdate(snapshot){
  if(!snapshot || !Array.isArray(snapshot.sections) || !snapshot.sections.length) return;
  var currentId = SECTIONS[cur] && SECTIONS[cur].id;
  var scrollTop = scrollBox().scrollTop;
  SECTIONS = snapshot.sections;
  N = SECTIONS.length;
  var updatedIndex = SECTIONS.findIndex(function(section){ return section.id === currentId; });
  cur = updatedIndex >= 0 ? updatedIndex : Math.min(cur, N - 1);
  window.RADAR = snapshot.radar || [];
  window.GBOOK = snapshot.gbook || [];
  if (typeof snapshot.gbookTotal === 'number') gTotal = snapshot.gbookTotal;
  window.__SITE_NAME = snapshot.siteName || window.__SITE_NAME;
  window.__NICKNAME = snapshot.nickname || window.__NICKNAME;
  if(window.BIRTHDAY_CONFIG && snapshot.birthdayYear) window.BIRTHDAY_CONFIG.year = snapshot.birthdayYear;
  gData = window.GBOOK;
  document.documentElement.setAttribute('data-section', SECTIONS[cur].id);
  var keepDrafts = captureDrafts(mainScroll);
  mainScroll.innerHTML = SECTIONS[cur].html;mainScroll.classList.remove("sec-in");void mainScroll.offsetWidth;mainScroll.classList.add("sec-in");
  applyOnlineCount();
  applyShowMore();
  gPaint();
  restoreDrafts(mainScroll, keepDrafts);
  drawRadar();
  scrollBox().scrollTop = scrollTop;
}
function hotSwapShell(snapshot){
  fetch(location.href,{cache:'no-store'}).then(function(r){ return r.text(); }).then(function(html){
    var doc=new DOMParser().parseFromString(html,'text/html');
    var fs=document.querySelector('.side'), fd=doc.querySelector('.side');
    if(!fd||!fs){ throw new Error('shell side missing'); }
    var dt=scrollBox().scrollTop;
    fs.innerHTML=fd.innerHTML;
    applyOnlineCount();
    var om=document.head.querySelectorAll('style,link[rel="stylesheet"],meta[name="description"],meta[name="keywords"],meta[property^="og:"]');
    var nm=doc.head.querySelectorAll('style,link[rel="stylesheet"],meta[name="description"],meta[name="keywords"],meta[property^="og:"]');
    var k;
    for(k=0;k<om.length;k++){ if(om[k].parentNode){ om[k].parentNode.removeChild(om[k]); } }
    for(k=0;k<nm.length;k++){ document.head.appendChild(nm[k].cloneNode(true)); }
    if(doc.title){ document.title=doc.title; }
    var wt=document.querySelector('.wintitle'), fw=doc.querySelector('.wintitle');
    if(wt){ if(fw){ wt.textContent=fw.textContent; } }
    scrollBox().scrollTop=dt;
  }).catch(function(){
    try{
      sessionStorage.setItem('liveYW',String(scrollY||0));
      var d=scrollBox(); if(d){ sessionStorage.setItem('liveYD',String(d.scrollTop||0)); }
    }catch(e){}
    window.location.reload();
  });
}
function checkContentUpdates(){
window.checkContentUpdates = checkContentUpdates;
  if(!window.__dsjieForce && window.__dsjieLiveWs===1){ if(!window.__ccuT){window.__ccuT=setTimeout(function(){window.__ccuT=null;checkContentUpdates();},5000);} return; }
  if(document.visibilityState === 'visible'){
    fetch('content_updates.php?since=' + encodeURIComponent(contentVersion), {
      cache: 'no-cache',
      headers: {'Accept':'application/json'}
    }).then(function(response){
      if(!response.ok) throw new Error('内容更新检查失败：HTTP ' + response.status);
      return response.json();
    }).then(function(snapshot){
      if(!snapshot || !snapshot.ok) throw new Error((snapshot && snapshot.error) || '内容更新响应无效');
      if(snapshot.changed){
        var active = document.activeElement;
        var editing = (active && active.matches && active.matches('input,textarea,select,[contenteditable="true"]')) ||
          document.querySelector('.gres.open');
        if(editing) return;
        if(snapshot.siteVersion && siteVersion && snapshot.siteVersion !== siteVersion){
          hotSwapShell(snapshot); siteVersion = snapshot.siteVersion;
        }
        applyContentUpdate(snapshot);
        contentVersion = snapshot.version;
      }
    }).catch(function(error){
      console.warn(error);
    });
  }
  if(!window.__ccuT){window.__ccuT=setTimeout(function(){window.__ccuT=null;checkContentUpdates();},5000);}
}
window.__ccuT=setTimeout(function(){window.__ccuT=null;checkContentUpdates();},5000);
/* 导航滑块定位 —— 滑块挂到按钮所在的容器里，容器滚动时不会错位 */
function navPos(){
  function put(box,el){
    if(!box||!el) return;
    if(window.getComputedStyle(box).position==='static') box.style.position='relative';
    var sl=null;
    for(var i=0;i<box.children.length;i++){
      if(box.children[i].classList&&box.children[i].classList.contains('navslid')){ sl=box.children[i]; break; }
    }
    if(!sl){ sl=document.createElement('div'); sl.className='navslid'; box.appendChild(sl); }
    sl.style.width=el.offsetWidth+'px';
    sl.style.height=el.offsetHeight+'px';
    sl.style.transform='translate3d('+el.offsetLeft+'px,'+el.offsetTop+'px,0)';
    sl.style.opacity='1';
  }
  var dn=document.querySelector('.navcol .navbtn.on');
  if(dn) put(dn.parentNode, dn);
  document.querySelectorAll('.prog').forEach(function(box){
    var active=box.querySelector('.pd.on');
    if(active) put(box, active);
  });
}
/* 滑块在导航容器内随内容一起滚，滚动不改变相对位置，不再监听 scroll 逐帧读布局 */
if(document.fonts&&document.fonts.ready)document.fonts.ready.then(function(){navPos();});
window.addEventListener('resize',function(){navPos();gup();});
navPos();gup();
/* v149: 双击首页标题(.dname) 新窗口进入后台入口 */
document.querySelectorAll(".dname").forEach(function(el){el.style.cursor="pointer";el.setAttribute("title","双击进入管理后台");el.addEventListener("dblclick",function(){window.open("admin/index.php","_blank");});});
/* 折叠展开（原 index_part3 内联脚本抽出）：data-fold 按钮切换同板块 .folded 条目 */
window.fsmx = function(b){
  var now = +new Date();
  if (b.__ft && now - b.__ft < 400) return;
  b.__ft = now;
  var sect = b.closest('.sect');
  if (!sect) return;
  var items = sect.querySelectorAll('.folded');
  var isOpen = b.getAttribute('data-open') === '1';
  var total = Number(b.getAttribute('data-total') || items.length || 0);
  if (!isOpen) {
    items.forEach(function(x){ x.classList.remove('folded'); x.style.display = ''; });
    b.setAttribute('data-open', '1');
    b.setAttribute('aria-expanded', 'true');
    b.textContent = '收起';
    if (typeof applyTlClamp === 'function') applyTlClamp();
  } else {
    items.forEach(function(x){ x.classList.add('folded'); x.style.display = 'none'; });
    b.setAttribute('data-open', '0');
    b.setAttribute('aria-expanded', 'false');
    b.textContent = '查看更多（还有 ' + total + ' 条）';
  }
};
