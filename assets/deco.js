/* DSJIE deco v4 — PWA 注册 + 作品徽章拆分 + 留言表情条（移动端兜底加强版） */
(function () {
  'use strict';

  /* 1) Service Worker：PWA 离线与二次秒开 */
  if ('serviceWorker' in navigator) {
    window.addEventListener('load', function () {
      navigator.serviceWorker.register('sw.js?v=4').catch(function () {});
    });
  }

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
      if (ta.nextElementSibling && ta.nextElementSibling.classList.contains('emojibar')) return;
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
      ta.insertAdjacentElement('afterend', bar);
    });
  }

  function boot() {
    splitTags();
    emojiBar();
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
  else boot();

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
