/* =====================================================================
   前台运行时增强
   1. 后台隐藏板块后，导航与菜单自动同步（不再出现点了没反应的按钮）
   2. 无障碍：跳到主内容、区域语义、键盘左右切换板块
   3. 站点默认字号 / 减少动效
   4. 图片加载失败兜底
   5. ?preview=1 预览模式：跳过引导与提示，方便后台装修中心看效果
   ===================================================================== */
(function () {
  'use strict';
  if (window.__dsjieUiRuntime) return;
  window.__dsjieUiRuntime = true;

  var UI = window.__UI || {};
  var SECTIONS = window.__SECTIONS || [];
  var isPreview = /[?&]preview=1(?:&|#|$)/.test(location.search);
  if (isPreview) window.__PREVIEW_MODE__ = true;

  /* ---------- 1. 导航同步 ---------- */
  var LEGACY_IDS = ['about', 'works', 'essays', 'gallery', 'updates', 'friends', 'downloads', 'guestbook', 'app', 'copyright'];

  function syncNav() {
    var idx = {};
    SECTIONS.forEach(function (s, i) { idx[s.id] = i; });

    document.querySelectorAll('.navcol .navbtn, .mmenu-panel .mitem').forEach(function (btn) {
      // 保存原始板块索引；桌面端 App / 版权按钮也必须参加映射，避免隐藏板块后索引撞车。
      if (!btn.hasAttribute('data-legacy-i')) btn.setAttribute('data-legacy-i', btn.getAttribute('data-i') || '');
      var old = parseInt(btn.getAttribute('data-legacy-i'), 10);
      if (isNaN(old)) return;
      var id = LEGACY_IDS[old];
      if (!id || idx[id] === undefined) {
        btn.setAttribute('data-i', '-1');
        btn.classList.remove('on');
        btn.removeAttribute('aria-current');
        btn.style.display = 'none';
        btn.setAttribute('aria-hidden', 'true');
        btn.setAttribute('tabindex', '-1');
        return;
      }
      btn.style.display = '';
      btn.removeAttribute('aria-hidden');
      btn.removeAttribute('tabindex');
      btn.setAttribute('data-i', idx[id]);
      var num = btn.querySelector('span');
      if (num && /^\d+$/.test(num.textContent.trim())) {
        num.textContent = ('0' + (idx[id] + 1)).slice(-2);
      }
    });

    // App 按钮排在版权之前（后台隐藏板块后顺序可能错位）
    var nav = document.querySelector('.navcol');
    if (nav) {
      var appBtn = nav.querySelector(':scope > .app-nav');
      var copyrightBtn = nav.querySelector(':scope > .navbtn[data-legacy-i="9"]');
      if (appBtn && copyrightBtn && appBtn.nextElementSibling !== copyrightBtn) nav.insertBefore(appBtn, copyrightBtn);
    }
  }

  /* ---------- 2. 无障碍 ---------- */
  function a11y() {
    var deskScroll = document.querySelector('.scroll');
    var mobScroll = document.querySelector('.mscroll');
    [deskScroll, mobScroll].forEach(function (el) {
      if (!el || el.id === 'dsjieMain') return;
      el.id = 'dsjieMain';
      el.setAttribute('tabindex', '-1');
      el.setAttribute('role', 'region');
      el.setAttribute('aria-label', '主要内容');
      el.setAttribute('aria-live', 'polite');
    });

    // 桌面导航列语义
    var navcol = document.querySelector('.navcol');
    if (navcol) {
      navcol.setAttribute('role', 'navigation');
      navcol.setAttribute('aria-label', '板块导航');
    }
    var menu = document.querySelector('.mmenu-panel');
    if (menu) {
      menu.setAttribute('role', 'navigation');
      menu.setAttribute('aria-label', '板块菜单');
    }

    // 键盘左右切换板块（输入框 / 弹层 / 新手引导内不触发）
    document.addEventListener('keydown', function (e) {
      var tag = (e.target && e.target.tagName) ? e.target.tagName.toLowerCase() : '';
      if (tag === 'input' || tag === 'textarea' || tag === 'select' || (e.target && e.target.isContentEditable)) return;
      if (e.altKey || e.ctrlKey || e.metaKey) return;
      if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') return;
      if (window.__dsjieTourOn) return;
      if (document.querySelector('.srch-root.on, .ereader.on, .lb.on, .mmenu-panel.open, .look-pop.show')) return;
      var dots = document.querySelectorAll('.prog .pd');
      if (!dots.length) return;
      var cur = 0;
      for (var i = 0; i < dots.length; i++) if (dots[i].classList.contains('on')) cur = i;
      var next = e.key === 'ArrowRight' ? cur + 1 : cur - 1;
      if (next < 0 || next >= dots.length) return;
      if (typeof window.render === 'function') {
        e.preventDefault();
        /* v186：桌面开场两栏态下先收起开场，否则内容被遮住，看起来像“键盘没反应” */
        if (typeof window.dsjieIntroExit === 'function') window.dsjieIntroExit();
        window.render(next);
        setTimeout(function () {
          var main = document.getElementById('dsjieMain');
          if (main) main.focus({ preventScroll: true });
        }, 120);
      }
    });
  }

  /* ---------- 3. 字号默认值 ---------- */
  function fontSize() {
    var has = false;
    try { has = !!localStorage.getItem('dsjie_fs'); } catch (e) {}
    if (has) return;
    var scale = parseInt(UI.font_scale || '100', 10);
    if (!scale || scale === 100) return;
    document.documentElement.style.setProperty('--fz', String(scale / 100));
  }

  /* ---------- 4. 图片兜底 ---------- */
  function imgGuard() {
    document.addEventListener('error', function (e) {
      var img = e.target;
      if (!img || img.tagName !== 'IMG') return;
      if (img.dataset.fallback) return;
      img.dataset.fallback = '1';
      img.style.visibility = 'hidden';
      // 缩略图服务异常时退回原图（去掉 thumb.php 包装）
      var src = img.getAttribute('src') || '';
      if (src.indexOf('thumb.php?src=') === 0) {
        try {
          var m = /src=([^&]+)/.exec(src);
          if (m) {
            img.style.visibility = '';
            img.src = decodeURIComponent(m[1]);
            return;
          }
        } catch (err) {}
      }
    }, true);
  }

  /* ---------- 5. 预览模式 ---------- */
  function previewMode() {
    if (!isPreview) return;
    document.documentElement.setAttribute('data-preview', '1');
    // 预览里不弹引导 / 更新 / 隐私提示
    window.__PREVIEW_MODE__ = true;
    var kill = document.querySelector('.loader');
    if (kill) kill.style.display = 'none';
    document.documentElement.setAttribute('data-loaded', '1');
  }

  function boot() {
    syncNav();
    a11y();
    fontSize();
    imgGuard();
    previewMode();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
