/* DSJIE 前台增强（enhancements）：PWA 注册 + 可展开作品标签 + 留言表情条（原 deco.js） */
(function () {
  'use strict';

  /* 1) Service Worker：PWA 离线与二次秒开 */
  if ('serviceWorker' in navigator) {
    window.addEventListener('load', function () {
      var swv = window.__SW_VERSION ? '?v=' + encodeURIComponent(window.__SW_VERSION) : '';
      navigator.serviceWorker.register('sw.js' + swv).then(function (reg) {
        if (reg && reg.update) reg.update().catch(function () {});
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
            window.showToast('点浏览器「分享」→「添加到主屏幕」，就能像 App 一样打开');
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
