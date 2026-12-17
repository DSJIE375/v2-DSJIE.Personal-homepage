/* =====================================================================
   前台国际化与点赞（i18n，原 v3.js）：语言切换 / 主题跟随系统 / 点赞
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
    var btn = e.target && e.target.closest && e.target.closest('#themeBtn');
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
  /* 2.8.5 重构：
     ① 语言不再写死 —— 后台加的语言这里自动出现（CFG.langs）
     ② 译文缺了不空着 —— 按「本语言 → 基准语言 → English → 中文」回退
     ③ 带数字的句子走模板（CFG.patterns），新增语言也自动生效
     ④ 匹配更宽容：全角/半角、首尾标点、装饰箭头、括号说明都不影响命中 */

  var CHAIN = CFG.chain || {};
  var LANG_CODES = Object.keys(CFG.langs || { zh: 1 });
  var origText = new Map();      // textNode -> 原文
  var origAttr = new Map();      // element -> {attr: 原文}
  var writing = false;
  var curLang = ls('dsjie_lang', 'zh');
  if (!CFG.langs || !CFG.langs[curLang]) curLang = 'zh';

  function chainOf(lang) {
    var c = CHAIN[lang];
    if (c && c.length) return c;
    return lang === 'zh' ? ['zh'] : [lang, 'en', 'zh'];
  }

  function pick(entry, lang) {
    if (!entry) return null;
    var chain = chainOf(lang);
    for (var i = 0; i < chain.length; i++) {
      var v = entry[chain[i]];
      if (typeof v === 'string' && v !== '') return v;
    }
    return null;
  }

  /* 归一化：去零宽字符、压缩空格、去掉首尾的装饰符号与标点。
     以前「阅读全文 ›」这种带箭头的文案匹配不上，就是这个原因。 */
  var LEAD_DECO = /^[\s\u00a0\u200b-\u200d\ufeff·•\-–—|｜:：>›»→←↗↘↖↙▶◀~～…#"“”'‘’「『【\[(（<《]+/;
  var TAIL_DECO = /[\s\u00a0\u200b-\u200d\ufeff·•\-–—|｜:：<‹«←→↗↘↖↙▶◀›»~～…#"“”'‘’」』】\])）>》]+$/;
  function basicNorm(str) {
    return String(str == null ? '' : str)
      .replace(/[\u00a0\u200b-\u200d\ufeff]/g, ' ')
      .replace(/\s+/g, ' ')
      .trim();
  }
  function normKey(str) {
    return basicNorm(str).replace(LEAD_DECO, '').replace(TAIL_DECO, '').trim();
  }
  /* 拆出首尾装饰，翻译后原样接回去（保留「↗」「›」这种视觉符号） */
  function splitDeco(raw) {
    var lead = (raw.match(LEAD_DECO) || [''])[0];
    var rest = raw.slice(lead.length);
    var tail = (rest.match(TAIL_DECO) || [''])[0];
    return { lead: lead, core: rest.slice(0, rest.length - tail.length), tail: tail };
  }

  var DICT_IDX = {};
  var DICT_LOOSE = {};
  (function () {
    var src = CFG.dict || {};
    for (var k in src) {
      if (!Object.prototype.hasOwnProperty.call(src, k)) continue;
      var nk = normKey(k);
      if (nk && !DICT_IDX[nk]) DICT_IDX[nk] = src[k];
      var loose = nk.replace(/[（(][^）)]*[)）]/g, '').trim();
      if (loose && loose !== nk && !DICT_LOOSE[loose]) DICT_LOOSE[loose] = src[k];
    }
  })();

  /* 精确命中：不做任何裁剪，保留「›」「：」这类符号语义 */
  function lookupExact(key, lang) {
    if (key == null) return null;
    var hit = (CFG.dict && Object.prototype.hasOwnProperty.call(CFG.dict, key)) ? CFG.dict[key] : null;
    return pick(hit, lang);
  }
  /* 宽容命中：忽略首尾标点、装饰符号、括号说明 */
  function lookupLoose(key, lang) {
    if (key == null) return null;
    var k = basicNorm(key);
    var hit = (CFG.dict && Object.prototype.hasOwnProperty.call(CFG.dict, k)) ? CFG.dict[k] : null;
    if (!hit) hit = DICT_IDX[normKey(k)];
    if (!hit) hit = DICT_LOOSE[normKey(k)];
    return pick(hit, lang);
  }

  var PATTERNS = (CFG.patterns || []).map(function (p) {
    var re = null;
    try { re = new RegExp(p.re); } catch (e) { re = null; }
    return re ? { re: re, tpl: p.tpl } : null;
  }).filter(Boolean);

  function patternHit(text, lang) {
    for (var i = 0; i < PATTERNS.length; i++) {
      var m = text.match(PATTERNS[i].re);
      if (!m) continue;
      var tpl = lookupExact(PATTERNS[i].tpl, lang);
      if (!tpl) continue;
      return tpl.replace(/\{(\d)\}/g, function (_, idx) {
        var v = m[Number(idx) + 1];
        return v == null ? '' : v;
      });
    }
    return null;
  }

  function skipNode(node) {
    var p = node.parentNode;
    while (p && p.nodeType === 1) {
      var tag = p.tagName;
      if (tag === 'SCRIPT' || tag === 'STYLE' || tag === 'CODE' || tag === 'PRE' || tag === 'TEXTAREA') return true;
      if (p.hasAttribute && p.hasAttribute('data-no-i18n')) return true;
      if (p.classList && (p.classList.contains('md-code') || p.classList.contains('music-title') || p.classList.contains('lang-item'))) return true;
      p = p.parentNode;
    }
    return false;
  }

  function setNodeText(node, text) {
    if (curLang !== 'zh' && node.nextSibling && /^\s*[,.;:!?)]/.test(node.nextSibling.nodeValue || '')) text = text.replace(/\s+$/, '');
    if (curLang !== 'zh') text = text.replace(/^\s+(?=[,.;:!?)]\s*$)/, '').replace(/^(\s*[,.;:!?])\s+/, '$1 ').replace(/\/\s+$/, '/');
    if (node.nodeValue === text) return;
    writing = true;
    node.nodeValue = text;
    writing = false;
  }

  function translateText(node) {
    if (skipNode(node)) return;
    var raw = node.nodeValue;
    if (!raw || !raw.trim()) return;
    if (!origText.has(node)) origText.set(node, raw);
    var base = origText.get(node);
    var lead = base.match(/^\s*/)[0];
    var tail = base.match(/\s*$/)[0];

    if (curLang === 'zh') {
      if (node.nodeValue !== base) setNodeText(node, base);
      return;
    }

    var core = base.trim();
    // 1) 精确命中（整句一字不差）
    var t = lookupExact(core, curLang);
    if (t !== null) {
      var ld = /^[,.;:!?)]/.test(t) ? '' : lead;
      var tl = /\/$/.test(t) ? '' : tail;
      setNodeText(node, ld + t + tl); return;
    }

    // 2) 带数字的模板句子
    t = patternHit(core, curLang);
    if (t !== null) { setNodeText(node, lead + t + tail); return; }

    // 3) 剥掉首尾装饰再试，命中后把「↗」「›」这类符号原样接回去
    var d = splitDeco(base);
    var dcore = basicNorm(d.core);
    if (dcore && dcore !== core) {
      t = lookupLoose(dcore, curLang);
      if (t === null) t = patternHit(dcore, curLang);
      if (t !== null) { setNodeText(node, d.lead + t + d.tail); return; }
    }

    // 4) 宽容命中（多一个标点、少一个冒号也能中）
    t = lookupLoose(core, curLang);
    if (t !== null) {
      var dl = splitDeco(base);
      setNodeText(node, dl.lead + t + dl.tail);
      return;
    }

    // 5) 在线人数被 <strong> 拆成了几段，单独兜住
    var pc = node.parentNode && (node.parentNode.className || '');
    if (core === '次' && /online-count/.test(pc)) {
      t = lookupLoose('次', curLang);
      if (t !== null) setNodeText(node, lead + t + tail);
    }
  }

  var ATTRS = ['placeholder', 'aria-label', 'title', 'alt'];
  function translateAttrs(el) {
    if (!el || el.nodeType !== 1 || skipNode(el)) return;
    var list = ATTRS;
    if (el.tagName === 'INPUT' && /^(submit|button)$/i.test(el.type || '')) list = ATTRS.concat(['value']);
    var store = origAttr.get(el);
    if (!store) { store = {}; origAttr.set(el, store); }
    for (var i = 0; i < list.length; i++) {
      var a = list[i];
      if (!el.hasAttribute(a)) continue;
      if (!(a in store)) store[a] = el.getAttribute(a);
      var base = store[a] || '';
      if (curLang === 'zh') { if (el.getAttribute(a) !== base) el.setAttribute(a, base); continue; }
      var t = lookupExact(base, curLang);
      if (t === null) t = lookupLoose(base, curLang);
      if (t === null) t = patternHit(basicNorm(base), curLang);
      if (t !== null && el.getAttribute(a) !== t) el.setAttribute(a, t);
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
    // 需要整块指定译文的元素：<div data-i18n="中文原文">
    var bound = root.querySelectorAll ? root.querySelectorAll('[data-i18n]') : [];
    for (var j = 0; j < bound.length; j++) {
      var el = bound[j];
      if (skipNode(el)) continue;
      var key = el.getAttribute('data-i18n') || '';
      if (!origText.has(el)) origText.set(el, el.textContent);
      var orig = origText.get(el);
      if (curLang === 'zh') { if (el.textContent !== orig) el.textContent = orig; continue; }
      var tv = lookupExact(key, curLang);
      if (tv === null) tv = lookupLoose(key, curLang);
      if (tv !== null) el.textContent = tv;
    }
  }

  function untranslated() {
    var out = [];
    if (curLang === 'zh') return out;
    var walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT, null);
    var n;
    while ((n = walker.nextNode())) {
      if (skipNode(n)) continue;
      var t = (n.nodeValue || '').trim();
      if (/[\u4e00-\u9fa5]/.test(t) && t.length < 80) out.push(t);
    }
    return Array.from(new Set(out));
  }
  window.__dsjieUntranslated = untranslated;
  /* 全局查表：Canvas 等非 DOM 文案用（分享卡片图内文字） */
  window.__dsjieT = function (zh) {
    if (curLang === 'zh') return zh;
    var v = lookupExact(zh, curLang);
    if (v === null) v = lookupLoose(zh, curLang);
    return v === null ? zh : v;
  };

  function setLang(lang) {
    if (!CFG.langs[lang]) lang = 'zh';
    curLang = lang;
    save('dsjie_lang', lang === 'zh' ? '' : lang);
    d.setAttribute('lang', (CFG.langs[lang] && CFG.langs[lang].html) || 'zh-CN');
    writing = true;
    // 先把所有改过的节点还原，再按新语言翻译，避免英文被翻成日文
    origText.forEach(function (base, node) {
      if (node && node.isConnected && node.nodeValue !== base) node.nodeValue = base;
    });
    origAttr.forEach(function (store, el) {
      if (!el || !el.isConnected) return;
      for (var a in store) { if (el.getAttribute(a) !== store[a]) el.setAttribute(a, store[a]); }
    });
    writing = false;
    if (lang !== 'zh') {
      translateTree(document.body);
      var w = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
      var n; writing = true;
      while ((n = w.nextNode())) {
        var v = n.nodeValue.replace(/\s+([,.;:!?])/g, '$1');
        if (/^\s+$/.test(v)) {
          var el = n, nx = null;
          while (el && el !== document.body) { if (el.nextSibling) { nx = el.nextSibling; break; } el = el.parentNode; }
          if (nx && /^\s*[,.;:!?)]/.test(nx.nodeValue || '')) v = '';
        }
        if (v !== n.nodeValue) n.nodeValue = v;
      }
      writing = false;
    }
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
    if (LANG_CODES.length < 2) return;   // 只有一种语言就不显示按钮，省得点了没反应
    var targets = ['#fontBtn'];
    var placed = 0;
    targets.forEach(function (sel) {
      var anchor = document.querySelector(sel);
      if (!anchor || document.querySelector('.lang-btn[data-for="' + sel + '"]')) return;
      placed++;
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
    // 独立页面（隐私 / 内容页 / 错误页）没有顶部工具栏，用 data-lang-mount 指定位置
    if (!placed) {
      document.querySelectorAll('[data-lang-mount]').forEach(function (mount) {
        if (mount.querySelector('.lang-btn')) return;
        var mb = document.createElement('button');
        mb.type = 'button';
        mb.className = 'lang-btn lang-btn-solo';
        mb.setAttribute('aria-label', '切换语言');
        mb.title = 'Switch language';
        mb.innerHTML = '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M3 12h18"/><path d="M12 3c2.6 3.4 2.6 14.6 0 18"/><path d="M12 3c-2.6 3.4-2.6 14.6 0 18"/></svg>';
        mb.addEventListener('click', function (e) {
          e.preventDefault(); e.stopPropagation();
          var m = buildMenu();
          var r = mb.getBoundingClientRect();
          m.style.top = (r.bottom + 8) + 'px';
          m.style.left = Math.min(r.left, window.innerWidth - 180) + 'px';
          m.style.right = '';
          m.classList.toggle('show');
        });
        mount.appendChild(mb);
      });
    }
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
