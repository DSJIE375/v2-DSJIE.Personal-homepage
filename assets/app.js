var SECTIONS = window.__SECTIONS || [];
var N = SECTIONS.length;
var deskScroll = document.querySelector('.scroll');
var mobScroll = document.querySelector('.mscroll'); var heroEl = document.querySelector('.mob .mhero'); var MOB_HERO = heroEl ? heroEl.outerHTML : ''; if(heroEl) heroEl.parentNode.removeChild(heroEl);
var cur = 0, cooling = false;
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
  if (document.visibilityState === 'hidden') return;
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
document.addEventListener('click',function(e){
  var control = e.target && e.target.closest ? e.target.closest('button,a,[role="button"]') : null;
  if (!control || control.closest('.dbtn')) return;
  var label = control.getAttribute('aria-label') || control.getAttribute('data-name') || control.textContent || '';
  label = label.replace(/\s+/g,' ').trim();
  if (label) {
    var section = control.closest('.sect');
    var module = section ? (SECTIONS[cur] && SECTIONS[cur].id || 'site') : (control.closest('.navitems,.navcol,.mmenu-panel,.mitem') ? 'navigation' : (control.closest('.side,.mhero') ? 'profile' : 'site'));
    analyticsTrack(control.tagName === 'A' ? 'link_click' : 'button_click',label,module);
  }
},true);
var COOLDOWN = 500; render(0);

var lb = document.getElementById('lb');
var lbList = [], lbIdx = 0, lbGuard = 0;
function lbRender(){
  var c = lbList[lbIdx];
  if(!c) return;
  lb.querySelector('.lbimg').innerHTML = c.querySelector('.gimg').outerHTML;
  var cap = c.querySelector('p'), dt = c.querySelector('.gdate');
  lb.querySelector('.lbcap').innerHTML = (cap ? cap.textContent : '') + (dt ? '<i>' + dt.textContent + '</i>' : '');
  lb.querySelector('.lbno').textContent = (lbIdx + 1) + ' / ' + lbList.length;
  var multi = lbList.length > 1;
  lb.querySelector('.lbprev').style.display = multi ? '' : 'none';
  lb.querySelector('.lbnext').style.display = multi ? '' : 'none';
}
function lbOpen(cell){
  var root = cell.closest('.scroll') || cell.closest('.mscroll');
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
function lbClose(){ lb.classList.remove('on'); }
document.addEventListener('click', function(e){
  if(Date.now() - lbGuard < 350) return;
  var t = e.target;
  if(t.closest && t.closest('.gcell')){ lbOpen(t.closest('.gcell')); return; }
  if(t.classList && t.classList.contains('lb')){ lbClose(); return; }
  if(t.classList && t.classList.contains('lbclose')){ lbClose(); return; }
  if(t.classList && t.classList.contains('lbprev')){ lbGo(-1); return; }
  if(t.classList && t.classList.contains('lbnext')){ lbGo(1); return; }
});
document.addEventListener('keydown', function(e){
  if(!lb.classList.contains('on')) return;
  if(e.key === 'Escape') lbClose();
  else if(e.key === 'ArrowLeft') lbGo(-1);
  else if(e.key === 'ArrowRight') lbGo(1);
});
var lbTx = 0, lbTy = 0;
lb.addEventListener('touchstart', function(e){ lbTx = e.touches[0].clientX; lbTy = e.touches[0].clientY; }, {passive:true});
lb.addEventListener('touchend', function(e){
  var dx = e.changedTouches[0].clientX - lbTx;
  var dy = e.changedTouches[0].clientY - lbTy;
  if(Math.abs(dx) > 50 && Math.abs(dx) > Math.abs(dy)){ lbGuard = Date.now(); lbGo(dx < 0 ? 1 : -1); }
}, {passive:true});

var GKEY = 'dsjie_guestbook_v1';
var gData = null;
function gesc(s){ return String(s).replace(/[&<>"]/g, function(c){ return c==='&' ? '&amp;' : (c==='<' ? '&lt;' : (c==='>' ? '&gt;' : '&quot;')); }); }
function gmask(m){ var i=m.indexOf('@'); if(i<1) return m; return m.slice(0,1)+'***'+m.slice(i); }
function gnow(){ var d=new Date(); function p(x){ return (x<10?'0':'')+x; } return d.getFullYear()+'-'+p(d.getMonth()+1)+'-'+p(d.getDate())+' '+p(d.getHours())+':'+p(d.getMinutes()); }
function gload(){ try{ var a=JSON.parse(localStorage.getItem(GKEY)); if(a && a.length) return a; }catch(e){} return [{id:'s1', qq:'10001', email:'xiaoming@example.com', text:'主页做得真简洁，黑白配色太好看了，收藏了！', time:'2026-10-15 20:12', replies:[{id:'s1r1', qq:'站长 DSJIE', email:'dsjie@example.com', text:'感谢支持！这版改了挺久，欢迎常来。', time:'2026-10-15 21:03'}]}, {id:'s2', qq:'20002', email:'lisi@example.com', text:'请问作品里的博客是用 PHP 写的吗？求技术栈分享。', time:'2026-10-16 09:40', replies:[]}, {id:'s3', qq:'30003', email:'wangwu@example.com', text:'从随笔过来的，写得挺实在，继续加油。', time:'2026-10-16 10:05', replies:[]}]; }
function gAll(){ if(!gData) gData = (window.GBOOK || []); return gData; }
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
    .then(function(j){ if(j && j.ok){ if(j.messages) gData = j.messages; okCb && okCb(j); } else { showToast((j && j.msg) || '操作失败'); } })
    .catch(function(){ showToast('网络异常，请稍后重试'); })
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
function gtag(role){ if(role==='master') return '<span class="gbadge bmaster">站长</span>'; if(role==='dev') return '<span class="gbadge bdev">开发者</span>'; return ''; }
function gReplyHTML(r){ return '<div class="greply"><div class="gmhead">'+gAv(r.qq)+gtag(r.role)+'<span class="gmtime">'+gesc(r.time)+'</span></div><p class="gmtext">'+gesc(r.text)+'</p><span class="gmmail">'+gesc(gmask(r.email))+'</span></div>'; }
function gMsgHTML(m){
  var replies = m.replies || [];
  var openReplies = !!(window.__gRepliesOpen && window.__gRepliesOpen[m.id]);
  var visibleReplies = openReplies ? replies : replies.slice(0, 3);
  var reps = replies.length ? '<div class="greplies">'+visibleReplies.map(gReplyHTML).join('')+
    (replies.length > 3 ? '<button class="showmore foldbtn" type="button" data-replies-toggle data-message-id="'+gesc(m.id)+'" data-open="'+(openReplies ? '1' : '0')+'">'+
    (openReplies ? '收起回复' : '查看更多回复（还有 '+(replies.length - 3)+' 条）')+'</button>' : '')+'</div>' : '';
  return '<div class="gmsg" data-id="'+gesc(m.id)+'"><div class="gmhead">'+gAv(m.qq)+gtag(m.role)+'<span class="gmtime">'+gesc(m.time)+'</span></div><p class="gmtext">'+gesc(m.text)+'</p><div class="gmact"><button class="gbtn gre-btn" type="button">回复</button><span class="gmmail">'+gesc(gmask(m.email))+'</span></div><form class="gres" autocomplete="off"><div class="grow"><input class="gif rqq" type="text" inputmode="numeric" maxlength="12" placeholder="你的 QQ 号"><input class="gif remail" type="text" placeholder="你的邮箱"></div><input class="gif rpass" type="password" maxlength="30" placeholder="身份校验码（普通回复可留空）"><textarea class="gif rtext" rows="2" maxlength="200" placeholder="回复内容（200 字内）"></textarea><button class="gsubmit2" type="submit">提交回复</button></form>'+reps+'</div>';
}
function gPaint(){
  var a = gAll();
  var open = !!window.__gopen;
  var n = open ? a.length : Math.min(5, a.length);
  var html = a.length ? a.slice(0, n).map(gMsgHTML).join('') : '<div class="stbox st-empty" role="status"><span class="st-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5h16v11H9l-5 4z"/><path d="M8 10h8"/></svg></span><p class="st-title">还没有留言</p><p class="st-desc">来都来了，说一句吧。</p></div>';
  if (a.length > 5) {
    html += '<button class="showmore foldbtn" type="button" data-gfold data-open="' + (open ? '1' : '0') + '">' + (open ? '收起' : '查看更多（还有 ' + (a.length - 5) + ' 条）') + '</button>';
  }
  document.querySelectorAll('.gmsgs').forEach(function(el){ el.innerHTML = html; });
  document.querySelectorAll('.rpass').forEach(function(el){ el.hidden = true; });
}

function toggleGuestbookMore(button){
  if (!button) return;
  var isOpen = button.getAttribute('data-open') === '1';
  window.__gopen = !isOpen;
  gPaint();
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
    if(!gOKqq(qq)){ showToast('QQ 号需为 5-12 位数字'); return; }
    if(!gOKmail(mail)){ showToast('邮箱格式不正确'); return; }
    if(!txt){ showToast('留言内容不能为空'); return; }
    gpost({action:'add_msg', qq:qq, email:mail, text:txt, pass:pw}, function(){ analyticsTrack('guestbook_submit','发表留言','guestbook'); gPaint(); f.reset(); showToast('留言成功，感谢！'); }, submitButton);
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
    if(!gOKqq(rq)){ showToast('QQ 号需为 5-12 位数字'); return; }
    if(!gOKmail(rm)){ showToast('邮箱格式不正确'); return; }
    if(!rt){ showToast('回复内容不能为空'); return; }
    gpost({action:'add_reply', id:id, qq:rq, email:rm, text:rt, pass:rpw}, function(){ analyticsTrack('guestbook_reply','提交回复','guestbook'); gPaint(); showToast('回复成功！'); }, submitButton);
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
    g.textContent = mob ? '内容滑到底后，继续上滑即可切换板块' : '滚动到底后，继续滚轮下滚即可切换板块';
    g.classList.add('show');
    setTimeout(function(){ g.classList.remove('show'); }, 4200);
    try{ localStorage.setItem('dsjie_guide','1'); }catch(e){}
  }, 1600);
})();

var mMenuBtn = document.getElementById('mmenuBtn');
var mMenuPanel = document.querySelector('.mmenu-panel');
if(mMenuBtn && mMenuPanel){
  mMenuBtn.addEventListener('click', function(e){
    e.stopPropagation();
    var open = mMenuPanel.classList.toggle('open');
    mMenuBtn.classList.toggle('on', open);
  });
  mMenuPanel.addEventListener('click', function(e){
    var it = e.target && e.target.closest ? e.target.closest('.mitem') : null;
    if(!it) return;
    var idx = parseInt(it.getAttribute('data-i'), 10);
    mMenuPanel.classList.remove('open');
    mMenuBtn.classList.remove('on');
    if(!isNaN(idx)) render(idx);
  });
  document.addEventListener('click', function(e){
    if(mMenuPanel.classList.contains('open') && !mMenuPanel.contains(e.target) && !(mMenuBtn.contains && mMenuBtn.contains(e.target))){
      mMenuPanel.classList.remove('open');
      mMenuBtn.classList.remove('on');
    }
  });
  document.addEventListener('keydown', function(e){
    if(e.key === 'Escape' && mMenuPanel.classList.contains('open')){
      mMenuPanel.classList.remove('open');
      mMenuBtn.classList.remove('on');
    }
  });
}

function applyShowMore(){
  [deskScroll,mobScroll].forEach(function(root){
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
  var g = e.target && e.target.closest && e.target.closest('[data-gfold]');
  if (g) { window.__gopen = !window.__gopen; if (typeof gPaint === 'function') gPaint(); }
});

function render(i){
  cur = ((i % N) + N) % N;
  var s = SECTIONS[cur].html;
  var sectionLabels = {about:'关于',works:'作品',essays:'笔记',gallery:'图库',updates:'动态',friends:'友链',downloads:'下载',guestbook:'留言',app:'App',copyright:'版权'};
  analyticsTrack('section_view',sectionLabels[SECTIONS[cur].id] || SECTIONS[cur].id,SECTIONS[cur].id);
  deskScroll.innerHTML = s;deskScroll.classList.remove("sec-in");void deskScroll.offsetWidth;deskScroll.classList.add("sec-in");
  mobScroll.innerHTML = (cur === 0 ? MOB_HERO : '') + s;mobScroll.classList.remove("sec-in");void mobScroll.offsetWidth;mobScroll.classList.add("sec-in");
  applyOnlineCount();
  deskScroll.scrollTop = 0;
  mobScroll.scrollTop = 0;
  document.querySelectorAll('.navbtn,.mtabbtn,.mitem').forEach(function(b){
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
  var dm = document.querySelector('.mtabbtn.on');
  if(typeof navPos==='function')navPos();if(typeof gup==='function')gup();
  if(dn) dn.scrollIntoView({block:'nearest'});
  if(dm) dm.scrollIntoView({inline:'nearest',block:'nearest'});
  document.querySelectorAll('.prog').forEach(function(p){
    var dots = p.querySelectorAll('.pd');
    if(dots.length !== N){
      var h = '<span class="pnum">' + (cur+1) + '/' + N + '</span>';
      for(var q=0;q<N;q++){
        var dotName = sectionLabels[SECTIONS[q].id] || SECTIONS[q].id;
        h += '<button type="button" class="pd' + (q===cur ? ' on' : '') + '" data-i="' + q + '" aria-label="切换到' + dotName + '" title="' + dotName + '"><span>' + dotName + '</span></button>';
      }
      p.innerHTML = h;
    } else {
      p.querySelector('.pnum').textContent = (cur+1)+'/'+N;
      dots.forEach(function(d,k){
        d.classList.toggle('on', k===cur);
        d.setAttribute('data-i',k);
        d.setAttribute('aria-label','切换到' + (sectionLabels[SECTIONS[k].id] || SECTIONS[k].id));
        d.title = sectionLabels[SECTIONS[k].id] || SECTIONS[k].id;
      });
    }
  });

  document.querySelectorAll('.prog .pd.on').forEach(function(a){ if(a.scrollIntoView) a.scrollIntoView({inline:'center',block:'nearest',behavior:'smooth'}); }); applyShowMore();
  var _w=document.querySelector('.window'); if(_w){ _w.scrollTop=0; _w.scrollLeft=0; } window.scrollTo(0,0); gPaint();if(typeof navPos==='function')navPos();if(typeof gup==='function')gup();
  drawRadar();
}

function go(dir){
  if(cooling) return;
  var t=cur+dir; if(t<0||t>=N) return; render(t);
  cooling = true;
  setTimeout(function(){ cooling = false; }, COOLDOWN);
}

var lastWheel = 0, lastWheelDir = 0;
var deskWheelRoot = document.querySelector('.winbody') || document.body;

/* v186 滚轮：指哪滚哪
   1. 指针落在横向滚动区（热力图 / 进度胶囊 / 手机菜单）→ 滚轮转成横向滚动
   2. 指针落在任意纵向可滚动元素上 → 交给它自己滚；滚到边界且是主内容区才切换板块
   3. 指针落在侧栏、导航、标题栏这类不可滚动的框架区域 → 不劫持，不误滚正文
   4. 浮层打开时（搜索 / 阅读器 / 灯箱 / 菜单 / 外观面板）完全不接管 */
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
  return !!(document.querySelector('.srch-root.on') || document.querySelector('.mmenu-panel.open') ||
            document.querySelector('.font-pop.show') ||
            (lb && lb.classList.contains('on')) || (eReader && eReader.classList.contains('on')) ||
            document.querySelector('.birthday-overlay'));
}
function sectionFlip(dy){
  var now = Date.now();
  var dir = dy > 0 ? 1 : -1;
  var allow = (dir !== lastWheelDir) || (now - lastWheel >= 480);
  if(!allow) return false;
  var atB = deskScroll.scrollTop >= deskScroll.scrollHeight - deskScroll.clientHeight - 4;
  var atT = deskScroll.scrollTop <= 1;
  if(dy > 0 && atB && cur < N - 1){ lastWheel = now; lastWheelDir = dir; go(1); return true; }
  if(dy < 0 && atT && cur > 0){ lastWheel = now; lastWheelDir = dir; go(-1); return true; }
  return false;
}
deskWheelRoot.addEventListener('wheel', function(e){
  if(document.querySelector('.window.intro')) return;
  if(wheelOverlayOpen()) return;
  var dy = e.deltaY;
  if(!dy) return;
  if(e.deltaMode === 1) dy *= 16;
  else if(e.deltaMode === 2) dy *= (deskScroll.clientHeight || 600);
  var target = e.target;
  var primaryH = target && target.closest ? target.closest('.hm-scroll,.prog,.mmenu-panel') : null;
  var hx = primaryH || wheelScrollAxis(target, 'x');
  if(primaryH && hx){
    var beforeH = hx.scrollLeft;
    hx.scrollLeft += dy;
    if(hx.scrollLeft !== beforeH){ e.preventDefault(); return; }
  }
  var vy = wheelScrollAxis(target, 'y');
  if(vy){
    var canScroll = dy > 0 ? (vy.scrollTop + vy.clientHeight < vy.scrollHeight - 1) : (vy.scrollTop > 0);
    if(canScroll) return;                       /* 交给浏览器原生滚动 */
    if(vy === deskScroll && sectionFlip(dy)){ e.preventDefault(); }
    return;
  }
  if(hx){
    var before = hx.scrollLeft;
    hx.scrollLeft += dy;
    if(hx.scrollLeft !== before){ e.preventDefault(); return; }
  }
  /* 指针在主内容区的内边距 / 空白上：滚主内容，到头再切板块 */
  if(target && target.closest && target.closest('.content')){
    if(!sectionFlip(dy)){ e.preventDefault(); deskScroll.scrollTop += dy; }
    else e.preventDefault();
  }
}, {passive:false});

/* 桌面导航所有按钮统一放在 .navitems 内；不再跨容器搬动 App / 版权按钮。 */

document.querySelectorAll('.navbtn,.mtabbtn').forEach(function(b){
  b.addEventListener('click', function(){
    var tgt = parseInt(b.getAttribute('data-i'),10);
    if(window.dsjieIntroExit) window.dsjieIntroExit();
    render(tgt);
  });
});

/* 随笔全文阅读器：点击卡片弹出整文 */
var eReader = null;
function eRp(){if(eReader){var sc=(eReader.scrollHeight>eReader.clientHeight+4)?eReader:eReader.querySelector(".epanel");if(sc){var m=sc.scrollHeight-sc.clientHeight;var w=(m>0)?Math.min(100,Math.max(0,sc.scrollTop/m*100)):100;var b=eReader.querySelector(".rbar i");if(b)b.style.width=w+"%";}}}function eClose(){if(eReader&&eReader.classList.contains("on")){eReader.classList.add("out");clearTimeout(eReader._ct);eReader._ct=setTimeout(function(){eReader.classList.remove("on","out");},200);}}function openEssay(title, date, html){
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
  var c = ev.target && ev.target.closest && ev.target.closest('.ecard');
  if(!c) return;
  var full = c.querySelector('.efull');
  if(!full) return;
  var th = c.querySelector('h3');
  var dt = c.querySelector('.edate');
  openEssay(th ? th.textContent : '', dt ? dt.textContent : '', full.innerHTML);
});

var SW = 64, ENTER = 6;
var st = {sx:0, sy:0, sTop:0, mode:'none', dir:1, os:0};

mobScroll.addEventListener('touchstart', function(e){
  if(cooling) return;
  st.sx = e.touches[0].clientX;
  st.sy = e.touches[0].clientY;
  st.sTop = mobScroll.scrollTop;
  st.mode = 'none';
  st.os = 0; st.dir = 1;
}, {passive:true});

mobScroll.addEventListener('touchmove', function(e){
  if(cooling) return;
  if(st.mode === 'native') return;
  var dx = e.touches[0].clientX - st.sx;
  var dy = e.touches[0].clientY - st.sy;
  if(st.mode === 'none'){
    if(Math.abs(dx) > 1.4 * Math.abs(dy)){ st.mode = 'native'; return; }
    var atTop = st.sTop <= 0;
    var atBot = st.sTop >= mobScroll.scrollHeight - mobScroll.clientHeight - 4;
    var short = mobScroll.scrollHeight <= mobScroll.clientHeight + 4;
    var pullUp = (short || atBot) && dy < 0 && cur < N - 1;
    var pullDown = (short || atTop) && dy > 0 && cur > 0;
    if((pullUp || pullDown) && Math.abs(dy) > ENTER){
      st.mode = 'pull'; st.dir = dy < 0 ? 1 : -1;
    } else {
      st.mode = 'native'; return;
    }
  }
  if(st.mode !== 'pull') return;
  e.preventDefault();
  st.os = st.dir === 1 ? -dy : dy;
  if(st.os < 0) st.os = 0;
  var ty = st.dir === 1 ? -Math.min(st.os, 80) : Math.min(st.os, 80);
  mobScroll.style.transform = 'translateY(' + ty + 'px)';
  mobScroll.style.opacity = Math.max(0, 1 - st.os / 160);
}, {passive:false});

function resetPos(){
  mobScroll.style.transition = '';
  mobScroll.style.transform = '';
  mobScroll.style.opacity = '';
}

mobScroll.addEventListener('touchend', function(){
  if(st.mode !== 'pull'){ st.mode = 'none'; return; }
  var dir = st.dir;
  if(st.os >= SW){
    mobScroll.style.transition = 'transform .35s cubic-bezier(.28,.11,.32,1), opacity .35s';
    mobScroll.style.transform = 'translateY(' + (st.dir === 1 ? -80 : 80) + 'px)';
    mobScroll.style.opacity = '0';
    setTimeout(function(){
      go(dir);
      resetPos();
    }, 300);
  } else {
    mobScroll.style.transition = 'transform .3s cubic-bezier(.28,.11,.32,1), opacity .3s';
    mobScroll.style.transform = 'translateY(0)';
    mobScroll.style.opacity = '1';
    setTimeout(function(){ resetPos(); }, 320);
  }
  st.mode = 'none';
}, {passive:true});

document.addEventListener('click', function(e){
  var b = e.target.closest('.dbtn');
  if(!b || b.classList.contains('loading')) return;
  var name = b.getAttribute('data-name') || '文件';
  var url = b.getAttribute('data-url') || '';
  if(!url){ showToast('该文件待站长上传，请在后台「下载」中添加'); return; }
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
}
function turn(btn){
  btn.classList.add('turn');
  setTimeout(function(){ btn.classList.remove('turn'); }, 420);
}
var btnD = document.getElementById('themeBtnDesk');
var btnM = document.getElementById('themeBtnMob');
function cycle(e){
  if(e) e.stopPropagation();
  mode = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
  applyTheme(mode);
  try{ localStorage.setItem('dsjie_theme', mode); }catch(e){}
  turn(btnD); turn(btnM);
}
if(btnD) btnD.addEventListener('click', cycle);
if(btnM) btnM.addEventListener('click', cycle);
if(window.matchMedia){
  var colorScheme = window.matchMedia('(prefers-color-scheme: dark)');
  var followSystem = function(){ if(mode === 'system') applyTheme('system'); };
  if(colorScheme.addEventListener) colorScheme.addEventListener('change', followSystem);
  else if(colorScheme.addListener) colorScheme.addListener(followSystem);
}

function showToast(msg){
  var t = document.getElementById('toast');
  t.textContent = msg;
  t.classList.add('show');
  clearTimeout(t._h);
  t._h = setTimeout(function(){ t.classList.remove('show'); }, 2000);
}

setTimeout(function(){
  document.documentElement.setAttribute('data-loaded','');
}, 900);

document.addEventListener('click', function(e){
  var b = e.target && e.target.closest && (e.target.closest('.contact') || e.target.closest('.mcontact'));
  if(!b) return;
  var u = b.getAttribute('data-curl') || '';
  if(u){ location.href = u; } else { showToast('链接暂未配置，请在后台「站点设置」填写'); }
});

var contentVersion = window.__CONTENT_VERSION || '';
var siteVersion = window.__SITE_VERSION || '';
function applyContentUpdate(snapshot){
  if(!snapshot || !Array.isArray(snapshot.sections) || !snapshot.sections.length) return;
  var currentId = SECTIONS[cur] && SECTIONS[cur].id;
  var deskTop = deskScroll.scrollTop;
  var mobTop = mobScroll.scrollTop;
  SECTIONS = snapshot.sections;
  N = SECTIONS.length;
  var updatedIndex = SECTIONS.findIndex(function(section){ return section.id === currentId; });
  cur = updatedIndex >= 0 ? updatedIndex : Math.min(cur, N - 1);
  window.RADAR = snapshot.radar || [];
  window.GBOOK = snapshot.gbook || [];
  window.__SITE_NAME = snapshot.siteName || window.__SITE_NAME;
  gData = window.GBOOK;
  deskScroll.innerHTML = SECTIONS[cur].html;deskScroll.classList.remove("sec-in");void deskScroll.offsetWidth;deskScroll.classList.add("sec-in");
  mobScroll.innerHTML = (cur === 0 ? MOB_HERO : '') + SECTIONS[cur].html;mobScroll.classList.remove("sec-in");void mobScroll.offsetWidth;mobScroll.classList.add("sec-in");
  applyOnlineCount();
  applyShowMore();
  gPaint();
  drawRadar();
  deskScroll.scrollTop = deskTop;
  mobScroll.scrollTop = mobTop;
}
function hotSwapShell(snapshot){
  fetch(location.href,{cache:'no-store'}).then(function(r){ return r.text(); }).then(function(html){
    var doc=new DOMParser().parseFromString(html,'text/html');
    var fs=document.querySelector('.side'), fd=doc.querySelector('.side');
    if(!fd||!fs){ throw new Error('shell side missing'); }
    var dt=deskScroll.scrollTop, mt=mobScroll.scrollTop;
    fs.innerHTML=fd.innerHTML;
    var hm=doc.querySelector('.mob .mhero');
    MOB_HERO=hm?hm.outerHTML:'';
    if(cur===0){
      mobScroll.innerHTML=MOB_HERO+SECTIONS[cur].html;
      mobScroll.classList.remove('sec-in'); void mobScroll.offsetWidth; mobScroll.classList.add('sec-in');
      applyOnlineCount(); applyShowMore(); gPaint(); drawRadar(); mobScroll.scrollTop=mt;
    }
    var om=document.head.querySelectorAll('style,link[rel="stylesheet"],meta[name="description"],meta[name="keywords"],meta[property^="og:"]');
    var nm=doc.head.querySelectorAll('style,link[rel="stylesheet"],meta[name="description"],meta[name="keywords"],meta[property^="og:"]');
    var k;
    for(k=0;k<om.length;k++){ if(om[k].parentNode){ om[k].parentNode.removeChild(om[k]); } }
    for(k=0;k<nm.length;k++){ document.head.appendChild(nm[k].cloneNode(true)); }
    if(doc.title){ document.title=doc.title; }
    var wt=document.querySelector('.wintitle'), fw=doc.querySelector('.wintitle');
    if(wt){ if(fw){ wt.textContent=fw.textContent; } }
    deskScroll.scrollTop=dt; mobScroll.scrollTop=mt;
  }).catch(function(){
    try{
      sessionStorage.setItem('liveYW',String(scrollY||0));
      var d=document.querySelector('.scroll'); if(d){ sessionStorage.setItem('liveYD',String(d.scrollTop||0)); }
      var m=document.querySelector('.mscroll'); if(m){ sessionStorage.setItem('liveYM',String(m.scrollTop||0)); }
    }catch(e){}
    window.location.reload();
  });
}
function checkContentUpdates(){
window.checkContentUpdates = checkContentUpdates;
  if(!window.__dsjieForce && window.__dsjieLiveWs===1){ if(!window.__ccuT){window.__ccuT=setTimeout(function(){window.__ccuT=null;checkContentUpdates();},5000);} return; }
  if(document.visibilityState === 'visible'){
    fetch('content_updates.php?since=' + encodeURIComponent(contentVersion), {
      cache: 'no-store',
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
/* v186: 导航滑块定位 —— 滑块挂到按钮所在的容器里，容器滚动时不会错位 */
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
  var dm=document.querySelector('.mmenu-panel .mitem.on');
  if(dm) put(dm.parentNode, dm);
}
window.addEventListener('scroll',function(){navPos();},true);
window.addEventListener('resize',function(){navPos();gup();});
navPos();gup();
/* v149: 双击首页标题(.dname) 新窗口进入后台入口 */
document.querySelectorAll(".dname").forEach(function(el){el.style.cursor="pointer";el.setAttribute("title","双击进入管理后台");el.addEventListener("dblclick",function(){window.open("admin/index.php","_blank");});});