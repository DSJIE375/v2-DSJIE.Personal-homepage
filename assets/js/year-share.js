/* 年度回顾分享长图：点「生成分享长图」用 canvas 画一张长图并下载 PNG。
   数据由 templates/home/sections/year.php 以 JSON 形式随板块输出，
   本文件只负责绘制，不请求接口、不新增采集。 */
(function () {
  'use strict';
  if (window.__dsjieYearShareBound) return;
  window.__dsjieYearShareBound = true;

  var W = 1080;
  var PAD = 84;
  var FONT = '"MiSans","PingFang SC","Microsoft YaHei",system-ui,sans-serif';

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

  /* 按宽度折行，最多 maxLines 行，超了最后一行加省略号 */
  function wrapLines(ctx, text, maxWidth, maxLines) {
    var lines = [];
    var line = '';
    var chars = String(text || '').split('');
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
        while (last.length > 1 && ctx.measureText(last + '…').width > maxWidth) {
          last = last.slice(0, -1);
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
    var sub = '这一年，一共留下了 ' + (data.total || 0) + ' 条内容';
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
      ctx.fillText('最热闹的一天是 ' + data.busyDay + '，那天有 ' + data.busyN + ' 次访问。', PAD, y + 32);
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

  function download(canvas, data) {
    var name = (data.nick || data.siteName || '年度回顾') + '-' + data.year + '年度回顾.png';
    function save(href) {
      var a = document.createElement('a');
      a.href = href;
      a.download = name;
      document.body.appendChild(a);
      a.click();
      a.remove();
    }
    if (canvas.toBlob) {
      canvas.toBlob(function (blob) {
        if (!blob) { save(canvas.toDataURL('image/png')); return; }
        var url = URL.createObjectURL(blob);
        save(url);
        setTimeout(function () { URL.revokeObjectURL(url); }, 4000);
      }, 'image/png');
    } else {
      save(canvas.toDataURL('image/png'));
    }
  }

  /* 板块切换会重建 DOM，用事件委托，按钮换了也能点 */
  document.addEventListener('click', function (event) {
    var btn = event.target && event.target.closest
      ? event.target.closest('[data-year-share-btn]') : null;
    if (!btn || btn.disabled) return;
    var wrap = btn.closest('.yr-share');
    var dataEl = wrap ? wrap.querySelector('[data-year-share-data]') : null;
    if (!dataEl) return;
    var data;
    try { data = JSON.parse(dataEl.textContent || '{}'); } catch (e) { return; }
    var oldText = btn.textContent;
    btn.disabled = true;
    btn.textContent = '正在生成…';
    try {
      download(draw(data), data);
      btn.textContent = '已保存，去相册/下载里看看';
    } catch (e) {
      btn.textContent = '生成失败，换个浏览器再试';
    }
    setTimeout(function () {
      btn.disabled = false;
      btn.textContent = oldText;
    }, 2600);
  });
})();
