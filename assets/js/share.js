/* 分享卡片：笔记/作品卡片上的「分享」按钮 → Canvas 生成分享图，可下载 / 复制链接。
   纯原生实现，不引外部库。按钮由 templates/home/helpers.php 的 meta_line_html 输出，
   样式在 assets/css/components.css 末尾（.sharebtn / .share-root）。 */
(function () {
  'use strict';

  var TYPE_LABEL = { works: '作品', essays: '笔记' };
  function T(zh) { return typeof window.__dsjieT === 'function' ? window.__dsjieT(zh) : zh; }
  var root = null;      // 弹窗根节点（建一次复用）
  var canvas = null;    // 分享图画布
  var current = null;   // 当前分享内容 {type,id,title,desc,date,url}
  var openSeq = 0;      // 打开序号：logo 晚到时只给当前这一次打开重画

  function toast(msg) {
    if (typeof window.showToast === 'function') { window.showToast(msg); return; }
    var t = document.getElementById('toast');
    if (!t) return;
    t.textContent = msg;
    t.classList.add('show');
    clearTimeout(t._h);
    t._h = setTimeout(function () { t.classList.remove('show'); }, 2000);
  }

  function cssVar(name, fallback) {
    try {
      var v = getComputedStyle(document.documentElement).getPropertyValue(name).trim();
      return v || fallback;
    } catch (e) { return fallback; }
  }

  /* 折行：英文单词/GitHub 等拉丁词整体不拆（超宽才硬拆），中文按字；
     末行只剩一个字时从上一行匀一个过来，避免孤字折行 */
  function wrapLines(ctx, text, maxWidth, maxLines) {
    var raw = String(text || '').replace(/\s+/g, ' ').trim();
    if (!raw) return [];
    var tokens = raw.match(/[A-Za-z0-9]+|[._~%+\-/?&=#:@]+|\s+|./g) || [];
    var lines = [], line = '';
    function pushLine() { if (line.trim()) lines.push(line.trim()); line = ''; }
    for (var i = 0; i < tokens.length; i++) {
      var tok = tokens[i];
      if (line && ctx.measureText(line + tok).width > maxWidth) {
        if (/^\s+$/.test(tok)) { pushLine(); continue; }
        if (ctx.measureText(tok).width <= maxWidth) { pushLine(); line = tok; }
        else { /* 单个词本身超宽：逐字硬拆 */
          var rest = tok;
          while (rest) {
            var room = maxWidth - ctx.measureText(line).width;
            var take = 0;
            while (take < rest.length && ctx.measureText(rest.slice(0, take + 1)).width <= room) take++;
            if (!take) { pushLine(); continue; }
            line += rest.slice(0, take); rest = rest.slice(take);
            if (rest) pushLine();
          }
        }
      } else {
        line += tok;
      }
      if (lines.length >= maxLines) break;
    }
    if (lines.length < maxLines && line.trim()) pushLine();
    var truncated = lines.length >= maxLines && lines.join('').replace(/\s/g,'').length < raw.replace(/\s/g,'').length;
    lines = lines.slice(0, maxLines);
    if (truncated && lines.length) {
      var last = lines[lines.length - 1];
      while (last.length > 1 && ctx.measureText(last + '…').width > maxWidth) last = last.slice(0, -1);
      lines[lines.length - 1] = last + '…';
    } else if (lines.length > 1) {
      /* 孤字匀行：末行只有 1 个字且上一行较长，挪一字下来 */
      var tail = lines[lines.length - 1], prev = lines[lines.length - 2];
      if (tail.length === 1 && prev.length > 3) {
        lines[lines.length - 2] = prev.slice(0, -1);
        lines[lines.length - 1] = prev.slice(-1) + tail;
      }
    }
    return lines;
  }

  function roundRect(ctx, x, y, w, h, r) {
    ctx.beginPath();
    ctx.moveTo(x + r, y);
    ctx.arcTo(x + w, y, x + w, y + h, r);
    ctx.arcTo(x + w, y + h, x, y + h, r);
    ctx.arcTo(x, y + h, x, y, r);
    ctx.arcTo(x, y, x + w, y, r);
    ctx.closePath();
  }

  /* 画分享图。logoImg 为 null 时用站点名首字圆标兜底。 */
  function drawCard(logoImg) {
    var W = 1080, H = 1440, PAD = 84;
    canvas.width = W;
    canvas.height = H;
    var ctx = canvas.getContext('2d');
    var bg = cssVar('--bg', '#ffffff');
    var t1 = cssVar('--t1', '#111827');
    var t2 = cssVar('--t2', '#6b7280');
    var t3 = cssVar('--t3', '#9ca3af');
    var accent = cssVar('--accent', t1);
    var border = cssVar('--border', '#e5e7eb');
    var tint = cssVar('--tint', '#f3f4f6');
    var font = '"MiSans Global","MiSans","PingFang SC","Microsoft YaHei",system-ui,sans-serif';
    var siteName = String(window.__NICKNAME || window.__SITE_NAME || '').trim() || T('我的主页');

    ctx.fillStyle = bg;
    ctx.fillRect(0, 0, W, H);
    // 背景只放两块很淡的色块填空，不再画顶部整条色带（主色默认近黑，看着像一条粗黑线）
    ctx.save();
    ctx.globalAlpha = 0.65;
    ctx.fillStyle = tint;
    ctx.beginPath();
    ctx.arc(W + 90, 1060, 350, 0, Math.PI * 2);
    ctx.fill();
    ctx.beginPath();
    ctx.arc(-80, 560, 190, 0, Math.PI * 2);
    ctx.fill();
    ctx.restore();

    // 顶部：logo + 站点名，右侧类型标签
    var logoSize = 92, logoY = 92;
    ctx.save();
    roundRect(ctx, PAD, logoY, logoSize, logoSize, 24);
    ctx.clip();
    if (logoImg) {
      ctx.drawImage(logoImg, PAD, logoY, logoSize, logoSize);
    } else {
      ctx.fillStyle = accent;
      ctx.fillRect(PAD, logoY, logoSize, logoSize);
      ctx.fillStyle = cssVar('--accent-tx', '#ffffff');
      ctx.font = '600 52px ' + font;
      ctx.textAlign = 'center';
      ctx.textBaseline = 'middle';
      ctx.fillText(siteName.charAt(0), PAD + logoSize / 2, logoY + logoSize / 2 + 2);
    }
    ctx.restore();
    ctx.textAlign = 'left';
    ctx.textBaseline = 'alphabetic';
    ctx.fillStyle = t1;
    ctx.font = '600 44px ' + font;
    ctx.fillText(siteName, PAD + logoSize + 30, logoY + 58);
    ctx.fillStyle = t3;
    ctx.font = '30px ' + font;
    ctx.fillText(T('个人主页'), PAD + logoSize + 30, logoY + 100);

    var label = T(TYPE_LABEL[current.type] || '分享');
    ctx.font = '600 30px ' + font;
    var labelW = ctx.measureText(label).width + 44;
    roundRect(ctx, W - PAD - labelW, logoY + 14, labelW, 56, 28);
    ctx.strokeStyle = accent;
    ctx.lineWidth = 2;
    ctx.stroke();
    ctx.fillStyle = accent;
    ctx.textAlign = 'center';
    ctx.fillText(label, W - PAD - labelW / 2, logoY + 52);
    ctx.textAlign = 'left';

    // 先量好各段行数。内容面板占满标题区以下到卡片底部，
    // 短内容时下半截也不留一大片空白；链接收进面板底部的链接框。
    ctx.font = '700 82px ' + font;
    var titleLines = wrapLines(ctx, current.title || T('未命名'), W - PAD * 2, 3);
    ctx.font = '40px ' + font;
    var descLines = current.desc ? wrapLines(ctx, current.desc, W - PAD * 2, 4) : [];
    // 长链接按 / ? & 等分隔符分段换行（wrapLines 的分词），字号随长度收一档
    var linkText = current.url.replace(/^https?:\/\//, '');
    var linkFont = linkText.length > 92 ? 27 : (linkText.length > 64 ? 29 : 32);
    var linkLineH = linkFont + 14;
    ctx.font = '600 ' + linkFont + 'px ' + font;
    var linkLines = wrapLines(ctx, linkText, W - PAD * 2 - 56, 4);
    if (!linkLines.length) linkLines = [linkText];

    var panelTop = 268, panelBottom = H - 76;
    var linkBoxH = 58 + linkLines.length * linkLineH + 34;
    var linkBoxY = panelBottom - 44 - linkBoxH;
    var blockH = 54 + titleLines.length * 108
      + (descLines.length ? 30 + descLines.length * 66 : 0)
      + (current.date ? 66 : 0);
    var contentTop = panelTop + 58;
    var contentBottom = linkBoxY - 44;
    var y = contentTop + Math.max(0, Math.min(96, (contentBottom - contentTop - blockH) / 2));

    // 内容面板填满中间区域，短内容时也不显得空荡荡
    ctx.save();
    ctx.globalAlpha = 0.55;
    ctx.fillStyle = tint;
    roundRect(ctx, PAD - 36, panelTop, W - (PAD - 36) * 2, panelBottom - panelTop, 36);
    ctx.fill();
    ctx.restore();
    ctx.strokeStyle = border;
    ctx.lineWidth = 2;
    roundRect(ctx, PAD - 36, panelTop, W - (PAD - 36) * 2, panelBottom - panelTop, 36);
    ctx.stroke();

    // 标题上方一小段主色短线（不是整宽色带）
    ctx.fillStyle = accent;
    roundRect(ctx, PAD, y, 72, 10, 5);
    ctx.fill();
    y += 54;

    ctx.fillStyle = t1;
    ctx.font = '700 82px ' + font;
    titleLines.forEach(function (line) {
      y += 82;
      ctx.fillText(line, PAD, y);
      y += 26;
    });

    if (descLines.length) {
      y += 30;
      ctx.fillStyle = t2;
      ctx.font = '40px ' + font;
      descLines.forEach(function (line) {
        y += 40;
        ctx.fillText(line, PAD, y);
        y += 26;
      });
    }
    if (current.date) {
      y += 34;
      ctx.fillStyle = t3;
      ctx.font = '32px ' + font;
      ctx.fillText(current.date, PAD, y + 32);
    }

    // 底部链接框：没有二维码时把链接本身做成明确入口，不只写一句「打开链接」
    ctx.save();
    ctx.globalAlpha = 0.8;
    ctx.fillStyle = bg;
    roundRect(ctx, PAD, linkBoxY, W - PAD * 2, linkBoxH, 24);
    ctx.fill();
    ctx.restore();
    ctx.strokeStyle = border;
    ctx.lineWidth = 2;
    roundRect(ctx, PAD, linkBoxY, W - PAD * 2, linkBoxH, 24);
    ctx.stroke();
    ctx.fillStyle = t3;
    ctx.font = '30px ' + font;
    ctx.fillText(T('打开链接阅读全文'), PAD + 28, linkBoxY + 50);
    ctx.fillStyle = accent;
    ctx.font = '600 ' + linkFont + 'px ' + font;
    linkLines.forEach(function (line, i) {
      ctx.fillText(line, PAD + 28, linkBoxY + 58 + (i + 1) * linkLineH - 8);
    });
  }

  function loadLogo(done) {
    var src = String(window.__SITE_LOGO || '').trim();
    if (!src) { done(null); return; }
    var img = new Image();
    var finished = false;
    var timer = setTimeout(function () { finish(null); }, 2500);
    function finish(v) {
      if (finished) return;
      finished = true;
      clearTimeout(timer);
      done(v);
    }
    // 跨域 logo 没有 CORS 时会加载失败 → 自动改用首字圆标，画布不会被污染
    img.crossOrigin = 'anonymous';
    img.onload = function () { finish(img); };
    img.onerror = function () { finish(null); };
    try { img.src = new URL(src, location.href).href; } catch (e) { finish(null); }
  }

  function buildRoot() {
    root = document.createElement('div');
    root.className = 'share-root';
    root.hidden = true;
    root.innerHTML =
      '<div class="share-mask" data-share-close></div>' +
      '<div class="share-box" role="dialog" aria-modal="true" aria-label="'+T('分享卡片')+'">' +
      '<button type="button" class="share-x" data-share-close aria-label="'+T('关闭')+'">×</button>' +
      '<img class="share-img" alt="'+T('分享卡片预览')+'">' +
      '<div class="share-acts">' +
      '<button type="button" class="share-act primary" data-share-act="download">'+T('下载图片')+'</button>' +
      '<button type="button" class="share-act" data-share-act="copy">'+T('复制链接')+'</button>' +
      (navigator.share ? '<button type="button" class="share-act" data-share-act="system">'+T('系统分享')+'</button>' : '') +
      '</div></div>';
    document.body.appendChild(root);
    canvas = document.createElement('canvas');
    root.addEventListener('click', function (ev) {
      if (ev.target.closest && ev.target.closest('[data-share-close]')) { close(); return; }
      var btn = ev.target.closest && ev.target.closest('[data-share-act]');
      if (!btn) return;
      var act = btn.getAttribute('data-share-act');
      if (act === 'download') download();
      else if (act === 'copy') copyLink();
      else if (act === 'system') systemShare();
    });
    document.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape' && root && !root.hidden) close();
    });
  }

  function open(data) {
    if (window.dsjieLook && window.dsjieLook.close) window.dsjieLook.close();
    current = data;
    if (!root) buildRoot();
    root.hidden = false;
    document.body.classList.add('share-open');
    var img = root.querySelector('.share-img');
    var seq = ++openSeq;
    // 先立刻画一版（首字圆标）显示预览，不等 logo 加载，免得弹窗里先是一大片空白；
    // logo 到达后再重画替换，肉眼基本无感。
    drawCard(null);
    img.src = canvas.toDataURL('image/png');
    loadLogo(function (logoImg) {
      if (!logoImg || seq !== openSeq || root.hidden) return;
      drawCard(logoImg);
      try {
        img.src = canvas.toDataURL('image/png');
      } catch (e) {
        drawCard(null); // logo 污染画布时重画一版无 logo 的
        img.src = canvas.toDataURL('image/png');
      }
    });
    var x = root.querySelector('.share-x');
    if (x) x.focus();
  }

  function close() {
    if (!root) return;
    openSeq++; // 作废还没回来的 logo 重画
    root.hidden = true;
    document.body.classList.remove('share-open');
  }

  function download() {
    var name = '分享卡片-' + String(current.title || '内容').replace(/[\\/:*?"<>|]/g, '').slice(0, 30) + '.png';
    function save(href) {
      var a = document.createElement('a');
      a.href = href;
      a.download = name;
      document.body.appendChild(a);
      a.click();
      a.remove();
      toast('图片已开始下载');
    }
    try {
      if (canvas.toBlob) {
        canvas.toBlob(function (blob) {
          if (blob) { save(URL.createObjectURL(blob)); return; }
          drawCard(null);
          save(canvas.toDataURL('image/png'));
        }, 'image/png');
      } else {
        save(canvas.toDataURL('image/png'));
      }
    } catch (e) {
      drawCard(null);
      save(canvas.toDataURL('image/png'));
    }
  }

  function copyLink() {
    var url = current.url;
    function ok() { toast('链接已复制'); }
    function fallback() {
      var ta = document.createElement('textarea');
      ta.value = url;
      ta.style.position = 'fixed';
      ta.style.opacity = '0';
      document.body.appendChild(ta);
      ta.select();
      try { document.execCommand('copy'); ok(); }
      catch (e) { toast('复制失败，请手动复制链接'); }
      ta.remove();
    }
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(url).then(ok, fallback);
    } else {
      fallback();
    }
  }

  function systemShare() {
    if (!navigator.share) return;
    navigator.share({ title: current.title, text: current.desc || current.title, url: current.url })
      .catch(function () { /* 用户取消不提示 */ });
  }

  function shareFromButton(btn) {
    var type = btn.getAttribute('data-share-type') || '';
    var id = btn.getAttribute('data-share-id') || '';
    var url;
    try {
      url = new URL('item.php?type=' + encodeURIComponent(type) + '&id=' + encodeURIComponent(id), location.href).href;
    } catch (e) {
      url = location.href;
    }
    open({
      type: type,
      id: id,
      title: btn.getAttribute('data-share-title') || '',
      desc: btn.getAttribute('data-share-desc') || '',
      date: btn.getAttribute('data-share-date') || '',
      url: url
    });
  }

  // 捕获阶段拦截：作品卡片本身是链接、笔记卡片点击开阅读器，分享按钮不能触发它们
  document.addEventListener('click', function (ev) {
    var btn = ev.target && ev.target.closest && ev.target.closest('.sharebtn');
    if (!btn) return;
    ev.preventDefault();
    ev.stopPropagation();
    shareFromButton(btn);
  }, true);

  document.addEventListener('keydown', function (ev) {
    if (ev.key !== 'Enter' && ev.key !== ' ') return;
    var btn = ev.target && ev.target.closest && ev.target.closest('.sharebtn');
    if (!btn) return;
    ev.preventDefault();
    shareFromButton(btn);
  });
})();
