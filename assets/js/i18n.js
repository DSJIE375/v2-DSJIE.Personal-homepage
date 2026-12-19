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
  /* toast 显隐 class 必须与 CSS 一致：components.css 里是 .toast.show
     （home.js / appearance.js / share.js 也都用 show）。这里以前误用 on，
     CSS 里没有 .toast.on，opacity 一直是 0，所以主题/语言/点赞的提示全都看不见。
     计时器统一用 t._h，和 home.js 共用同一个 #toast 时互相清掉对方的定时器，
     不会出现提示被上一次的定时器提前关掉。 */
  function toast(msg) {
    /* 首页有 home.js 的 toast 队列就走队列，不与其它提示互相覆盖 */
    if (typeof window.showToast === 'function' && document.getElementById('toast')) { window.showToast(msg); return; }
    var t = document.getElementById('toast');
    if (!t && document.body) {
      /* 独立页面（隐私/内容/错误页）没有 #toast 元素，自建一个兜底，
         样式内联照抄 .toast，免得那些页面点了语言切换毫无反馈。 */
      t = document.createElement('div');
      t.id = 'toast';
      t.className = 'toast';
      t.setAttribute('role', 'status');
      t.setAttribute('aria-live', 'polite');
      t.__dsjieFallback = true;
      t.style.cssText = 'position:fixed;left:50%;bottom:34px;transform:translateX(-50%) translateY(20px);' +
        'background:var(--accent,var(--t1,#222));color:var(--accent-tx,var(--btntx,#fff));font-size:14px;' +
        'padding:10px 18px;border-radius:12px;opacity:0;pointer-events:none;transition:.3s;z-index:1060;' +
        'max-width:calc(100vw - 32px);text-align:center;';
      document.body.appendChild(t);
    }
    if (!t) return;
    t.textContent = msg;
    t.classList.remove('on');
    t.classList.add('show');
    if (t.__dsjieFallback) { t.style.opacity = '1'; t.style.transform = 'translateX(-50%) translateY(0)'; }
    clearTimeout(t._h);
    clearTimeout(t.__tm);
    t._h = setTimeout(function () {
      t.classList.remove('show');
      if (t.__dsjieFallback) { t.style.opacity = '0'; t.style.transform = 'translateX(-50%) translateY(20px)'; }
    }, 2200);
  }

  /* ================= 主题：系统 / 浅色 / 深色 三态 ================= */
  var MODES = ['system', 'light', 'dark'];
  var MODE_LABEL = { system: '跟随系统', light: '浅色', dark: '深色' };
  var MODE_LABEL_EN = { system: 'Follow system', light: 'Light', dark: 'Dark' };
  var MODE_LABEL_JA = { system: 'システムに合わせる', light: 'ライト', dark: 'ダーク' };
  var MODE_LABEL_KO = { system: '시스템 설정 따름', light: '라이트', dark: '다크' };
  function modeLabels() {
    if (typeof curLang === 'undefined' || !curLang || curLang === 'zh') return null;
    if (curLang === 'ja') return MODE_LABEL_JA;
    if (curLang === 'ko') return MODE_LABEL_KO;
    return MODE_LABEL_EN;
  }
  /* curLang 在下方语言段才赋值，这里只在点击/启动后调用，那时已有值；
     首次 applyTheme 时 curLang 还是 undefined，按中文走，boot 里会再刷一次。 */
  function modeToast(mode) {
    var labels = modeLabels();
    if (!labels) return '外观：' + MODE_LABEL[mode];
    var prefix = curLang === 'ja' ? '外観：' : (curLang === 'ko' ? '화면: ' : 'Appearance: ');
    return prefix + labels[mode];
  }

  function applyTheme(mode) {
    var dark = mode === 'dark' || (mode === 'system' && window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
    /* 明暗过渡只在切换瞬间开启（html.theming），平时全站无常驻 transition，动画不卡。
       首屏 boot 时 body 还没画完，加了也无妨，300ms 后自动摘掉。 */
    if (d.getAttribute('data-theme') !== (dark ? 'dark' : 'light')) {
      d.classList.add('theming');
      clearTimeout(d._themingT);
      d._themingT = setTimeout(function () { d.classList.remove('theming'); }, 320);
    }
    d.setAttribute('data-theme', dark ? 'dark' : 'light');
    d.setAttribute('data-theme-mode', mode);
    window.__themeMode = mode;
    /* 按钮本身也标明当前档位：跟随系统→浅色在系统为浅色时画面不变，
       光靠明暗看不出点了没，title/aria-pressed 至少能查、读屏能念。 */
    var btn = document.getElementById('themeBtn');
    if (btn) {
      btn.setAttribute('aria-pressed', dark ? 'true' : 'false');
      var suffix = '（点击切换）';
      if (typeof curLang !== 'undefined' && curLang && curLang !== 'zh') {
        suffix = curLang === 'ja' ? '（クリックで切替）' : (curLang === 'ko' ? ' (클릭하여 전환)' : ' (click to switch)');
      }
      btn.title = modeToast(mode) + suffix;
    }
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
    /* system 也要原样存：以前存空串表示「没选过」，currentMode 就会回落到
       站长设的 default_theme，站长默认不是 system 时三态循环会卡住跳档。
       theme-init.js 和各独立页的内联脚本都认 'system' 这个值。 */
    save('dsjie_theme', next);
    /* 第一下「跟随系统→浅色」在系统浅色时明暗不变，必须靠 toast 明说档位；
       图标每次转一圈（add 后定时 remove，和 home.js 的 turn 一致，
       以前 toggle 是转过去就停在 180°，下次再转回来）。 */
    toast(modeToast(next));
    btn.classList.remove('turn');
    void btn.offsetWidth;
    btn.classList.add('turn');
    clearTimeout(btn.__turnTm);
    btn.__turnTm = setTimeout(function () { btn.classList.remove('turn'); }, 420);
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
    if (!raw) return;
    /* 纯空格节点也要记原文：版权行 </strong> 与 </a> 之间那个空格就是独立的
       纯空格文本节点，以前在这里直接 return、没记 origText，
       cleanPunctSpaces 把它清掉后切回中文也还原不回来。 */
    if (!origText.has(node)) origText.set(node, raw);
    if (!raw.trim()) return;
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

  /* 清理标点前的多余空格（英文 "(visit) ," 就是这么来的）：
     版权行结构是 <a><strong>Xiaomi MiSans （点我前往）</strong> </a>，<a>…
     逗号前的空格是 </strong> 后、</a> 内的纯空格文本节点，逗号在 </a> 外的
     另一个文本节点里。translateText 对纯空格节点直接 return，
     setNodeText 只看紧邻的 nextSibling（强文本的下一个是那个空格、不是逗号），
     两处都够不着它。以前的清理 pass 只写在 setLang 里：手动切换语言时有效，
     但刷新页面走 boot（已存英文时只 translateTree）、SPA 新增节点走 observer，
     这两条路都没跑清理，所以看起来「修了多次没生效」。
     现在收成一个函数，三条路都调用（见 translateTree 末尾与 observer）。 */
  var PUNCT = ',.;:!?)\u3001\u3002\uff1b\uff1a\uff01\uff1f\uff09'; // , . ; : ! ? ) 、。；：！？）
  var PUNCT_LEAD = new RegExp('^\\s*[' + PUNCT + ']');
  var SPACE_BEFORE_PUNCT = new RegExp('[ \\t\\u00a0]+([' + PUNCT + '])', 'g');
  function cleanPunctSpaces(root) {
    if (curLang === 'zh' || !root) return;
    var nodes = [];
    if (root.nodeType === 3) nodes.push(root);
    else {
      var walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, null);
      var n;
      while ((n = walker.nextNode())) nodes.push(n);
    }
    /* 每个节点「下一个有内容的文本节点」是谁，倒着扫一遍算好：
       空格节点要看的逗号可能隔着 </a> 等元素边界，只能按文档顺序找；
       中间夹的纯空格节点跳过，代码/预排版等 skipNode 节点当屏障不跨。 */
    var nextIdx = new Array(nodes.length);
    var next = -1;
    for (var i = nodes.length - 1; i >= 0; i--) {
      nextIdx[i] = next;
      var v0 = nodes[i].nodeValue || '';
      if (v0.trim()) next = skipNode(nodes[i]) ? -1 : i;
    }
    for (var j = 0; j < nodes.length; j++) {
      var node = nodes[j];
      var v = node.nodeValue;
      if (!v || !/\s/.test(v) || skipNode(node)) continue;
      /* 没被 translateText 记过原文的纯空格节点在这里补记，
         这样 setLang 切回中文时 restore 能把空格原样放回去；
         非纯空格节点不补记，免得把已翻译文本误记成原文。 */
      if (!origText.has(node) && !v.trim()) origText.set(node, v);
      var nv = v.replace(SPACE_BEFORE_PUNCT, '$1');
      if (/\s$/.test(nv) && nextIdx[j] >= 0 && PUNCT_LEAD.test(nodes[nextIdx[j]].nodeValue || '')) {
        nv = nv.replace(/\s+$/, '');
      }
      if (nv !== v) { writing = true; node.nodeValue = nv; writing = false; }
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
    /* 整页翻译（boot / setLang 都走 translateTree(document.body)）后统一清
       标点前空格；局部子树翻译不在这里清——逗号可能在子树外，
       由 observer 在整批节点处理完后对 document.body 清一次。 */
    if (root === document.body) cleanPunctSpaces(document.body);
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
    /* translateTree(document.body) 末尾已带 cleanPunctSpaces，
       以前这里单独写的那段清理只覆盖手动切换、覆盖不到 boot/observer，已删。
       切回中文时上面的 restore 会把纯空格节点也还原（origText 已记录）。 */
    if (lang !== 'zh') translateTree(document.body);
    /* 主题按钮 title 是按语言写的，切语言后刷新一遍，免得留旧语言/旧档位 */
    applyTheme(currentMode());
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
        if (!m.classList.contains('show') && window.dsjieLook && window.dsjieLook.close) window.dsjieLook.close();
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
      toast('网络异常，请重试');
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
    applyTheme(currentMode()); // curLang 此时已有值，刷新主题按钮 title 的语言
    if (curLang !== 'zh') translateTree(document.body); // 含 cleanPunctSpaces，刷新页面也是英文时不再留 " ,"
    d.setAttribute('lang', (CFG.langs[curLang] && CFG.langs[curLang].html) || 'zh-CN');
    markVotes(document);

    // SPA 会整块换内容，盯着 DOM 变化补翻译 / 补点赞状态
    if (window.MutationObserver) {
      var mo = new MutationObserver(function (records) {
        var needClean = false;
        for (var i = 0; i < records.length; i++) {
          var added = records[i].addedNodes;
          for (var j = 0; j < added.length; j++) {
            var node = added[j];
            if (node.nodeType === 1) { markVotes(node); if (curLang !== 'zh') { translateTree(node); needClean = true; } }
            else if (node.nodeType === 3 && curLang !== 'zh') { translateTree(node); needClean = true; }
          }
        }
        /* 新增子树翻译完，对整页清一次标点前空格：空格/逗号可能一个在
           新增节点内、一个在它外面的老节点里，只清子树够不着。
           cleanPunctSpaces 只改 nodeValue，observer 没监听 characterData，不会自触发。 */
        if (needClean) cleanPunctSpaces(document.body);
      });
      mo.observe(document.body, { childList: true, subtree: true });
    }
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
  else boot();

  window.__dsjieSetLang = setLang;
})();
