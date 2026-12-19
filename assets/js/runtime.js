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
  var LEGACY_IDS = ['about', 'works', 'essays', 'gallery', 'updates', 'friends', 'downloads', 'guestbook', 'app', 'year', 'copyright'];

  function syncNav() {
    var idx = {};
    SECTIONS.forEach(function (s, i) { idx[s.id] = i; });

    document.querySelectorAll('.navcol .navbtn').forEach(function (btn) {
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

    // App 与版权现在和其他按钮共用 .navitems 容器，滑块及选中态不再跨容器。
  }

  /* ---------- 2. 无障碍 ---------- */
  function a11y() {
    var mainScroll = document.querySelector('.scroll');
    if (mainScroll && !mainScroll.id) {
      mainScroll.id = 'dsjieMain';
      mainScroll.setAttribute('tabindex', '-1');
      mainScroll.setAttribute('role', 'region');
      mainScroll.setAttribute('aria-label', '主要内容');
    }

    // 桌面导航列语义
    var navcol = document.querySelector('.navcol');
    if (navcol) {
      navcol.setAttribute('role', 'navigation');
      navcol.setAttribute('aria-label', '板块导航');
    }

    // 键盘左右切换板块（输入框 / 弹层 / 新手引导内不触发）
    document.addEventListener('keydown', function (e) {
      var tag = (e.target && e.target.tagName) ? e.target.tagName.toLowerCase() : '';
      if (tag === 'input' || tag === 'textarea' || tag === 'select' || (e.target && e.target.isContentEditable)) return;
      if (e.altKey || e.ctrlKey || e.metaKey) return;
      if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') return;
      if (window.__dsjieTourOn) return;
      if (document.querySelector('.srch-root.on, .ereader.on, .lb.on, .look-pop.show')) return;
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

  /* ---------- 5. 顶栏标题自适应 ----------
     手机顶栏里 logo + 标题 + Aa/语言/搜索/主题/音乐多达 5 个 44px 图标按钮，
     标题只剩几十像素，站名被省略号截断（如「DSJIE. 个…」）。
     图标尺寸不动：标题先逐步缩小字号（12→9.5px）塞进可用宽度，
     还放不下（站名很长）就允许两行显示，始终完整可见。
     语言/搜索/音乐按钮由后加载脚本插入顶栏，靠 MutationObserver 在它们
     出现/显隐时重算；窗口尺寸变化、字体加载完成也重算。 */
  function fitWinTitle() {
    var bar = document.querySelector('.winbar');
    var title = bar && bar.querySelector('.wintitle');
    if (!title) return;
    title.classList.remove('wintitle-wrap');
    title.style.fontSize = '';
    if (!title.clientWidth) return;
    var size = parseFloat(window.getComputedStyle(title).fontSize) || 12;
    while (size > 9.5 && title.scrollWidth > title.clientWidth + 1) {
      size = Math.max(9.5, size - 0.5);
      title.style.fontSize = size + 'px';
    }
    if (title.scrollWidth > title.clientWidth + 1 &&
        window.matchMedia && window.matchMedia('(max-width:767px)').matches) {
      title.classList.add('wintitle-wrap');
    }
  }
  function winTitleFit() {
    var bar = document.querySelector('.winbar');
    if (!bar || !bar.querySelector('.wintitle')) return;
    var queued = false;
    function queue() {
      if (queued) return;
      queued = true;
      window.requestAnimationFrame(function () { queued = false; fitWinTitle(); });
    }
    queue();
    window.addEventListener('resize', queue);
    window.addEventListener('orientationchange', queue);
    if (document.fonts && document.fonts.ready) document.fonts.ready.then(queue);
    if (window.MutationObserver) {
      var title = bar.querySelector('.wintitle');
      new MutationObserver(function (records) {
        /* 忽略 fitWinTitle 自己改标题 style/class 引起的记录，避免自触发循环 */
        for (var i = 0; i < records.length; i++) {
          if (records[i].target !== title) { queue(); return; }
        }
      }).observe(bar, { childList: true, characterData: true, subtree: true,
                        attributes: true, attributeFilter: ['style', 'class'] });
    }
  }

  /* ---------- 6. 预览模式 ---------- */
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
    winTitleFit();
    previewMode();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
