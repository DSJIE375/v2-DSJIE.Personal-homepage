/* =====================================================================
   后台交互层：7 组导航单页切换 / 全局搜索与收藏 / 未保存提醒与自动草稿
   / 图片拖拽粘贴上传 / 媒体库选图 / 分类标签点选 / 危险操作确认
   ===================================================================== */
(function () {
  'use strict';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return [].slice.call((r || document).querySelectorAll(s)); };

  /* ---------- 小提示条 ---------- */
  /* 日期统一 YYYY-MM-DD HH:mm，不用浏览器本地格式（美式日期） */
  function fmtDateTime(d) {
    function p(x) { return (x < 10 ? '0' : '') + x; }
    return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate()) + ' ' + p(d.getHours()) + ':' + p(d.getMinutes());
  }
  function toast(msg, ok) {
    var old = $('.admin-toast'); if (old) old.remove();
    var d = document.createElement('div');
    d.className = 'admin-toast' + (ok === false ? ' err' : '');
    d.setAttribute('role', 'status');
    d.textContent = msg;
    document.body.appendChild(d);
    setTimeout(function () { d.classList.add('show'); }, 10);
    setTimeout(function () { d.classList.remove('show'); setTimeout(function () { d.remove(); }, 300); }, 3600);
  }
  window.adminToast = toast;

  /* ---------- 自绘确认弹窗（替代原生 confirm，手机上按钮够大好点） ----------
     adminConfirm(msg, {okText, danger, note}) -> Promise<boolean>
     危险判定按动作语义，不按单个关键词：
       不可逆（无法恢复/无法撤销）→ 红；可恢复（进回收站/有快照/留历史/
       数据不删/可撤销）→ 不红，哪怕文案里有「删除/清空/回滚」；
       两者都没写明时，才按删除/清空/清理/移除/拒绝这类破坏性动作判红。
     确认按钮名贴合动作（确定清空/确定回滚/确定恢复…），不再一律「确定删除」。
     可恢复性直接写在正文里，不再自动补一条与正文重复的说明；
     note 只在调用方传了正文之外的补充说明时才显示。
     表单可用 data-confirm-ok / data-confirm-danger="1|0" 显式覆盖判定。 */
  function confirmSemantics(msg) {
    var irreversible = /无法恢复|不能恢复|不可恢复|无法撤销|不能撤销/.test(msg);
    var recoverable = !irreversible && /移入回收站|进回收站|入回收站|回收站里恢复|快照|自动备份|自动存一份|先留一份|留一份历史|不会丢|数据不删|不会被改动|不会被删除|还能退回|可恢复|可以恢复|可撤销|撤销回|恢复显示/.test(msg);
    var danger = irreversible ? true
      : recoverable ? false
      : /彻底删除|清空|清理|删除|移除|拒绝/.test(msg);
    var verb = '';
    if (/拒绝/.test(msg)) verb = '拒绝';
    else if (/彻底删除/.test(msg)) verb = '彻底删除';
    else if (/清空/.test(msg) && !recoverable) verb = '清空';
    else if (/移入回收站|进回收站/.test(msg)) verb = '移入回收站';
    else if (/清理/.test(msg)) verb = '清理';
    else if (/回滚/.test(msg)) verb = '回滚';
    else if (/还原/.test(msg)) verb = '还原';
    else if (/隐藏/.test(msg)) verb = '隐藏';
    /* 删除/移除排在恢复/撤销前：「删除后无法恢复」「删除后可撤销」的动作是删除，
       不能被后半句的「恢复/撤销」抢走按钮名 */
    else if (/删除/.test(msg)) verb = '删除';
    else if (/移除/.test(msg)) verb = '移除';
    else if (/恢复/.test(msg)) verb = '恢复';
    else if (/撤销/.test(msg)) verb = '撤销';
    else if (/修改/.test(msg)) verb = '修改';
    else if (/生成/.test(msg)) verb = '生成';
    else if (/升级/.test(msg)) verb = '升级';
    else if (/应用/.test(msg)) verb = '应用';
    else if (/继续/.test(msg)) verb = '继续';
    return { danger: danger, okText: verb ? '确定' + verb : '确定' };
  }
  var confirmOpen = null;
  function adminConfirm(msg, opts) {
    opts = opts || {};
    if (confirmOpen) return confirmOpen; /* 同一时间只开一个 */
    var note = opts.note || '';
    var sem = confirmSemantics(msg);
    var danger = opts.danger !== undefined ? !!opts.danger : sem.danger;
    var prevFocus = document.activeElement;
    confirmOpen = new Promise(function (resolve) {
      var mask = document.createElement('div');
      mask.className = 'admin-confirm-mask';
      mask.innerHTML = '<div class="admin-confirm" role="alertdialog" aria-modal="true" aria-labelledby="acTitle" aria-describedby="acMsg">'
        + '<h3 id="acTitle"></h3><p id="acMsg"></p>'
        + (note ? '<p class="ac-note"></p>' : '')
        + '<div class="ac-btns"><button type="button" class="ac-cancel">取消</button>'
        + '<button type="button" class="ac-ok' + (danger ? ' danger' : '') + '"></button></div></div>';
      mask.querySelector('#acTitle').textContent = opts.title || '确认操作？';
      mask.querySelector('#acMsg').textContent = msg;
      if (note) mask.querySelector('.ac-note').textContent = note;
      mask.querySelector('.ac-ok').textContent = opts.okText || sem.okText;
      document.body.appendChild(mask);
      requestAnimationFrame(function () { mask.classList.add('show'); });
      function done(ok) {
        document.removeEventListener('keydown', onKey, true);
        mask.classList.remove('show');
        setTimeout(function () { mask.remove(); }, 180);
        confirmOpen = null;
        if (prevFocus && prevFocus.focus) { try { prevFocus.focus({ preventScroll: true }); } catch (e) {} }
        resolve(ok);
      }
      function onKey(e) {
        if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); done(false); }
        if (e.key === 'Enter' && document.activeElement === mask.querySelector('.ac-ok')) { e.preventDefault(); done(true); }
      }
      document.addEventListener('keydown', onKey, true);
      mask.addEventListener('click', function (e) { if (e.target === mask) done(false); });
      mask.querySelector('.ac-cancel').addEventListener('click', function () { done(false); });
      mask.querySelector('.ac-ok').addEventListener('click', function () { done(true); });
      /* 默认焦点给「取消」，防回车/连点误确认 */
      mask.querySelector('.ac-cancel').focus();
    });
    return confirmOpen;
  }
  window.adminConfirm = adminConfirm;

  /* ---------- 未保存提醒 ---------- */
  var dirtyForms = new Set();
  document.addEventListener('input', function (e) {
    /* 即时保存的开关/选项切换后自动保存，不算未保存修改 */
    if (e.target && e.target.hasAttribute && e.target.hasAttribute('data-instant')) return;
    var f = e.target && e.target.closest ? e.target.closest('form') : null;
    if (f && f.hasAttribute('data-autosave')) dirtyForms.add(f);
  });
  document.addEventListener('submit', function (e) {
    if (e.target && e.target.tagName === 'FORM') dirtyForms.delete(e.target);
  }, true);
  window.addEventListener('beforeunload', function (e) {
    if (dirtyForms.size) { e.preventDefault(); e.returnValue = '有未保存的修改，确定离开吗？'; }
  });
  /* 有未保存修改时先弹自绘确认，确认后才执行 fn；无修改直接执行。返回是否已立即执行 */
  function leaveDirtyThen(fn) {
    if (!dirtyForms.size) { fn(); return true; }
    adminConfirm('有未保存的修改，确定切换吗？', {
      okText: '确定切换',
      note: '修改已自动存草稿到本机，回来可以恢复。'
    }).then(function (ok) { if (ok) fn(); });
    return false;
  }

  /* 手机顶栏退出是纯图标钮、紧挨「前台」，误触就直接退出：手机端先确认，
     桌面端按钮带文字不易误触，保持一键退出。有未保存修改时一并提醒。 */
  $$('.logoutf').forEach(function (form) {
    form.addEventListener('submit', function (e) {
      if (window.innerWidth > 767 || form.dataset.logoutOk === '1') return;
      e.preventDefault();
      e.stopPropagation();
      var btn = form.querySelector('button[name="do"]');
      adminConfirm(dirtyForms.size ? '有未保存的修改，确定退出登录吗？' : '确定退出登录吗？', {
        okText: '确定退出',
        note: dirtyForms.size ? '修改已自动保存为本机草稿，重新登录后可恢复。' : ''
      }).then(function (ok) {
        if (!ok) return;
        form.dataset.logoutOk = '1';
        dirtyForms.delete(form);
        if (form.requestSubmit && btn) { try { form.requestSubmit(btn); return; } catch (err) {} }
        form.submit();
      });
    }, true);
  });

  /* ---------- 单页切换（按 data-p，不再依赖顺序） ---------- */
  var sects = $$('.asect');
  var scrollBox = $('.scroll');
  function currentKey() {
    var on = $('.asect.on');
    return on ? on.getAttribute('data-p') : '';
  }
  /* 手机底部胶囊栏：当前项高亮 + 计数 + 横向滚动到可见处，与 go() 同步 */
  var progItems = $$('.prog .pd');
  function visibleProg() {
    return progItems.filter(function (b) { return b.style.display !== 'none'; });
  }
  function syncProg(p, smooth) {
    if (!progItems.length) return;
    var vis = visibleProg();
    var idx = -1;
    progItems.forEach(function (b) {
      var on = b.getAttribute('data-p') === p;
      b.classList.toggle('on', on);
      if (on) b.setAttribute('aria-current', 'page');
      else b.removeAttribute('aria-current');
    });
    vis.forEach(function (b, i) { if (b.getAttribute('data-p') === p) idx = i; });
    var num = $('.prog .pnum');
    if (num) num.textContent = (idx < 0 ? '–' : String(idx + 1)) + '/' + vis.length;
    var cur = idx >= 0 ? vis[idx] : null;
    if (cur && cur.scrollIntoView && window.innerWidth <= 767) {
      cur.scrollIntoView({ inline: 'center', block: 'nearest', behavior: smooth ? 'smooth' : 'auto' });
    }
  }
  function highlightAnchor(anchor) {
    if (!anchor) return;
    var el = document.getElementById(anchor);
    if (!el) return;
    var d = el.closest('details');
    while (d) { d.open = true; d = d.parentElement ? d.parentElement.closest('details') : null; }
    setTimeout(function () {
      el.scrollIntoView({ behavior: 'smooth', block: 'center' });
      el.classList.add('target-flash');
      setTimeout(function () { el.classList.remove('target-flash'); }, 2400);
      var input = el.querySelector('input,textarea,select');
      if (input && window.innerWidth > 767) input.focus({ preventScroll: true });
    }, 60);
  }
  /* 导航入口定位：先找同模块同锚点的入口（如社交账号），没有就退回该模块的无锚点入口。
     搜索跳到字段锚点（set-xxx）时左导航仍高亮所属模块，不会整列失去选中态。 */
  function navButtonFor(p, anchor) {
    if (anchor) {
      var exact = $('.navbtn[data-p="' + p + '"][data-anchor="' + anchor + '"]');
      if (exact) return exact;
    }
    return $('.navbtn[data-p="' + p + '"][data-anchor=""]') || $('.navbtn[data-p="' + p + '"]');
  }
  /* 当前模块口径统一：左导航高亮、侧栏「当前模块」、浏览器标签标题三处同步。
     从社交账号入口进，显示的就是「社交账号」，不是它所在的站点设置页。 */
  function syncModuleMeta(p, anchor) {
    var btn = navButtonFor(p, anchor || '');
    var effAnchor = btn ? (btn.getAttribute('data-anchor') || '') : '';
    $$('.navbtn,.mitem').forEach(function (b) {
      b.classList.toggle('on', b.getAttribute('data-p') === p && (b.getAttribute('data-anchor') || '') === effAnchor);
    });
    var span = btn ? btn.querySelector('span') : null;
    var name = span ? span.textContent.trim() : '';
    if (!name) return;
    var label = $('#adminCurrentModule');
    if (label) label.textContent = name;
    var site = (window.ADMIN_SITE_NAME || '').trim();
    document.title = name + ' · 后台' + (site ? ' · ' + site : '');
    /* 顶栏站名可被截断，title 始终给全称（站名 + 当前模块） */
    var wt = $('.wintitle');
    if (wt) wt.title = (site ? site + ' 后台 · ' : '后台 · ') + name;
  }
  var adminBootAt = Date.now();
  function go(p, anchor, force) {
    /* 数据中心页签锚点：当前页签不是目标时整页切过去 */
    if (p === 'data' && anchor && anchor.indexOf('tab-') === 0) {
      var want = anchor.slice(4);
      var onTab = $('.datatab.on');
      if (!onTab || onTab.id !== anchor) {
        window.location.href = 'index.php?p=data&tab=' + encodeURIComponent(want);
        return true;
      }
      anchor = '';
    }
    var target = sects.filter(function (s) { return s.getAttribute('data-p') === p; })[0];
    if (!target) {
      window.location.href = 'index.php?p=' + encodeURIComponent(p) + (anchor ? '#' + anchor : '');
      return true;
    }
    if (!force && p !== currentKey() && dirtyForms.size) {
      leaveDirtyThen(function () { go(p, anchor, true); });
      return false;
    }
    var changed = p !== currentKey();
    function swap() {
      /* 切模块清掉上一页的保存提示，不跨页残留（进页 800ms 内的锚点定位不清） */
      if (changed && Date.now() - adminBootAt > 800) {
        $$('.flash').forEach(function (f) { f.remove(); });
      }
      sects.forEach(function (s) { s.classList.toggle('on', s === target); });
      syncModuleMeta(p, anchor || '');
      syncProg(p, true);
      syncNavSlid(true);
      if (scrollBox && !anchor) scrollBox.scrollTop = 0;
      try { history.replaceState(null, '', 'index.php?p=' + p + (anchor ? '#' + anchor : '')); } catch (e) {}
      var mp = $('.mmenu-panel'); if (mp) mp.classList.remove('open');
    }
    /* 过渡与前台完全一致：只靠 .asect.on 的 sin 淡入上移 + 子元素错峰。
       不用 View Transition：它与入场动画叠加会闪两遍（交叉淡化完入场动画才开始）。 */
    swap();
    highlightAnchor(anchor);
    keepNavVisible();
    return true;
  }
  /* 导航选中滑块：底色滑到当前项，与前台一致 */
  var navSlid = null;
  function syncNavSlid(animate) {
    var box = $('.navitems'), item = $('.navbtn.on');
    if (!box || !item) return;
    if (!navSlid) {
      navSlid = document.createElement('div');
      navSlid.className = 'navslid';
      box.insertBefore(navSlid, box.firstChild);
      box.classList.add('has-slid');
    }
    if (!animate) navSlid.style.transition = 'none';
    navSlid.style.width = item.offsetWidth + 'px';
    navSlid.style.height = item.offsetHeight + 'px';
    navSlid.style.transform = 'translate(' + item.offsetLeft + 'px,' + item.offsetTop + 'px)';
    navSlid.style.opacity = '1';
    if (!animate) requestAnimationFrame(function () { navSlid.style.transition = ''; });
  }
  window.addEventListener('resize', function () { syncNavSlid(false); });
  window.adminGo = go;
  function keepNavVisible() {
    var box = $('.navitems'), item = $('.navbtn.on');
    if (!box || !item || !box.getClientRects().length) return;
    var br = box.getBoundingClientRect(), ir = item.getBoundingClientRect(), delta = 0;
    if (ir.top < br.top + 8) delta = ir.top - br.top - 8;
    else if (ir.bottom > br.bottom - 8) delta = ir.bottom - br.bottom + 8;
    if (delta && box.scrollBy) box.scrollBy({ top: delta, behavior: 'smooth' });
  }
  $$('.navbtn,.mitem').forEach(function (b) {
    b.addEventListener('click', function (e) {
      if (!sects.length) return;
      e.preventDefault();
      go(b.getAttribute('data-p'), b.getAttribute('data-anchor') || '');
    });
  });
  /* 底部胶囊点击切换；编辑/预览页整页跳转，离开前确认未保存修改 */
  progItems.forEach(function (b) {
    b.addEventListener('click', function (e) {
      if (sects.length) {
        e.preventDefault();
        go(b.getAttribute('data-p'), '');
      } else if (dirtyForms.size) {
        e.preventDefault();
        var href = b.href;
        leaveDirtyThen(function () { window.location.href = href; });
      }
    });
  });
  /* 带锚点进来（搜索/收藏/旧链接）：切到对应模块并高亮 */
  if (location.hash && sects.length) {
    var el = document.getElementById(location.hash.slice(1));
    if (el) {
      var sect = el.closest('.asect');
      if (sect) go(sect.getAttribute('data-p'), location.hash.slice(1));
    }
  }
  if (!location.hash) {
    var curBtn = $('.navbtn.on');
    if (currentKey()) syncModuleMeta(currentKey(), '');
    else if (curBtn) syncModuleMeta(curBtn.getAttribute('data-p'), curBtn.getAttribute('data-anchor') || '');
  }
  keepNavVisible();
  syncNavSlid(false);
  syncProg(currentKey() || (($('.prog .pd.on') || {}).getAttribute ? $('.prog .pd.on').getAttribute('data-p') : ''), false);

  /* ---------- 导航手势：内容区滚到边切换 / 手机左右滑（内容区） ----------
     与前台手感对齐：切换冷却 800ms、滑动阈值 56px、到头不循环。
     鼠标在导航列上滚动只是滚导航列查看（原生滚动，不接管）；
     鼠标在内容区未到底/顶时正常滚内容，到边后继续滚才切换模块；
     手机只在内容区判定左右滑，表单/编辑器/横向滚动区内不触发。 */
  /* 手势步进只走模块本身：跳过带 anchor 的条目（社交账号/背景等），同模块去重 */
  function navBtns() {
    var list = [], seen = {};
    $$('.navcol .navbtn').forEach(function (b) {
      var key = b.getAttribute('data-p');
      if ((b.getAttribute('data-anchor') || '') || seen[key]) return;
      if (b.style.display === 'none') return; /* 已隐藏模块不参与手势步进 */
      seen[key] = true;
      list.push(b);
    });
    return list;
  }
  var gestureCoolingUntil = 0;
  function gestureOverlayOpen() {
    return !!document.querySelector('.mmenu-panel.open, .newmenu.open, .font-pop.show, .media-picker:not([hidden]), .media-lightbox:not([hidden]), .admin-confirm-mask, .fav-panel:not([hidden])')
      || (searchPop && !searchPop.hidden)
      || (searchInput && document.activeElement === searchInput);
  }
  function navIndex() {
    var btns = navBtns(), cur = -1;
    btns.forEach(function (b, i) { if (b.classList.contains('on')) cur = i; });
    if (cur < 0) {
      var key = currentKey();
      btns.forEach(function (b, i) {
        if (cur < 0 && b.getAttribute('data-p') === key) cur = i;
      });
    }
    return cur;
  }
  function canNavStep(dir) {
    var cur = navIndex();
    return cur >= 0 && cur + dir >= 0 && cur + dir < navBtns().length;
  }
  function navStep(dir) {
    var btns = navBtns();
    if (!btns.length) return false;
    var now = Date.now();
    if (now < gestureCoolingUntil) return false;
    var cur = navIndex();
    if (cur < 0) return false;
    var t = cur + dir;
    if (t < 0 || t >= btns.length) return false; /* 到头不循环，与前台一致 */
    gestureCoolingUntil = now + 800;
    var btn = btns[t];
    if (sects.length) {
      return go(btn.getAttribute('data-p'), '') !== false;
    } else {
      /* 编辑/预览页没有单页区块：整页跳转，离开前同样确认未保存修改 */
      var href2 = btn.href;
      return leaveDirtyThen(function () { window.location.href = href2; });
    }
    return true;
  }

  /* 手机滑动切换，与前台 assets/js/home.js 同手感：
     1) 纵向到边拉动（前台同款）：内容滚到底继续上滑 → 下一个模块，
        滚到顶继续下滑 → 上一个；拉动有位移+淡出反馈，满 56px 松手切换，
        不满回弹。未到边时完全交给原生滚动。
     2) 左右滑：左滑下一个、右滑上一个（48px、水平≥1.5倍垂直、800ms 内）。
     起点在表单/编辑器/横向滚动区内不判定；内部纵向可滚元素未到边时不接管。
     注意：.scroll 手机端须 overflow-x:hidden + touch-action:pan-y（见 style.css），
     否则横滑会被原生横向滚动吃掉、只收到 touchcancel。 */
  var swipe = null;
  function swipeBlockedTarget(node) {
    if (!node || !node.closest) return true;
    if (node.closest('input, textarea, select, [contenteditable], .md-src, .media-picker, .media-lightbox, .sh, .prog')) return true;
    var el = node;
    while (el && el !== scrollBox && el !== document.body) {
      if (el.nodeType === 1 && el.scrollWidth > el.clientWidth + 1) {
        var ox = window.getComputedStyle(el).overflowX;
        if (/(auto|scroll|overlay)/.test(ox)) return true;
      }
      el = el.parentElement;
    }
    return false;
  }
  function innerYScrollable(node) {
    var el = node;
    while (el && el !== scrollBox && el !== document.body) {
      if (el.nodeType === 1 && el.scrollHeight > el.clientHeight + 1
          && /(auto|scroll|overlay)/.test(window.getComputedStyle(el).overflowY)) return el;
      el = el.parentElement;
    }
    return null;
  }
  function pullReset(animate) {
    if (!scrollBox) return;
    scrollBox.style.transition = animate ? 'transform .3s cubic-bezier(.28,.11,.32,1), opacity .3s' : '';
    scrollBox.style.transform = '';
    scrollBox.style.opacity = '';
    if (animate) setTimeout(function () { scrollBox.style.transition = ''; }, 320);
  }
  if (scrollBox) {
    scrollBox.addEventListener('touchstart', function (e) {
      swipe = null;
      if (!sects.length) return; /* 编辑/预览页禁用横滑与拉动切模块，避免误触丢稿 */
      if (window.matchMedia && window.matchMedia('(min-width:768px)').matches) return;
      if (e.touches.length !== 1 || gestureOverlayOpen()) return;
      if (swipeBlockedTarget(e.target)) return;
      swipe = {
        x: e.touches[0].clientX, y: e.touches[0].clientY, t: Date.now(),
        sTop: scrollBox.scrollTop, mode: 'none', dir: 1, os: 0,
        innerY: innerYScrollable(e.target)
      };
    }, { passive: true });
    scrollBox.addEventListener('touchmove', function (e) {
      if (!swipe || e.touches.length !== 1) return;
      var dx = e.touches[0].clientX - swipe.x;
      var dy = e.touches[0].clientY - swipe.y;
      if (swipe.mode === 'none') {
        if (Math.abs(dx) > 10 && Math.abs(dx) > 1.2 * Math.abs(dy)) { swipe.mode = 'h'; return; }
        if (Math.abs(dy) <= 6) return;
        if (Math.abs(dx) > 1.4 * Math.abs(dy)) { swipe.mode = 'native'; return; }
        /* 内部纵向可滚元素还没滚到边：交给它自己滚 */
        if (swipe.innerY) {
          var iy = swipe.innerY;
          var iyAtEdge = dy < 0
            ? iy.scrollTop + iy.clientHeight >= iy.scrollHeight - 2
            : iy.scrollTop <= 2;
          if (!iyAtEdge) { swipe.mode = 'native'; return; }
        }
        var atTop = swipe.sTop <= 0;
        var atBot = swipe.sTop >= scrollBox.scrollHeight - scrollBox.clientHeight - 4;
        var short = scrollBox.scrollHeight <= scrollBox.clientHeight + 4;
        var pullUp = (short || atBot) && dy < 0;
        var pullDown = (short || atTop) && dy > 0;
        if (pullUp || pullDown) {
          var pullDir = dy < 0 ? 1 : -1;
          /* 首/末模块没有可切目标：不接管、不淡出，直接原生回弹 */
          if (!canNavStep(pullDir)) { swipe.mode = 'native'; return; }
          swipe.mode = 'pull';
          swipe.dir = pullDir;
        } else { swipe.mode = 'native'; return; }
      }
      if (swipe.mode !== 'pull') return;
      e.preventDefault(); /* 已到边：接管拉动，给位移反馈 */
      swipe.os = swipe.dir === 1 ? -dy : dy;
      if (swipe.os < 0) swipe.os = 0;
      var ty = swipe.dir === 1 ? -Math.min(swipe.os, 80) : Math.min(swipe.os, 80);
      scrollBox.style.transform = 'translateY(' + ty + 'px)';
      scrollBox.style.opacity = Math.max(0, 1 - swipe.os / 160);
    }, { passive: false });
    scrollBox.addEventListener('touchend', function (e) {
      if (!swipe) return;
      var start = swipe;
      swipe = null;
      if (start.mode === 'pull') {
        if (start.os >= 56) {
          scrollBox.style.transition = 'transform .35s cubic-bezier(.28,.11,.32,1), opacity .35s';
          scrollBox.style.transform = 'translateY(' + (start.dir === 1 ? -80 : 80) + 'px)';
          scrollBox.style.opacity = '0';
          setTimeout(function () { var moved = navStep(start.dir); pullReset(!moved); }, 300);
        } else {
          pullReset(true);
        }
        return;
      }
      if (start.mode !== 'h') return; /* 只有判定为横滑才处理，纵向滚动松手不误切 */
      if (!e.changedTouches.length) return;
      var dx = e.changedTouches[0].clientX - start.x;
      var dy = e.changedTouches[0].clientY - start.y;
      if (Date.now() - start.t > 800) return;
      if (Math.abs(dx) < 48 || Math.abs(dx) < 1.5 * Math.abs(dy)) return;
      navStep(dx < 0 ? 1 : -1); /* 左滑下一个，右滑上一个 */
    }, { passive: true });
    scrollBox.addEventListener('touchcancel', function () {
      if (swipe && swipe.mode === 'pull') pullReset(true);
      swipe = null;
    }, { passive: true });
  }

  /* 桌面：内容区滚到底继续向下滚 → 下一个模块；滚到顶继续向上滚 → 上一个。
     到边停稳后累积滚轮位移满 120px 才触发（短页 220px），切换后锁到滚轮安静为止，
     方向反转清零、停顿超 220ms 清零，单事件最多计 50px，切换后 navStep 自带 800ms 冷却防连跳（与前台一致）。
     编辑/预览页（无单页区块）、浮层打开、Ctrl/⌘+滚轮（缩放）、横向滚轮为主、
     指针在内部可滚动元素（文本域/限高列表等）内时都不触发。 */
  var edgeAcc = 0, edgeDir = 0, edgeAt = 0;
  /* 防过冲：内容刚滚动过（惯性还没停）不累积切换；切换后锁到滚轮安静
     350ms 为止，一次手势（含触控板惯性长尾）最多切一个模块。
     之前只靠 800ms 冷却，惯性超过 800ms 还在滚就会连跳，
     在「关于我」这种短页上表现为穿过社交账号直达装修中心。 */
  var lastScrollAt = 0, wheelLockUntilQuiet = false, lastWheelAt = 0;
  if (scrollBox) scrollBox.addEventListener('scroll', function () { lastScrollAt = Date.now(); }, { passive: true });
  function edgeReset() { edgeAcc = 0; edgeDir = 0; }
  if (scrollBox && sects.length) {
    scrollBox.addEventListener('wheel', function (e) {
      if (window.matchMedia && window.matchMedia('(max-width:767px)').matches) return;
      if (e.ctrlKey || e.metaKey || gestureOverlayOpen()) { edgeReset(); return; }
      var dy = e.deltaY;
      if (!dy || Math.abs(e.deltaX) > Math.abs(dy)) { edgeReset(); return; }
      if (e.deltaMode === 1) dy *= 16;
      else if (e.deltaMode === 2) dy *= (scrollBox.clientHeight || 600);
      /* 指针落在内容区内部的纵向可滚动元素上：交给它自己滚，不切换 */
      var el = e.target;
      while (el && el !== scrollBox && el !== document.body) {
        if (el.nodeType === 1 && el.scrollHeight > el.clientHeight + 1
            && /(auto|scroll|overlay)/.test(window.getComputedStyle(el).overflowY)) {
          edgeReset(); return;
        }
        el = el.parentElement;
      }
      var dir = dy > 0 ? 1 : -1;
      var now = Date.now();
      /* 刚切过模块：这一串滚轮（含惯性）全部吞掉，安静 350ms 后才解锁 */
      if (wheelLockUntilQuiet) {
        e.preventDefault();
        if (now - lastWheelAt > 350) wheelLockUntilQuiet = false;
        lastWheelAt = now;
        edgeReset();
        return;
      }
      lastWheelAt = now;
      var atEdge = dir > 0
        ? scrollBox.scrollTop + scrollBox.clientHeight >= scrollBox.scrollHeight - 2
        : scrollBox.scrollTop <= 2;
      if (!atEdge) { edgeReset(); return; } /* 未到边：正常滚内容 */
      /* 内容还在惯性滚动中刚撞到边：先停稳，不把惯性尾巴算成切换意图 */
      if (now - lastScrollAt < 160) { edgeReset(); return; }
      e.preventDefault(); /* 已到边且停稳：吞掉滚动，累积位移判定切换 */
      if (dir !== edgeDir || now - edgeAt > 220) { edgeAcc = 0; edgeDir = dir; }
      edgeAt = now;
      edgeAcc += Math.min(Math.abs(dy), 50);
      /* 短页（本身滚不动）门槛更高，避免在关于我等短页随手一滚就跳走 */
      var scrollable = scrollBox.scrollHeight > scrollBox.clientHeight + 4;
      if (edgeAcc >= (scrollable ? 120 : 220)) {
        edgeReset();
        wheelLockUntilQuiet = true;
        lastWheelAt = now;
        navStep(dir); /* 走 go()，含未保存确认；首/末模块到边不循环 */
      }
    }, { passive: false });
  }

  /* 手机菜单 */
  var mbtn = $('#mMenuBtn'), mpop = $('.mmenu-panel');
  if (mbtn && mpop) {
    mbtn.addEventListener('click', function (e) {
      e.stopPropagation();
      mbtn.classList.toggle('on', mpop.classList.toggle('open'));
    });
    document.addEventListener('click', function (e) {
      if (!mpop.contains(e.target)) { mpop.classList.remove('open'); mbtn.classList.remove('on'); }
    });
  }

  /* 主题切换 */
  var themeBtn = $('#aTheme');
  if (themeBtn) themeBtn.addEventListener('click', function () {
    var next = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
    /* 明暗过渡只在切换瞬间开启，平时无全站常驻 transition */
    var rootEl = document.documentElement;
    rootEl.classList.add('theming');
    clearTimeout(rootEl._themingT);
    rootEl._themingT = setTimeout(function () { rootEl.classList.remove('theming'); }, 320);
    rootEl.setAttribute('data-theme', next);
    try { localStorage.setItem('dsjie_theme', next); } catch (e) {}
    themeBtn.classList.toggle('turn');
  });

  /* 顶栏浮层互斥：搜索下拉 / +新增菜单 / Aa 面板 / 常用面板同时只开一个 */
  function closeTopPops(except) {
    if (except !== 'font') { var fp = $('.font-pop'); if (fp) fp.classList.remove('show'); }
    if (except !== 'new') $$('.newmenu.open').forEach(function (m) { m.classList.remove('open'); });
    if (except !== 'search') { var sp = $('#adminSearchPop'); if (sp) sp.hidden = true; }
    if (except !== 'fav') closeFavPanel();
  }
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') closeTopPops('');
  });

  /* 字号/粗细（沿用旧版偏好键） */
  (function fontPop() {
    var btn = $('#fontBtnDesk'); if (!btn) return;
    function get(k, d) { try { return localStorage.getItem(k) || d; } catch (e) { return d; } }
    function apply() {
      var fs = get('dsjie_fs', '100'), fw = get('dsjie_fw', '700');
      document.documentElement.style.setProperty('--fz', String(parseInt(fs, 10) / 100));
      document.documentElement.style.setProperty('--fw', fw);
    }
    apply();
    var pop = document.createElement('div');
    pop.className = 'font-pop';
    pop.innerHTML = '<label>字号 <input type="range" min="50" max="200" step="5" id="fsRange"><b id="fsVal"></b></label>'
      + '<label>粗细 <input type="range" min="200" max="1000" step="100" id="fwRange"><b id="fwVal"></b></label>'
      + '<button type="button" class="freset">恢复默认</button>';
    document.body.appendChild(pop);
    var fsr = $('#fsRange', pop), fwr = $('#fwRange', pop);
    function sync() {
      fsr.value = get('dsjie_fs', '100'); fwr.value = get('dsjie_fw', '700');
      $('#fsVal', pop).textContent = fsr.value + '%';
      $('#fwVal', pop).textContent = fwr.value;
    }
    sync();
    fsr.addEventListener('input', function () {
      try { localStorage.setItem('dsjie_fs', fsr.value); } catch (e) {}
      sync(); apply();
    });
    fwr.addEventListener('input', function () {
      try { localStorage.setItem('dsjie_fw', fwr.value); } catch (e) {}
      sync(); apply();
    });
    $('.freset', pop).addEventListener('click', function () {
      try { localStorage.removeItem('dsjie_fs'); localStorage.removeItem('dsjie_fw'); } catch (e) {}
      sync(); apply();
    });
    btn.addEventListener('click', function (e) {
      e.stopPropagation();
      var show = pop.classList.toggle('show');
      if (show) {
        closeTopPops('font');
        var r = btn.getBoundingClientRect();
        pop.style.top = (r.bottom + 8) + 'px';
        pop.style.right = Math.max(8, window.innerWidth - r.right) + 'px';
      }
    });
    document.addEventListener('click', function (e) {
      if (!pop.contains(e.target)) pop.classList.remove('show');
    });
  })();

  /* ---------- 全局搜索 + 常用收藏 ---------- */
  var INDEX = window.ADMIN_SEARCH || [];
  var FAV_KEY = 'dsjie_admin_favs';
  function favs() {
    try { return JSON.parse(localStorage.getItem(FAV_KEY) || '[]'); } catch (e) { return []; }
  }
  function saveFavs(list) { try { localStorage.setItem(FAV_KEY, JSON.stringify(list.slice(0, 12))); } catch (e) {} }
  function favId(r) { return r.p + '#' + (r.a || ''); }
  function isFav(r) { return favs().some(function (f) { return favId(f) === favId(r); }); }
  function toggleFav(r) {
    var list = favs();
    if (isFav(r)) list = list.filter(function (f) { return favId(f) !== favId(r); });
    else list.unshift({ t: r.t, p: r.p, a: r.a || '' });
    saveFavs(list);
    renderFavBox();
  }
  /* 收藏所属模块名：从左导航入口取，同前缀收藏靠它分辨（标题本身相同时不重复显示） */
  function favModuleLabel(f) {
    var b = navButtonFor(f.p, '');
    var s = b ? b.querySelector('span') : null;
    var name = s ? s.textContent.trim() : '';
    return name && name !== f.t ? name : '';
  }
  /* 一条收藏：完整标题（可换行，不再只剩 4–5 个字）+ 所属模块 + 取消收藏钮 */
  function favRow(f, inPanel) {
    var mod = favModuleLabel(f);
    var row = document.createElement('div');
    row.className = 'fav-row';
    var a = document.createElement('a');
    a.className = 'fav-link';
    a.href = 'index.php?p=' + f.p + (f.a ? '#' + f.a : '');
    a.title = (mod ? mod + ' · ' : '') + f.t;
    var name = document.createElement('span');
    name.className = 'fav-name';
    name.textContent = '★ ' + f.t;
    a.appendChild(name);
    if (mod) {
      var m = document.createElement('span');
      m.className = 'fav-mod';
      m.textContent = mod;
      a.appendChild(m);
    }
    a.addEventListener('click', function (e) {
      if (inPanel) closeFavPanel();
      if (sects.length) { e.preventDefault(); go(f.p, f.a || ''); }
    });
    var x = document.createElement('button');
    x.type = 'button';
    x.className = 'fav-x';
    x.textContent = '×';
    x.title = '取消收藏';
    x.setAttribute('aria-label', '取消收藏「' + f.t + '」');
    x.addEventListener('click', function () {
      toggleFav(f);
      toast('已取消收藏：' + f.t);
    });
    row.appendChild(a);
    row.appendChild(x);
    return row;
  }
  function renderFavBox() {
    var list = favs();
    /* 桌面：导航列底部收藏盒 */
    var box = $('#favBox'), listEl = $('#favList');
    if (box && listEl) {
      box.hidden = !list.length;
      listEl.innerHTML = '';
      list.forEach(function (f) { listEl.appendChild(favRow(f, false)); });
    }
    /* 手机：顶栏「常用」面板（同一份收藏数据；空收藏显示添加方法，不点了没反应） */
    var panelList = $('#favPanelList'), panelEmpty = $('#favPanelEmpty');
    if (panelList) {
      panelList.innerHTML = '';
      list.forEach(function (f) { panelList.appendChild(favRow(f, true)); });
      if (panelEmpty) panelEmpty.hidden = !!list.length;
    }
    /* 收藏盒出现/消失会改变导航可见高度：贴底的当前项可能被顶出可见区，
       布局落定后把当前项滚回可见（增删第一条收藏、首次加载都走这里） */
    if (window.requestAnimationFrame) requestAnimationFrame(function () { keepNavVisible(); });
  }
  function closeFavPanel() {
    var panel = $('#favPanel'), btn = $('#favBtn');
    if (panel) panel.hidden = true;
    if (btn) { btn.classList.remove('on'); btn.setAttribute('aria-expanded', 'false'); }
  }
  renderFavBox();
  /* 手机「常用」钮开关面板；与搜索/新增/Aa 浮层互斥，点外面/Esc 关闭 */
  (function favPanelToggle() {
    var btn = $('#favBtn'), panel = $('#favPanel');
    if (!btn || !panel) return;
    btn.addEventListener('click', function (e) {
      e.stopPropagation();
      var open = panel.hidden;
      closeTopPops('fav');
      if (open) {
        renderFavBox();
        panel.hidden = false;
        btn.classList.add('on');
        btn.setAttribute('aria-expanded', 'true');
      } else {
        closeFavPanel();
      }
    });
    document.addEventListener('click', function (e) {
      if (!panel.hidden && !panel.contains(e.target)) closeFavPanel();
    });
  })();

  var searchInput = $('#adminSearch'), searchPop = $('#adminSearchPop');
  if (searchInput && searchPop) {
    var results = [];
    function renderResults() {
      var q = searchInput.value.trim().toLowerCase();
      searchPop.innerHTML = '';
      if (!q) {
        var list = favs();
        if (!list.length) { searchPop.hidden = true; return; }
        var head = document.createElement('div');
        head.className = 'search-head';
        head.textContent = '常用设置（搜索结果旁点 ☆ 可收藏）';
        searchPop.appendChild(head);
        results = list.map(function (f) { return { t: f.t, p: f.p, a: f.a, d: '', w: '' }; });
      } else {
        results = INDEX.filter(function (r) {
          return (r.t + ' ' + r.k + ' ' + r.d).toLowerCase().indexOf(q) !== -1;
        }).slice(0, 12);
        if (!results.length) {
          searchPop.innerHTML = '<div class="search-empty">没找到「' + q.replace(/</g, '&lt;') + '」，请更换关键词，例如：邮箱 / 备案 / 背景 / 密码</div>';
          searchPop.hidden = false;
          return;
        }
      }
      results.forEach(function (r, i) {
        var row = document.createElement('div');
        row.className = 'search-row' + (i === 0 ? ' first' : '');
        var main = document.createElement('button');
        main.type = 'button';
        main.className = 'search-main';
        main.innerHTML = '<b></b><span></span>';
        main.querySelector('b').textContent = r.t;
        main.querySelector('span').textContent = [r.d, r.w ? '前台：' + r.w : ''].filter(Boolean).join(' · ');
        main.addEventListener('click', function () {
          searchPop.hidden = true;
          searchInput.blur();
          go(r.p, r.a || '');
        });
        var star = document.createElement('button');
        star.type = 'button';
        star.className = 'search-star' + (isFav(r) ? ' on' : '');
        star.textContent = isFav(r) ? '★' : '☆';
        star.title = isFav(r) ? '取消收藏' : '收藏到常用设置';
        star.addEventListener('click', function () { toggleFav(r); renderResults(); });
        row.appendChild(main);
        row.appendChild(star);
        searchPop.appendChild(row);
      });
      searchPop.hidden = false;
    }
    searchInput.addEventListener('input', function () { closeTopPops('search'); renderResults(); });
    searchInput.addEventListener('focus', function () { closeTopPops('search'); renderResults(); });
    searchInput.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' && results.length) {
        e.preventDefault();
        searchPop.hidden = true;
        go(results[0].p, results[0].a || '');
      }
      if (e.key === 'Escape') searchPop.hidden = true;
    });
    document.addEventListener('click', function (e) {
      if (!searchPop.contains(e.target) && e.target !== searchInput) searchPop.hidden = true;
    });
  }

  /* ---------- 统一「+ 新增」菜单 ---------- */
  $$('.newmenu').forEach(function (menu) {
    var btn = $('.newmenu-btn', menu), pop = $('.newmenu-pop', menu);
    if (!btn || !pop) return;
    btn.addEventListener('click', function (e) {
      e.stopPropagation();
      var open = menu.classList.toggle('open');
      if (open) closeTopPops('new');
      btn.setAttribute('aria-expanded', open ? 'true' : 'false');
      $$('.newmenu.open').forEach(function (m) { if (m !== menu) m.classList.remove('open'); });
    });
  });
  document.addEventListener('click', function () {
    $$('.newmenu.open').forEach(function (m) { m.classList.remove('open'); });
  });

  /* ---------- 危险操作二次确认（自绘弹窗接管所有表单提交型确认） ----------
     用法：<form data-confirm="…"> 或提交按钮 data-confirm="…"
     可选：data-confirm-ok="按钮文案" data-confirm-note="补充说明"
           data-confirm-danger="1|0"（显式指定是否红字，覆盖语义判定） */
  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (!form || form.tagName !== 'FORM') return;
    if (form.dataset.confirmDone === '1') { delete form.dataset.confirmDone; return; }
    var submitter = e.submitter || null;
    var msg = form.getAttribute('data-confirm');
    var src = form;
    if (!msg && submitter) { msg = submitter.getAttribute('data-confirm'); src = submitter; }
    if (!msg) return;
    e.preventDefault();
    e.stopPropagation();
    var dangerAttr = src.getAttribute('data-confirm-danger');
    adminConfirm(msg, {
      okText: src.getAttribute('data-confirm-ok') || '',
      note: src.getAttribute('data-confirm-note') || '',
      danger: dangerAttr === null ? undefined : dangerAttr === '1'
    }).then(function (ok) {
      if (!ok) return;
      form.dataset.confirmDone = '1';
      dirtyForms.delete(form);
      if (form.requestSubmit) {
        try { form.requestSubmit(submitter || undefined); return; } catch (err) {}
      }
      form.submit();
    });
  }, true);

  /* 防双击重复提交：表单提交后立刻禁用提交按钮，二次提交直接拦下。
     上面的确认弹窗在捕获阶段拦截未确认的提交（stopPropagation），
     所以这里只会处理真正要发出的提交。服务端另有内容指纹去重兜底。 */
  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (!form || form.tagName !== 'FORM') return;
    if (form.dataset.submitting === '1') {
      e.preventDefault();
      e.stopPropagation();
      return;
    }
    form.dataset.submitting = '1';
    form.setAttribute('aria-busy', 'true');
    form.querySelectorAll('button[type="submit"], button:not([type]), input[type="submit"]').forEach(function (b) {
      b.disabled = true;
    });
  });

  /* 保存反馈关闭 + 自动消失 + 清掉地址栏 msg，刷新/切页不残留 */
  $$('.flash-close').forEach(function (b) {
    b.addEventListener('click', function () { b.closest('.flash').remove(); });
  });
  $$('.flash').forEach(function (f) {
    setTimeout(function () {
      f.style.transition = 'opacity .3s'; f.style.opacity = '0';
      setTimeout(function () { f.remove(); }, 320);
    }, f.classList.contains('flash-err') ? 12000 : 6000);
  });
  try {
    var u = new URL(window.location.href);
    if (u.searchParams.has('msg') || u.searchParams.has('saved')) {
      u.searchParams.delete('msg'); u.searchParams.delete('saved');
      history.replaceState(null, '', u.pathname + u.search + u.hash);
    }
  } catch (e) {}

  /* 复制路径 / 复制链接 */
  function copyText(text, label) {
    function done() { toast(label + text); }
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(done, function () { toast('复制失败，路径是：' + text, false); });
    } else {
      var ta = document.createElement('textarea');
      ta.value = text; document.body.appendChild(ta); ta.select();
      try { document.execCommand('copy'); done(); } catch (e) { toast('复制失败，路径是：' + text, false); }
      ta.remove();
    }
  }
  $$('[data-copy]').forEach(function (b) {
    b.addEventListener('click', function () { copyText(b.getAttribute('data-copy'), '已复制路径：'); });
  });
  $$('[data-copy-link]').forEach(function (b) {
    b.addEventListener('click', function () {
      var v = b.getAttribute('data-copy-link'); copyText(/^https?:\/\//i.test(v) ? v : window.location.origin + '/' + v, '已复制链接：');
    });
  });

  /* ---------- 分类/标签常用项点选 ---------- */
  $$('.chips').forEach(function (box) {
    var name = box.getAttribute('data-chip-for');
    var mode = box.getAttribute('data-chip-mode');
    var input = box.closest('form') ? box.closest('form').querySelector('input[name="' + name + '"]') : null;
    if (!input) return;
    function sync() {
      var vals = input.value.split(/[,，]/).map(function (v) { return v.trim(); }).filter(Boolean);
      $$('.chip', box).forEach(function (c) {
        c.classList.toggle('on', vals.indexOf(c.getAttribute('data-chip')) !== -1);
      });
    }
    $$('.chip', box).forEach(function (c) {
      c.addEventListener('click', function () {
        var v = c.getAttribute('data-chip');
        if (mode === 'single') {
          input.value = input.value.trim() === v ? '' : v;
        } else {
          var vals = input.value.split(/[,，]/).map(function (x) { return x.trim(); }).filter(Boolean);
          var i = vals.indexOf(v);
          if (i >= 0) vals.splice(i, 1); else vals.push(v);
          input.value = vals.join(',');
        }
        input.dispatchEvent(new Event('input', { bubbles: true }));
        sync();
      });
    });
    input.addEventListener('input', sync);
    sync();
  });

  /* ---------- 图片上传（拖拽/粘贴，复用后台 upload_image 接口） ---------- */
  function uploadImage(file, form) {
    var fd = new FormData();
    fd.append('do', 'upload_image');
    fd.append('up', file);
    var csrf = form ? form.querySelector('input[name="csrf"]') : $('input[name="csrf"]');
    if (csrf) fd.append('csrf', csrf.value);
    toast('图片上传中…');
    return fetch('index.php', { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (!j.ok) throw new Error(j.msg || '上传失败');
        toast('图片已上传');
        return j.path;
      })
      .catch(function (err) { toast(err.message || '上传失败，请重试', false); throw err; });
  }
  function insertAtCursor(ta, text) {
    var start = ta.selectionStart || ta.value.length;
    ta.value = ta.value.slice(0, start) + text + ta.value.slice(ta.selectionEnd || start);
    ta.selectionStart = ta.selectionEnd = start + text.length;
    ta.dispatchEvent(new Event('input', { bubbles: true }));
    ta.focus();
  }
  function handleImageFiles(files, target) {
    var imgs = [].slice.call(files || []).filter(function (f) { return /^image\//.test(f.type); });
    if (!imgs.length) return false;
    var form = target.closest('form');
    imgs.forEach(function (file) {
      uploadImage(file, form).then(function (path) {
        if (target.tagName === 'TEXTAREA') insertAtCursor(target, '\n![](' + path + ')\n');
        else {
          target.value = target.name === 'resource_url' ? '/' + path : path;
          target.dispatchEvent(new Event('input', { bubbles: true }));
        }
      }).catch(function () {});
    });
    return true;
  }
  $$('textarea.md-src, input[data-img-field], input[name="resource_url"]').forEach(function (el) {
    el.addEventListener('paste', function (e) {
      var files = e.clipboardData ? e.clipboardData.files : null;
      if (files && files.length && handleImageFiles(files, el)) e.preventDefault();
    });
    el.addEventListener('dragover', function (e) { e.preventDefault(); el.classList.add('drop-on'); });
    el.addEventListener('dragleave', function () { el.classList.remove('drop-on'); });
    el.addEventListener('drop', function (e) {
      el.classList.remove('drop-on');
      var files = e.dataTransfer ? e.dataTransfer.files : null;
      if (files && files.length && handleImageFiles(files, el)) e.preventDefault();
    });
  });

  /* ---------- 媒体库选图 ---------- */
  var pickTarget = null;
  $$('.media-pick-btn').forEach(function (btn) {
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      var form = btn.closest('form');
      pickTarget = form ? form.querySelector('input[name="' + btn.getAttribute('data-target') + '"]') : null;
      var panel = btn.closest('.panel');
      var picker = panel ? $('.media-picker', panel) : $('.media-picker');
      if (picker) {
        picker.hidden = false;
        picker.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }
    });
  });
  $$('.media-picker').forEach(function (picker) {
    var close = $('.media-picker-close', picker);
    if (close) close.addEventListener('click', function () { picker.hidden = true; });
    $$('.media-pick-item', picker).forEach(function (item) {
      item.addEventListener('click', function () {
        var path = item.getAttribute('data-path');
        if (pickTarget) {
          pickTarget.value = pickTarget.name === 'resource_url' ? '/' + path : path;
          pickTarget.dispatchEvent(new Event('input', { bubbles: true }));
          toast('已选图片：' + path);
        }
        picker.hidden = true;
      });
    });
  });

  /* ---------- 媒体库：分类筛选 + 点击预览灯箱 ---------- */
  (function () {
    var grid = $('.media-grid');
    var box = $('[data-media-lightbox]');
    if (!grid || !box) return;
    /* 灯箱移到 body：留在板块内会被入场动画的层叠上下文压住，手机底部导航会盖住弹窗 */
    document.body.appendChild(box);
    /* 预览图 loading 占位：加载完淡入，失败也结束占位 */
    $$('.media-card img', grid).forEach(function (img) {
      if (img.complete && img.naturalWidth) img.classList.add('loaded');
      else {
        img.addEventListener('load', function () { img.classList.add('loaded'); });
        img.addEventListener('error', function () { img.classList.add('loaded'); });
      }
    });
    var cards = $$('.media-card', grid);
    var kindBtns = $$('[data-media-kind]');
    var sourceSel = $('[data-media-source]');
    var usedSel = $('[data-media-used]');
    var searchInput = $('[data-media-search]');
    var countEl = $('[data-media-count]');
    var emptyEl = $('[data-media-empty]');
    var curKind = 'all';

    function visibleCards() {
      return cards.filter(function (c) { return !c.hidden; });
    }
    function applyFilter() {
      var src = sourceSel ? sourceSel.value : 'all';
      var used = usedSel ? usedSel.value : 'all';
      var q = searchInput ? searchInput.value.trim().toLowerCase() : '';
      var n = 0;
      cards.forEach(function (c) {
        var ok = (curKind === 'all' || c.getAttribute('data-kind') === curKind)
          && (src === 'all' || (' ' + (c.getAttribute('data-sources') || '') + ' ').indexOf(' ' + src + ' ') !== -1)
          && (used === 'all' || c.getAttribute('data-used') === (used === 'used' ? '1' : '0'))
          && (q === '' || (c.getAttribute('data-search') || '').indexOf(q) !== -1);
        c.hidden = !ok;
        if (ok) n++;
      });
      if (countEl) countEl.textContent = '显示 ' + n + ' / ' + cards.length + ' 个';
      if (emptyEl) emptyEl.hidden = n !== 0;
    }
    kindBtns.forEach(function (b) {
      b.addEventListener('click', function () {
        curKind = b.getAttribute('data-media-kind') || 'all';
        kindBtns.forEach(function (x) { x.classList.toggle('on', x === b); });
        applyFilter();
      });
    });
    [sourceSel, usedSel].forEach(function (sel) {
      if (sel) sel.addEventListener('change', applyFilter);
    });
    if (searchInput) searchInput.addEventListener('input', applyFilter);
    applyFilter();

    /* 灯箱 */
    var stage = $('[data-media-stage]', box);
    var list = [];
    var idx = 0;
    var lastFocus = null;

    function stopMedia() {
      $$('audio, video', stage).forEach(function (m) { try { m.pause(); } catch (e) {} });
    }
    function setText(sel, text) {
      var el = $(sel, box);
      if (el) el.textContent = text || '';
    }
    function render() {
      var card = list[idx];
      if (!card) return;
      stopMedia();
      var rel = card.getAttribute('data-rel') || '';
      var kind = card.getAttribute('data-kind') || 'other';
      var external = card.getAttribute('data-external') || '';
      var missing = card.getAttribute('data-missing') === '1';
      var url = external || ('../' + rel.split('/').map(encodeURIComponent).join('/'));
      stage.innerHTML = '';
      if (missing) {
        var mtile = document.createElement('div');
        mtile.className = 'media-lb-file';
        mtile.innerHTML = '<b>文件缺失</b><span>歌单里有这条记录，但站内文件不存在。请在「音乐」里重新上传，或改填外链地址。</span>';
        stage.appendChild(mtile);
      } else if (kind === 'image') {
        var img = document.createElement('img');
        img.className = 'media-lb-loading';
        img.addEventListener('load', function () { img.classList.remove('media-lb-loading'); });
        img.addEventListener('error', function () { img.classList.remove('media-lb-loading'); });
        img.src = url;
        img.alt = card.getAttribute('data-name') || '';
        stage.appendChild(img);
      } else if (kind === 'audio') {
        var audio = document.createElement('audio');
        audio.controls = true;
        audio.preload = 'metadata';
        audio.src = url;
        stage.appendChild(audio);
      } else if (kind === 'video') {
        var video = document.createElement('video');
        video.controls = true;
        video.preload = 'metadata';
        video.playsInline = true;
        video.src = url;
        stage.appendChild(video);
      } else if (kind === 'lyrics') {
        var pre = document.createElement('pre');
        pre.className = 'media-lb-lyrics';
        pre.textContent = '歌词加载中…';
        stage.appendChild(pre);
        fetch(url, { credentials: 'same-origin' })
          .then(function (r) { if (!r.ok) throw new Error('bad'); return r.text(); })
          .then(function (t) { pre.textContent = t.slice(0, 20000) || '（歌词文件是空的）'; })
          .catch(function () { pre.textContent = '歌词读取失败，点「打开原文件」查看。'; });
      } else {
        var tile = document.createElement('div');
        tile.className = 'media-lb-file';
        var ext = (rel.split('.').pop() || '').toUpperCase();
        tile.innerHTML = '<b></b><span>这个类型不能在线预览，点「打开原文件」查看或下载。</span>';
        tile.querySelector('b').textContent = ext || '文件';
        stage.appendChild(tile);
      }
      setText('[data-media-lb-name]', card.getAttribute('data-name'));
      setText('[data-media-lb-count]', (idx + 1) + ' / ' + list.length);
      setText('[data-media-lb-kind]', card.getAttribute('data-kind-label'));
      setText('[data-media-lb-dims]', card.getAttribute('data-dims'));
      setText('[data-media-lb-size]', card.getAttribute('data-size'));
      setText('[data-media-lb-time]', card.getAttribute('data-time'));
      setText('[data-media-lb-sources]', card.getAttribute('data-source-labels'));
      setText('[data-media-lb-refs]', card.getAttribute('data-refs'));
      setText('[data-media-lb-exif]', card.getAttribute('data-exif'));
      setText('[data-media-lb-path]', rel);
      var dimsRow = $('.media-lb-dims-row', box);
      if (dimsRow) dimsRow.hidden = !card.getAttribute('data-dims');
      var exifRow = $('.media-lb-exif-row', box);
      if (exifRow) exifRow.hidden = !card.getAttribute('data-exif');
      var open = $('[data-media-lb-open]', box);
      if (open) open.href = url;
      /* 外链没有站内路径：「复制路径」与「复制链接」是同一个地址，只留复制链接 */
      var copyPathBtn = $('[data-media-lb-copy]', box);
      if (copyPathBtn) copyPathBtn.hidden = !!external;
      var prev = $('[data-media-prev]', box);
      var next = $('[data-media-next]', box);
      if (prev) prev.disabled = list.length < 2;
      if (next) next.disabled = list.length < 2;
    }
    function openBox(card) {
      list = visibleCards();
      idx = Math.max(0, list.indexOf(card));
      lastFocus = document.activeElement;
      box.hidden = false;
      document.body.classList.add('media-lb-open');
      render();
      var x = $('.media-lb-x', box);
      if (x) x.focus();
    }
    function closeBox() {
      stopMedia();
      box.hidden = true;
      stage.innerHTML = '';
      document.body.classList.remove('media-lb-open');
      if (lastFocus && lastFocus.focus) lastFocus.focus();
    }
    function step(dir) {
      if (list.length < 2) return;
      idx = (idx + dir + list.length) % list.length;
      render();
    }
    cards.forEach(function (card) {
      $$('[data-media-open]', card).forEach(function (btn) {
        btn.addEventListener('click', function () { openBox(card); });
      });
    });
    $$('[data-media-close]', box).forEach(function (el) {
      el.addEventListener('click', closeBox);
    });
    var prevBtn = $('[data-media-prev]', box);
    var nextBtn = $('[data-media-next]', box);
    if (prevBtn) prevBtn.addEventListener('click', function () { step(-1); });
    if (nextBtn) nextBtn.addEventListener('click', function () { step(1); });
    var copyBtn = $('[data-media-lb-copy]', box);
    if (copyBtn) copyBtn.addEventListener('click', function () {
      if (list[idx]) copyText(list[idx].getAttribute('data-rel'), '已复制路径：');
    });
    var copyLinkBtn = $('[data-media-lb-copylink]', box);
    if (copyLinkBtn) copyLinkBtn.addEventListener('click', function () {
      if (list[idx]) { var v = list[idx].getAttribute('data-external') || list[idx].getAttribute('data-rel'); copyText(/^https?:\/\//i.test(v) ? v : window.location.origin + '/' + v, '已复制链接：'); }
    });
    document.addEventListener('keydown', function (e) {
      if (box.hidden) return;
      if (e.key === 'Escape') closeBox();
      else if (e.key === 'ArrowLeft') step(-1);
      else if (e.key === 'ArrowRight') step(1);
    });
    var touchX = null;
    box.addEventListener('touchstart', function (e) {
      touchX = e.changedTouches && e.changedTouches[0] ? e.changedTouches[0].clientX : null;
    }, { passive: true });
    box.addEventListener('touchend', function (e) {
      if (touchX === null || !e.changedTouches || !e.changedTouches[0]) return;
      if (e.target && e.target.closest && e.target.closest('audio, video, button, a, select, input')) { touchX = null; return; }
      var dx = e.changedTouches[0].clientX - touchX;
      touchX = null;
      if (Math.abs(dx) > 56) step(dx < 0 ? 1 : -1);
    }, { passive: true });
  })();

  /* ---------- 编辑自动存草稿（localStorage，不含密码/文件） ---------- */
  $$('form[data-autosave]').forEach(function (form) {
    var key = 'dsjie_admin_draft_' + form.getAttribute('data-autosave');
    var bar = $('.autosave-bar', form);
    function fields() {
      return $$('input,textarea,select', form).filter(function (el) {
        if (!el.name) return false;
        if (el.type === 'password' || el.type === 'file' || el.type === 'hidden') return false;
        if (el.hasAttribute('data-no-autosave') || el.hasAttribute('data-instant')) return false;
        if (['csrf', 'do', 'p', 'type', 'id', 'save_mode'].indexOf(el.name) !== -1) return false;
        return true;
      });
    }
    function snapshot() {
      var out = {};
      fields().forEach(function (el) {
        if (el.type === 'checkbox' || el.type === 'radio') out[el.name + '|' + el.value] = el.checked ? '1' : '';
        else out[el.name] = el.value;
      });
      return out;
    }
    function apply(values) {
      fields().forEach(function (el) {
        if (el.type === 'checkbox' || el.type === 'radio') {
          var k = el.name + '|' + el.value;
          if (k in values) el.checked = values[k] === '1';
        } else if (el.name in values) {
          el.value = values[el.name];
        }
        el.dispatchEvent(new Event('input', { bubbles: true }));
      });
    }
    var initial = JSON.stringify(snapshot());
    var saved = null;
    try { saved = JSON.parse(localStorage.getItem(key) || 'null'); } catch (e) {}
    if (saved && saved.values && JSON.stringify(saved.values) !== initial && bar) {
      bar.hidden = false;
      bar.innerHTML = '<span>发现上次没保存完的草稿（' + fmtDateTime(new Date(saved.t)) + ' 自动保存）。</span>'
        + '<button type="button" class="mini draft-restore">恢复草稿</button>'
        + '<button type="button" class="mini draft-discard">丢弃</button>';
      $('.draft-restore', bar).addEventListener('click', function () {
        apply(saved.values);
        dirtyForms.add(form);
        bar.innerHTML = '<span>已恢复草稿，改完记得点保存/发布。</span>';
      });
      $('.draft-discard', bar).addEventListener('click', function () {
        try { localStorage.removeItem(key); } catch (e) {}
        bar.hidden = true;
      });
    }
    var timer = null;
    form.addEventListener('input', function () {
      clearTimeout(timer);
      timer = setTimeout(function () {
        var values = snapshot();
        if (JSON.stringify(values) === initial) return;
        try {
          localStorage.setItem(key, JSON.stringify({ t: Date.now(), values: values }));
          if (bar && !$('.draft-restore', bar)) {
            bar.hidden = false;
            bar.innerHTML = '<span>已自动存草稿到本机 ' + fmtDateTime(new Date()) + '，关掉页面也不会丢。</span>';
          }
        } catch (e) {}
      }, 600);
    });
    form.addEventListener('submit', function () {
      try { localStorage.removeItem(key); } catch (e) {}
    });
  });

  /* 表格字段名手机端短显（沿用旧版处理） */
  $$('.tbl td[data-label]').forEach(function (td) {
    var l = (td.getAttribute('data-label') || '').split('（')[0];
    if (l) td.setAttribute('data-label', l);
  });

  /* ---------- 开关即时保存 ----------
     带 data-instant="组:键" 的开关/单选/下拉/滑杆/取色器，切换后自动保存，
     只存这一项，不连带表单里未提交的文字（文字仍手动点保存）。
     防抖合并连点、请求串行排队；保存失败回滚到上次保存的状态并提示。 */
  (function () {
    var controls = $$('[data-instant]');
    if (!controls.length) return;
    var saved = {};    /* data-instant -> 上次保存成功的值 */
    var pending = {};  /* data-instant -> {el, value, timer} 待发送（同项只留最新） */
    var inFlight = null;

    function extract(el) {
      var spec = el.getAttribute('data-instant');
      if (spec === 'studio:theme_color') {
        var def = document.getElementById('fColorDefault');
        var color = document.getElementById('fColor');
        if (def && def.checked) return '';
        return color ? color.value : el.value;
      }
      if (el.type === 'checkbox') return el.checked ? '1' : '0';
      return el.value;
    }
    controls.forEach(function (el) {
      var spec = el.getAttribute('data-instant');
      if (el.type === 'radio') {
        if (el.checked) saved[spec] = el.value;
      } else if (!(spec in saved)) {
        saved[spec] = extract(el);
      }
    });

    function rollback(spec) {
      var want = saved[spec];
      controls.forEach(function (el) {
        if (el.getAttribute('data-instant') !== spec) return;
        if (spec === 'studio:theme_color') {
          var def = document.getElementById('fColorDefault');
          var color = document.getElementById('fColor');
          if (def) def.checked = want === '';
          if (color && want) color.value = want;
        } else if (el.type === 'radio') {
          el.checked = el.value === want;
        } else if (el.type === 'checkbox') {
          el.checked = want === '1';
        } else {
          el.value = want;
        }
        /* 同步装修预览/分段选中态等联动（只派发 input，不触发即时保存） */
        el.dispatchEvent(new Event('input', { bubbles: true }));
      });
    }

    /* 保存成功后的即时联动：模块显隐改导航、动画设置改后台自身属性 */
    function applySideEffect(spec, value) {
      var parts = spec.split(':');
      if (parts[0] === 'modules') {
        var show = value === '1';
        $$('.navbtn[data-p="' + parts[1] + '"],.mitem[data-p="' + parts[1] + '"],.prog .pd[data-p="' + parts[1] + '"]')
          .forEach(function (b) { b.style.display = show ? '' : 'none'; });
        $$('.navgroup-title,.admin-nav-group').forEach(function (title) {
          var any = false, n = title.nextElementSibling;
          while (n && !n.classList.contains('navgroup-title') && !n.classList.contains('admin-nav-group')) {
            if ((n.classList.contains('navbtn') || n.classList.contains('mitem')) && n.style.display !== 'none') any = true;
            n = n.nextElementSibling;
          }
          title.style.display = any ? '' : 'none';
        });
        syncProg(currentKey(), false);
        syncNavSlid(false);
      } else if (parts[0] === 'studio' && parts[1].indexOf('anim_') === 0) {
        document.documentElement.setAttribute('data-' + parts[1].replace(/_/g, '-'), value);
      } else if (spec === 'studio:ui_motion') {
        if (value === 'off') document.documentElement.setAttribute('data-motion', 'off');
        else document.documentElement.removeAttribute('data-motion');
      }
    }

    function processQueue() {
      if (inFlight) return;
      /* 只发送防抖到期的项，未到期的等各自计时器 */
      var specs = Object.keys(pending).filter(function (k) { return !pending[k].timer; });
      if (!specs.length) return;
      var spec = specs[0];
      var job = pending[spec];
      delete pending[spec];
      if (job.value === saved[spec]) { processQueue(); return; }
      inFlight = spec;
      var parts = spec.split(':');
      var fd = new FormData();
      fd.append('do', 'instant_save');
      fd.append('ajax', '1');
      fd.append('group', parts[0]);
      fd.append('key', parts.slice(1).join(':'));
      fd.append('value', job.value);
      var pInput = job.el.form ? job.el.form.querySelector('input[name="p"]') : null;
      fd.append('p', pInput ? pInput.value : 'overview');
      var csrf = document.querySelector('input[name="csrf"]');
      if (csrf) fd.append('csrf', csrf.value);
      fetch('index.php', { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function (r) {
          return r.json().catch(function () { return { ok: false, msg: '' }; });
        })
        .then(function (res) {
          inFlight = null;
          if (res && res.ok) {
            saved[spec] = job.value;
            applySideEffect(spec, job.value);
            toast(res.msg || '已保存');
            if (job.el.hasAttribute('data-instant-reload') && !Object.keys(pending).length) {
              setTimeout(function () { window.location.reload(); }, 400);
              return;
            }
          } else {
            toast((res && res.msg) || '保存失败，已恢复原设置', false);
            /* 期间又改了且新值不同于已保存值：保留新状态继续保存，不回滚 */
            if (!pending[spec] || pending[spec].value === saved[spec]) {
              delete pending[spec];
              rollback(spec);
            }
          }
          processQueue();
        })
        .catch(function () {
          inFlight = null;
          toast('保存失败，已恢复原设置', false);
          if (!pending[spec] || pending[spec].value === saved[spec]) {
            delete pending[spec];
            rollback(spec);
          }
          processQueue();
        });
    }

    document.addEventListener('change', function (e) {
      var el = e.target;
      if (!el || !el.hasAttribute || !el.hasAttribute('data-instant')) return;
      var spec = el.getAttribute('data-instant');
      var value = extract(el);
      if (pending[spec]) clearTimeout(pending[spec].timer);
      if (value === saved[spec] && inFlight !== spec) { delete pending[spec]; return; }
      var delay = (el.type === 'range' || el.type === 'color') ? 450 : 300;
      pending[spec] = {
        el: el,
        value: value,
        timer: setTimeout(function () {
          if (pending[spec]) pending[spec].timer = null;
          processQueue();
        }, delay)
      };
    });

    /* 还有开关没保存完就关页面时提醒，避免以为已生效 */
    window.addEventListener('beforeunload', function (e) {
      if (inFlight || Object.keys(pending).length) {
        e.preventDefault();
        e.returnValue = '设置正在保存，确定离开吗？';
      }
    });
  })();

  /* ---------- 各设置区「恢复默认」 ----------
     按钮带 data-admin-reset JSON：{title, desc, set:[[选择器, 值], ...]}。
     点击先二次确认并逐条列明改动，确认后逐项设回默认值并派发
     input/change，走上面的即时保存自动存下；取消什么都不改。 */
  document.addEventListener('click', function (e) {
    var btn = e.target.closest ? e.target.closest('[data-admin-reset]') : null;
    if (!btn) return;
    var cfg;
    try { cfg = JSON.parse(btn.getAttribute('data-admin-reset')); } catch (err) { return; }
    adminConfirm(cfg.desc || '', { title: cfg.title || '恢复默认？', okText: '确定恢复' }).then(function (ok) {
      if (!ok) return;
      (cfg.set || []).forEach(function (pair) {
        document.querySelectorAll(pair[0]).forEach(function (el) {
          if (el.type === 'checkbox') el.checked = String(pair[1]) === '1';
          else el.value = pair[1];
          el.dispatchEvent(new Event('input', { bubbles: true }));
          el.dispatchEvent(new Event('change', { bubbles: true }));
        });
      });
    });
  });

  /* 列表批量删除：未勾选禁用（灰色），勾选后启用；同步已选计数与全选 */
  $$('.batchbar').forEach(function (bar) {
    var del = bar.querySelector('button[name="batch"][value="delete"]');
    var count = bar.querySelector('.bcount');
    var boxes = $$('.pickitem[form="' + bar.id + '"]');
    var all = document.querySelector('.pickall[data-target="' + bar.id + '"]');
    function sync() {
      var n = boxes.filter(function (b) { return b.checked; }).length;
      if (del) del.disabled = n === 0;
      if (count) count.textContent = '已选 ' + n + ' 条';
      if (all) all.checked = n > 0 && n === boxes.length;
    }
    boxes.forEach(function (b) { b.addEventListener('change', sync); });
    if (all) all.addEventListener('change', function () {
      boxes.forEach(function (b) { b.checked = all.checked; });
      sync();
    });
    sync();
  });
})();

/* 音乐页文件选择：原生按钮英文 Choose Files，换中文按钮 + 已选文件名 */
(function () {
  document.querySelectorAll('input[type="file"][name="audio"],input[type="file"][name="audio_one"],input[type="file"][name="lyrics_file"],input[type="file"][name="cover_file"]').forEach(function (input) {
    if (input.dataset.filePick) return;
    input.dataset.filePick = '1';
    var wrap = document.createElement('span');
    wrap.className = 'file-pick';
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'file-pick-btn';
    btn.textContent = '选择文件';
    var name = document.createElement('span');
    name.className = 'file-pick-name';
    name.textContent = '未选择文件';
    input.parentNode.insertBefore(wrap, input);
    wrap.appendChild(btn);
    wrap.appendChild(name);
    wrap.appendChild(input);
    input.classList.add('file-pick-input');
    btn.addEventListener('click', function () { input.click(); });
    input.addEventListener('change', function () {
      var files = input.files || [];
      name.textContent = !files.length ? '未选择文件'
        : (files.length === 1 ? files[0].name : '已选 ' + files.length + ' 个文件');
      name.title = Array.prototype.map.call(files, function (f) { return f.name; }).join('\n');
    });
  });
})();

/* 滚动显现（后台）：与前台同规则，装修中心「动画」统一开关 */
(function () {
  'use strict';
  var d = document.documentElement;
  function enabled() {
    return d.getAttribute('data-anim-reveal') !== 'off' &&
      d.getAttribute('data-motion') !== 'off' &&
      !(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
  }
  if (!window.IntersectionObserver) return;
  var io = new IntersectionObserver(function (entries) {
    entries.forEach(function (en) {
      if (en.isIntersecting) {
        en.target.classList.remove('reveal-wait');
        en.target.classList.add('reveal-in');
        io.unobserve(en.target);
      }
    });
  }, { threshold: 0.08, rootMargin: '0px 0px -4% 0px' });
  function arm() {
    if (!enabled()) return;
    document.querySelectorAll('.asect.on .ov-card,.asect.on .media-card,.asect.on .stg-sec,.asect.on .stg-pack,.asect.on .ins-kpi,.asect.on .bk-card').forEach(function (el) {
      if (el.__revealArmed) return;
      el.__revealArmed = true;
      if (el.getBoundingClientRect().top > window.innerHeight * 0.92) {
        el.classList.add('reveal-wait');
        io.observe(el);
      }
    });
  }
  function boot() {
    arm();
    if (window.MutationObserver) {
      var queued = false;
      var mo = new MutationObserver(function () {
        if (queued) return;
        queued = true;
        requestAnimationFrame(function () { queued = false; arm(); });
      });
      document.querySelectorAll('.asect').forEach(function (el) {
        mo.observe(el, { attributes: true, attributeFilter: ['class'] });
      });
    }
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
  else boot();
})();
