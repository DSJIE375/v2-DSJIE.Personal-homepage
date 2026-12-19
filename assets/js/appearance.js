/* =====================================================================
   访客外观面板（v186）
   - 挂在标题栏 / 手机顶栏的「Aa」上
   - 可调：配色、字号、字重、行距
   - 改完立即生效，只存在访客自己的 localStorage（仅本人可见、不写回站点）
   - 一键恢复默认；尊重站点在「装修中心」里设的默认值
   ===================================================================== */
(function () {
  'use strict';
  if (window.__dsjieLookReady) return;
  window.__dsjieLookReady = true;

  var d = document.documentElement;
  var KEYS = { accent: 'dsjie_accent', fs: 'dsjie_fs', fw: 'dsjie_fw', lh: 'dsjie_lh', bgBlur: 'dsjie_bg_blur', bgPanel: 'dsjie_bg_panel' };
  var PRESETS = ['#111827', '#ff6900', '#2563eb', '#0f766e', '#b45309', '#9d174d', '#6d28d9'];
  var pop = null, opened = false, curBtn = null;
  var accentFrame = 0, pendingAccent = '';

  function ls(k, dflt) { try { var v = localStorage.getItem(k); return (v === null || v === '') ? dflt : v; } catch (e) { return dflt; } }
  function save(k, v) { try { if (v === '' || v === null) localStorage.removeItem(k); else localStorage.setItem(k, String(v)); } catch (e) {} }
  function contrastText(hex) {
    var channels = [];
    for (var i = 1; i <= 5; i += 2) {
      var value = parseInt(hex.substr(i, 2), 16) / 255;
      channels.push(value <= 0.04045 ? value / 12.92 : Math.pow((value + 0.055) / 1.055, 2.4));
    }
    var luminance = 0.2126 * channels[0] + 0.7152 * channels[1] + 0.0722 * channels[2];
    return (luminance + 0.05) / 0.05 >= 1.05 / (luminance + 0.05) ? '#111827' : '#ffffff';
  }
  function applyAccent(hex) {
    if (typeof window.__dsjieApplyAccent === 'function') window.__dsjieApplyAccent(hex || '');
    else if (hex) {
      d.style.setProperty('--accent', hex);
      d.style.setProperty('--accent-tx', contrastText(hex));
    }
  }
  function applyFs(v) {
    d.style.setProperty('--fz', String((parseInt(v, 10) || 100) / 100));
    rescaleAll();
  }
  function applyFw(v) {
    var n = parseInt(v, 10) || 700;
    if (n === 700) d.style.removeProperty('--fw'); else d.style.setProperty('--fw', String(n));
    d.style.setProperty('--fws', n > 700 ? ((n - 700) * 0.85 / 300).toFixed(2) + 'px' : '0px');
  }
  function applyLh(v) {
    var n = parseInt(v, 10) || 100;
    if (n === 100) d.style.removeProperty('--lhs'); else d.style.setProperty('--lhs', String(n / 100));
  }

  /* ---------- 背景模糊/面板实底（站长设了背景图才有；访客本地覆盖） ---------- */
  function hasBg() { return !!document.getElementById('siteBgCss'); }
  /* 站长默认值在 setup.php 输出的 :root 变量里；必须在套用本地值之前读 */
  var bgDefault = { blur: 4, panel: 45 };
  (function () {
    try {
      var cs = window.getComputedStyle(d);
      var b = parseInt(cs.getPropertyValue('--bg-blur'), 10);
      var p = parseInt(cs.getPropertyValue('--bg-panel'), 10);
      if (!isNaN(b)) bgDefault.blur = Math.max(0, Math.min(20, b));
      if (!isNaN(p)) bgDefault.panel = Math.max(35, Math.min(90, p));
    } catch (e) {}
  })();
  function clampBg(k, v) {
    var n = parseInt(v, 10);
    if (isNaN(n)) return k === 'bgBlur' ? bgDefault.blur : bgDefault.panel;
    return k === 'bgBlur' ? Math.max(0, Math.min(20, n)) : Math.max(35, Math.min(90, n)); /* 面板下限35%保可读 */
  }
  function applyBg() {
    if (!hasBg()) return;
    var b = ls(KEYS.bgBlur, ''), p = ls(KEYS.bgPanel, '');
    if (b === '') d.style.removeProperty('--bg-blur'); else d.style.setProperty('--bg-blur', clampBg('bgBlur', b) + 'px');
    if (p === '') d.style.removeProperty('--bg-panel'); else d.style.setProperty('--bg-panel', clampBg('bgPanel', p) + '%');
  }

  /* ---------- 字号：把每个元素的原始 px 记下来，再乘 --fz ---------- */
  function stampFontSizes(root) {
    var list = [root], all = root.querySelectorAll ? root.querySelectorAll('*') : [], i;
    for (i = 0; i < all.length; i++) list.push(all[i]);
    var keep = d.style.getPropertyValue('--fz');
    d.style.setProperty('--fz', '1');
    for (i = 0; i < list.length; i++) {
      var el = list[i];
      if (!el || el.nodeType !== 1 || el.dataset.fs0) continue;
      var n = parseFloat(window.getComputedStyle(el).fontSize);
      if (n) el.dataset.fs0 = n;
    }
    d.style.setProperty('--fz', keep || '1');
    for (i = 0; i < list.length; i++) {
      var el2 = list[i];
      if (el2 && el2.dataset.fs0 && !el2.style.fontSize) el2.style.fontSize = 'calc(' + el2.dataset.fs0 + 'px * var(--fz,1))';
    }
  }
  function rescaleAll() {
    var all = document.body.querySelectorAll('[data-fs0]');
    for (var i = 0; i < all.length; i++) {
      all[i].style.fontSize = 'calc(' + all[i].dataset.fs0 + 'px * var(--fz,1))';
    }
  }

  /* ---------- 面板 ---------- */
  function build() {
    if (pop) return;
    pop = document.createElement('div');
    pop.className = 'look-pop';
    pop.setAttribute('role', 'dialog');
    pop.setAttribute('aria-label', '外观设置');
    pop.innerHTML =
      '<div class="lk-head"><b>外观设置</b><span>修改仅保存在此浏览器</span></div>' +
      '<div class="lk-sec"><div class="lk-label">配色</div><div class="lk-swatches">' +
      '<button type="button" class="lk-sw lk-auto" data-accent="" title="跟随站点配色" aria-label="跟随站点配色">跟随站点</button>' +
      PRESETS.map(function (c) { return '<button type="button" class="lk-sw" data-accent="' + c + '" style="background:' + c + '" aria-label="配色 ' + c + '"></button>'; }).join('') +
      '<label class="lk-color" title="自定义颜色"><input type="color" aria-label="自定义配色" value="#2563eb"></label>' +
      '</div></div>' +
      '<div class="lk-sec"><div class="lk-label">字号 <b data-v="fs"></b></div><input class="lk-range" type="range" min="50" max="200" step="5" data-k="fs" aria-label="字号"></div>' +
      '<div class="lk-sec"><div class="lk-label">粗细 <b data-v="fw"></b></div><input class="lk-range" type="range" min="200" max="1000" step="100" data-k="fw" aria-label="粗细"></div>' +
      '<div class="lk-sec"><div class="lk-label">行距 <b data-v="lh"></b></div><input class="lk-range" type="range" min="100" max="180" step="5" data-k="lh" aria-label="行距"></div>' +
      (hasBg()
        ? '<div class="lk-sec"><div class="lk-label">背景模糊 <b data-v="bgBlur"></b></div><input class="lk-range" type="range" min="0" max="20" step="1" data-k="bgBlur" aria-label="背景模糊">' +
          '<div class="lk-label" style="margin-top:9px">面板实底 <b data-v="bgPanel"></b></div><input class="lk-range" type="range" min="35" max="90" step="1" data-k="bgPanel" aria-label="面板实底程度">' +
          '<div class="lk-fx-note" style="margin-top:5px">数值越低，面板越透明（最低 35%）</div></div>'
        : '') +
      '<div class="lk-sec"><div class="lk-label">视觉特效</div><div class="lk-fx">' +
      '<div class="lk-fx-row"><span>樱花飘落</span><button type="button" class="lk-switch" data-fx="sakura" role="switch" aria-label="樱花飘落"></button></div>' +
      '<div class="lk-fx-row"><span>雪花飘落</span><button type="button" class="lk-switch" data-fx="snow" role="switch" aria-label="雪花飘落"></button></div>' +
      '<div class="lk-fx-row"><span>枫叶跟随</span><button type="button" class="lk-switch" data-fx="maple" role="switch" aria-label="枫叶跟随"></button></div>' +
      '<div class="lk-fx-row"><span>星光拖尾</span><button type="button" class="lk-switch" data-fx="sparkle" role="switch" aria-label="星光拖尾"></button></div>' +
      '<div class="lk-fx-row"><span>点击气泡</span><button type="button" class="lk-switch" data-fx="bubble" role="switch" aria-label="点击气泡"></button></div>' +
      '<div class="lk-fx-row"><span>点击爱心</span><button type="button" class="lk-switch" data-fx="heart" role="switch" aria-label="点击爱心"></button></div>' +
      '<div class="lk-fx-row"><span>雨滴</span><button type="button" class="lk-switch" data-fx="rain" role="switch" aria-label="雨滴"></button></div>' +
      '<div class="lk-fx-row"><span>气泡上升</span><button type="button" class="lk-switch" data-fx="rise" role="switch" aria-label="气泡上升"></button></div>' +
      '<div class="lk-fx-row"><span>萤火虫</span><button type="button" class="lk-switch" data-fx="firefly" role="switch" aria-label="萤火虫"></button></div>' +
      '<div class="lk-fx-row"><span>生日纸屑</span><button type="button" class="lk-switch" data-fx="confetti" role="switch" aria-label="生日纸屑"></button></div>' +
      '<div class="lk-fx-row"><span>季节自动</span><button type="button" class="lk-switch" data-fx="season" role="switch" aria-label="季节自动"></button></div>' +
      '<div class="lk-fx-note">开启后，飘落效果随季节变化</div>' +
      '</div></div>' +
      '<button type="button" class="lk-clear">清除本地记录</button>' +
      '<div class="lk-clear-confirm" hidden><p>将清除本机保存的引导、隐私同意、外观与特效、语言与音乐偏好、点赞、草稿、收藏和离线缓存，后台外观也会恢复默认。<br>登录状态和隐私统计选择不会清除。清除后页面将自动刷新。<br>说明：离线缓存会在刷新后重新建立；后台编辑页如在其他标签页打开，请先关闭，以免草稿再次写入。</p>' +
      '<div class="lk-clear-btns"><button type="button" class="lk-clear-yes">确认清除</button><button type="button" class="lk-clear-no">取消</button></div></div>' +
      '<button type="button" class="lk-reset">恢复默认外观</button>';
    document.body.appendChild(pop);

    pop.addEventListener('click', function (e) {
      e.stopPropagation();
      var t = e.target;
      if (!t || !t.closest) return;
      var sw = t.closest('.lk-swatches .lk-sw');
      if (sw) { setAccent(sw.getAttribute('data-accent') || ''); return; }
      var fxBtn = t.closest('.lk-switch');
      if (fxBtn && fxBtn.disabled) return;
      if (fxBtn && window.dsjieFx) {
        var name = fxBtn.getAttribute('data-fx');
        window.dsjieFx.set(name, !window.dsjieFx.get()[name]);
        sync();
        return;
      }
      if (t.closest('.lk-clear')) { var c = pop.querySelector('.lk-clear-confirm'); if (c) c.hidden = !c.hidden; return; }
      if (t.closest('.lk-clear-no')) { var c2 = pop.querySelector('.lk-clear-confirm'); if (c2) c2.hidden = true; return; }
      if (t.closest('.lk-clear-yes')) { clearLocalRecords(); return; }
      if (t.closest('.lk-reset')) { resetAll(); return; }
    });
    if (window.dsjieFx) {
      var fx = window.dsjieFx.get();
      pop.querySelectorAll('.lk-switch').forEach(function (b) {
        var name = b.getAttribute('data-fx');
        var on = !!fx[name];
        b.classList.toggle('on', on);
        b.setAttribute('aria-checked', on ? 'true' : 'false');
        /* 季节自动开时樱花/雪花/气泡上升由季节决定，开关暂时让位 */
        var locked = !!fx.season && (name === 'sakura' || name === 'snow' || name === 'rise');
        b.disabled = locked;
        var row = b.closest('.lk-fx-row');
        if (row) row.classList.toggle('lk-fx-locked', locked);
      });
    }
    var color = pop.querySelector('.lk-color input');
    // 取色器拖动期间只在每帧应用一次 CSS 变量，不同步面板、不写 localStorage，避免高频布局/存储开销。
    color.addEventListener('input', function () {
      pendingAccent = color.value;
      if (accentFrame) return;
      var raf = window.requestAnimationFrame || function (fn) { return window.setTimeout(fn, 16); };
      accentFrame = raf(function () {
        accentFrame = 0;
        applyAccent(pendingAccent);
      });
    });
    color.addEventListener('change', function () {
      pendingAccent = color.value;
      save(KEYS.accent, pendingAccent);
      applyAccent(pendingAccent);
      sync();
    });
    pop.querySelectorAll('.lk-range').forEach(function (r) {
      r.addEventListener('input', function () {
        var k = r.getAttribute('data-k');
        if (k === 'fs') { save(KEYS.fs, r.value); applyFs(r.value); }
        if (k === 'fw') { save(KEYS.fw, r.value); applyFw(r.value); }
        if (k === 'lh') { save(KEYS.lh, r.value); applyLh(r.value); }
        if (k === 'bgBlur') { save(KEYS.bgBlur, r.value); applyBg(); }
        if (k === 'bgPanel') { save(KEYS.bgPanel, r.value); applyBg(); }
        sync();
      });
    });
    ['keydown'].forEach(function (ev) {
      pop.addEventListener(ev, function (e) { if (e.key === 'Escape') { e.stopPropagation(); close(); } });
    });
  }

  function setAccent(v) {
    if (v) { save(KEYS.accent, v); applyAccent(v); } else { save(KEYS.accent, ''); applyAccent(''); }
    sync();
  }
  function resetAll() {
    [KEYS.accent, KEYS.fs, KEYS.fw, KEYS.lh, KEYS.bgBlur, KEYS.bgPanel].forEach(function (k) { save(k, ''); });
    applyAccent(''); applyFs(100); applyFw(700); applyLh(100); applyBg();
    if (window.dsjieFx) window.dsjieFx.reset();
    /* 站点默认字号（装修中心里的 ui_font_scale） */
    var UI = window.__UI || {};
    var base = parseInt(UI.font_scale || '100', 10);
    if (base && base !== 100) applyFs(base);
    sync();
    showTip('已恢复默认');
  }

  /* 清除本地记录：只清访客偏好/引导类键，绝不清登录状态与隐私拒绝选择。
     补漏：后台草稿（dsjie_admin_draft_*）、后台收藏、旧版引导键（dsjie_tour_v1~v5）、PWA 离线缓存。
     防写回：置 __dsjieLocalCleared，音乐播放进度等周期写入在本页内停写，刷新后才重新记。 */
  function clearLocalRecords() {
    window.__dsjieLocalCleared = true;
    var exact = ['dsjie_guide','dsjie_tour_v6','dsjie_privacy_ack','dsjie_accent','dsjie_fs','dsjie_fw','dsjie_lh',
      'dsjie_bg_blur','dsjie_bg_panel','dsjie_theme','dsjie_font','dsjie_lang','dsjie_fx','dsjie_pwa_dismissed',
      'dsjie_votes','dsjie_guestbook_v1','dsjie_analytics_visitor','dsjie_uid','dsjie_seen_release',
      'dsjie_admin_favs',
      'mz-mode','mz-vol','mz-mute','mz-collapsed','mz-last'];
    var prefixes = ['dsjie_festival_off_', 'dsjie_admin_draft_', 'dsjie_tour_'];
    try {
      exact.forEach(function (k) { localStorage.removeItem(k); });
      var drop = [];
      for (var i = 0; i < localStorage.length; i++) {
        var k = localStorage.key(i) || '';
        if (k === 'dsjie_optout') continue; // 隐私拒绝选择永远保留
        if (prefixes.some(function (p) { return k.indexOf(p) === 0; })) drop.push(k);
      }
      drop.forEach(function (k) { localStorage.removeItem(k); });
      var sdrop = [];
      for (var j = 0; j < sessionStorage.length; j++) {
        var sk = sessionStorage.key(j) || '';
        if (sk.indexOf('dsjie_') === 0 || sk === 'liveYW' || sk === 'liveYD') sdrop.push(sk);
      }
      sdrop.forEach(function (k) { sessionStorage.removeItem(k); });
    } catch (e) {}
    /* PWA 离线缓存一并清（只清本站 dsjie-sw-*，不动别的站）；
       等缓存删完再刷新，免得刷新抢先把旧缓存又读回来 */
    var cacheDone = Promise.resolve();
    if (window.caches && caches.keys) {
      cacheDone = caches.keys().then(function (keys) {
        return Promise.all(keys.filter(function (k) { return k.indexOf('dsjie-sw-') === 0; })
          .map(function (k) { return caches.delete(k); }));
      }).catch(function () {});
    }
    /* 不动任何 cookie：后台登录 session 与 dsjie_optout 隐私选择都保留 */
    var c = pop && pop.querySelector('.lk-clear-confirm'); if (c) c.hidden = true;
    var yes = pop && pop.querySelector('.lk-clear-yes'); if (yes) yes.disabled = true;
    showTip('已清除，正在刷新…');
    /* 清完自动刷新一遍：外观/引导等立刻回到默认，不用访客自己手动刷。
       最多等缓存清理 1.5 秒，超时也刷，别卡住不动。 */
    var reloaded = false;
    function reloadOnce() { if (!reloaded) { reloaded = true; location.reload(); } }
    setTimeout(reloadOnce, 1500);
    cacheDone.then(function () { setTimeout(reloadOnce, 600); });
  }

  function showTip(txt) {
    if (typeof window.showToast === 'function') { window.showToast(txt); return; }
    var t = document.getElementById('toast');
    if (!t) return;
    t.textContent = txt; t.classList.add('show');
    clearTimeout(t._h); t._h = setTimeout(function () { t.classList.remove('show'); }, 1800);
  }

  function sync() {
    if (!pop) return;
    var accent = ls(KEYS.accent, '');
    pop.querySelectorAll('.lk-swatches .lk-sw').forEach(function (b) {
      b.classList.toggle('on', (b.getAttribute('data-accent') || '') === accent);
    });
    var fs = ls(KEYS.fs, '100'), fw = ls(KEYS.fw, '700'), lh = ls(KEYS.lh, '100');
    pop.querySelector('[data-k="fs"]').value = fs;
    pop.querySelector('[data-k="fw"]').value = fw;
    pop.querySelector('[data-k="lh"]').value = lh;
    pop.querySelector('[data-v="fs"]').textContent = fs + '%';
    pop.querySelector('[data-v="fw"]').textContent = fw;
    pop.querySelector('[data-v="lh"]').textContent = lh + '%';
    if (hasBg()) {
      var bb = clampBg('bgBlur', ls(KEYS.bgBlur, String(bgDefault.blur)));
      var bp = clampBg('bgPanel', ls(KEYS.bgPanel, String(bgDefault.panel)));
      pop.querySelector('[data-k="bgBlur"]').value = bb;
      pop.querySelector('[data-k="bgPanel"]').value = bp;
      pop.querySelector('[data-v="bgBlur"]').textContent = bb + 'px';
      pop.querySelector('[data-v="bgPanel"]').textContent = bp + '%';
    }
    if (window.dsjieFx) {
      var fx = window.dsjieFx.get();
      pop.querySelectorAll('.lk-switch').forEach(function (b) {
        var name = b.getAttribute('data-fx');
        var on = !!fx[name];
        b.classList.toggle('on', on);
        b.setAttribute('aria-checked', on ? 'true' : 'false');
        /* 季节自动开时樱花/雪花/气泡上升由季节决定，开关暂时让位 */
        var locked = !!fx.season && (name === 'sakura' || name === 'snow' || name === 'rise');
        b.disabled = locked;
        var row = b.closest('.lk-fx-row');
        if (row) row.classList.toggle('lk-fx-locked', locked);
      });
    }
    var color = pop.querySelector('.lk-color input');
    if (/^#[0-9a-fA-F]{6}$/.test(accent)) color.value = accent;
  }

  function place(btn) {
    pop.style.left = ''; pop.style.right = ''; pop.style.top = ''; pop.style.bottom = '';
    if (window.matchMedia && window.matchMedia('(max-width: 767px)').matches) return; /* 手机：底部抽屉 */
    var r = btn.getBoundingClientRect();
    pop.style.top = (r.bottom + 10) + 'px';
    if (r.left > window.innerWidth / 2) pop.style.right = (window.innerWidth - r.right) + 'px';
    else pop.style.left = r.left + 'px';
  }

  /* 浮层互斥：打开 Aa 前关掉语言菜单/搜索/分享/播放列表，
     避免多个浮层叠在一起（层级标尺见 tokens.css --z-*，Aa 不再是全站最高） */
  function closeOthers() {
    document.querySelectorAll('.lang-pop.show').forEach(function (el) { el.classList.remove('show'); });
    if (window.dsjieSearch && window.dsjieSearch.close) window.dsjieSearch.close();
    document.querySelectorAll('.share-root:not([hidden])').forEach(function (el) { el.hidden = true; });
    document.body.classList.remove('share-open');
    document.querySelectorAll('.mz-list.on').forEach(function (el) { el.classList.remove('on'); });
  }
  function open(btn) {
    closeOthers();
    build(); sync();
    curBtn = btn || curBtn;
    place(curBtn);
    pop.classList.add('show');
    opened = true;
    if (curBtn) curBtn.setAttribute('aria-expanded', 'true');
    setTimeout(function () {
      var first = pop.querySelector('.lk-sw');
      if (first && window.innerWidth > 767) first.focus({ preventScroll: true });
    }, 40);
  }
  function close() {
    if (!pop) return;
    pop.classList.remove('show');
    opened = false;
    if (curBtn) curBtn.setAttribute('aria-expanded', 'false');
  }

  function boot() {
    try { localStorage.removeItem('dsjie_font'); } catch (e) {}
    d.removeAttribute('data-font');
    stampFontSizes(document.body);
    applyBg();
    /* 新插入的节点：补记字号并套上缩放（切板块后仍然跟随字号设置） */
    if (window.MutationObserver) {
      var pending = false;
      new MutationObserver(function () {
        if (pending) return;
        pending = true;
        setTimeout(function () {
          pending = false;
          var els = document.querySelectorAll('.sect, .side, .gmsgs, .ereader');
          for (var i = 0; i < els.length; i++) if (!els[i].__fsStamped) { els[i].__fsStamped = true; stampFontSizes(els[i]); }
        }, 60);
      }).observe(document.body, { childList: true, subtree: true });
    }
    /* 明暗主题切换后重新套用访客配色 */
    new MutationObserver(function () {
      var ac = ls(KEYS.accent, '');
      if (ac) applyAccent(ac);
    }).observe(d, { attributes: true, attributeFilter: ['data-theme'] });

    ['fontBtn'].forEach(function (id) {
      var b = document.getElementById(id);
      if (!b) return;
      b.setAttribute('aria-haspopup', 'dialog');
      b.setAttribute('aria-expanded', 'false');
      b.setAttribute('title', '外观设置：配色 / 字号 / 粗细 / 行距');
      b.addEventListener('click', function (e) {
        e.preventDefault(); e.stopPropagation();
        if (opened && curBtn === b) close(); else open(b);
      });
    });
    document.addEventListener('keydown', function (e) {
      if (opened && (e.ctrlKey || e.metaKey) && (e.key === 'k' || e.key === 'K')) close();
    });
    document.addEventListener('click', function (e) {
      if (!opened) return;
      if (pop.contains(e.target)) return;
      if (e.target.closest && e.target.closest('#fontBtn')) return;
      close();
    });
    window.addEventListener('resize', function () { if (opened) place(curBtn); });
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
  else boot();

  window.dsjieLook = { open: function () { open(document.getElementById('fontBtn')); }, close: close };
})();
