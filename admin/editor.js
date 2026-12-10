/* =====================================================================
   后台 Markdown 编辑器（写 + 实时预览）
   - 工具栏插入语法、Tab 缩进、Ctrl/Cmd+S 提交
   - 预览在本地渲染，不发请求；保存时原样提交 Markdown 文本
   ===================================================================== */
(function () {
  'use strict';

  /* ---------- 迷你 Markdown 渲染（与 PHP 端行为保持一致） ---------- */
  function esc(s) {
    return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }
  function safeUrl(u) {
    u = String(u || '').trim();
    if (!u || /[\x00-\x20]/.test(u)) return '';
    if (/^https?:\/\//i.test(u)) return u;
    if (/^(javascript|data|vbscript|file):/i.test(u)) return '';
    if (/^[a-z][a-z0-9+.-]*:/i.test(u)) return '';
    return u;
  }
  function inline(t) {
    var codes = [];
    t = t.replace(/`([^`\n]+)`/g, function (m, c) { codes.push('<code>' + c + '</code>'); return '\u0002C' + (codes.length - 1) + '\u0003'; });
    t = t.replace(/!\[([^\]]*)\]\(([^)\s]+)\)/g, function (m, alt, src) {
      var u = safeUrl(src.replace(/&amp;/g, '&'));
      return u ? '<img src="' + esc(u) + '" alt="' + esc(alt) + '" loading="lazy">' : alt;
    });
    t = t.replace(/\[([^\]]+)\]\(([^)\s]+)\)/g, function (m, txt, href) {
      var u = safeUrl(href.replace(/&amp;/g, '&'));
      if (!u) return txt;
      var blank = /^https?:\/\//i.test(u) ? ' target="_blank" rel="noopener nofollow"' : '';
      return '<a href="' + esc(u) + '"' + blank + '>' + txt + '</a>';
    });
    t = t.replace(/(^|[\s(])(https?:\/\/[^\s<)]+)/g, function (m, pre, url) {
      return pre + '<a href="' + esc(url) + '" target="_blank" rel="noopener nofollow">' + url + '</a>';
    });
    t = t.replace(/\*\*([^*\n]+)\*\*/g, '<strong>$1</strong>');
    t = t.replace(/(^|\W)\*([^*\n]+)\*(?=\W|$)/g, '$1<em>$2</em>');
    t = t.replace(/~~([^~\n]+)~~/g, '<del>$1</del>');
    t = t.replace(/\u0002C(\d+)\u0003/g, function (m, i) { return codes[(+i)] || ''; });
    return t;
  }
  function render(src) {
    src = String(src || '').replace(/\r\n?/g, '\n').replace(/^\s+|\s+$/g, '');
    if (!src) return '<p style="color:var(--t3)">（预览区）左边写的内容会实时出现在这里。</p>';
    var blocks = [];
    // 围栏代码块（逐段处理）
    src = src.replace(/```([A-Za-z0-9_+-]*)\n([\s\S]*?)(?:\n```|$)/g, function (m, lang, body) {
      blocks.push('<pre><code>' + esc(body.replace(/\n$/, '')) + '</code></pre>');
      return '\u0002B' + (blocks.length - 1) + '\u0003\n\n';
    });
    src = esc(src);
    var lines = src.split('\n'), out = [], i = 0, n = lines.length;
    function cells(line) {
      return line.trim().replace(/^\||\|$/g, '').split('|').map(function (s) { return s.trim(); });
    }
    while (i < n) {
      var line = lines[i].replace(/\s+$/, '');
      if (!line.trim()) { i++; continue; }
      var mb = line.trim().match(/^\u0002B(\d+)\u0003$/);
      if (mb) { out.push(blocks[+mb[1]] || ''); i++; continue; }
      if (/^\s*([-*_]\s*){3,}$/.test(line)) { out.push('<hr>'); i++; continue; }
      var mh = line.match(/^(#{1,6})\s+(.*)$/);
      if (mh) { var lv = mh[1].length; out.push('<h' + lv + '>' + inline(mh[2]) + '</h' + lv + '>'); i++; continue; }
      if (/^&gt;\s?/.test(line)) {
        var buf = [];
        while (i < n && /^&gt;\s?/.test(lines[i])) { buf.push(lines[i].replace(/^&gt;\s?/, '')); i++; }
        out.push('<blockquote>' + render(buf.join('\n')) + '</blockquote>');
        continue;
      }
      if (line.trim().charAt(0) === '|' && i + 1 < n && /^\s*\|?[\s:|-]+\|[\s:|-]*$/.test(lines[i + 1])) {
        var head = cells(line), align = cells(lines[i + 1]);
        i += 2;
        var rows = [];
        while (i < n && lines[i].indexOf('|') >= 0) { rows.push(cells(lines[i])); i++; }
        var html = '<table><thead><tr>';
        head.forEach(function (c, k) {
          var a = align[k] || '', st = '';
          if (a.indexOf(':') >= 0) st = (a.slice(-1) === ':' && a.charAt(0) === ':') ? 'center' : (a.slice(-1) === ':' ? 'right' : 'left');
          html += '<th' + (st ? ' style="text-align:' + st + '"' : '') + '>' + inline(c) + '</th>';
        });
        html += '</tr></thead><tbody>';
        rows.forEach(function (r) {
          html += '<tr>';
          head.forEach(function (_, k) { html += '<td>' + inline(r[k] || '') + '</td>'; });
          html += '</tr>';
        });
        out.push(html + '</tbody></table>');
        continue;
      }
      if (/^\s*[-*+]\s+/.test(line)) {
        var ul = [];
        while (i < n && /^\s*[-*+]\s+/.test(lines[i])) { ul.push('<li>' + inline(lines[i].replace(/^\s*[-*+]\s+/, '')) + '</li>'); i++; }
        out.push('<ul>' + ul.join('') + '</ul>');
        continue;
      }
      if (/^\s*\d+[.)]\s+/.test(line)) {
        var ol = [];
        while (i < n && /^\s*\d+[.)]\s+/.test(lines[i])) { ol.push('<li>' + inline(lines[i].replace(/^\s*\d+[.)]\s+/, '')) + '</li>'); i++; }
        out.push('<ol>' + ol.join('') + '</ol>');
        continue;
      }
      var para = [];
      while (i < n) {
        var cur = lines[i].replace(/\s+$/, '');
        if (!cur.trim()) break;
        if (/^(#{1,6}\s|&gt;\s|\s*[-*+]\s|\s*\d+[.)]\s)/.test(cur)) break;
        if (/^\u0002B\d+\u0003$/.test(cur.trim())) break;
        if (cur.trim().charAt(0) === '|') break;
        para.push(cur);
        i++;
      }
      if (para.length) out.push('<p>' + para.map(inline).join('<br>') + '</p>');
      else i++;
    }
    return out.join('\n');
  }

  /* ---------- 编辑器初始化 ---------- */
  function initEditor(root) {
    if (!root || root.__ready) return;
    root.__ready = true;
    var ta = root.querySelector('.md-src');
    var preview = root.querySelector('.md-preview');
    var panes = root.querySelector('.md-panes');
    var toggle = root.querySelector('[data-md="preview"]');
    if (!ta || !preview) return;

    var timer = 0;
    function update() {
      preview.innerHTML = render(ta.value);
    }
    ta.addEventListener('input', function () {
      clearTimeout(timer);
      timer = setTimeout(update, 120);
    });

    if (toggle) {
      toggle.addEventListener('click', function () {
        panes.classList.toggle('only-src');
        var on = !panes.classList.contains('only-src');
        toggle.classList.toggle('on', on);
        preview.style.display = on ? '' : 'none';
        toggle.textContent = on ? '预览' : '预览已关';
      });
      toggle.classList.add('on');
    }

    function wrap(before, after, placeholder) {
      var s = ta.selectionStart, e = ta.selectionEnd;
      var val = ta.value;
      var sel = val.slice(s, e) || placeholder || '';
      ta.value = val.slice(0, s) + before + sel + after + val.slice(e);
      ta.selectionStart = s + before.length;
      ta.selectionEnd = s + before.length + sel.length;
      ta.focus();
      update();
    }
    function prefixLines(prefix) {
      var s = ta.selectionStart, e = ta.selectionEnd, val = ta.value;
      var lineStart = val.lastIndexOf('\n', s - 1) + 1;
      var chunk = val.slice(lineStart, e);
      var newChunk = chunk.split('\n').map(function (l) { return prefix + l; }).join('\n');
      ta.value = val.slice(0, lineStart) + newChunk + val.slice(e);
      ta.selectionStart = lineStart;
      ta.selectionEnd = lineStart + newChunk.length;
      ta.focus();
      update();
    }

    root.querySelectorAll('[data-md]').forEach(function (btn) {
      btn.addEventListener('click', function (ev) {
        ev.preventDefault();
        var act = btn.getAttribute('data-md');
        if (act === 'preview') return;
        if (act === 'bold') wrap('**', '**', '加粗文字');
        else if (act === 'italic') wrap('*', '*', '斜体文字');
        else if (act === 'code') wrap('\n```\n', '\n```\n', '代码');
        else if (act === 'link') wrap('[', '](https://)', '链接文字');
        else if (act === 'image') wrap('![', '](/uploads/图片名.jpg)', '图片说明');
        else if (act === 'h2') prefixLines('## ');
        else if (act === 'h3') prefixLines('### ');
        else if (act === 'quote') prefixLines('> ');
        else if (act === 'ul') prefixLines('- ');
        else if (act === 'ol') prefixLines('1. ');
        else if (act === 'hr') wrap('\n\n---\n\n', '', '');
        else if (act === 'table') wrap('\n| 列 1 | 列 2 |\n| --- | --- |\n| 内容 | 内容 |\n\n', '', '');
      });
    });

    // Tab 缩进 / Shift+Tab 反缩进
    ta.addEventListener('keydown', function (e) {
      if (e.key === 'Tab') {
        e.preventDefault();
        if (e.shiftKey) {
          var s = ta.selectionStart;
          var lineStart = ta.value.lastIndexOf('\n', s - 1) + 1;
          if (ta.value.substr(lineStart, 2) === '  ') {
            ta.value = ta.value.slice(0, lineStart) + ta.value.slice(lineStart + 2);
            ta.selectionStart = ta.selectionEnd = s - 2;
          }
        } else {
          var a = ta.selectionStart;
          ta.value = ta.value.slice(0, a) + '  ' + ta.value.slice(ta.selectionEnd);
          ta.selectionStart = ta.selectionEnd = a + 2;
        }
        update();
      }
      // Ctrl/Cmd + S 直接保存
      if ((e.ctrlKey || e.metaKey) && (e.key === 's' || e.key === 'S')) {
        e.preventDefault();
        var form = ta.closest('form');
        if (form) form.submit();
      }
      // Ctrl/Cmd + B 加粗
      if ((e.ctrlKey || e.metaKey) && (e.key === 'b' || e.key === 'B')) {
        e.preventDefault();
        wrap('**', '**', '加粗文字');
      }
    });

    update();
  }

  function boot() {
    document.querySelectorAll('[data-md-editor]').forEach(initEditor);
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
  else boot();

  window.__mdRender = render;
})();
