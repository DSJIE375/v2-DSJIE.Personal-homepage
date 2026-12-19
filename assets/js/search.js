/* =====================================================================
   全站内容搜索：Ctrl / ⌘ + K 打开，支持键盘全程操作
   - 输入即搜（防抖 180ms），请求 search.php
   - ↑ ↓ 选择 / Enter 跳转 / Esc 关闭 / Tab 焦点循环
   - 结果跳转到对应板块，并在板块内高亮命中文本
   ===================================================================== */
(function () {
  'use strict';
  if (window.__dsjieSearchReady) return;
  window.__dsjieSearchReady = true;

  var SECTIONS = window.__SECTIONS || [];
  var SECTION_LABELS = {
    about: '关于', works: '作品', essays: '笔记', gallery: '图库', updates: '动态',
    friends: '友链', downloads: '下载', guestbook: '留言', app: 'App', year: '回顾', copyright: '版权'
  };
  var root = null, input = null, body = null, foot = null, live = null;
  var items = [], active = 0, timer = null, seq = 0, lastQuery = '', opened = false;

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return c === '&' ? '&amp;' : c === '<' ? '&lt;' : c === '>' ? '&gt;' : c === '"' ? '&quot;' : '&#39;';
    });
  }

  function iconSvg(name) {
    var p = {
      search: "<circle cx='11' cy='11' r='7'/><path d='M20 20l-3.6-3.6'/>",
      about: "<circle cx='12' cy='8' r='4'/><path d='M4 20c0-4 3.5-6 8-6s8 2 8 6'/>",
      works: "<rect x='3' y='7' width='18' height='13' rx='2'/><path d='M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2'/>",
      essays: "<path d='M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z'/><path d='M14 3v5h5'/>",
      gallery: "<rect x='3' y='3' width='18' height='18' rx='2'/><circle cx='8.5' cy='8.5' r='1.5'/><path d='M21 15l-5-5L5 21'/>",
      updates: "<polyline points='22 12 18 12 15 21 9 3 6 12 2 12'/>",
      friends: "<path d='M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71'/><path d='M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71'/>",
      downloads: "<path d='M12 3v12'/><path d='M7 10l5 5 5-5'/><path d='M5 21h14'/>",
      messages: "<path d='M4 5h16v11H9l-5 4z'/>",
      app: "<rect x='5' y='2.5' width='14' height='19' rx='3'/><path d='M9 5.5h6M11 18.5h2'/>",
      year: "<rect x='3' y='5' width='18' height='16' rx='2'/><path d='M3 10h18M8 3v4M16 3v4'/><path d='M8 15h3M8 18h5'/>",
      copyright: "<path d='M3 12h18'/><path d='M12 3v18'/><circle cx='12' cy='12' r='8'/>",
      jump: "<path d='M5 12h14'/><path d='M13 6l6 6-6 6'/>"
    };
    return "<svg viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='1.7' stroke-linecap='round' stroke-linejoin='round'>" + (p[name] || p.search) + "</svg>";
  }

  /* 实际渲染的板块列表：内容热更新/装修预览会换掉 window.__SECTIONS，
     每次用时重读，别拿脚本加载时的旧列表判断（否则搜到已隐藏板块、点了跳不过去） */
  function currentSections() {
    if (window.__SECTIONS && window.__SECTIONS.length) SECTIONS = window.__SECTIONS;
    return SECTIONS;
  }

  function sectionIndex(id) {
    var secs = currentSections();
    for (var i = 0; i < secs.length; i++) if (secs[i].id === id) return i;
    return -1;
  }

  function build() {
    if (root) return;
    root = document.createElement('div');
    root.className = 'srch-root';
    root.setAttribute('role', 'dialog');
    root.setAttribute('aria-modal', 'true');
    root.setAttribute('aria-label', '全站搜索');
    root.innerHTML =
      '<div class="srch-mask" data-srch-close></div>' +
      '<div class="srch-panel" role="document">' +
      '<div class="srch-head">' + iconSvg('search') +
      '<input class="srch-input" type="text" autocomplete="off" autocorrect="off" spellcheck="false" ' +
      'placeholder="搜索作品、笔记、图库、动态…" aria-label="搜索关键词" aria-controls="srchBody" aria-expanded="true" role="combobox">' +
      '<span class="srch-kbd">ESC</span></div>' +
      '<div class="srch-body" id="srchBody" role="listbox" aria-label="搜索结果"></div>' +
      '<div class="srch-foot"><span class="srch-live" aria-live="polite"></span>' +
      '<span><kbd>↑</kbd><kbd>↓</kbd> 选择 <kbd>Enter</kbd> 打开 <kbd>Esc</kbd> 关闭</span></div>' +
      '</div>';
    document.body.appendChild(root);
    input = root.querySelector('.srch-input');
    body = root.querySelector('.srch-body');
    foot = root.querySelector('.srch-foot');
    live = root.querySelector('.srch-live');

    root.addEventListener('click', function (e) {
      if (e.target.hasAttribute('data-srch-close')) close();
    });
    input.addEventListener('input', function () {
      var q = input.value.trim();
      clearTimeout(timer);
      if (q === '') { renderDefault(); return; }
      timer = setTimeout(function () { runSearch(q); }, 180);
    });
    root.addEventListener('keydown', onKeydown);
    // 弹层内部滚动不要触发板块轮播
    var sb = root.querySelector('.srch-body');
    ['wheel', 'touchmove'].forEach(function (ev) {
      sb.addEventListener(ev, function (e) { e.stopPropagation(); }, { passive: true });
    });
  }

  function defaultItems() {
    var list = [];
    var secs = currentSections();
    for (var i = 0; i < secs.length; i++) {
      var id = secs[i].id;
      if (!SECTION_LABELS[id]) continue;
      list.push({ title: SECTION_LABELS[id], sub: '跳转到这个板块', sec: id, kind: 'section' });
    }
    return list;
  }

  function renderDefault() {
    lastQuery = '';
    var list = defaultItems();
    items = list;
    active = 0;
    body.innerHTML = '<div class="srch-group">快捷跳转</div>' + list.map(itemHTML).join('');
    if (live) live.textContent = '共 ' + list.length + ' 个板块';
    syncActive();
  }

  function itemHTML(it, i) {
    var secKey = it.sec === 'guestbook' ? 'messages' : (it.sec || 'jump');
    var sub = it.sub ? '<div class="si-sub">' + esc(it.sub) + '</div>' : '';
    var label = it.kind === 'section' ? '板块' : (SECTION_LABELS[it.sec] || '');
    return '<button type="button" class="srch-item" role="option" data-i="' + i + '" aria-selected="false" ' +
      'data-sec="' + esc(it.sec || '') + '" data-id="' + esc(it.id || '') + '">' +
      '<span class="si-ico">' + iconSvg(it.kind === 'section' ? 'jump' : secKey) + '</span>' +
      '<span class="si-main"><span class="si-title">' + esc(it.title) + '</span>' + sub +
      (label ? '<span class="si-tag">' + esc(label) + '</span>' : '') +
      '</span></button>';
  }

  function groupHTML(g, startIndex) {
    var out = '<div class="srch-group">' + esc(g.label) + ' · ' + g.items.length + '</div>';
    for (var i = 0; i < g.items.length; i++) {
      out += itemHTML(g.items[i], startIndex + i);
    }
    return out;
  }

  function runSearch(q) {
    var mySeq = ++seq;
    lastQuery = q;
    body.innerHTML = '<div class="srch-empty">' +
      '<div class="st-skel st-skel-list" aria-hidden="true">' +
      '<div class="sk-row"><span class="sk-dot"></span><span class="sk-line w60"></span></div>' +
      '<div class="sk-row"><span class="sk-dot"></span><span class="sk-line w84"></span></div>' +
      '<div class="sk-row"><span class="sk-dot"></span><span class="sk-line w40"></span></div></div></div>';
    /* 装修预览（?preview=1）里空板块看得见，告诉服务端按预览口径给快捷入口；
       隐藏板块/草稿服务端仍不返回（preview 无鉴权，防泄露） */
    var inPreview = /[?&]preview=/.test(window.location.search || '');
    fetch('search.php?q=' + encodeURIComponent(q) + (inPreview ? '&preview=1' : ''), { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (mySeq !== seq) return;
        if (!data || !data.ok) throw new Error(data && data.msg ? data.msg : '搜索失败'); /* 限流等服务端原因原样提示，不误报断网 */
        var flat = [], html = '', idx = 0;
        (data.groups || []).forEach(function (g) {
          if (!g.items || !g.items.length) return;
          /* 只留当前页面真渲染了的板块：自动隐藏的空板块（如全 0 回顾）、
             预览里被临时关掉的板块，服务端判断不了的在这里兜底过滤，
             免得给出点了没反应的快捷入口/结果 */
          var visible = g.items.filter(function (it) { return sectionIndex(it.sec) >= 0; });
          if (!visible.length) return;
          html += groupHTML({ label: g.label, items: visible }, idx);
          flat = flat.concat(visible);
          idx = flat.length;
        });
        items = flat;
        active = 0;
        if (!flat.length) {
          body.innerHTML = '<div class="srch-empty">' +
            '<div class="stbox st-empty" role="status">' +
            '<span class="st-ico" aria-hidden="true">' + iconSvg('search') + '</span>' +
            '<p class="st-title">没有找到「' + esc(q) + '」</p>' +
            '<p class="st-desc">请更换关键词，或输入板块名称。</p>' +
            '</div></div>';
          if (live) live.textContent = '没有结果';
          return;
        }
        var notes = '';
        if (data.q_truncated || q.length > 50) {
          notes += '<div class="srch-note">关键词过长，仅搜索前 50 个字</div>';
        }
        /* 显示条数按过滤后实际渲染的算，服务端 shown 可能含被过滤掉的不可见板块结果 */
        var contentShown = flat.filter(function (x) { return x.kind !== 'section'; }).length;
        if ((data.total || 0) > contentShown) {
          notes += '<div class="srch-note">共 ' + data.total + ' 条，仅显示前 ' + contentShown
            + ' 条</div>';
        }
        if (data.index_truncated) {
          notes += '<div class="srch-note">较早的内容不在搜索范围内</div>';
        }
        body.innerHTML = html + notes;
        if (live) live.textContent = '找到 ' + (data.total || flat.length) + ' 条结果'
          + ((data.total || 0) > contentShown ? '，显示前 ' + contentShown + ' 条' : '');
        syncActive();
      })
      .catch(function (err) {
        if (mySeq !== seq) return;
        var serverMsg = err && err.message && err.message !== '搜索失败' ? err.message : '';
        body.innerHTML = '<div class="srch-empty"><div class="stbox st-error" role="alert">' +
          '<span class="st-ico" aria-hidden="true">' + iconSvg('search') + '</span>' +
          '<p class="st-title">搜索暂时不可用</p>' +
          '<p class="st-desc">' + (serverMsg ? esc(serverMsg) : '网络连接失败，请检查后重试。') + '</p>' +
          '<div class="st-act"><button type="button" class="st-btn primary" data-retry="1">重试</button></div>' +
          '</div></div>';
        var rb = body.querySelector('[data-retry]');
        if (rb) rb.addEventListener('click', function () { runSearch(q); });
      });
  }

  function syncActive() {
    var nodes = body.querySelectorAll('.srch-item');
    for (var i = 0; i < nodes.length; i++) {
      var on = i === active;
      nodes[i].setAttribute('aria-selected', on ? 'true' : 'false');
      if (on && nodes[i].scrollIntoView) nodes[i].scrollIntoView({ block: 'nearest' });
    }
    if (input && items[active]) input.setAttribute('aria-activedescendant', '');
  }

  function onKeydown(e) {
    if (e.key === 'Escape') { e.preventDefault(); close(); return; }
    if (e.key === 'ArrowDown' || (e.key === 'Tab' && !e.shiftKey && false)) {
      e.preventDefault(); active = items.length ? (active + 1) % items.length : 0; syncActive(); return;
    }
    if (e.key === 'ArrowUp') {
      e.preventDefault(); active = items.length ? (active - 1 + items.length) % items.length : 0; syncActive(); return;
    }
    if (e.key === 'Enter') {
      e.preventDefault();
      var it = items[active];
      if (it) activate(it);
      return;
    }
    if (e.key === 'Tab') {
      // 焦点循环：输入框 ↔ 结果
      var focusables = [input].concat(Array.prototype.slice.call(body.querySelectorAll('.srch-item')));
      var i = focusables.indexOf(document.activeElement);
      e.preventDefault();
      var next = e.shiftKey ? (i <= 0 ? focusables.length - 1 : i - 1) : (i + 1) % focusables.length;
      focusables[next].focus();
    }
  }

  function activate(it) {
    var sec = it.sec === 'messages' ? 'guestbook' : it.sec;   /* 兼容旧接口命名 */
    var idx = sectionIndex(sec);
    /* 板块不在当前页面（被隐藏/自动隐藏）时不关面板、不装作跳了：
       留在结果列表里，用户还能改选别的（正常情况下结果已被过滤，不会走到这） */
    if (idx < 0) return;
    close();
    if (it.kind === 'section') {
      if (typeof window.render === 'function') window.render(idx);
      return;
    }
    if (typeof window.render !== 'function') return;
    window.render(idx);
    setTimeout(function () { revealResult(it, sec); }, 90);
  }

  /* 清掉上一次的命中高亮 */
  function clearHits() {
    ['.scroll'].forEach(function (sel) {
      var host = document.querySelector(sel);
      if (!host) return;
      var marks = host.querySelectorAll('mark.srch-hit');
      for (var i = 0; i < marks.length; i++) {
        var mk = marks[i];
        if (mk.parentNode) {
          mk.parentNode.replaceChild(document.createTextNode(mk.textContent), mk);
          mk.parentNode.normalize();
        }
      }
      var flash = host.querySelectorAll('.srch-flash');
      for (var j = 0; j < flash.length; j++) flash[j].classList.remove('srch-flash');
    });
  }

  /* 在元素里把关键词套 <mark>，最多 6 处 */
  function markText(root, needle) {
    if (!root || !needle) return;
    var walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, null, false);
    var node, done = 0;
    while ((node = walker.nextNode()) && done < 6) {
      if (node.parentNode && node.parentNode.tagName === 'MARK') continue;
      var val = node.nodeValue || '';
      var at = val.toLowerCase().indexOf(needle.toLowerCase());
      if (at < 0) continue;
      var span = document.createElement('mark');
      span.className = 'srch-hit';
      span.textContent = val.substr(at, needle.length);
      var after = node.splitText(at);
      after.nodeValue = after.nodeValue.substr(needle.length);
      node.parentNode.insertBefore(span, after);
      done++;
    }
  }

  /* 留言定位：默认只显示 5 条、首页只嵌第一页，目标不在已加载里时逐页拉取直到找到 */
  function revealGuestbook(it, needle) {
    function find() {
      var host = document.querySelector('.scroll');
      return host ? host.querySelector('.gmsg[data-id="' + String(it.id).replace(/"/g, '') + '"]') : null;
    }
    function show(node) {
      if (!node) return;
      clearHits();
      markText(node, needle);
      node.classList.add('srch-flash');
      setTimeout(function () { node.classList.remove('srch-flash'); }, 2400);
      if (node.scrollIntoView) node.scrollIntoView({ block: 'center', behavior: 'smooth' });
    }
    var loaded = (typeof window.gAll === 'function' ? window.gAll() : (window.GBOOK || [])).length;
    window.__gVisible = Math.max(window.__gVisible || 5, loaded, 20);
    if (typeof window.gPaint === 'function') window.gPaint();
    var node = find();
    if (node) { show(node); return; }
    var total = typeof window.GBOOK_TOTAL === 'number' ? window.GBOOK_TOTAL : loaded;
    if (loaded >= total) return;
    fetch('api.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json;charset=utf-8' },
      body: JSON.stringify({ action: 'list_msgs', offset: loaded, limit: 50 })
    }).then(function (r) { return r.json(); }).then(function (j) {
      if (!j || !j.ok || !Array.isArray(j.messages) || !j.messages.length) return;
      if (typeof window.gAll === 'function') {
        var seen = {};
        window.gAll().forEach(function (m) { seen[m.id] = 1; });
        j.messages.forEach(function (m) { if (!seen[m.id]) window.gAll().push(m); });
        window.__gVisible = window.gAll().length;
      }
      if (typeof window.gPaint === 'function') window.gPaint();
      node = find();
      if (node) show(node);
      else if (loaded + j.messages.length < (j.total || total)) revealGuestbook(it, needle);
    }).catch(function () {});
  }

  /* 跳过去之后定位到具体那一条：
     - 留言：留言默认只显示 5 条，先展开再按 data-id 滚到那一条并闪一下
     - 其它内容：按标题找到卡片，滚过去并高亮命中词 */
  function revealResult(it, sec) {
    clearHits();
    var hosts = [];
    var d = document.querySelector('.scroll');
    if (d) hosts.push(d);
    var needle = (lastQuery || '').trim();
    var titleKey = String(it.title || '').replace(/\s+/g, ' ').trim();
    var byId = null;

    if (sec === 'guestbook' && it.id) {
      revealGuestbook(it, needle);
      return;
    }

    hosts.forEach(function (host) {
      if (!host) return;
      /* 先按 data-id 精确定位（同名标题不会跳错卡片），找不到再按标题兜底 */
      var target = it.id
        ? host.querySelector('[data-id="' + String(it.id).replace(/["\\]/g, '') + '"]')
        : null;
      if (!target) {
        var cands = host.querySelectorAll('h3,h4,.wcard,.ecard,.drow,.finfo,.wtitle,.tlitem,.gcell,.gmsg,.fr-card');
        for (var i = 0; i < cands.length; i++) {
          var t = (cands[i].textContent || '').replace(/\s+/g, ' ').trim();
          if (titleKey && t.indexOf(titleKey) >= 0) { target = cands[i]; break; }
        }
      }
      if (!target) return;
      /* 目标被折叠收着时先展开，不然滚过去也看不见 */
      if (target.classList.contains('folded')) {
        target.classList.remove('folded');
        target.style.display = '';
      }
      markText(target, needle);
      target.classList.add('srch-flash');
      setTimeout(function () { target.classList.remove('srch-flash'); }, 2400);
      if (target.scrollIntoView) target.scrollIntoView({ block: 'center', behavior: 'smooth' });
    });
  }

  function open() {
    build();
    root.classList.add('on');
    opened = true;
    document.documentElement.style.overflow = 'hidden';
    input.value = '';
    renderDefault();
    setTimeout(function () { input.focus(); }, 30);
  }

  function close() {
    if (!root) return;
    root.classList.remove('on');
    opened = false;
    document.documentElement.style.overflow = '';
    if (document.activeElement && root.contains(document.activeElement)) document.activeElement.blur();
  }

  /* 搜索入口按钮：标题栏（桌面/手机共用同一份） */
  function addButtons() {
    var mk = document.createElement('button');
    mk.type = 'button';
    mk.className = 'theme-btn srch-btn';
    mk.setAttribute('aria-label', '搜索（快捷键 Ctrl 加 K）');
    mk.setAttribute('title', (window.__dsjieT ? window.__dsjieT('搜索 · Ctrl K') : '搜索 · Ctrl K'));
    mk.innerHTML = iconSvg('search');
    mk.addEventListener('click', function (e) { e.preventDefault(); e.stopPropagation(); open(); });
    var themeBtn = document.querySelector('.winbar #themeBtn');
    if (themeBtn && themeBtn.parentNode) themeBtn.parentNode.insertBefore(mk, themeBtn);
  }

  document.addEventListener('keydown', function (e) {
    var tag = (e.target && e.target.tagName) ? e.target.tagName.toLowerCase() : '';
    var typing = tag === 'input' || tag === 'textarea' || (e.target && e.target.isContentEditable);
    if ((e.key === 'k' || e.key === 'K') && (e.metaKey || e.ctrlKey)) {
      e.preventDefault();
      opened ? close() : open();
      return;
    }
    if (e.key === '/' && !typing && !opened) {
      e.preventDefault();
      open();
    }
  });

  document.addEventListener('click', function (e) {
    var it = e.target && e.target.closest ? e.target.closest('.srch-item') : null;
    if (!it) return;
    var idx = parseInt(it.getAttribute('data-i'), 10);
    if (isNaN(idx)) return;
    var sec = it.getAttribute('data-sec') || '';
    var id = it.getAttribute('data-id') || '';
    var isSection = !id;
    activate({ sec: sec, id: id, kind: isSection ? 'section' : 'content', title: (it.querySelector('.si-title') || {}).textContent || '' });
  });

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', addButtons);
  } else {
    addButtons();
  }
  window.dsjieSearch = { open: open, close: close };
})();
