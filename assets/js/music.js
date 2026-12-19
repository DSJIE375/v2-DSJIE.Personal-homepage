/* ==========================================================
   前台音乐播放器
   ----------------------------------------------------------
   挂在 <body> 上，不随板块切换重建，所以切板块、开搜索、看大图都不会断歌。
   浏览器不允许无交互自动播放：默认等访客点一下，或在后台开启「尝试自动播放」。
   ========================================================== */
(function () {
  'use strict';

  var cfg = window.MUSIC;
  if (!cfg) return;
  /* 空歌单：前台不打扰访客；装修预览里给站长一个明确空状态 */
  if (!cfg.enabled || !cfg.tracks || !cfg.tracks.length) {
    if (cfg.empty && /[?&]preview=/.test(location.search)) {
      var showEmpty = function () {
        if (document.getElementById('mzEmpty')) return;
        var box = document.createElement('div');
        box.id = 'mzEmpty';
        box.className = 'mz-toast on';
        box.setAttribute('role', 'status');
        box.textContent = '歌单为空。请在后台「音乐」添加并启用歌曲。';
        document.body.appendChild(box);
      };
      if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', showEmpty);
      else showEmpty();
    }
    return;
  }
  /* 后台「手机端不显示」：手机宽度直接不初始化（与站点 767px 断点一致） */
  var mobileQuery = window.matchMedia ? window.matchMedia('(max-width: 767px)') : null;
  if (cfg.mobile === false && mobileQuery && mobileQuery.matches) return;
  if (window.__mzInited) return;
  window.__mzInited = true;

  var TRACKS = cfg.tracks.filter(function (t) { return t && t.src; });
  if (!TRACKS.length) return;

  /* ---------- 小工具 ---------- */
  function store(key, value) {
    try {
      if (value === undefined) return localStorage.getItem(key);
      /* 清除本地记录后本页内不再写回（播放进度每 4 秒写一次，不拦会几秒后自己长回来） */
      if (window.__dsjieLocalCleared) return value;
      if (value === null) { localStorage.removeItem(key); return null; }
      localStorage.setItem(key, String(value));
    } catch (e) {}
    return value;
  }
  function num(v, def) {
    var n = parseInt(v, 10);
    return isNaN(n) ? def : n;
  }
  function fmt(sec) {
    sec = Math.max(0, Math.floor(sec || 0));
    var m = Math.floor(sec / 60), s = sec % 60;
    return m + ':' + (s < 10 ? '0' : '') + s;
  }
  function icon(name) {
    var p = {
      play: "<path d='M8 5v14l11-7z' fill='currentColor' stroke='none'/>",
      pause: "<rect x='7' y='5' width='3.6' height='14' rx='1' fill='currentColor' stroke='none'/><rect x='13.4' y='5' width='3.6' height='14' rx='1' fill='currentColor' stroke='none'/>",
      prev: "<path d='M18 5v14L8 12z' fill='currentColor' stroke='none'/><rect x='5' y='5' width='2' height='14' rx='1' fill='currentColor' stroke='none'/>",
      next: "<path d='M6 5v14l10-7z' fill='currentColor' stroke='none'/><rect x='17' y='5' width='2' height='14' rx='1' fill='currentColor' stroke='none'/>",
      volume: "<path d='M4 9v6h4l5 4V5L8 9z'/><path d='M17 8.5a5 5 0 0 1 0 7'/>",
      mute: "<path d='M4 9v6h4l5 4V5L8 9z'/><path d='M16 9l5 6M21 9l-5 6'/>",
      list: "<path d='M4 7h11M4 12h11M4 17h7'/><path d='M18 10v7'/><circle cx='16.5' cy='17.5' r='1.6' fill='currentColor' stroke='none'/>",
      note: "<path d='M9 18V6l10-2v12'/><circle cx='6.5' cy='18' r='2.5'/><circle cx='16.5' cy='16' r='2.5'/>",
      lyrics: "<path d='M5 5h14M5 10h14M5 15h9M5 20h6'/>",
      order: "<path d='M4 7h10M4 12h10M4 17h6'/><path d='M17 7v10'/><path d='M14.5 14.5L17 17l2.5-2.5'/>",
      all: "<path d='M4 7h9M4 12h9M4 17h9'/><path d='M17 6v7a2 2 0 1 1-2-2'/><path d='M19 16a2 2 0 1 1-2-2'/>",
      one: "<path d='M4 7h9M4 12h9M4 17h9'/><path d='M17 6v7a2 2 0 1 1-2-2'/><path d='M19 16a2 2 0 1 1-2-2'/><text x='15.4' y='13.4' font-size='7' fill='currentColor' stroke='none' font-family='Arial'>1</text>",
      shuffle: "<path d='M4 7h4l9 10h3'/><path d='M17 4l3 3-3 3'/><path d='M4 17h4l3-3.4'/><path d='M14 9.4L17 7'/><path d='M17 14l3 3-3 3'/>",
      down: "<path d='M12 4v11'/><path d='M7 11l5 5 5-5'/><path d='M5 20h14'/>",
      collapse: "<path d='M6 10l6 6 6-6'/>",
      expand: "<path d='M6 14l6-6 6 6'/>"
    };
    return "<svg viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='1.7' stroke-linecap='round' stroke-linejoin='round' aria-hidden='true'>" + (p[name] || p.note) + '</svg>';
  }

  /* ---------- 初始状态 ---------- */
  var mode = store('mz-mode') || cfg.mode || 'all';
  if (['order', 'all', 'one', 'shuffle'].indexOf(mode) < 0) mode = 'all';
  var volume = num(store('mz-vol'), cfg.volume);
  volume = Math.max(0, Math.min(100, volume));
  var muted = store('mz-mute') === '1';
  var collapsed = store('mz-collapsed') !== '0';
  var last = null;
  if (cfg.remember) {
    try { last = JSON.parse(store('mz-last') || 'null'); } catch (e) { last = null; }
  }
  var idx = 0;
  if (last && last.id) {
    for (var i = 0; i < TRACKS.length; i++) {
      if (TRACKS[i].id === last.id) { idx = i; break; }
    }
  }
  var resumeAt = last && last.id === TRACKS[idx].id ? Math.max(0, num(last.t, 0)) : 0;
  var failStreak = 0;
  var seekDragging = false;

  var modeInfo = {
    order:   { label: '顺序播放（播完最后一首停止）', icon: 'order' },
    all:     { label: '列表循环', icon: 'all' },
    one:     { label: '单曲循环', icon: 'one' },
    shuffle: { label: '随机播放', icon: 'shuffle' }
  };
  var lyricsView = false;
  var lyricsCache = {};
  var lyricsRequests = {};
  var lyricNodes = [];
  var lyricActive = -1;

  /* ---------- 构建界面 ---------- */
  var root = document.createElement('div');
  root.className = 'mz-player';
  root.id = 'mzPlayer';
  root.setAttribute('role', 'region');
  root.setAttribute('aria-label', cfg.title || '音乐播放器');
  root.innerHTML =
    '<button type="button" class="mz-cover" id="mzCover" aria-label="点击封面查看歌词" title="点击封面查看歌词">' + icon('note') + '</button>' +
    '<div class="mz-info"><div class="mz-title" id="mzTitle">—</div><div class="mz-artist" id="mzArtist">—</div></div>' +
    '<div class="mz-ctrl">' +
      '<button type="button" class="mz-btn" id="mzPrev" aria-label="上一首" title="上一首（Alt + ←）">' + icon('prev') + '</button>' +
      '<button type="button" class="mz-btn mz-play" id="mzPlay" aria-label="播放" aria-pressed="false" title="播放 / 暂停（Alt + 空格）">' + icon('play') + '</button>' +
      '<button type="button" class="mz-btn" id="mzNext" aria-label="下一首" title="下一首（Alt + →）">' + icon('next') + '</button>' +
      '<button type="button" class="mz-btn" id="mzMode" aria-label="播放模式"><span id="mzModeIco">' + icon('all') + '</span></button>' +
      '<button type="button" class="mz-btn" id="mzListBtn" aria-label="播放列表" aria-expanded="false" title="播放列表">' + icon('list') + '</button>' +
      (cfg.download ? '<a class="mz-btn" id="mzDownload" href="#" download aria-label="下载当前歌曲" title="下载当前歌曲">' + icon('down') + '</a>' : '') +
      '<button type="button" class="mz-btn" id="mzCollapse" aria-label="收起播放器" title="收起">' + icon('collapse') + '</button>' +
    '</div>' +
    '<div class="mz-seekwrap">' +
      '<span class="mz-time" id="mzCur">0:00</span>' +
      '<input class="mz-seek" id="mzSeek" type="range" min="0" max="1000" value="0" step="1" aria-label="播放进度">' +
      '<span class="mz-time" id="mzDur">0:00</span>' +
      '<span class="mz-vol"><button type="button" class="mz-btn" id="mzMute" aria-label="静音">' + icon('volume') + '</button>' +
      '<input id="mzVol" type="range" min="0" max="100" value="' + volume + '" aria-label="音量"></span>' +
    '</div>';

  /* 播放器开关：桌面/手机共用标题栏一份（原桌面/手机双开关已合并） */
  var toggleBtn = document.createElement('button');
  toggleBtn.type = 'button';
  toggleBtn.className = 'theme-btn mz-toggle';
  toggleBtn.id = 'mzToggle';
  toggleBtn.setAttribute('aria-label', '展开音乐播放器');
  toggleBtn.setAttribute('aria-expanded', 'false');
  toggleBtn.innerHTML = icon('note');

  var panel = document.createElement('div');
  panel.className = 'mz-list';
  panel.id = 'mzList';
  panel.setAttribute('role', 'dialog');
  panel.setAttribute('aria-label', '播放列表与歌词');
  panel.innerHTML =
    '<div class="mz-listhead"><b id="mzPanelTitle">暂无歌词</b><span id="mzCount"></span>' +
    '<button type="button" class="mz-btn mz-lyrics-toggle" id="mzLyricsBtn" aria-label="显示歌词" title="显示歌词" hidden>词</button>' +
    '<button type="button" class="mz-btn" id="mzListClose" aria-label="关闭播放列表">' + icon('collapse') + '</button></div>' +
    (TRACKS.length > 10 ? '<input class="mz-lsearch" id="mzSearch" type="search" placeholder="在列表中搜索…" aria-label="搜索曲目">' : '') +
    '<div class="mz-items" id="mzItems"></div><div class="mz-lyric-lines" id="mzLyricLines" hidden></div>';

  var toast = document.createElement('div');
  toast.className = 'mz-toast';
  toast.setAttribute('role', 'status');
  toast.setAttribute('aria-live', 'polite');

  var audio = new Audio();
  audio.preload = 'none';
  audio.volume = volume / 100;
  audio.muted = muted;

  function mount() {
    if (document.getElementById('mzPlayer')) return;
    document.body.appendChild(root);
    document.body.appendChild(panel);
    document.body.appendChild(toast);
    var winbar = document.querySelector('.winbar');
    if (winbar) winbar.appendChild(toggleBtn);
    document.body.classList.add('mz-on');
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', mount);
  } else {
    mount();
  }

  /* ---------- 元素引用（挂载后再取） ---------- */
  function el(id) { return document.getElementById(id); }

  /* ---------- 渲染 ---------- */
  function renderMeta() {
    var t = TRACKS[idx];
    var title = el('mzTitle'), cover = root.querySelector('.mz-cover');
    if (!title) return;
    title.textContent = t.title || '未命名曲目';
    title.title = t.title || '';
    /* 歌手名常驻显示，不再被歌词盖掉（歌词只进歌单面板标题） */
    var artist = el('mzArtist');
    if (artist) {
      artist.textContent = t.artist || cfg.title || '未知歌手';
      artist.title = artist.textContent;
    }
    var dl = el('mzDownload');
    if (dl) {
      dl.href = t.src;
      dl.setAttribute('download', (t.title || 'music') + '');
      /* 站外音频浏览器不认 download 属性，点击会在新窗口打开原文件 */
      if (/^https?:\/\//i.test(t.src) && t.src.indexOf(location.origin) !== 0) {
        dl.target = '_blank';
        dl.rel = 'noopener';
        dl.title = '打开音频文件（站外链接）';
      } else {
        dl.removeAttribute('target');
        dl.title = '下载当前歌曲';
      }
    }
    if (t.cover) {
      cover.innerHTML = '';
      var img = document.createElement('img');
      img.alt = '';
      img.addEventListener('error', function () { cover.innerHTML = icon('note'); });
      img.src = t.cover;
      cover.appendChild(img);
    } else {
      cover.innerHTML = icon('note');
    }
    cover.setAttribute('aria-label', t.lyrics ? '点击封面查看歌词：' + (t.title || '未命名曲目') : '该歌曲暂无歌词');
    cover.title = t.lyrics ? '点击封面查看歌词' : '该歌曲暂无歌词';
    var modeBtn = el('mzMode');
    if (modeBtn) {
      modeBtn.setAttribute('aria-label', '播放模式：' + modeInfo[mode].label);
      modeBtn.title = '播放模式：' + modeInfo[mode].label;
      el('mzModeIco').innerHTML = icon(modeInfo[mode].icon);
    }
    var lyricsBtn = el('mzLyricsBtn');
    if (lyricsBtn) lyricsBtn.hidden = !t.lyrics;
    if (t.lyrics) {
      updateLyricDisplay('正在加载歌词…');
      loadLyrics(t);
    } else {
      lyricNodes = [];
      lyricActive = -1;
      el('mzLyricLines').textContent = '该歌曲暂无歌词。';
      updateLyricDisplay('暂无歌词');
      if (lyricsView) setLyricsView(false);
    }
    renderList(el('mzSearch') ? el('mzSearch').value : '');
  }

  function renderList(filter) {
    var box = el('mzItems');
    if (!box) return;
    filter = (filter || '').trim().toLowerCase();
    var html = '';
    var shown = 0;
    TRACKS.forEach(function (t, i) {
      if (filter) {
        var hay = ((t.title || '') + ' ' + (t.artist || '')).toLowerCase();
        if (hay.indexOf(filter) < 0) return;
      }
      shown++;
      var on = i === idx;
      html += '<button type="button" class="mz-item' + (on ? ' on' : '') + (on && !audio.paused ? ' playing' : '') + '" data-i="' + i + '"' + (on ? ' aria-current="true"' : '') + '>' +
        '<span class="n">' + (i + 1) + '</span>' +
        '<span class="t">' + escapeHtml(t.title || '未命名曲目') + '</span>' +
        '<span class="a">' + escapeHtml(t.artist || '') + '</span>' +
        '<span class="mz-eq" aria-hidden="true"><i></i><i></i><i></i></span>' +
        '</button>';
    });
    box.innerHTML = html || '<div style="padding:14px;font-size:12px;color:var(--t3);text-align:center">没有匹配的曲目</div>';
    var count = el('mzCount');
    if (count) count.textContent = shown + ' / ' + TRACKS.length + ' 首';
  }

  function setLyricsView(open) {
    lyricsView = !!open && !!TRACKS[idx].lyrics;
    var items = el('mzItems'), lines = el('mzLyricLines');
    var button = el('mzLyricsBtn'), title = el('mzPanelTitle'), count = el('mzCount');
    panel.classList.toggle('lyrics-on', lyricsView);
    if (items) items.hidden = lyricsView;
    if (lines) lines.hidden = !lyricsView;
    if (button) {
      button.innerHTML = lyricsView ? icon('list') : '词';
      button.setAttribute('aria-label', lyricsView ? '返回歌单' : '显示歌词');
      button.title = lyricsView ? '返回歌单' : '显示歌词';
      button.setAttribute('aria-expanded', lyricsView ? 'true' : 'false');
    }
    if (title) updateLyricDisplay(currentLyricText(), true);
    if (count) count.hidden = lyricsView;
    if (lyricsView) loadLyrics(TRACKS[idx]);
    else updateLyricDisplay(currentLyricText());
  }

  function currentLyricText() {
    var parsed = lyricsCache[TRACKS[idx].id];
    if (!parsed || !parsed.lines.length) return TRACKS[idx].lyrics ? '正在加载歌词…' : '暂无歌词';
    if (!parsed.timed) return parsed.lines[0].text;
    return parsed.lines[lyricActive] ? parsed.lines[lyricActive].text : '等待歌词…';
  }

  function setLyricText(node, text, forceMeasure) {
    if (!node) return;
    text = text || '等待歌词…';
    var textNode = node.querySelector('.mz-lyric-scroll');
    if (!textNode) {
      node.textContent = '';
      textNode = document.createElement('span');
      textNode.className = 'mz-lyric-scroll';
      node.appendChild(textNode);
    }
    if (node.__mzText !== text) {
      node.__mzText = text;
      textNode.textContent = text;
    } else if (!forceMeasure) {
      return;
    }
    textNode.classList.remove('mz-marquee');
    textNode.style.removeProperty('--mz-marquee-distance');
    textNode.style.removeProperty('--mz-marquee-duration');
    window.requestAnimationFrame(function () {
      if (node.__mzText !== text || !node.isConnected) return;
      var distance = node.clientWidth - textNode.scrollWidth;
      if (distance < -2) {
        textNode.style.setProperty('--mz-marquee-distance', distance + 'px');
        textNode.style.setProperty('--mz-marquee-duration', Math.max(4, Math.min(24, Math.abs(distance) / 18)) + 's');
        textNode.classList.add('mz-marquee');
      }
    });
  }

  function updateLyricDisplay(text, forceMeasure) {
    /* 歌词只显示在歌单面板标题，播放器上的歌手名保持不动 */
    setLyricText(el('mzPanelTitle'), text, forceMeasure);
  }

  function decodeLyrics(buffer) {
    var bytes = new Uint8Array(buffer);
    var encoding = 'utf-8';
    if (bytes.length >= 2 && bytes[0] === 0xff && bytes[1] === 0xfe) {
      encoding = 'utf-16le';
      bytes = bytes.subarray(2);
    } else if (bytes.length >= 2 && bytes[0] === 0xfe && bytes[1] === 0xff) {
      encoding = 'utf-16be';
      bytes = bytes.subarray(2);
    } else if (bytes.length >= 3 && bytes[0] === 0xef && bytes[1] === 0xbb && bytes[2] === 0xbf) {
      bytes = bytes.subarray(3);
    }
    try {
      return new TextDecoder(encoding, { fatal: true }).decode(bytes);
    } catch (e) {
      try { return new TextDecoder('gb18030').decode(bytes); }
      catch (decodeError) { return new TextDecoder('utf-8').decode(bytes); }
    }
  }

  function parseLyrics(text) {
    var source = String(text).replace(/^\uFEFF/, '').replace(/\r\n?/g, '\n');
    var offsetMatch = source.match(/^\[offset:([+-]?\d+)\]\s*$/im);
    var offset = offsetMatch ? parseInt(offsetMatch[1], 10) / 1000 : 0;
    var timed = [], plain = [];
    source.split('\n').forEach(function (line) {
      line = line.trim();
      if (!line || /^\[(?:ar|ti|al|by|re|ve|la|length|kana|id|offset):[^\]]*\]$/i.test(line)) return;
      var times = [];
      var lyric = line.replace(/\[(\d{1,3}):(\d{1,2})(?:[.:](\d{1,3}))?\]/g, function (_, mm, ss, fraction) {
        var fractionalSeconds = fraction ? parseInt(fraction, 10) / Math.pow(10, fraction.length) : 0;
        times.push(Math.max(0, parseInt(mm, 10) * 60 + parseInt(ss, 10) + fractionalSeconds + offset));
        return '';
      }).replace(/\[(?:ar|ti|al|by|re|ve|la|length|kana|id):[^\]]*\]/ig, '').trim();
      if (!lyric) return;
      if (times.length) {
        times.forEach(function (time) { timed.push({ time: time, text: lyric }); });
      } else {
        plain.push(lyric);
      }
    });
    if (timed.length) {
      timed.sort(function (a, b) { return a.time - b.time; });
      return { timed: true, lines: timed };
    }
    return { timed: false, lines: plain.map(function (line) { return { text: line }; }) };
  }

  function loadLyrics(track) {
    var host = el('mzLyricLines');
    if (!host) return;
    var cached = lyricsCache[track.id];
    if (cached) {
      renderLyrics(cached);
      return;
    }
    host.textContent = '正在加载歌词…';
    lyricNodes = [];
    lyricActive = -1;
    updateLyricDisplay('正在加载歌词…');
    if (lyricsRequests[track.id]) return;
    lyricsRequests[track.id] = true;
    fetch(track.lyrics, { credentials: 'same-origin' })
      .then(function (response) {
        if (!response.ok) throw new Error('歌词文件加载失败：HTTP ' + response.status);
        return response.arrayBuffer();
      })
      .then(decodeLyrics)
      .then(function (text) {
        var parsed = parseLyrics(text);
        lyricsCache[track.id] = parsed;
        delete lyricsRequests[track.id];
        if (TRACKS[idx].id === track.id) renderLyrics(parsed);
      })
      .catch(function (error) {
        delete lyricsRequests[track.id];
        if (TRACKS[idx].id !== track.id) return;
        /* 站外歌词多半死在 CORS：对方没开放跨站读取，浏览器直接拦下 */
        var crossOrigin = false;
        try { crossOrigin = new URL(track.lyrics, location.href).origin !== location.origin; } catch (e) {}
        var msg = crossOrigin
          ? '歌词文件在站外，无法读取。请将 LRC 文件上传到本站。'
          : '歌词加载失败，请检查 LRC 文件。';
        host.textContent = msg;
        updateLyricDisplay('歌词加载失败');
        if (lyricsView) showToast(msg);
      });
  }

  function renderLyrics(parsed) {
    var host = el('mzLyricLines');
    if (!host) return;
    host.textContent = '';
    lyricNodes = [];
    lyricActive = -1;
    if (!parsed.lines.length) {
      host.textContent = '未识别到歌词。';
      updateLyricDisplay('未识别到歌词');
      return;
    }
    parsed.lines.forEach(function (line) {
      var row = document.createElement('div');
      row.className = 'mz-lyric-line';
      row.textContent = line.text;
      host.appendChild(row);
      lyricNodes.push(row);
    });
    if (parsed.timed) {
      updateLyricsTime();
    } else {
      lyricActive = 0;
      if (lyricNodes[0]) lyricNodes[0].classList.add('on');
      updateLyricDisplay(parsed.lines[0].text);
    }
  }

  function updateLyricsTime() {
    var parsed = lyricsCache[TRACKS[idx].id];
    if (!parsed || !parsed.timed) return;
    var low = 0, high = parsed.lines.length - 1, active = -1;
    while (low <= high) {
      var mid = (low + high) >> 1;
      if (parsed.lines[mid].time <= audio.currentTime) {
        active = mid;
        low = mid + 1;
      } else {
        high = mid - 1;
      }
    }
    if (active === lyricActive) {
      updateLyricDisplay(currentLyricText());
      return;
    }
    if (lyricNodes[lyricActive]) lyricNodes[lyricActive].classList.remove('on');
    lyricActive = active;
    updateLyricDisplay(currentLyricText());
    if (lyricNodes[lyricActive]) {
      lyricNodes[lyricActive].classList.add('on');
      if (lyricsView) lyricNodes[lyricActive].scrollIntoView({ block: 'center', behavior: 'smooth' });
    }
  }

  function escapeHtml(s) {
    return String(s).replace(/[&<>"]/g, function (c) {
      return c === '&' ? '&amp;' : c === '<' ? '&lt;' : c === '>' ? '&gt;' : '&quot;';
    });
  }

  function updateTime() {
    var cur = el('mzCur'), dur = el('mzDur'), seek = el('mzSeek');
    if (!cur) return;
    var d = isFinite(audio.duration) ? audio.duration : 0;
    cur.textContent = fmt(audio.currentTime);
    dur.textContent = d ? fmt(d) : '--:--';
    if (!seekDragging) {
      var p = d ? (audio.currentTime / d) * 1000 : 0;
      seek.value = String(Math.round(p));
      seek.style.setProperty('--p', (p / 10) + '%');
    }
  }

  function updatePlayBtn() {
    var btn = el('mzPlay');
    if (!btn) return;
    var playing = !audio.paused && !audio.ended;
    btn.innerHTML = icon(playing ? 'pause' : 'play');
    btn.setAttribute('aria-label', playing ? '暂停' : '播放');
    btn.setAttribute('aria-pressed', playing ? 'true' : 'false');
    renderList(el('mzSearch') ? el('mzSearch').value : '');
  }

  /* ---------- 播放控制 ---------- */
  var wantPlay = false; /* 用户是否正在播放意图中（坏链接只在此时自动跳） */
  function load(i, autoplay) {
    wantPlay = !!autoplay;
    idx = (i + TRACKS.length) % TRACKS.length;
    var t = TRACKS[idx];
    audio.src = t.src;
    audio.load();
    if (cfg.remember) {
      try { store('mz-last', JSON.stringify({ id: t.id, t: 0 })); } catch (e) {}
    }
    renderMeta();
    updateTime();
    if (autoplay) {
      var p = audio.play();
      if (p && p.catch) p.catch(function (err) {
        updatePlayBtn();
        /* 链接坏/格式不支持时有些浏览器只拒绝 play() 不发 error 事件，同样跳下一首；
           自动播放被策略拦截（NotAllowedError）不算坏链接，不跳 */
        if (err && (err.name === 'NotSupportedError' || err.name === 'AbortError' && audio.error)) {
          handleTrackError();
        }
      });
    }
  }

  /* 坏链接真跳下一首：不受顺序/单曲模式影响；全部都坏才停，并如实提示 */
  var lastErrorAt = 0;
  function handleTrackError() {
    if (!audio.src || !wantPlay) return;
    var now = Date.now();
    if (now - lastErrorAt < 350) return; /* 同一次失败的 error+play 拒绝只处理一次 */
    lastErrorAt = now;
    failStreak++;
    var title = TRACKS[idx].title || '这首';
    if (TRACKS.length < 2) {
      showToast('《' + title + '》加载失败');
      audio.pause();
      updatePlayBtn();
      return;
    }
    if (failStreak >= TRACKS.length) {
      failStreak = 0;
      showToast('全部歌曲加载失败，已停止播放');
      audio.pause();
      updatePlayBtn();
      return;
    }
    showToast('《' + title + '》加载失败，已跳到下一首');
    var n = idx;
    if (mode === 'shuffle') {
      while (n === idx) n = Math.floor(Math.random() * TRACKS.length);
    } else {
      n = (idx + 1) % TRACKS.length;
    }
    setTimeout(function () { load(n, true); }, 400);
  }

  function next(auto) {
    if (mode === 'shuffle') {
      var n = idx;
      if (TRACKS.length > 1) {
        while (n === idx) n = Math.floor(Math.random() * TRACKS.length);
      }
      load(n, true);
      return;
    }
    if (idx + 1 >= TRACKS.length) {
      if (mode === 'order') {
        if (auto) { audio.pause(); audio.currentTime = 0; updatePlayBtn(); return; }
        load(0, true);
        return;
      }
      load(0, true);
      return;
    }
    load(idx + 1, true);
  }

  function prev() {
    if (audio.currentTime > 3) { audio.currentTime = 0; return; }
    load(idx - 1, !audio.paused);
  }

  function toggle() {
    if (!audio.src) { load(idx, true); return; }
    if (audio.paused) {
      wantPlay = true;
      var p = audio.play();
      if (p && p.catch) p.catch(function (err) {
        if (err && err.name === 'NotSupportedError') handleTrackError();
        else showToast('该歌曲无法播放');
      });
    } else {
      wantPlay = false;
      audio.pause();
    }
  }

  var toastTimer = null;
  function showToast(text) {
    toast.textContent = text;
    toast.classList.add('on');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { toast.classList.remove('on'); }, 2600);
  }

  /* ---------- 事件 ---------- */
  audio.addEventListener('play', updatePlayBtn);
  audio.addEventListener('pause', updatePlayBtn);
  audio.addEventListener('timeupdate', function () {
    updateTime();
    updateLyricsTime();
    if (cfg.remember && !audio.paused && audio.currentTime > 0) {
      var now = Date.now();
      if (!audio.__mzSaved || now - audio.__mzSaved > 4000) {
        audio.__mzSaved = now;
        try {
          store('mz-last', JSON.stringify({ id: TRACKS[idx].id, t: Math.floor(audio.currentTime) }));
        } catch (e) {}
      }
    }
  });
  audio.addEventListener('loadedmetadata', function () {
    if (resumeAt > 0 && resumeAt < (audio.duration || 0) - 2) {
      audio.currentTime = resumeAt;
    }
    resumeAt = 0;
    updateTime();
    updateLyricsTime();
  });
  audio.addEventListener('ended', function () {
    if (mode === 'one') {
      audio.currentTime = 0;
      audio.play().catch(function () {});
      return;
    }
    next(true);
  });
  audio.addEventListener('error', handleTrackError);
  audio.addEventListener('playing', function () { failStreak = 0; });

  /* 进度拖动 */
  document.addEventListener('input', function (e) {
    if (e.target && e.target.id === 'mzSeek') {
      var d = audio.duration || 0;
      if (d) {
        audio.currentTime = (num(e.target.value, 0) / 1000) * d;
        e.target.style.setProperty('--p', (num(e.target.value, 0) / 10) + '%');
        el('mzCur').textContent = fmt(audio.currentTime);
        updateLyricsTime();
      }
    }
    if (e.target && e.target.id === 'mzVol') {
      volume = num(e.target.value, 55);
      audio.volume = volume / 100;
      if (volume > 0 && muted) { muted = false; audio.muted = false; store('mz-mute', '0'); }
      e.target.style.setProperty('--vp', volume + '%');
      store('mz-vol', volume);
      syncMute();
    }
  });
  ['pointerdown', 'mousedown', 'touchstart'].forEach(function (ev) {
    document.addEventListener(ev, function (e) {
      if (e.target && e.target.id === 'mzSeek') seekDragging = true;
    }, { passive: true });
  });
  ['pointerup', 'mouseup', 'touchend'].forEach(function (ev) {
    document.addEventListener(ev, function () { seekDragging = false; }, { passive: true });
  });

  function syncMute() {
    var b = el('mzMute');
    if (!b) return;
    b.innerHTML = icon(muted || volume === 0 ? 'mute' : 'volume');
    b.setAttribute('aria-label', muted ? '取消静音' : '静音');
  }

  /* 点击事件统一委托 */
  document.addEventListener('click', function (e) {
    var t = e.target;
    if (!t || !t.closest) return;

    if (t.closest('#mzPlay')) { toggle(); return; }
    if (t.closest('#mzNext')) { next(false); return; }
    if (t.closest('#mzPrev')) { prev(); return; }
    if (t.closest('#mzMute')) {
      muted = !muted;
      audio.muted = muted;
      store('mz-mute', muted ? '1' : '0');
      syncMute();
      return;
    }
    if (t.closest('#mzMode')) {
      var order = ['all', 'order', 'one', 'shuffle'];
      mode = order[(order.indexOf(mode) + 1) % order.length];
      store('mz-mode', mode);
      renderMeta();
      showToast('播放模式：' + modeInfo[mode].label);
      return;
    }
    if (t.closest('#mzToggle')) {
      if (collapsed) expand();
      else collapse();
      return;
    }
    if (t.closest('#mzListBtn')) { openList(panel.classList.contains('on') ? false : true); return; }
    if (t.closest('#mzLyricsBtn')) { setLyricsView(!lyricsView); return; }
    if (t.closest('#mzCover')) {
      if (!TRACKS[idx].lyrics) { showToast('该歌曲暂无歌词'); return; }
      if (panel.classList.contains('on') && lyricsView) openList(false);
      else { openList(true, false); setLyricsView(true); }
      return;
    }
    if (t.closest('#mzListClose')) { openList(false); return; }
    if (t.closest('#mzCollapse')) { collapse(); return; }
    if (t.closest('#mzPlayer') && !t.closest('button') && !t.closest('input')) {
      if (panel.classList.contains('on')) openList(false);
      return;
    }
    var item = t.closest('.mz-item');
    if (item && item.getAttribute('data-i') !== null) {
      var i = num(item.getAttribute('data-i'), 0);
      if (i === idx) { audio.currentTime = 0; if (audio.paused) audio.play().catch(function () {}); }
      else { load(i, true); }
      return;
    }
    // 点击播放器之外的区域时收起列表
    if (panel.classList.contains('on') && !t.closest('#mzList') && !t.closest('#mzListBtn')) {
      openList(false);
    }
  });

  /* 收起动画：与展开的 mz-in 对称，先播 mz-out 再真正隐藏；
     动画中途再展开要取消计时器，不能被迟到的隐藏盖掉。
     系统开了「减少动态效果」则直接隐藏，不播动画。 */
  var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var listCloseTimer = 0;
  var playerCloseTimer = 0;
  function openList(open, focusSearch) {
    if (open && window.dsjieLook && window.dsjieLook.close) window.dsjieLook.close();
    var wasOn = panel.classList.contains('on');
    if (listCloseTimer) { clearTimeout(listCloseTimer); listCloseTimer = 0; }
    if (open) {
      panel.classList.remove('mz-closing');
      panel.classList.add('on');
    } else if (wasOn && !reduceMotion) {
      panel.classList.remove('on');
      panel.classList.add('mz-closing');
      listCloseTimer = setTimeout(function () {
        listCloseTimer = 0;
        panel.classList.remove('mz-closing');
      }, 250);
    } else {
      panel.classList.remove('on');
      panel.classList.remove('mz-closing');
    }
    var btn = el('mzListBtn');
    if (btn) btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    setLyricsView(false);
    if (open) {
      positionPanelAbovePlayer();
      renderList(el('mzSearch') ? el('mzSearch').value : '');
      /* 不自动聚焦搜索框：手机上打开歌单不弹键盘，想搜再自己点 */
      if (focusSearch === true && el('mzSearch')) el('mzSearch').focus();
      updateLyricDisplay(currentLyricText(), true);
    }
  }
  function positionPanelAbovePlayer() {
    if (root.hidden) return;
    var playerBottom = parseFloat(window.getComputedStyle(root).bottom);
    if (!isFinite(playerBottom)) playerBottom = 0;
    panel.style.bottom = (playerBottom + root.offsetHeight + 8) + 'px';
  }
  window.addEventListener('resize', function () {
    if (panel.classList.contains('on')) {
      positionPanelAbovePlayer();
      updateLyricDisplay(currentLyricText(), true);
    }
  });
  document.addEventListener('input', function (e) {
    if (e.target && e.target.id === 'mzSearch') renderList(e.target.value);
  });

  function collapse() {
    collapsed = true;
    store('mz-collapsed', '1');
    openList(false);
    syncCollapsedUI();
  }
  function expand() {
    collapsed = false;
    store('mz-collapsed', '0');
    syncCollapsedUI();
  }
  function syncCollapsedUI(instant) {
    if (playerCloseTimer) { clearTimeout(playerCloseTimer); playerCloseTimer = 0; }
    if (collapsed && !root.hidden && !reduceMotion && !instant) {
      /* 先播收起动画，播完再 hidden；body 的避让留白也等动画完再收，
         内容不会在播放器还没消失时先跳一下。播放状态不受影响。 */
      root.classList.add('mz-closing');
      playerCloseTimer = setTimeout(function () {
        playerCloseTimer = 0;
        root.classList.remove('mz-closing');
        root.hidden = true;
        document.body.classList.remove('mz-expanded');
      }, 270);
    } else {
      root.classList.remove('mz-closing');
      root.hidden = collapsed;
      document.body.classList.toggle('mz-expanded', !collapsed);
    }
    [toggleBtn].forEach(function (button) {
      button.innerHTML = icon(collapsed ? 'note' : 'collapse');
      button.setAttribute('aria-label', collapsed ? '展开音乐播放器' : '收起播放器');
      button.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
    });
  }

  /* ---------- 键盘 ---------- */
  document.addEventListener('keydown', function (e) {
    var tag = (e.target && e.target.tagName) || '';
    var typing = tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || (e.target && e.target.isContentEditable);
    if (e.altKey && !e.ctrlKey && !e.metaKey) {
      if (e.code === 'Space' || e.key === ' ') { e.preventDefault(); toggle(); return; }
      if (e.key === 'ArrowLeft') { e.preventDefault(); prev(); return; }
      if (e.key === 'ArrowRight') { e.preventDefault(); next(); return; }
    }
    if (e.key === 'Escape' && panel.classList.contains('on')) { openList(false); return; }
    if (e.key === 'Escape' && !typing && collapsed) { expand(); }
  });

  /* ---------- 媒体会话：锁屏 / 耳机按键 ---------- */
  function syncMediaSession() {
    if (!('mediaSession' in navigator)) return;
    var t = TRACKS[idx];
    try {
      navigator.mediaSession.metadata = new window.MediaMetadata({
        title: t.title || '未命名曲目',
        artist: t.artist || cfg.title || '',
        album: cfg.title || '',
        artwork: t.cover ? [{ src: t.cover }] : []
      });
      /* 锁屏键是明确指令不是开关：play 只播、pause 只停，状态对不上也不反转 */
      navigator.mediaSession.playbackState = audio.paused ? 'paused' : 'playing';
      navigator.mediaSession.setActionHandler('play', function () {
        if (!audio.src) { load(idx, true); return; }
        if (audio.paused) { wantPlay = true; audio.play().catch(function () {}); }
      });
      navigator.mediaSession.setActionHandler('pause', function () {
        if (!audio.paused) { wantPlay = false; audio.pause(); }
      });
      navigator.mediaSession.setActionHandler('previoustrack', prev);
      navigator.mediaSession.setActionHandler('nexttrack', function () { next(false); });
      navigator.mediaSession.setActionHandler('seekto', function (d) {
        if (d && typeof d.seekTime === 'number') audio.currentTime = d.seekTime;
      });
    } catch (e) {}
  }

  /* ---------- 初始化 ---------- */
  function init() {
    syncMute();
    syncCollapsedUI(true); /* 首次同步直接定状态，不播收起动画，避免开页闪一下 */
    var vol = el('mzVol');
    if (vol) vol.style.setProperty('--vp', volume + '%');
    load(idx, false);
    if (cfg.autoplay && !/[?&]preview=/.test(location.search)) { /* 装修预览禁自动播放 */
      // 浏览器策略通常要求先有交互：先试一次，被拒就安静地停在暂停态
      var p = audio.play();
      if (p && p.catch) p.catch(function () {});
    }
    setInterval(function () { syncMediaSession(); }, 10000);
    /* 桌面开着又缩到手机宽度（或折叠屏展开收起）：同样按开关隐藏并暂停 */
    if (cfg.mobile === false && mobileQuery && mobileQuery.addEventListener) {
      mobileQuery.addEventListener('change', function (e) {
        var hide = !!e.matches;
        root.style.display = hide ? 'none' : '';
        panel.style.display = hide ? 'none' : '';
        toggleBtn.style.display = hide ? 'none' : '';
        if (hide && !audio.paused) { wantPlay = false; audio.pause(); }
      });
    }
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
  audio.addEventListener('play', syncMediaSession);
  audio.addEventListener('pause', syncMediaSession);

  window.mzPlayer = {
    state: function () {
      return {
        index: idx, playing: !audio.paused, time: audio.currentTime,
        duration: audio.duration || 0, mode: mode, volume: volume,
        muted: muted, listOpen: panel.classList.contains('on'),
        collapsed: collapsed, track: TRACKS[idx] ? TRACKS[idx].title : ''
      };
    },
    play: function () { toggle(); },
    next: function () { next(true); },
    prev: prev,
    list: function () { openList(true); }
  };
})();
