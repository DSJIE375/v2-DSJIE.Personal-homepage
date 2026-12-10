/* =====================================================================
   v3 前台增强：语言切换 / 主题跟随系统 / 点赞
   - 全部零依赖，不引外链 CDN
   - 语言与主题偏好只存在访客自己的浏览器里，不写回站点
   - 翻译只动界面文案（导航、按钮、提示），站长自己写的内容保持原文
   ===================================================================== */
(function () {
  'use strict';

  var CFG = window.__I18N || { langs: { zh: { label: '中文', html: 'zh-CN' } }, dict: {}, phrases: {} };

  /* 2.8.2：词典按「归一化 key」建索引
     站点文案常带结尾冒号、全角括号、多余空格，精确匹配会漏掉一大片 —— 这就是「有的没变」的主因之一。 */
  function normKey(str) {
    return String(str == null ? '' : str)
      .replace(/\u00a0/g, ' ')
      .replace(/\s+/g, ' ')
      .trim()
      .replace(/[\s·•\-–—]+$/, '')
      .replace(/[：:。，,、！!？?…]+$/, '')
      .replace(/^[「“"']+/, '')
      .replace(/[」”"']+$/, '')
      .trim();
  }
  var DICT_IDX = {};
  (function () {
    var src = CFG.dict || {};
    for (var k in src) {
      if (!Object.prototype.hasOwnProperty.call(src, k)) continue;
      var nk = normKey(k);
      if (nk && !DICT_IDX[nk]) DICT_IDX[nk] = src[k];
    }
  })();
  function dictHit(key) {
    var hit = CFG.dict[key];
    if (!hit) hit = DICT_IDX[normKey(key)];
    if (!hit) hit = DICT_IDX[normKey(key).replace(/[（(].*?[)）]/g, '').trim()];
    return hit || null;
  }
  var d = document.documentElement;

  function ls(k, dflt) { try { var v = localStorage.getItem(k); return (v === null || v === '') ? dflt : v; } catch (e) { return dflt; } }
  function save(k, v) { try { if (v === null || v === '') localStorage.removeItem(k); else localStorage.setItem(k, String(v)); } catch (e) {} }
  function toast(msg) {
    var t = document.getElementById('toast');
    if (!t) return;
    t.textContent = msg;
    t.classList.add('on');
    clearTimeout(t.__tm);
    t.__tm = setTimeout(function () { t.classList.remove('on'); }, 1800);
  }

  /* ================= 主题：系统 / 浅色 / 深色 三态 ================= */
  var MODES = ['system', 'light', 'dark'];
  var MODE_LABEL = { system: '跟随系统', light: '浅色', dark: '深色' };

  function applyTheme(mode) {
    var dark = mode === 'dark' || (mode === 'system' && window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
    d.setAttribute('data-theme', dark ? 'dark' : 'light');
    d.setAttribute('data-theme-mode', mode);
    window.__themeMode = mode;
    if (typeof window.__dsjieApplyAccent === 'function' && window.__dsjieAccent) {
      window.__dsjieApplyAccent(window.__dsjieAccent);
    }
  }

  function currentMode() {
    var m = ls('dsjie_theme', '');
    if (m === 'light' || m === 'dark' || m === 'system') return m;
    return (window.__UI && window.__UI.default_theme) || 'system';
  }

  document.addEventListener('click', function (e) {
    var btn = e.target && e.target.closest && e.target.closest('#themeBtnDesk, #themeBtnMob');
    if (!btn) return;
    e.preventDefault();
    e.stopPropagation();
    var cur = currentMode();
    var next = MODES[(MODES.indexOf(cur) + 1) % MODES.length];
    applyTheme(next);
    save('dsjie_theme', next === 'system' ? '' : next);
    toast(MODE_LABEL[next]);
    btn.classList.toggle('turn');
  }, true);

  if (window.matchMedia) {
    try {
      window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', function () {
        if (currentMode() === 'system') applyTheme('system');
      });
    } catch (e) {}
  }
  applyTheme(currentMode());

  /* ================= 语言切换 ================= */
  var origText = new Map();      // textNode -> 原文
  var origAttr = new Map();      // element -> {attr: 原文}
  var curLang = ls('dsjie_lang', 'zh');
  if (!CFG.langs[curLang]) curLang = 'zh';

  function skipNode(node) {
    var p = node.parentNode;
    while (p && p.nodeType === 1) {
      var tag = p.tagName;
      if (tag === 'SCRIPT' || tag === 'STYLE' || tag === 'CODE' || tag === 'PRE' || tag === 'TEXTAREA') return true;
      if (p.hasAttribute && p.hasAttribute('data-no-i18n')) return true;
      if (p.classList && (p.classList.contains('md-code') || p.classList.contains('music-title'))) return true;
      p = p.parentNode;
    }
    return false;
  }

  function translateText(node) {
    if (skipNode(node)) return;
    var raw = node.nodeValue;
    if (!raw || !raw.trim()) return;
    if (!origText.has(node)) origText.set(node, raw);
    var base = origText.get(node);
    var key = base.trim();
    var lead = base.match(/^\s*/)[0];
    var tail = base.match(/\s*$/)[0];

    if (curLang === 'zh') {
      if (node.nodeValue !== base) node.nodeValue = base;
      return;
    }
    // 在线人数这类带数字的句子单独处理
    var m = key.match(/^当前还有\s*(\d+)\s*人在浏览\s*·\s*累计浏览\s*(\d+)\s*次$/);
    if (m) {
      var tpl = (CFG.phrases.online && CFG.phrases.online[curLang]) || '{n} online · {m} views';
      node.nodeValue = lead + tpl.replace('{n}', m[1]).replace('{m}', m[2]) + tail;
      return;
    }
    // 生日倒计时：「生日倒计时  /  23 天」「生日就在今天！」
    var m6 = key.match(/^生日倒计时\s*\/\s*(\d+)\s*天$/);
    if (m6) {
      var d6 = m6[1];
      node.nodeValue = lead + (curLang === 'en' ? 'Birthday in ' + d6 + ' day' + (d6 === '1' ? '' : 's')
        : (curLang === 'ja' ? '誕生日まで ' + d6 + ' 日'
        : '생일까지 ' + d6 + '일')) + tail;
      return;
    }
    if (key.indexOf('生日就在今天') === 0) {
      node.nodeValue = lead + (curLang === 'en' ? "It's your birthday today!"
        : (curLang === 'ja' ? '今日が誕生日です！' : '오늘이 생일입니다!')) + tail;
      return;
    }
    // 热力图：「2026 年 · 8 次访问」
    var m3 = key.match(/^(\d{4})\s*年\s*·\s*(\d+)\s*次访问$/);
    if (m3) {
      var y = m3[1], c = m3[2];
      node.nodeValue = lead + (curLang === 'en' ? c + ' visits in ' + y
        : (curLang === 'ja' ? y + '年 · ' + c + '回のアクセス'
        : y + '년 · ' + c + '회 방문')) + tail;
      return;
    }
    // 新手引导首句：「嗨，欢迎来到 X！花 30 秒看看这里可以怎么逛。」
    var m4 = key.match(/^嗨[，,]\s*欢迎来到\s*(.+?)[！!]\s*花\s*30\s*秒看看这里可以怎么逛[。.]?$/);
    if (m4) {
      var name = m4[1];
      node.nodeValue = lead + (curLang === 'en' ? 'Hi, welcome to ' + name + '! Take 30 seconds to see how to get around.'
        : (curLang === 'ja' ? 'こんにちは、' + name + ' へようこそ！30秒でサイトの歩き方をご案内します。'
        : '안녕하세요, ' + name + '에 오신 것을 환영합니다! 30초 동안 둘러보는 방법을 알려드릴게요.')) + tail;
      return;
    }
    // 在线人数分片：「当前还有 / N / 人在浏览 · 累计浏览 / M / 次」
    if (key === '当前还有') { node.nodeValue = lead + (curLang === 'en' ? 'Online ' : (curLang === 'ja' ? '現在 ' : '현재 ')) + tail; return; }
    if (key === '人在浏览 · 累计浏览') { node.nodeValue = lead + (curLang === 'en' ? ' viewing · total ' : (curLang === 'ja' ? '人が閲覧中 · 累計 ' : '명 접속 중 · 누적 ')) + tail; return; }
    if (key === '次' && node.parentNode && /online-count/.test(node.parentNode.className || '')) { node.nodeValue = lead + (curLang === 'en' ? 'views' : (curLang === 'ja' ? '回' : '회')) + tail; return; }

    var m2 = key.match(/^查看更多（还有\s*(\d+)\s*条）$/);
    if (m2) {
      node.nodeValue = lead + (curLang === 'en'
        ? 'Load more (' + m2[1] + ')'
        : (curLang === 'ja' ? 'もっと見る（残り' + m2[1] + '件）' : '더 보기 (' + m2[1] + ')')) + tail;
      return;
    }
    var hit = dictHit(key);
    if (hit && hit[curLang]) {
      node.nodeValue = lead + hit[curLang] + tail;
      return;
    }
  }

  var ATTRS = ['placeholder', 'aria-label', 'title', 'alt'];
  function translateAttrs(el) {
    if (!el || el.nodeType !== 1 || skipNode(el)) return;
    for (var i = 0; i < ATTRS.length; i++) {
      var a = ATTRS[i];
      if (!el.hasAttribute(a)) continue;
      var store = origAttr.get(el) || {};
      if (!(a in store)) store[a] = el.getAttribute(a);
      origAttr.set(el, store);
      var base = store[a] || '';
      if (curLang === 'zh') { if (el.getAttribute(a) !== base) el.setAttribute(a, base); continue; }
      var hit = dictHit(base);
      if (hit && hit[curLang]) el.setAttribute(a, hit[curLang]);
    }
  }

  function translateTree(root) {
    if (!root) return;
    if (root.nodeType === 3) { translateText(root); return; }
    if (root.nodeType !== 1) return;
    if (skipNode(root)) return;
    var walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, null);
    var n;
    while ((n = walker.nextNode())) translateText(n);
    translateAttrs(root);
    var els = root.querySelectorAll ? root.querySelectorAll('[placeholder],[aria-label],[title],[alt]') : [];
    for (var i = 0; i < els.length; i++) translateAttrs(els[i]);
  }

  function setLang(lang) {
    if (!CFG.langs[lang]) lang = 'zh';
    curLang = lang;
    save('dsjie_lang', lang === 'zh' ? '' : lang);
    d.setAttribute('lang', (CFG.langs[lang] && CFG.langs[lang].html) || 'zh-CN');
    // 先把所有改过的节点还原，再按新语言翻译，避免英文被翻成日文
    origText.forEach(function (base, node) {
      if (node.isConnected && node.nodeValue !== base) node.nodeValue = base;
    });
    origAttr.forEach(function (store, el) {
      if (!el.isConnected) return;
      for (var a in store) { if (el.getAttribute(a) !== store[a]) el.setAttribute(a, store[a]); }
    });
    if (lang !== 'zh') translateTree(document.body);
    document.dispatchEvent(new CustomEvent('dsjie:lang', { detail: { lang: lang } }));
  }

  /* 语言按钮 */
  var menu = null;
  function buildMenu() {
    if (menu) return menu;
    menu = document.createElement('div');
    menu.className = 'lang-pop';
    menu.setAttribute('role', 'menu');
    Object.keys(CFG.langs).forEach(function (code) {
      var b = document.createElement('button');
      b.type = 'button';
      b.className = 'lang-item' + (code === curLang ? ' on' : '');
      b.setAttribute('data-lang', code);
      b.setAttribute('role', 'menuitem');
      b.textContent = CFG.langs[code].label;
      b.addEventListener('click', function () {
        setLang(code);
        menu.querySelectorAll('.lang-item').forEach(function (x) { x.classList.toggle('on', x.getAttribute('data-lang') === code); });
        menu.classList.remove('show');
        toast(code === 'zh' ? '中文' : CFG.langs[code].label);
      });
      menu.appendChild(b);
    });
    document.body.appendChild(menu);
    return menu;
  }

  function addLangButtons() {
    var targets = ['#fontBtnDesk', '#fontBtnMob'];
    targets.forEach(function (sel) {
      var anchor = document.querySelector(sel);
      if (!anchor || document.querySelector('.lang-btn[data-for="' + sel + '"]')) return;
      var b = document.createElement('button');
      b.type = 'button';
      b.className = 'theme-btn lang-btn';
      b.setAttribute('data-for', sel);
      b.setAttribute('aria-label', '切换语言');
      b.title = '切换语言';
      b.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M3 12h18"/><path d="M12 3c2.6 3.4 2.6 14.6 0 18"/><path d="M12 3c-2.6 3.4-2.6 14.6 0 18"/></svg>';
      b.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var m = buildMenu();
        var r = b.getBoundingClientRect();
        m.style.top = (r.bottom + 8) + 'px';
        if (r.left > window.innerWidth / 2) { m.style.right = (window.innerWidth - r.right) + 'px'; m.style.left = ''; }
        else { m.style.left = r.left + 'px'; m.style.right = ''; }
        m.classList.toggle('show');
      });
      anchor.parentNode.insertBefore(b, anchor);
    });
  }

  document.addEventListener('click', function () { if (menu) menu.classList.remove('show'); });

  /* ================= 点赞 ================= */
  var VOTE_KEY = 'dsjie_votes';
  function readVotes() {
    try { var v = JSON.parse(localStorage.getItem(VOTE_KEY) || '[]'); return Array.isArray(v) ? v : []; } catch (e) { return []; }
  }
  function writeVotes(list) { try { localStorage.setItem(VOTE_KEY, JSON.stringify(list.slice(-300))); } catch (e) {} }
  function markVotes(root) {
    var votes = readVotes();
    if (!votes.length) return;
    (root || document).querySelectorAll('.likebtn').forEach(function (b) {
      var key = (b.getAttribute('data-like-type') || '') + ':' + (b.getAttribute('data-like-id') || '');
      if (votes.indexOf(key) >= 0) { b.classList.add('on'); b.setAttribute('aria-pressed', 'true'); }
    });
  }

  function visitorId() {
    var id = ls('dsjie_uid', '');
    if (/^[a-f0-9]{32}$/.test(id)) return id;
    id = ls('dsjie_analytics_visitor', '');
    if (/^[a-f0-9]{32}$/.test(id)) { save('dsjie_uid', id); return id; }
    var bytes = new Uint8Array(16);
    if (window.crypto && window.crypto.getRandomValues) window.crypto.getRandomValues(bytes);
    else for (var i = 0; i < 16; i++) bytes[i] = Math.floor(Math.random() * 256);
    id = Array.prototype.map.call(bytes, function (b) { return b.toString(16).padStart(2, '0'); }).join('');
    save('dsjie_uid', id);
    return id;
  }

  /* 捕获阶段处理点赞：卡片自己的点击（打开笔记）是冒泡阶段注册的，
     以前同一个 document 上先注册的先跑，点个赞连笔记一起打开了。捕获 + stopPropagation 才治本。 */
  document.addEventListener('click', function (e) {
    var btn = e.target && e.target.closest && e.target.closest('.likebtn');
    if (!btn) return;
    e.preventDefault();
    e.stopPropagation();
    if (btn.classList.contains('busy')) return;
    var type = btn.getAttribute('data-like-type') || '';
    var id = btn.getAttribute('data-like-id') || '';
    if (!type || !id) return;
    btn.classList.add('busy');
    fetch('api.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json;charset=utf-8' },
      body: JSON.stringify({ action: 'like', type: type, id: id, visitor: visitorId() }),
      credentials: 'same-origin'
    }).then(function (r) { return r.json(); }).then(function (res) {
      btn.classList.remove('busy');
      if (!res || !res.ok) { if (res && res.msg) toast(res.msg); return; }
      btn.classList.toggle('on', !!res.liked);
      btn.setAttribute('aria-pressed', res.liked ? 'true' : 'false');
      var key = type + ':' + id;
      var votes = readVotes();
      var at = votes.indexOf(key);
      if (res.liked && at < 0) votes.push(key);
      if (!res.liked && at >= 0) votes.splice(at, 1);
      writeVotes(votes);
      var n = btn.querySelector('.like-n');
      if (n) n.textContent = String(res.count);
      btn.classList.remove('pop');
      void btn.offsetWidth;
      btn.classList.add('pop');
    }).catch(function () {
      btn.classList.remove('busy');
      toast('网络有点问题，稍后再试');
    });
  }, true);

  /* 键盘也能点赞（Enter / 空格） */
  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Enter' && e.key !== ' ' && e.key !== 'Spacebar') return;
    var btn = e.target && e.target.closest && e.target.closest('.likebtn');
    if (!btn) return;
    e.preventDefault();
    e.stopPropagation();
    btn.click();
  }, true);

  /* ================= 启动 ================= */
  function boot() {
    addLangButtons();
    if (curLang !== 'zh') translateTree(document.body);
    d.setAttribute('lang', (CFG.langs[curLang] && CFG.langs[curLang].html) || 'zh-CN');
    markVotes(document);

    // SPA 会整块换内容，盯着 DOM 变化补翻译 / 补点赞状态
    if (window.MutationObserver) {
      var mo = new MutationObserver(function (records) {
        for (var i = 0; i < records.length; i++) {
          var added = records[i].addedNodes;
          for (var j = 0; j < added.length; j++) {
            var node = added[j];
            if (node.nodeType === 1) { markVotes(node); if (curLang !== 'zh') translateTree(node); }
            else if (node.nodeType === 3 && curLang !== 'zh') translateTree(node);
          }
        }
      });
      mo.observe(document.body, { childList: true, subtree: true });
    }
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
  else boot();

  window.__dsjieSetLang = setLang;
})();
