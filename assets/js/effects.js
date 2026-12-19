/* =====================================================================
   视觉特效：樱花/枫叶/气泡/雪花/萤火虫/爱心/星光/雨滴/气泡上升/生日纸屑/季节自动
   - 外观面板里开关，偏好存 localStorage（仅本浏览器）
   - 系统开了「减少动态效果」或站长关了动效（html[data-motion="off"]）时全部特效停（含点击类），
     访客在外观面板手动开也不例外；恢复后按原偏好自动继续（偏好不清除）
   - 主循环节流到约 30fps 绘制，步进量按实际帧间隔缩放（dt），速度与 60fps 时一致
   - 季节自动开时，飘落类（樱花/雪花/气泡上升/枫叶飘落）按月份选，手动开关暂时让位；
     关掉季节自动即恢复手动状态
   - 一块 canvas，pointer-events:none，不挡点击；页面隐藏时暂停
   ===================================================================== */
(function () {
  'use strict';
  if (window.__dsjieFxReady) return;
  window.__dsjieFxReady = true;

  var KEY = 'dsjie_fx';
  var reducedMq = window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : null;
  var reduced = !!(reducedMq && reducedMq.matches);
  /* 系统减少动态 / 站长关动效时全停，访客手动开特效也不例外（以系统为准） */
  function motionBlocked() {
    return !!((reducedMq && reducedMq.matches) ||
      document.documentElement.getAttribute('data-motion') === 'off');
  }
  var KEYS = ['sakura', 'maple', 'bubble', 'snow', 'firefly', 'heart', 'sparkle', 'rain', 'rise', 'confetti', 'season'];
  /* 站长定版默认（2026-12-18）：枫叶跟随/星光拖尾/点击气泡/点击爱心/雨滴/萤火虫/
     生日纸屑/季节自动开，樱花/雪花/气泡上升关（季节自动会按月份接管飘落类） */
  var DEFAULTS = { sakura: false, maple: !reduced, bubble: !reduced, snow: false, firefly: !reduced,
    heart: !reduced, sparkle: !reduced, rain: !reduced, rise: false, confetti: !reduced, season: !reduced };
  /* 主题包特效默认：site.fx_defaults 注入 window.__UI.fx_defaults（逗号分隔；none=全关；空=上面写死默认；访客本地偏好仍优先） */
  (function () {
    var raw = String((window.__UI || {}).fx_defaults || '').trim();
    if (!raw) return;
    var on = raw === 'none' ? [] : raw.split(',').map(function (x) { return x.trim(); });
    KEYS.forEach(function (k) { DEFAULTS[k] = !reduced && on.indexOf(k) >= 0; });
  })();
  var state = load();

  function load() {
    var s = {};
    KEYS.forEach(function (k) { s[k] = DEFAULTS[k]; });
    try {
      var raw = localStorage.getItem(KEY);
      if (raw) {
        var o = JSON.parse(raw);
        KEYS.forEach(function (k) {
          if (typeof o[k] === 'boolean') s[k] = o[k];
        });
      }
    } catch (e) {}
    return s;
  }
  /* 季节自动：3-5 樱花 / 6-8 气泡上升 / 9-11 枫叶飘落 / 12-2 雪花 */
  function seasonFx() {
    var m = new Date().getMonth() + 1;
    if (m >= 3 && m <= 5) return 'sakura';
    if (m >= 6 && m <= 8) return 'rise';
    if (m >= 9 && m <= 11) return 'mapleFall';
    return 'snow';
  }
  var SEASONAL = { sakura: 1, snow: 1, rise: 1, mapleFall: 1 };
  function eff(name) {
    if (motionBlocked()) return false;
    if (state.season && SEASONAL[name]) return seasonFx() === name;
    return !!state[name];
  }
  function save() {
    try { localStorage.setItem(KEY, JSON.stringify(state)); } catch (e) {}
  }
  function anyOn() {
    if (motionBlocked()) return false;
    return eff('sakura') || eff('snow') || eff('rise') || eff('mapleFall') ||
      state.maple || state.bubble || state.firefly || state.heart ||
      state.sparkle || state.rain || confettiPieces.length > 0;
  }
  function isDark() { return document.documentElement.getAttribute('data-theme') === 'dark'; }
  function isMobile() { return window.innerWidth <= 767; }

  var canvas = null, ctx = null, raf = 0, W = 0, H = 0;
  var lastDpr = 0, resizeRaf = 0, lastDraw = 0, dt = 1; /* dt：本帧步进倍数（1 = 60fps 的一帧） */
  var petals = [], leaves = [], balls = [];
  var flakes = [], flies = [], hearts = [], sparks = [], drops = [], rises = [], fallLeaves = [], confettiPieces = [];
  var lastLeaf = { x: -99, y: -99 };
  var pressTimer = 0, longPressed = false, charge = 0, pressing = false;

  function ensureCanvas() {
    if (canvas) return;
    canvas = document.createElement('canvas');
    canvas.className = 'fx-canvas';
    canvas.setAttribute('aria-hidden', 'true');
    document.body.appendChild(canvas);
    ctx = canvas.getContext('2d');
    resize();
  }
  function resize() {
    if (!canvas) return;
    var dpr = Math.min(window.devicePixelRatio || 1, isMobile() ? 1.25 : 1.5);
    if (window.innerWidth === W && window.innerHeight === H && dpr === lastDpr) return;
    lastDpr = dpr;
    W = window.innerWidth; H = window.innerHeight;
    canvas.width = Math.round(W * dpr);
    canvas.height = Math.round(H * dpr);
    canvas.style.width = W + 'px';
    canvas.style.height = H + 'px';
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    seedAmbient();
  }

  /* ---------- 樱花 ---------- */
  function newPetal(anywhere) {
    return {
      x: Math.random() * W,
      y: anywhere ? Math.random() * H : -20,
      s: 6 + Math.random() * 8,
      vy: 0.5 + Math.random() * 0.9,
      sway: Math.random() * Math.PI * 2,
      swaySpeed: 0.008 + Math.random() * 0.014,
      rot: Math.random() * Math.PI * 2,
      vr: (Math.random() - 0.5) * 0.03,
      flip: Math.random() * Math.PI * 2,
      alpha: 0.55 + Math.random() * 0.4
    };
  }
  function seedPetals() {
    var target = eff('sakura') ? (isMobile() ? 18 : 36) : 0;
    while (petals.length < target) petals.push(newPetal(true));
    petals.length = target;
  }
  function drawPetal(p) {
    ctx.save();
    ctx.translate(p.x, p.y);
    ctx.rotate(p.rot);
    ctx.scale(Math.max(0.25, Math.abs(Math.cos(p.flip))), 1);
    ctx.globalAlpha = p.alpha;
    var s = p.s;
    ctx.beginPath();
    ctx.moveTo(0, -s);
    ctx.bezierCurveTo(s * 0.9, -s * 0.7, s * 0.8, s * 0.5, 0, s);
    ctx.bezierCurveTo(-s * 0.8, s * 0.5, -s * 0.9, -s * 0.7, 0, -s);
    ctx.fillStyle = '#f7c8d8';
    ctx.fill();
    ctx.beginPath();
    ctx.moveTo(0, -s * 0.85);
    ctx.quadraticCurveTo(s * 0.18, 0, 0, s * 0.8);
    ctx.strokeStyle = 'rgba(219,112,147,.55)';
    ctx.lineWidth = 1;
    ctx.stroke();
    ctx.restore();
  }
  function stepPetals() {
    for (var i = 0; i < petals.length; i++) {
      var p = petals[i];
      p.sway += p.swaySpeed * dt;
      p.flip += 0.03 * dt;
      p.rot += p.vr * dt;
      p.x += (Math.sin(p.sway) * 0.9 + 0.25) * dt;
      p.y += p.vy * dt;
      if (p.y > H + 24 || p.x > W + 24) petals[i] = newPetal(false);
      drawPetal(petals[i]);
    }
  }

  /* ---------- 枫叶跟随 ---------- */
  var LEAF_COLORS = ['#d61c59', '#e7a83b', '#c2410c', '#b45309'];
  function spawnLeaf(x, y) {
    if (leaves.length > (isMobile() ? 40 : 80)) return;
    leaves.push({
      x: x, y: y,
      vx: (Math.random() - 0.5) * 1.1,
      vy: 0.7 + Math.random() * 0.7,
      s: 7 + Math.random() * 6,
      rot: Math.random() * Math.PI * 2,
      vr: (Math.random() - 0.5) * 0.08,
      life: 34 + Math.random() * 22,
      maxLife: 56,
      color: LEAF_COLORS[Math.floor(Math.random() * LEAF_COLORS.length)]
    });
  }
  function drawLeaf(l) {
    ctx.save();
    ctx.translate(l.x, l.y);
    ctx.rotate(l.rot);
    ctx.globalAlpha = Math.max(0, Math.min(1, l.life / l.maxLife)) * 0.9;
    ctx.fillStyle = l.color;
    var s = l.s;
    ctx.beginPath();
    /* 简笔枫叶：五尖星形 + 叶柄 */
    for (var i = 0; i < 10; i++) {
      var ang = -Math.PI / 2 + i * Math.PI / 5;
      var r = i % 2 === 0 ? s : s * 0.45;
      var px = Math.cos(ang) * r, py = Math.sin(ang) * r;
      if (i === 0) ctx.moveTo(px, py); else ctx.lineTo(px, py);
    }
    ctx.closePath();
    ctx.fill();
    ctx.beginPath();
    ctx.moveTo(0, s * 0.4);
    ctx.lineTo(0, s * 1.05);
    ctx.strokeStyle = l.color;
    ctx.lineWidth = 1.6;
    ctx.stroke();
    ctx.restore();
  }
  function stepLeaves() {
    for (var i = leaves.length - 1; i >= 0; i--) {
      var l = leaves[i];
      l.x += l.vx * dt; l.y += l.vy * dt; l.vy += 0.02 * dt; l.rot += l.vr * dt; l.life -= dt;
      if (l.life <= 0 || l.y > H + 30) { leaves.splice(i, 1); continue; }
      drawLeaf(l);
    }
  }
  function onMove(e) {
    if (motionBlocked()) return;
    var x = e.clientX, y = e.clientY;
    if (state.maple && Math.hypot(x - lastLeaf.x, y - lastLeaf.y) > 14) {
      spawnLeaf(x, y);
      lastLeaf = { x: x, y: y };
    }
    if (state.sparkle && Math.hypot(x - lastSpark.x, y - lastSpark.y) > 9) {
      spawnSpark(x, y);
      lastSpark = { x: x, y: y };
    }
  }
  /* 触摸节流：与鼠标同一套距离门槛 + 50ms 时间门槛 + 只跟第一根手指，
     滑动时不再每帧每指各喷一堆粒子（中低端机掉帧主因） */
  var lastTouchFx = 0;
  function onTouchMove(e) {
    if (motionBlocked() || !e.touches || !e.touches.length) return;
    var now = Date.now();
    if (now - lastTouchFx < 50) return;
    var t = e.touches[0];
    var spawned = false;
    if (state.maple && Math.hypot(t.clientX - lastLeaf.x, t.clientY - lastLeaf.y) > 22) {
      spawnLeaf(t.clientX, t.clientY);
      lastLeaf = { x: t.clientX, y: t.clientY };
      spawned = true;
    }
    if (state.sparkle && Math.hypot(t.clientX - lastSpark.x, t.clientY - lastSpark.y) > 16) {
      spawnSpark(t.clientX, t.clientY);
      lastSpark = { x: t.clientX, y: t.clientY };
      spawned = true;
    }
    if (spawned) lastTouchFx = now;
  }

  /* ---------- 点击气泡 ---------- */
  var BALL_COLORS = ['#F73859', '#14FFEC', '#00E0FF', '#FF99FE', '#FAF15D'];
  function pushBalls(count, x, y, power) {
    for (var i = 0; i < count; i++) {
      if (balls.length > 110) return;
      var ang = Math.PI * 2 * Math.random();
      var speed = power + Math.random() * 2;
      balls.push({
        x: x, y: y,
        vx: speed * Math.cos(ang),
        vy: speed * Math.sin(ang),
        r: 4.5 + Math.random() * 4.5,
        color: BALL_COLORS[Math.floor(Math.random() * BALL_COLORS.length)]
      });
    }
  }
  function stepBalls() {
    for (var i = balls.length - 1; i >= 0; i--) {
      var b = balls[i];
      b.x += b.vx * dt; b.y += b.vy * dt;
      var fr = Math.pow(0.9, dt); b.vx *= fr; b.vy *= fr;
      b.r -= 0.3 * dt;
      if (b.r <= 0 || b.x < -30 || b.x > W + 30 || b.y < -30 || b.y > H + 30) {
        balls.splice(i, 1); continue;
      }
      ctx.globalAlpha = 0.5;
      ctx.fillStyle = b.color;
      ctx.beginPath();
      ctx.arc(b.x, b.y, b.r, 0, Math.PI * 2);
      ctx.fill();
    }
    ctx.globalAlpha = 1;
  }
  function onDown(e) {
    if (motionBlocked()) return;
    if (e.button !== undefined && e.button !== 0) return;
    if (state.heart) spawnHearts(e.clientX, e.clientY);
    if (!state.bubble) return;
    pressing = true; longPressed = false; charge = 0;
    pushBalls(6 + Math.floor(Math.random() * 5), e.clientX, e.clientY, 3.6);
    clearTimeout(pressTimer);
    pressTimer = setTimeout(function () { longPressed = true; }, 500);
  }
  function onUp(e) {
    if (motionBlocked()) { pressing = false; longPressed = false; charge = 0; clearTimeout(pressTimer); return; }
    if (!state.bubble || !pressing) return;
    pressing = false;
    clearTimeout(pressTimer);
    if (longPressed) {
      pushBalls(22 + Math.floor(charge / 2), e.clientX, e.clientY, 7.5 + charge * 0.03);
      longPressed = false; charge = 0;
    }
  }


  /* ---------- 雪花 / 萤火虫 / 雨滴 / 气泡上升 / 枫叶飘落（常驻氛围类） ---------- */
  function ambientTarget(on, mobile, desktop) { return on ? (isMobile() ? mobile : desktop) : 0; }
  function seedAmbient() {
    if (motionBlocked()) { petals = []; flakes = []; flies = []; drops = []; rises = []; fallLeaves = []; return; }
    seedPetals();
    var i, target;
    target = ambientTarget(eff('snow'), 45, 90);
    while (flakes.length < target) flakes.push({ x: Math.random() * W, y: Math.random() * H, r: 1 + Math.random() * 2.6, vy: 0.4 + Math.random() * 0.9, sway: Math.random() * 6.28, a: 0.5 + Math.random() * 0.5 });
    flakes.length = target;
    target = ambientTarget(state.firefly, 16, 32);
    while (flies.length < target) flies.push({ x: Math.random() * W, y: Math.random() * H, vx: (Math.random() - 0.5) * 0.35, vy: (Math.random() - 0.5) * 0.3, r: 1.4 + Math.random() * 1.8, ph: Math.random() * 6.28 });
    flies.length = target;
    target = ambientTarget(state.rain, 55, 110);
    while (drops.length < target) drops.push({ x: Math.random() * (W + 60), y: Math.random() * H, v: 9 + Math.random() * 6, len: 10 + Math.random() * 10 });
    drops.length = target;
    target = ambientTarget(eff('rise'), 14, 28);
    while (rises.length < target) rises.push(newRise(true));
    rises.length = target;
    target = ambientTarget(eff('mapleFall'), 14, 28);
    while (fallLeaves.length < target) fallLeaves.push(newFallLeaf(true));
    fallLeaves.length = target;
  }
  function newRise(anywhere) {
    return { x: Math.random() * W, y: anywhere ? Math.random() * H : H + 16, r: 3 + Math.random() * 9,
      vy: 0.35 + Math.random() * 0.7, sway: Math.random() * 6.28 };
  }
  function newFallLeaf(anywhere) {
    return { x: Math.random() * W, y: anywhere ? Math.random() * H : -20, s: 7 + Math.random() * 7,
      vy: 0.6 + Math.random() * 0.8, sway: Math.random() * 6.28, rot: Math.random() * 6.28,
      vr: (Math.random() - 0.5) * 0.04, life: 9999, maxLife: 9999,
      color: LEAF_COLORS[Math.floor(Math.random() * LEAF_COLORS.length)] };
  }
  function stepSnow() {
    ctx.fillStyle = isDark() ? '#ffffff' : '#8fb0cc';
    for (var i = 0; i < flakes.length; i++) {
      var f = flakes[i];
      f.sway += 0.012 * dt; f.x += Math.sin(f.sway) * 0.6 * dt; f.y += f.vy * dt;
      if (f.y > H + 6) { f.y = -6; f.x = Math.random() * W; }
      ctx.globalAlpha = f.a * (isDark() ? 0.95 : 0.95);
      ctx.beginPath(); ctx.arc(f.x, f.y, f.r, 0, 6.283); ctx.fill();
    }
    ctx.globalAlpha = 1;
  }
  function stepFlies() {
    var dark = isDark(), now = Date.now() / 700;
    for (var i = 0; i < flies.length; i++) {
      var f = flies[i];
      f.x += (f.vx + Math.sin(now + f.ph) * 0.25) * dt;
      f.y += (f.vy + Math.cos(now * 0.8 + f.ph) * 0.2) * dt;
      if (f.x < -10) f.x = W + 10; if (f.x > W + 10) f.x = -10;
      if (f.y < -10) f.y = H + 10; if (f.y > H + 10) f.y = -10;
      var glow = 0.35 + 0.65 * Math.abs(Math.sin(now + f.ph));
      ctx.globalAlpha = glow * (dark ? 0.95 : 0.65);
      ctx.fillStyle = dark ? '#ffe9a3' : '#c98a1b';
      ctx.shadowColor = '#ffdf80'; ctx.shadowBlur = dark ? 12 : 7;
      ctx.beginPath(); ctx.arc(f.x, f.y, f.r, 0, 6.283); ctx.fill();
    }
    ctx.shadowBlur = 0; ctx.globalAlpha = 1;
  }
  function stepRain() {
    ctx.strokeStyle = isDark() ? 'rgba(170,200,230,.5)' : 'rgba(90,130,170,.45)';
    ctx.lineWidth = 1.1; ctx.beginPath();
    for (var i = 0; i < drops.length; i++) {
      var d = drops[i];
      d.y += d.v * dt; d.x -= d.v * 0.18 * dt;
      if (d.y > H + 20) { d.y = -20; d.x = Math.random() * (W + 80); }
      ctx.moveTo(d.x, d.y); ctx.lineTo(d.x - d.len * 0.18, d.y + d.len);
    }
    ctx.stroke();
  }
  function stepRise() {
    for (var i = 0; i < rises.length; i++) {
      var b = rises[i];
      b.sway += 0.02 * dt; b.x += Math.sin(b.sway) * 0.5 * dt; b.y -= b.vy * dt;
      if (b.y < -18) rises[i] = b = newRise(false);
      ctx.globalAlpha = 0.5;
      ctx.strokeStyle = isDark() ? 'rgba(160,220,255,.8)' : 'rgba(70,150,200,.65)';
      ctx.lineWidth = 1.2;
      ctx.beginPath(); ctx.arc(b.x, b.y, b.r, 0, 6.283); ctx.stroke();
      ctx.globalAlpha = 0.7; ctx.fillStyle = '#ffffff';
      ctx.beginPath(); ctx.arc(b.x - b.r * 0.35, b.y - b.r * 0.35, Math.max(1, b.r * 0.22), 0, 6.283); ctx.fill();
    }
    ctx.globalAlpha = 1;
  }
  function stepFallLeaves() {
    for (var i = 0; i < fallLeaves.length; i++) {
      var l = fallLeaves[i];
      l.sway += 0.015 * dt; l.x += (Math.sin(l.sway) * 1 + 0.3) * dt; l.y += l.vy * dt; l.rot += l.vr * dt;
      if (l.y > H + 26 || l.x > W + 26) fallLeaves[i] = l = newFallLeaf(false);
      drawLeaf(l);
    }
  }

  /* ---------- 点击爱心 / 星光拖尾 ---------- */
  var HEART_COLORS = ['#f43f5e', '#ec4899', '#fb7185', '#e11d48'];
  function spawnHearts(x, y) {
    for (var i = 0; i < 4; i++) {
      if (hearts.length > 48) return;
      hearts.push({ x: x + (Math.random() - 0.5) * 26, y: y - Math.random() * 8,
        vy: 0.9 + Math.random() * 0.9, sway: Math.random() * 6.28, s: 5 + Math.random() * 6,
        life: 55 + Math.random() * 30, maxLife: 85,
        color: HEART_COLORS[Math.floor(Math.random() * HEART_COLORS.length)] });
    }
  }
  function stepHearts() {
    for (var i = hearts.length - 1; i >= 0; i--) {
      var h = hearts[i];
      h.sway += 0.06 * dt; h.x += Math.sin(h.sway) * 0.7 * dt; h.y -= h.vy * dt; h.life -= dt;
      if (h.life <= 0) { hearts.splice(i, 1); continue; }
      var s = h.s;
      ctx.save(); ctx.translate(h.x, h.y);
      ctx.globalAlpha = Math.min(1, h.life / 30) * 0.92;
      ctx.fillStyle = h.color; ctx.beginPath();
      ctx.moveTo(0, s * 0.85);
      ctx.bezierCurveTo(-s * 1.25, -s * 0.1, -s * 0.62, -s * 1.05, 0, -s * 0.38);
      ctx.bezierCurveTo(s * 0.62, -s * 1.05, s * 1.25, -s * 0.1, 0, s * 0.85);
      ctx.fill(); ctx.restore();
    }
    ctx.globalAlpha = 1;
  }
  var lastSpark = { x: -99, y: -99 };
  function spawnSpark(x, y) {
    if (sparks.length > (isMobile() ? 60 : 120)) return;
    sparks.push({ x: x + (Math.random() - 0.5) * 10, y: y + (Math.random() - 0.5) * 10,
      vy: 0.25 + Math.random() * 0.5, s: 2.5 + Math.random() * 4, rot: Math.random() * 6.28,
      life: 34 + Math.random() * 22, maxLife: 56 });
  }
  function stepSparks() {
    for (var i = sparks.length - 1; i >= 0; i--) {
      var s = sparks[i];
      s.y += s.vy * dt; s.rot += 0.05 * dt; s.life -= dt;
      if (s.life <= 0) { sparks.splice(i, 1); continue; }
      ctx.save(); ctx.translate(s.x, s.y); ctx.rotate(s.rot);
      ctx.globalAlpha = Math.min(1, s.life / 26) * 0.95;
      ctx.fillStyle = '#f6c453'; ctx.beginPath();
      for (var j = 0; j < 8; j++) {
        var ang = j * Math.PI / 4, r = j % 2 === 0 ? s.s : s.s * 0.34;
        var px = Math.cos(ang) * r, py = Math.sin(ang) * r;
        if (j === 0) ctx.moveTo(px, py); else ctx.lineTo(px, py);
      }
      ctx.closePath(); ctx.fill(); ctx.restore();
    }
    ctx.globalAlpha = 1;
  }

  /* ---------- 生日五彩纸屑 ---------- */
  var CONFETTI_COLORS = ['#f43f5e', '#f59e0b', '#10b981', '#3b82f6', '#a855f7', '#ec4899', '#facc15'];
  function burstConfetti() {
    if (!state.confetti || motionBlocked()) return;
    ensureCanvas();
    var count = isMobile() ? 90 : 160;
    for (var i = 0; i < count; i++) {
      var side = i % 2 === 0;
      confettiPieces.push({
        x: side ? W * 0.08 : W * 0.92, y: H * 0.92,
        vx: (side ? 1 : -1) * (3 + Math.random() * 6), vy: -(8 + Math.random() * 7),
        w: 5 + Math.random() * 6, h: 3 + Math.random() * 5,
        rot: Math.random() * 6.28, vr: (Math.random() - 0.5) * 0.35,
        life: 150 + Math.random() * 80,
        color: CONFETTI_COLORS[Math.floor(Math.random() * CONFETTI_COLORS.length)]
      });
    }
    kick();
  }
  function stepConfetti() {
    for (var i = confettiPieces.length - 1; i >= 0; i--) {
      var c = confettiPieces[i];
      c.vy += 0.22 * dt; c.vx *= Math.pow(0.985, dt); c.vy *= Math.pow(0.99, dt);
      c.x += (c.vx + Math.sin(c.life * 0.15) * 0.8) * dt; c.y += c.vy * dt; c.rot += c.vr * dt; c.life -= dt;
      if (c.life <= 0 || c.y > H + 24) { confettiPieces.splice(i, 1); continue; }
      ctx.save(); ctx.translate(c.x, c.y); ctx.rotate(c.rot);
      ctx.globalAlpha = Math.min(1, c.life / 40);
      ctx.fillStyle = c.color;
      ctx.fillRect(-c.w / 2, -c.h / 2, c.w, c.h);
      ctx.restore();
    }
    ctx.globalAlpha = 1;
  }

  /* ---------- 主循环 ---------- */
  function frame(now) {
    raf = 0;
    if (!anyOn() || document.hidden) { lastDraw = 0; return; }
    /* 节流到约 30fps 绘制（留 3ms 容差防 60Hz 抖动掉到 20fps）；
       步进倍数 dt 按实际帧间隔算并封顶 3，速度不变、卡顿时不雪崩跳步 */
    if (lastDraw && now - lastDraw < 30) { raf = requestAnimationFrame(frame); return; }
    dt = lastDraw ? Math.min((now - lastDraw) / 16.667, 3) : 1;
    lastDraw = now;
    ctx.clearRect(0, 0, W, H);
    if (eff('sakura')) stepPetals();
    if (eff('snow')) stepSnow();
    if (eff('rise')) stepRise();
    if (eff('mapleFall')) stepFallLeaves();
    if (state.rain) stepRain();
    if (state.firefly) stepFlies();
    if (state.maple) stepLeaves();
    if (state.sparkle) stepSparks();
    if (state.heart) stepHearts();
    if (state.bubble) {
      if (longPressed) charge = Math.min(charge + 0.6 * dt, 60);
      stepBalls();
    }
    if (confettiPieces.length) stepConfetti();
    raf = requestAnimationFrame(frame);
  }
  function kick() {
    if (!anyOn()) {
      if (raf) cancelAnimationFrame(raf);
      raf = 0; lastDraw = 0;
      if (ctx) ctx.clearRect(0, 0, W, H);
      petals = []; leaves = []; balls = []; flakes = []; flies = []; hearts = [];
      sparks = []; drops = []; rises = []; fallLeaves = []; confettiPieces = [];
      return;
    }
    ensureCanvas();
    seedAmbient();
    if (!raf && !document.hidden) raf = requestAnimationFrame(frame);
  }

  /* resize 用 rAF 合并：拖窗口/旋转屏幕时一帧最多重设一次 canvas + 播种 */
  window.addEventListener('resize', function () {
    if (!canvas || resizeRaf) return;
    resizeRaf = requestAnimationFrame(function () { resizeRaf = 0; resize(); });
  });
  document.addEventListener('visibilitychange', function () {
    if (document.hidden) {
      if (raf) cancelAnimationFrame(raf);
      raf = 0; lastDraw = 0;
    } else kick();
  });
  document.addEventListener('mousemove', onMove, { passive: true });
  document.addEventListener('touchmove', onTouchMove, { passive: true });
  document.addEventListener('mousedown', onDown, { passive: true });
  document.addEventListener('mouseup', onUp, { passive: true });
  /* 动效开关动态变化：系统减少动态切换 / data-motion 改动时立即停或恢复 */
  if (reducedMq) {
    if (reducedMq.addEventListener) reducedMq.addEventListener('change', kick);
    else if (reducedMq.addListener) reducedMq.addListener(kick);
  }
  if (window.MutationObserver) {
    new MutationObserver(kick).observe(document.documentElement,
      { attributes: true, attributeFilter: ['data-motion'] });
  }

  function boot() { kick(); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
  else boot();

  /* 外观面板调用 */
  window.dsjieFx = {
    get: function () {
      var out = {};
      KEYS.forEach(function (k) { out[k] = state[k]; });
      return out;
    },
    set: function (name, on) {
      if (!(name in state)) return;
      state[name] = !!on;
      save();
      if (!on) {
        if (name === 'maple') leaves = [];
        if (name === 'bubble') balls = [];
        if (name === 'heart') hearts = [];
        if (name === 'sparkle') sparks = [];
        if (name === 'confetti') confettiPieces = [];
      }
      /* 飘落类与季节自动切换后重新播种（seedAmbient 按 eff 增减） */
      if (canvas) seedAmbient();
      kick();
    },
    confetti: burstConfetti,
    reset: function () {
      state = {};
      KEYS.forEach(function (k) { state[k] = DEFAULTS[k]; });
      try { localStorage.removeItem(KEY); } catch (e) {}
      petals = []; leaves = []; balls = []; flakes = []; flies = []; hearts = [];
      sparks = []; drops = []; rises = []; fallLeaves = []; confettiPieces = [];
      if (canvas) seedAmbient();
      kick();
    }
  };
})();
