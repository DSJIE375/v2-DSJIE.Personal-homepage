/* 年度回顾分享长图：点「生成分享长图」用 canvas 画一张长图并下载 PNG。
   数据由 templates/home/sections/year.php 以 JSON 形式随板块输出，
   本文件只负责绘制，不请求接口、不新增采集。 */
(function () {
  'use strict';
  if (window.__dsjieYearShareBound) return;
  window.__dsjieYearShareBound = true;

  var W = 1080;
  var PAD = 84;
  var FONT = '"MiSans","PingFang SC","Microsoft YaHei",system-ui,sans-serif,'
    + '"Apple Color Emoji","Segoe UI Emoji","Noto Color Emoji"';

  function accentColor() {
    try {
      var v = getComputedStyle(document.documentElement).getPropertyValue('--accent').trim();
      if (/^#[0-9a-fA-F]{3,8}$/.test(v)) return v;
    } catch (e) { /* 用默认色 */ }
    return '#111827';
  }

  function roundRect(ctx, x, y, w, h, r) {
    r = Math.min(r, w / 2, h / 2);
    ctx.beginPath();
    ctx.moveTo(x + r, y);
    ctx.arcTo(x + w, y, x + w, y + h, r);
    ctx.arcTo(x + w, y + h, x, y + h, r);
    ctx.arcTo(x, y + h, x, y, r);
    ctx.arcTo(x, y, x + w, y, r);
    ctx.closePath();
  }

  /* 按字素切分：emoji 组合序列当一个字，不拆成乱码/方框 */
  function graphemes(text) {
    try {
      if (window.Intl && Intl.Segmenter) {
        return Array.from(new Intl.Segmenter(undefined, { granularity: 'grapheme' })
          .segment(text), function (seg) { return seg.segment; });
      }
    } catch (e) { /* 老浏览器走下面 */ }
    return Array.from(text);
  }

  /* 按宽度折行，最多 maxLines 行，超了最后一行加省略号 */
  function wrapLines(ctx, text, maxWidth, maxLines) {
    var lines = [];
    var line = '';
    var chars = graphemes(String(text || ''));
    for (var i = 0; i < chars.length; i++) {
      var next = line + chars[i];
      if (ctx.measureText(next).width > maxWidth && line !== '') {
        lines.push(line);
        line = chars[i];
        if (lines.length === maxLines) break;
      } else {
        line = next;
      }
    }
    if (lines.length < maxLines && line !== '') lines.push(line);
    if (lines.length === maxLines) {
      var joined = lines.join('');
      if (joined.length < String(text || '').length) {
        var last = lines[maxLines - 1];
        while (graphemes(last).length > 1 && ctx.measureText(last + '…').width > maxWidth) {
          last = graphemes(last).slice(0, -1).join('');
        }
        lines[maxLines - 1] = last + '…';
      }
    }
    return lines;
  }

  function draw(data) {
    var cards = Array.isArray(data.cards) ? data.cards : [];
    var monthly = Array.isArray(data.monthly) ? data.monthly : [];
    var hot = Array.isArray(data.hot) ? data.hot : [];
    var hasMonthly = monthly.some(function (n) { return Number(n) > 0; });
    var cardRows = Math.ceil(cards.length / 3);

    /* 先算高度，再建画布 */
    var height = 470; /* 头部 */
    height += cardRows * 196 + 40;
    if (hasMonthly) height += 330;
    if (hot.length) height += 110 + hot.length * 92;
    if (data.busyDay) height += 84;
    height += 190; /* 页脚 */

    var canvas = document.createElement('canvas');
    canvas.width = W;
    canvas.height = height;
    var ctx = canvas.getContext('2d');
    var accent = accentColor();
    var ink = '#111827';
    var muted = '#6b7280';
    var faint = '#9ca3af';
    var line = '#e5e7eb';
    var tint = '#f3f4f6';

    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, W, height);
    ctx.fillStyle = accent;
    ctx.fillRect(0, 0, W, 18);

    var y = 120;
    ctx.textAlign = 'left';
    ctx.textBaseline = 'alphabetic';
    ctx.fillStyle = faint;
    ctx.font = '700 30px ' + FONT;
    ctx.fillText('YEAR IN REVIEW · 年度回顾', PAD, y);
    y += 96;
    ctx.fillStyle = ink;
    ctx.font = '800 76px ' + FONT;
    var title = (data.nick || data.siteName || '我') + ' 的 ' + data.year;
    wrapLines(ctx, title, W - PAD * 2, 2).forEach(function (ln) {
      ctx.fillText(ln, PAD, y);
      y += 92;
    });
    ctx.fillStyle = muted;
    ctx.font = '400 36px ' + FONT;
    var sub = '今年共 ' + (data.total || 0) + ' 条内容';
    if (data.zodiac) {
      sub += ' · ' + (data.zodiacLabel || '') + data.zodiac + (data.zodiacLabel ? '' : '年');
    }
    ctx.fillText(sub, PAD, y + 6);
    y += 96;

    /* 计数卡片：每行 3 张 */
    var gap = 24;
    var cardW = (W - PAD * 2 - gap * 2) / 3;
    cards.forEach(function (card, i) {
      var cx = PAD + (i % 3) * (cardW + gap);
      var cy = y + Math.floor(i / 3) * 196;
      ctx.fillStyle = tint;
      roundRect(ctx, cx, cy, cardW, 172, 28);
      ctx.fill();
      ctx.fillStyle = ink;
      ctx.font = '800 64px ' + FONT;
      ctx.fillText(String(card.value), cx + 32, cy + 88);
      ctx.fillStyle = muted;
      ctx.font = '400 30px ' + FONT;
      ctx.fillText(card.label + ' · ' + card.unit, cx + 32, cy + 138);
    });
    y += cardRows * 196 + 40;

    /* 每月更新柱状 */
    if (hasMonthly) {
      ctx.fillStyle = ink;
      ctx.font = '700 36px ' + FONT;
      ctx.fillText('每月更新', PAD, y + 36);
      y += 76;
      var max = Math.max.apply(null, monthly.concat([1]));
      var barAreaW = W - PAD * 2;
      var slot = barAreaW / 12;
      var barW = Math.min(44, slot - 18);
      var baseY = y + 180;
      monthly.forEach(function (n, i) {
        var h = Math.max(10, Math.round(Number(n) / max * 170));
        var bx = PAD + i * slot + (slot - barW) / 2;
        ctx.fillStyle = Number(n) > 0 ? accent : line;
        roundRect(ctx, bx, baseY - h, barW, h, 8);
        ctx.fill();
        ctx.fillStyle = faint;
        ctx.font = '400 24px ' + FONT;
        ctx.textAlign = 'center';
        ctx.fillText(String(i + 1), bx + barW / 2, baseY + 38);
        ctx.textAlign = 'left';
      });
      y = baseY + 78;
    }

    /* 热门内容 */
    if (hot.length) {
      ctx.fillStyle = ink;
      ctx.font = '700 36px ' + FONT;
      ctx.fillText('热门内容', PAD, y + 36);
      y += 84;
      hot.forEach(function (row, i) {
        ctx.fillStyle = accent;
        ctx.font = '800 38px ' + FONT;
        ctx.fillText(String(i + 1), PAD, y + 40);
        ctx.fillStyle = ink;
        ctx.font = '600 36px ' + FONT;
        var titleText = wrapLines(ctx, row.title, W - PAD * 2 - 220, 1)[0] || '';
        ctx.fillText(titleText, PAD + 64, y + 40);
        ctx.fillStyle = faint;
        ctx.font = '400 28px ' + FONT;
        ctx.textAlign = 'right';
        ctx.fillText(row.type + ' · ' + row.likes + ' 赞', W - PAD, y + 40);
        ctx.textAlign = 'left';
        y += 92;
      });
      y += 26;
    }

    if (data.busyDay) {
      ctx.fillStyle = muted;
      ctx.font = '400 32px ' + FONT;
      ctx.fillText('访问最多：' + data.busyDay + '，共 ' + data.busyN + ' 次访问。', PAD, y + 32);
      y += 84;
    }

    /* 页脚 */
    ctx.strokeStyle = line;
    ctx.lineWidth = 2;
    ctx.beginPath();
    ctx.moveTo(PAD, height - 150);
    ctx.lineTo(W - PAD, height - 150);
    ctx.stroke();
    ctx.fillStyle = ink;
    ctx.font = '700 34px ' + FONT;
    ctx.fillText(data.siteName || data.nick || '', PAD, height - 84);
    ctx.fillStyle = faint;
    ctx.font = '400 28px ' + FONT;
    ctx.textAlign = 'right';
    ctx.fillText('用 DSJIE 搭建', W - PAD, height - 84);
    ctx.textAlign = 'left';

    return canvas;
  }

  function isIOS() {
    var ua = navigator.userAgent || '';
    return /iPhone|iPad|iPod/.test(ua)
      || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  }

  /* 生成后先预览再保存：盖一层预览图 + 「保存图片」按钮。
     iOS Safari 对 a.download 支持不一，点了不一定真存进相册，所以 iOS 改引导
     长按图片保存，提示不冒充「已保存」。onClose 时回收 blob URL。 */
  function showPreview(url, name, onClose) {
    var old = document.querySelector('.yr-save-overlay');
    if (old) { if (old._yrOnClose) old._yrOnClose(); old.remove(); }
    var ios = isIOS();
    var overlay = document.createElement('div');
    overlay.className = 'yr-save-overlay';
    overlay.setAttribute('role', 'dialog');
    overlay.setAttribute('aria-label', '保存分享长图');
    if (window.dsjieLook && window.dsjieLook.close) window.dsjieLook.close();
    overlay.style.cssText = 'position:fixed;inset:0;z-index:1030;background:rgba(0,0,0,.88);'
      + 'overflow:auto;-webkit-overflow-scrolling:touch;padding:64px 16px 32px;box-sizing:border-box';
    var tip = document.createElement('p');
    tip.textContent = ios ? '长按图片可保存到相册' : '点「保存图片」即可保存';
    tip.style.cssText = 'position:fixed;top:0;left:0;right:0;margin:0;padding:16px;'
      + 'text-align:center;color:#fff;font-size:15px;font-weight:700;background:rgba(0,0,0,.55)';
    var img = document.createElement('img');
    img.src = url;
    img.alt = name;
    img.style.cssText = 'display:block;width:100%;max-width:560px;margin:0 auto;border-radius:12px';
    var row = document.createElement('div');
    row.style.cssText = 'display:flex;gap:12px;justify-content:center;flex-wrap:wrap;margin-top:20px';
    var btnCss = 'display:inline-flex;align-items:center;justify-content:center;min-height:44px;'
      + 'padding:0 32px;border:0;border-radius:999px;font-size:14px;font-weight:700;'
      + 'text-decoration:none;cursor:pointer;box-sizing:border-box';
    var closed = false;
    function closeOverlay() {
      if (closed) return;
      closed = true;
      overlay.remove();
      document.removeEventListener('keydown', onKey);
      if (onClose) onClose();
    }
    overlay._yrOnClose = closeOverlay;
    function onKey(e) { if (e.key === 'Escape') closeOverlay(); }
    if (!ios) {
      var save = document.createElement('a');
      save.href = url;
      save.download = name;
      save.textContent = '保存图片';
      save.style.cssText = btnCss + ';background:#fff;color:#111';
      row.appendChild(save);
    }
    var close = document.createElement('button');
    close.type = 'button';
    close.textContent = '关闭';
    close.style.cssText = btnCss + ';background:rgba(255,255,255,.16);color:#fff';
    close.addEventListener('click', closeOverlay);
    row.appendChild(close);
    overlay.appendChild(tip);
    overlay.appendChild(img);
    overlay.appendChild(row);
    document.body.appendChild(overlay);
    document.addEventListener('keydown', onKey);
    (ios ? close : row.firstChild).focus();
  }

  /* 生成 PNG 后预览保存；done(msg) 回报真实结果文案（不提前报「已保存」）。
     画布里没画任何外链图片，不存在跨域污染；toBlob/toDataURL 失败也要回报，
     不能让按钮一直停在「正在生成…」。 */
  function download(canvas, data, done, onClose) {
    var name = (data.nick || data.siteName || '年度回顾') + '-' + data.year + '年度回顾.png';
    function handle(url, revoke) {
      showPreview(url, name, function () {
        if (revoke) URL.revokeObjectURL(url);
        if (onClose) onClose(); /* 关预览就把生成按钮恢复可点 */
      });
      done(isIOS() ? '长按图片可保存到相册' : '点「保存图片」即可保存', true);
    }
    function fail() { done('生成失败，请重试'); }
    function viaDataURL() {
      try { handle(canvas.toDataURL('image/png'), false); } catch (e) { fail(); }
    }
    if (canvas.toBlob) {
      try {
        canvas.toBlob(function (blob) {
          if (!blob) { viaDataURL(); return; }
          try { handle(URL.createObjectURL(blob), true); } catch (e) { viaDataURL(); }
        }, 'image/png');
      } catch (e) { viaDataURL(); }
    } else {
      viaDataURL();
    }
  }

  /* 板块切换会重建 DOM，用事件委托，按钮换了也能点。
     本脚本在 layout.php 里加载一次（写在板块 HTML 里的 script 经 innerHTML 注入不会执行，
     那正是以前点了没反应的原因）。任何一步失败都要给大白话提示，不许静默返回。 */
  document.addEventListener('click', function (event) {
    var btn = event.target && event.target.closest
      ? event.target.closest('[data-year-share-btn]') : null;
    if (!btn || btn.disabled) return;
    var wrap = btn.closest('.yr-share');
    var status = wrap ? wrap.querySelector('[data-year-share-status]') : null;
    var oldText = btn.textContent;
    var finished = false;
    var timer = null;
    function restoreBtn() {
      if (timer) clearTimeout(timer);
      btn.removeAttribute('aria-busy');
      btn.disabled = false;
      btn.textContent = oldText;
    }
    /* waitClose=true 表示预览已打开：按钮保持禁用防重复生成，
       用户关掉预览（onClose→restoreBtn）立刻恢复可点，不再停在禁用态。
       失败/超时则马上恢复，结果文案只写状态行。 */
    function finish(msg, waitClose) {
      if (finished) return;
      finished = true;
      if (timer) clearTimeout(timer);
      btn.removeAttribute('aria-busy');
      if (status) status.textContent = msg;
      if (waitClose) {
        btn.textContent = oldText;
        btn.disabled = true;
      } else {
        restoreBtn();
      }
    }
    var dataEl = wrap ? wrap.querySelector('[data-year-share-data]') : null;
    var data = null;
    try { data = dataEl ? JSON.parse(dataEl.textContent || '{}') : null; } catch (e) { data = null; }
    if (!data || typeof data !== 'object') {
      btn.disabled = true;
      finish('未找到回顾数据，请刷新后重试');
      return;
    }
    btn.disabled = true;
    btn.setAttribute('aria-busy', 'true');
    btn.textContent = '正在生成…';
    if (status) status.textContent = '正在生成…';
    /* toBlob 极少数情况下不回调：15 秒没结果就报失败，别让按钮一直禁用 */
    timer = setTimeout(function () { finish('生成失败，请重试'); }, 15000);
    /* 让「正在生成…」先画出来再做同步绘制，避免点了像没反应 */
    setTimeout(function () {
      try {
        download(draw(data), data, finish, restoreBtn);
      } catch (e) {
        finish('生成失败，请重试');
      }
    }, 30);
  });
})();
