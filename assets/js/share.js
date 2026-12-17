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

  /* 按字符折行（中文无空格），最多 maxLines 行，超出加省略号 */
  function wrapLines(ctx, text, maxWidth, maxLines) {
    var lines = [];
    var line = '';
    var chars = String(text || '').replace(/\s+/g, ' ').trim().split('');
    for (var i = 0; i < chars.length; i++) {
      var next = line + chars[i];
      if (line !== '' && ctx.measureText(next).width > maxWidth) {
        lines.push(line);
        line = chars[i] === ' ' ? '' : chars[i];
        if (lines.length === maxLines) break;
      } else {
        line = next;
      }
    }
    if (lines.length < maxLines && line !== '') lines.push(line);
    if (lines.length === maxLines) {
      var joined = lines.join('');
      if (joined.length < chars.join('').length) {
        var last = lines[maxLines - 1];
        while (last.length > 1 && ctx.measureText(last + '…').width > maxWidth) last = last.slice(0, -1);
        lines[maxLines - 1] = last + '…';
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
    var font = '"MiSans Global","MiSans","PingFang SC","Microsoft YaHei",system-ui,sans-serif';
    var siteName = String(window.__SITE_NAME || '').trim() || T('我的主页');

    ctx.fillStyle = bg;
    ctx.fillRect(0, 0, W, H);
    ctx.fillStyle = accent;
    ctx.fillRect(0, 0, W, 18);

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

    // 标题
    var y = 380;
    ctx.fillStyle = t1;
    ctx.font = '700 76px ' + font;
    wrapLines(ctx, current.title || T('未命名'), W - PAD * 2, 4).forEach(function (line) {
      ctx.fillText(line, PAD, y);
      y += 104;
    });

    // 摘要
    if (current.desc) {
      y += 26;
      ctx.fillStyle = t2;
      ctx.font = '38px ' + font;
      wrapLines(ctx, current.desc, W - PAD * 2, 5).forEach(function (line) {
        ctx.fillText(line, PAD, y);
        y += 62;
      });
    }
    if (current.date) {
      y += 30;
      ctx.fillStyle = t3;
      ctx.font = '32px ' + font;
      ctx.fillText(current.date, PAD, y);
    }

    // 底部：分隔线 + 链接文字
    ctx.strokeStyle = border;
    ctx.lineWidth = 2;
    ctx.beginPath();
    ctx.moveTo(PAD, H - 210);
    ctx.lineTo(W - PAD, H - 210);
    ctx.stroke();
    ctx.fillStyle = t3;
    ctx.font = '30px ' + font;
    ctx.fillText(T('打开链接阅读全文'), PAD, H - 148);
    ctx.fillStyle = accent;
    ctx.font = '600 34px ' + font;
    var linkText = current.url.replace(/^https?:\/\//, '');
    wrapLines(ctx, linkText, W - PAD * 2, 1).forEach(function (line) {
      ctx.fillText(line, PAD, H - 92);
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
    current = data;
    if (!root) buildRoot();
    root.hidden = false;
    document.body.classList.add('share-open');
    var img = root.querySelector('.share-img');
    img.removeAttribute('src');
    loadLogo(function (logoImg) {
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
      toast('图片已生成，开始下载');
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
      catch (e) { toast('复制失败，请长按链接手动复制'); }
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
