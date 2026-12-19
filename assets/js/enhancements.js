/* DSJIE 前台增强（enhancements）：PWA 注册 + 可展开作品标签 + 留言表情条（原 deco.js） */
(function () {
  'use strict';

  /* 1) Service Worker：PWA 离线与二次秒开 */
  if ('serviceWorker' in navigator) {
    window.addEventListener('load', function () {
      var swv = window.__SW_VERSION ? '?v=' + encodeURIComponent(window.__SW_VERSION) : '';
      navigator.serviceWorker.register('sw.js' + swv).then(function (reg) {
        if (!reg) return;
        var check = function () { if (reg.update) reg.update().catch(function () {}); };
        check();
        /* 长开标签也查新版：回到前台时查 + 每 30 分钟查一次 */
        document.addEventListener('visibilitychange', function () {
          if (document.visibilityState === 'visible') check();
        });
        window.addEventListener('focus', check);
        setInterval(check, 30 * 60 * 1000);
        /* 有新版装好且已有旧版在控制页面 → 提示刷新，不悄悄换（正在填留言时刷新会丢） */
        var notified = false;
        function notifyUpdate() {
          if (notified || !navigator.serviceWorker.controller) return;
          notified = true;
          /* 样式在 components.css .pwa-update-bar：手机避让底部板块栏，层级走 --z-* 标尺 */
          var bar = document.createElement('div');
          bar.className = 'pwa-update-bar';
          bar.setAttribute('role', 'status');
          var txt = document.createElement('span');
          txt.textContent = '有新版本可用';
          var btn = document.createElement('button');
          btn.type = 'button';
          btn.className = 'pwa-update-btn';
          btn.textContent = '刷新看看';
          btn.addEventListener('click', function () { location.reload(); });
          var x = document.createElement('button');
          x.type = 'button';
          x.className = 'pwa-update-x';
          x.setAttribute('aria-label', '稍后再说');
          x.textContent = '×';
          x.addEventListener('click', function () { bar.remove(); });
          bar.appendChild(txt); bar.appendChild(btn); bar.appendChild(x);
          document.body.appendChild(bar);
        }
        reg.addEventListener('updatefound', function () {
          var nw = reg.installing;
          if (!nw) return;
          nw.addEventListener('statechange', function () {
            if (nw.state === 'installed') notifyUpdate();
          });
        });
        if (reg.waiting) notifyUpdate();
      }).catch(function () {});
    });
  }

  /* 1b) PWA 安装入口：侧栏底部小字，不弹窗打扰；关掉后 30 天不再出现。
     Chrome/Edge 等走 beforeinstallprompt 一键安装；iOS Safari 没有这个事件，
     给「分享 → 添加到主屏幕」的说明。已安装（standalone）时永不显示。 */
  (function pwaInstall() {
    var KEY = 'dsjie_pwa_dismissed';
    function dismissed() {
      try {
        var v = Number(localStorage.getItem(KEY) || 0);
        return v && (Date.now() - v) < 30 * 86400000;
      } catch (e) { return false; }
    }
    function standalone() {
      return (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches)
        || window.navigator.standalone === true;
    }
    if (standalone() || dismissed()) return;
    var deferred = null;
    var isIOS = /iPhone|iPad|iPod/.test(navigator.userAgent || '')
      && !/CriOS|FxiOS|EdgiOS/.test(navigator.userAgent || '');

    function showEntry(onClick) {
      if (document.querySelector('.pwa-install')) return;
      var row = document.querySelector('.privrow');
      if (!row) return;
      var sep = document.createElement('span');
      sep.setAttribute('aria-hidden', 'true');
      sep.textContent = '·';
      var wrap = document.createElement('span');
      wrap.className = 'pwa-install';
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'privlink pwa-install-btn';
      btn.textContent = '安装到桌面';
      btn.addEventListener('click', onClick);
      var x = document.createElement('button');
      x.type = 'button';
      x.className = 'pwa-install-x';
      x.setAttribute('aria-label', '不再提示安装');
      x.textContent = '×';
      x.addEventListener('click', function () {
        try { localStorage.setItem(KEY, String(Date.now())); } catch (e) {}
        sep.remove(); wrap.remove();
      });
      wrap.appendChild(btn);
      wrap.appendChild(x);
      row.appendChild(sep);
      row.appendChild(wrap);
    }

    window.addEventListener('beforeinstallprompt', function (e) {
      e.preventDefault();
      deferred = e;
      showEntry(function () {
        if (!deferred) return;
        deferred.prompt();
        if (deferred.userChoice) {
          deferred.userChoice.then(function (r) {
            if (r && r.outcome === 'accepted') {
              var el = document.querySelector('.pwa-install');
              if (el) el.remove();
            }
            deferred = null;
          }).catch(function () { deferred = null; });
        }
      });
    });
    window.addEventListener('appinstalled', function () {
      var el = document.querySelector('.pwa-install');
      if (el) el.remove();
    });
    if (isIOS) {
      var iosShow = function () {
        showEntry(function () {
          if (typeof window.showToast === 'function') {
            window.showToast('点「分享」→「添加到主屏幕」即可安装');
          }
        });
      };
      if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', iosShow);
      else iosShow();
    }
  })();

  /* 2) 作品技术栈徽章：把 .wtag 的「PHP · MySQL」拆成多色 chip（无 JS 时保持原样） */
  function splitTags() {
    var list = document.querySelectorAll('.wtag');
    for (var i = 0; i < list.length; i++) {
      var el = list[i];
      if (el.getAttribute('data-chips')) continue;
      el.setAttribute('data-chips', '1');
      var txt = (el.textContent || '').replace(/^\s+|\s+$/g, '');
      if (!txt) continue;
      var parts = txt.split(/[·・,，\/、|]+/);
      var html = '';
      for (var j = 0; j < parts.length; j++) {
        var p = parts[j].replace(/^\s+|\s+$/g, '');
        if (!p) continue;
        var k = p.toLowerCase().replace(/[^a-z0-9_]/g, '');
        html += '<i class="wchip wk-' + (k || 'x') + '">' + p.replace(/</g, '&lt;') + '</i>';
      }
      if (html) el.innerHTML = html;
    }
    refreshTagOverflow();
  }

  function measureTagOverflow(el) {
    var expanded = el.classList.contains('expanded');
    el.classList.remove('expanded');
    var overflowing = el.scrollWidth > el.clientWidth + 1;
    el.classList.toggle('wtag-overflow', overflowing);
    if (overflowing) {
      el.setAttribute('role', 'button');
      el.setAttribute('tabindex', '0');
      el.setAttribute('aria-expanded', expanded ? 'true' : 'false');
      el.setAttribute('aria-label', expanded ? '收起作品标签' : '展开全部作品标签');
      if (expanded) el.classList.add('expanded');
    } else {
      el.removeAttribute('role');
      el.removeAttribute('tabindex');
      el.removeAttribute('aria-expanded');
      el.removeAttribute('aria-label');
    }
  }

  function refreshTagOverflow() {
    window.requestAnimationFrame(function () {
      var tags = document.querySelectorAll('.wtag[data-chips]');
      for (var i = 0; i < tags.length; i++) measureTagOverflow(tags[i]);
    });
  }

  function toggleTagList(el) {
    if (!el || !el.classList.contains('wtag-overflow')) return false;
    var expanded = el.classList.toggle('expanded');
    el.setAttribute('aria-expanded', expanded ? 'true' : 'false');
    el.setAttribute('aria-label', expanded ? '收起作品标签' : '展开全部作品标签');
    return true;
  }

  /* 3) 留言表情条：emoji + 颜文字，点选插入光标处 */
  var EMO = ['😀', '😂', '🥳', '😍', '🤔', '😭', '😤', '🎉', '✨', '🔥', '🐱', '👍', '❤️', '😎', '🙌', '💀'];
  var KAO = ['(╯°□°）╯︵ ┻━┻', '┬─┬ノ( º _ ºノ)', '(￣▽￣)', '( •̀ᴗ•́)و̑̑', 'ฅ^•ﻌ•^ฅ', 'Σ(っ°Д°;)っ', '(ง •̀_•́)ง', '(︶︿︶)', '┐(￣ヮ￣)┌', '~(≧▽≦)~', 'qwq', 'qaq'];

  function insertAt(ta, txt) {
    var s = ta.selectionStart, en = ta.selectionEnd;
    if (typeof s !== 'number') { s = ta.value.length; en = s; }
    var room = 1e9;
    if (ta.maxLength > 0) room = ta.maxLength - ta.value.length;
    if (room <= 0) return;
    if (txt.length > room) txt = txt.slice(0, room);
    if (ta.setRangeText) {
      ta.setRangeText(txt, s, en, 'end');
    } else {
      ta.value = ta.value.slice(0, s) + txt + ta.value.slice(en);
      ta.selectionStart = ta.selectionEnd = s + txt.length;
    }
    try { ta.dispatchEvent(new Event('input', { bubbles: true })); } catch (err) {}
    ta.focus();
  }

  function emojiBar() {
    var textareas = document.querySelectorAll('.gform .gtext, textarea.gtext, textarea[placeholder^="留言内容"]');
    Array.prototype.forEach.call(textareas, function (ta) {
      if (ta.parentNode && ta.parentNode.querySelector('.emojibar')) return;
      var bar = document.createElement('div');
      bar.className = 'emojibar';
      var r1 = document.createElement('div');
      r1.className = 'erow';
      EMO.forEach(function (ch) {
        var b = document.createElement('button');
        b.type = 'button';
        b.textContent = ch;
        b.addEventListener('click', function () { insertAt(ta, ch); });
        r1.appendChild(b);
      });
      var r2 = document.createElement('div');
      r2.className = 'erow';
      KAO.forEach(function (k) {
        var b = document.createElement('button');
        b.type = 'button';
        b.textContent = k;
        b.addEventListener('click', function () { insertAt(ta, k); });
        r2.appendChild(b);
      });
      bar.appendChild(r1);
      bar.appendChild(r2);
      /* 口令框紧贴留言内容下方，表情条排在口令框后面，方便看清 */
      var passEl = ta.parentNode ? ta.parentNode.querySelector('.gpass') : null;
      (passEl || ta).insertAdjacentElement('afterend', bar);
    });
  }

  function boot() {
    splitTags();
    emojiBar();
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
  else boot();

  document.addEventListener('click', function (e) {
    var tag = e.target && e.target.closest ? e.target.closest('.wtag.wtag-overflow') : null;
    if (!tag) return;
    e.preventDefault();
    e.stopPropagation();
    toggleTagList(tag);
  });
  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Enter' && e.key !== ' ') return;
    var tag = e.target && e.target.closest ? e.target.closest('.wtag.wtag-overflow') : null;
    if (!tag) return;
    e.preventDefault();
    e.stopPropagation();
    toggleTagList(tag);
  });
  window.addEventListener('resize', refreshTagOverflow);

  /* 兜底一：板块懒渲染，DOM 变化时补做 */
  if (window.MutationObserver) {
    new MutationObserver(function () {
      if (document.querySelector('.wtag:not([data-chips])')) splitTags();
      emojiBar();
    }).observe(document.documentElement, { childList: true, subtree: true });
  }

  /* 兜底二：移动端 / 慢网络，前 90 秒每秒探测一次 */
  var tries = 0;
  var timer = setInterval(function () {
    tries++;
    if (tries > 90) { clearInterval(timer); return; }
    boot();
    if (document.querySelector('.emojibar') && !document.querySelector('.wtag:not([data-chips])')) clearInterval(timer);
  }, 1000);
})();

/* B3 图片占位：加载中显示站长 Logo 底图，加载完淡入，失败也用 Logo 占位。
   覆盖：图库/作品/笔记封面 + 头像/友链头像/留言头像/音乐封面/阅读器与正文图。 */
(function () {
  var logo = window.__SITE_LOGO || '';
  function arm(img) {
    if (!img || img.dataset.phArmed) return;
    img.dataset.phArmed = '1';
    var box = img.parentElement;
    /* Logo / 图标 / SVG 类图片完整显示不裁切（照片仍 cover 保持比例填满卡片）：
       站点 Logo 本身、文件名带 logo/icon、或 SVG，一律 contain 居中。 */
    var srcAttr = img.getAttribute('src') || '';
    try { srcAttr = decodeURIComponent(srcAttr); } catch (e) { /* 编码异常用原样 */ }
    if ((logo && srcAttr.indexOf(logo) !== -1)
        || /(^|[\/_-])(logo|icon)([\/_.-]|$)/i.test(srcAttr)
        || /\.svg(\?|#|$)/i.test(srcAttr)) img.classList.add('img-contain');
    /* 正文图父级是段落：占位打在图片本身，不给段落铺底图 */
    var selfPh = img.closest && img.closest('.ebody,.md-body,.solo-page');
    if (logo) {
      var host = selfPh ? img : box;
      if (host) {
        host.classList.add(selfPh ? 'img-ph-self' : 'img-ph');
        host.style.setProperty('--ph-logo', 'url("' + logo.replace(/"/g, '') + '")');
      }
    }
    /* 已加载完（含缓存命中）的图绝不补加 opacity:0，避免已显示的图闪一下；
       complete 但 naturalWidth=0 是已失败，同样不走淡入、直接进坏图提示。 */
    if (img.complete) {
      img.classList.add('img-loaded');
      if (img.naturalWidth === 0 && img.getAttribute('src')) onBroken();
      return;
    }
    function onBroken() {
      /* 坏图不再被 Logo 占位悄悄掩盖：留原地址 + 角标提示，站长一眼能发现原图失效 */
      if (!img.dataset.brokenSrc) img.dataset.brokenSrc = img.src;
      img.classList.add('img-broken');
      img.title = '图片加载失败：' + img.dataset.brokenSrc;
      if (box && !box.querySelector('.img-broken-badge')) {
        if (window.getComputedStyle(box).position === 'static') box.style.position = 'relative';
        var badge = document.createElement('span');
        badge.className = 'img-broken-badge';
        badge.textContent = '图片加载失败';
        /* 关键样式写内联：外部 CSS 是旧缓存时角标会继承容器大字号
           （.wthumb 34px / .gimg 18px）溢出成大黑框，内联兜底不依赖缓存 */
        badge.style.cssText = 'position:absolute;left:50%;bottom:8px;transform:translateX(-50%);'
          + 'z-index:2;max-width:calc(100% - 16px);box-sizing:border-box;padding:3px 9px;'
          + 'border-radius:999px;background:rgba(17,24,39,.82);color:#fff;font-size:11px;'
          + 'line-height:1.4;text-align:center;white-space:normal;overflow-wrap:anywhere;pointer-events:none;';
        box.appendChild(badge);
      }
      if (logo && img.src.indexOf(logo) === -1) { img.src = logo; img.classList.add('img-fallback'); }
      img.classList.remove('img-loading'); img.classList.add('img-loaded');
    }
    /* complete 分支在上面已 return，这里只处理还没加载完的图 */
    if (img.complete) return;
    img.classList.add('img-loading');
    img.addEventListener('load', function () { img.classList.remove('img-loading'); img.classList.add('img-loaded'); });
    img.addEventListener('error', onBroken);
  }
  function scan() {
    document.querySelectorAll('.gimg img,.wthumb img,.ecard img,.gcell img,'
      + '.avatar img,.favatar img,.gavatar img,.mz-cover img,'
      + '.ereader .ebody img,.md-body img,img.solo-cover').forEach(arm);
  }
  scan();
  /* 全文档变更合并到每帧最多扫一次，避免切板块/动画期间反复全量 querySelectorAll 卡主线程 */
  if (window.MutationObserver) {
    var scanQueued = false;
    new MutationObserver(function () {
      if (scanQueued) return;
      scanQueued = true;
      requestAnimationFrame(function () { scanQueued = false; scan(); });
    }).observe(document.documentElement, { childList: true, subtree: true });
  }
})();

/* B4 留言字数计数：按字素簇计（emoji / 组合字符算 1 字，与服务端 clean_text 一致），
   不用 textarea maxlength——它按 UTF-16 长度算，一个 emoji 会占 2 字。
   接近 200 上限变色提醒，超限按字素簇截断（输入法组字中不截）。 */
(function () {
  function graphemes(s) {
    s = String(s || '');
    if (window.Intl && Intl.Segmenter) {
      try {
        return Array.from(new Intl.Segmenter(undefined, { granularity: 'grapheme' }).segment(s), function (x) { return x.segment; });
      } catch (e) { /* 回退到码点切分 */ }
    }
    return Array.from(s);
  }
  window.__dsjieGraphemes = graphemes;
  function bind() {
    document.querySelectorAll('.gtext,.rtext').forEach(function (ta) {
      if (ta.dataset.countArmed) return;
      ta.dataset.countArmed = '1';
      ta.removeAttribute('maxlength');
      var box = ta.classList.contains('gtext') && ta.parentElement
        ? ta.parentElement.querySelector('.gcount') : null;
      function upd(e) {
        var parts = graphemes(ta.value);
        if (parts.length > 200 && !(e && e.isComposing)) {
          ta.value = parts.slice(0, 200).join('');
          parts = graphemes(ta.value);
        }
        if (!box) return;
        var n = parts.length;
        box.textContent = n + ' / 200';
        box.classList.toggle('warn', n >= 180);
        box.classList.toggle('full', n >= 200);
      }
      ta.addEventListener('input', upd);
      ta.addEventListener('compositionend', upd);
      upd();
    });
  }
  bind();
  if (window.MutationObserver) new MutationObserver(bind).observe(document.documentElement, { childList: true, subtree: true });
})();

/* 滚动显现：视口下方卡片滚动进入时淡入上浮（装修中心「动画」/ Aa 可关）。
   只给当前在视口下方的元素加隐藏类，无 JS/关闭时内容照常显示。 */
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
  var SEL = '.scroll .wcard,.scroll .ecard,.scroll .gcell,.scroll .fcard,.scroll .gmsg,.scroll .yr-card,.scroll .app-card,.scroll .ctcard';
  function arm(root) {
    if (!enabled()) return;
    (root || document).querySelectorAll(SEL).forEach(function (el) {
      if (el.__revealArmed) return;
      el.__revealArmed = true;
      if (el.getBoundingClientRect().top > window.innerHeight * 0.92) {
        el.classList.add('reveal-wait');
        io.observe(el);
      }
    });
  }
  function boot() {
    arm(document);
    var sc = document.querySelector('.scroll');
    if (sc && window.MutationObserver) {
      var queued = false;
      new MutationObserver(function () {
        if (queued) return;
        queued = true;
        requestAnimationFrame(function () { queued = false; arm(sc); });
      }).observe(sc, { childList: true });
    }
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
  else boot();
})();
