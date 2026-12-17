/* 节日主题：装修中心开关（site.festival_theme）打开时，按日期自动给站点换节日配色 + 横幅。
   节日：春节（除夕~正月初七）、中秋（农历八月十四~十六）、国庆（10.1~10.7）、
        圣诞（12.24~12.26）、元旦（12.31~1.2）。日期按北京时间算，农历用 Intl 中国历。
   访客点横幅上的 × 可关掉本次节日（记在本机，下个节日还会出现）。
   配色与装饰样式在 assets/css/components.css 末尾（html[data-festival=...]）。 */
(function () {
  'use strict';

  var config = window.FESTIVAL_CONFIG || {};
  var GREETINGS = {
    spring: '春节快乐，万事如意',
    midautumn: '中秋快乐，阖家团圆',
    national: '国庆快乐',
    christmas: '圣诞快乐',
    newyear: '元旦快乐，新年好'
  };
  var bar = null;
  var forced = null; // 装修中心预览时强制某个节日（不保存）

  function shanghaiToday() {
    try {
      var parts = new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Asia/Shanghai', year: 'numeric', month: '2-digit', day: '2-digit'
      }).formatToParts(new Date());
      var map = {};
      parts.forEach(function (p) { map[p.type] = p.value; });
      return [Number(map.year), Number(map.month), Number(map.day)];
    } catch (e) {
      var now = new Date();
      return [now.getFullYear(), now.getMonth() + 1, now.getDate()];
    }
  }

  /* 某公历日的农历月/日；闰月返回 null（春节、中秋都不在闰月） */
  function lunarOf(year, month, day) {
    try {
      var parts = new Intl.DateTimeFormat('en-u-ca-chinese', {
        timeZone: 'UTC', month: 'numeric', day: 'numeric'
      }).formatToParts(new Date(Date.UTC(year, month - 1, day, 12)));
      var map = {};
      parts.forEach(function (p) { map[p.type] = p.value; });
      if (/bis/i.test(map.month || '')) return null;
      return [parseInt(map.month, 10), parseInt(map.day, 10)];
    } catch (e) { return null; }
  }

  function shiftDay(today, offset) {
    var d = new Date(Date.UTC(today[0], today[1] - 1, today[2] + offset));
    return [d.getUTCFullYear(), d.getUTCMonth() + 1, d.getUTCDate()];
  }

  /* 今天落在哪个节日窗口里；没有返回 ''。春节/中秋按农历窗口扫前后几天判定。 */
  function festivalToday() {
    var today = shanghaiToday();
    var m = today[1], d = today[2];
    var i, t, lunar;
    // 春节：除夕（农历正月初一前一天）到正月初七
    for (i = -6; i <= 1; i++) {
      t = shiftDay(today, i);
      lunar = lunarOf(t[0], t[1], t[2]);
      if (lunar && lunar[0] === 1 && lunar[1] === 1) return 'spring';
    }
    // 中秋：农历八月十四到十六
    lunar = lunarOf(today[0], today[1], today[2]);
    if (lunar && lunar[0] === 8 && lunar[1] >= 14 && lunar[1] <= 16) return 'midautumn';
    if (m === 10 && d >= 1 && d <= 7) return 'national';
    if (m === 12 && d >= 24 && d <= 26) return 'christmas';
    if ((m === 12 && d === 31) || (m === 1 && d <= 2)) return 'newyear';
    return '';
  }

  function offKey(key) {
    return 'dsjie_festival_off_' + key + '_' + shanghaiToday()[0];
  }

  function visitorOff(key) {
    try { return localStorage.getItem(offKey(key)) === '1'; } catch (e) { return false; }
  }

  function removeBar() {
    if (bar) { bar.remove(); bar = null; }
  }

  function apply(key) {
    var html = document.documentElement;
    removeBar();
    if (!key) { html.removeAttribute('data-festival'); return; }
    html.setAttribute('data-festival', key);
    bar = document.createElement('div');
    bar.className = 'festival-bar';
    bar.setAttribute('role', 'status');
    var text = document.createElement('span');
    text.textContent = GREETINGS[key] || '';
    var x = document.createElement('button');
    x.type = 'button';
    x.className = 'festival-x';
    x.setAttribute('aria-label', '关闭节日装饰');
    x.textContent = '×';
    x.addEventListener('click', function () {
      try { localStorage.setItem(offKey(key), '1'); } catch (e) {}
      apply('');
    });
    bar.appendChild(text);
    bar.appendChild(x);
    document.body.appendChild(bar);
  }

  function refresh() {
    if (forced !== null) { apply(forced); return; }
    if (!config.enabled) { apply(''); return; }
    var key = festivalToday();
    if (key && visitorOff(key)) key = '';
    apply(key);
  }

  /* 装修中心预览联动：enabled=开关状态，forceKey=强制预览的节日（'' 表示不强制） */
  window.__dsjieFestival = function (enabled, forceKey) {
    config.enabled = !!enabled;
    forced = forceKey ? String(forceKey) : null;
    refresh();
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', refresh);
  } else {
    refresh();
  }
})();
