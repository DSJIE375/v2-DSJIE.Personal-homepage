(function () {
  'use strict';

  var config = window.BIRTHDAY_CONFIG || {};
  if (!config.enabled || !config.date) return;

  var zone = 'Asia/Shanghai';
  var dateParts = String(config.date).split('-');
  var month = Number(dateParts.length === 3 ? dateParts[1] : dateParts[0]);
  var day = Number(dateParts.length === 3 ? dateParts[2] : dateParts[1]);
  if (!month || !day || month > 12 || day > 31) return;

  function partsMap(formatter, date) {
    var parts = formatter.formatToParts(date);
    var result = {};
    for (var i = 0; i < parts.length; i++) result[parts[i].type] = parts[i].value;
    return result;
  }

  function shanghaiToday() {
    var parts = partsMap(new Intl.DateTimeFormat('en-CA', {
      timeZone: zone,
      year: 'numeric',
      month: '2-digit',
      day: '2-digit'
    }), new Date());
    return [Number(parts.year), Number(parts.month), Number(parts.day)];
  }

  function dayNumber(year, monthNumber, dayNumberValue) {
    return Math.floor(Date.UTC(year, monthNumber - 1, dayNumberValue) / 86400000);
  }

  function nextSolarBirthday(today) {
    var year = today[0];
    var targetDay = day;
    if (month === 2 && day === 29 && new Date(Date.UTC(year, 1, 29)).getUTCMonth() !== 1) {
      targetDay = 28;
    }

    var target = [year, month, targetDay];
    if (dayNumber(target[0], target[1], target[2]) < dayNumber(today[0], today[1], today[2])) {
      year++;
      targetDay = month === 2 && day === 29 && new Date(Date.UTC(year, 1, 29)).getUTCMonth() !== 1 ? 28 : day;
      target = [year, month, targetDay];
    }
    return target;
  }

  function nextLunarBirthday(today) {
    var formatter = new Intl.DateTimeFormat('en-u-ca-chinese', {
      timeZone: zone,
      month: 'numeric',
      day: 'numeric'
    });
    var start = dayNumber(today[0], today[1], today[2]);
    for (var offset = 0; offset <= 370; offset++) {
      var date = new Date((start + offset) * 86400000 + 12 * 3600000);
      var parts = partsMap(formatter, date);
      if (/bis/i.test(parts.month || '')) continue;
      if (parseInt(parts.month, 10) === month && parseInt(parts.day, 10) === day) {
        return [date.getUTCFullYear(), date.getUTCMonth() + 1, date.getUTCDate()];
      }
    }
    return null;
  }

  function closeDialog(dialog) {
    dialog.remove();
  }

  function showBirthdayDialog() {
    var siteName = String(window.__SITE_NAME || '').trim() || '\u4f60';
    var overlay = document.createElement('div');
    overlay.className = 'birthday-overlay';
    overlay.setAttribute('role', 'presentation');
    var dialog = document.createElement('section');
    dialog.className = 'birthday-dialog';
    dialog.setAttribute('role', 'dialog');
    dialog.setAttribute('aria-modal', 'true');
    dialog.setAttribute('aria-labelledby', 'birthdayTitle');
    var kicker = document.createElement('p');
    kicker.className = 'birthday-kicker';
    kicker.textContent = '\u53ea\u5728\u4eca\u5929\u51fa\u73b0  /  BIRTHDAY EASTER EGG';
    var gift = document.createElement('div');
    gift.className = 'birthday-gift';
    gift.setAttribute('aria-hidden', 'true');
    gift.innerHTML = '<span class="birthday-gift-bow"></span><span class="birthday-gift-lid"></span><span class="birthday-gift-box"></span>';
    var title = document.createElement('h2');
    title.id = 'birthdayTitle';
    title.textContent = '\u4eca\u5929\uff0c' + siteName + '\u662f\u4e3b\u89d2';
    var message = document.createElement('p');
    message.className = 'birthday-message';
    message.textContent = '\u6211\u5728\u4e3b\u9875\u91cc\u85cf\u4e86\u4e00\u4efd\u5c0f\u793c\u7269\u3002\u62c6\u5f00\u770b\u770b\uff1f';
    var reveal = document.createElement('button');
    reveal.type = 'button';
    reveal.className = 'birthday-reveal';
    reveal.textContent = '\u62c6\u5f00\u4eca\u5929\u7684\u5f69\u86cb';
    var opened = false;
    reveal.addEventListener('click', function () {
      if (opened) { closeDialog(overlay); return; }
      opened = true;
      dialog.classList.add('is-open');
      gift.classList.add('is-cake');
      gift.innerHTML = '<svg class="birthday-cake-art" viewBox="0 0 220 160" aria-hidden="true"><defs><linearGradient id="birthdayCakeBody" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#f0d8ad"/><stop offset="1" stop-color="#c89d60"/></linearGradient></defs><ellipse cx="110" cy="145" rx="76" ry="9" fill="var(--tint)" stroke="var(--border)" stroke-width="1.5"/><path d="M52 82v48c0 9 26 16 58 16s58-7 58-16V82" fill="url(#birthdayCakeBody)" stroke="var(--t1)" stroke-width="2"/><ellipse cx="110" cy="82" rx="58" ry="17" fill="#fff4df" stroke="var(--t1)" stroke-width="2"/><path d="M53 84c9 5 17 5 25 0 7-4 13-1 14 5l1 7c1 6-7 8-9 2l-2-8c-5 5-11 6-17 3-5-2-9-5-12-9zM167 84c-8 5-16 5-24 0-7-4-13-1-14 5l-1 7c-1 6 7 8 9 2l2-8c5 5 11 6 17 3 5-2 9-5 11-9z" fill="#fff4df" stroke="var(--t1)" stroke-width="1.4"/><path d="M72 59v25c0 7 17 13 38 13s38-6 38-13V59" fill="url(#birthdayCakeBody)" stroke="var(--t1)" stroke-width="2"/><ellipse cx="110" cy="59" rx="38" ry="12" fill="#fffaf0" stroke="var(--t1)" stroke-width="2"/><path d="M73 61c7 4 12 4 17 0 5-3 9-1 10 4l1 5c1 5-6 6-7 1l-1-5c-4 4-8 4-12 2-3-1-6-3-8-7zM147 61c-7 4-12 4-17 0-5-3-9-1-10 4l-1 5c-1 5 6 6 7 1l1-5c4 4 8 4 12 2 3-1 6-3 8-7z" fill="#fffaf0" stroke="var(--t1)" stroke-width="1.2"/><g stroke="var(--t1)" stroke-width="1.4"><rect x="91" y="34" width="7" height="25" rx="3" fill="#f7eee0"/><rect x="107" y="29" width="7" height="30" rx="3" fill="#e6c58e"/><rect x="123" y="34" width="7" height="25" rx="3" fill="#f7eee0"/></g><g fill="#c67a59"><circle cx="80" cy="83" r="3"/><circle cx="140" cy="82" r="3"/><circle cx="99" cy="87" r="2.5"/><circle cx="121" cy="87" r="2.5"/></g><g fill="#d99b42"><path d="M94 31c-7-8 5-10 2-18 10 8 6 13 2 18z"/><path d="M110 26c-7-8 5-10 2-18 10 8 6 13 2 18z"/><path d="M126 31c-7-8 5-10 2-18 10 8 6 13 2 18z"/></g><g fill="#fff3c4"><circle cx="96" cy="24" r="2"/><circle cx="112" cy="19" r="2"/><circle cx="128" cy="24" r="2"/></g></svg>';
      title.textContent = '\u795d' + siteName + '\u751f\u65e5\u5feb\u4e50\uff01';
      message.textContent = String(config.message || '\u613f\u65b0\u7684\u4e00\u5c81\uff0c\u6240\u60f3\u7686\u5982\u613f\uff0c\u65e5\u5b50\u95ea\u95ea\u53d1\u5149\u3002');
      reveal.textContent = '\u6536\u4e0b\u8fd9\u4efd\u795d\u798f';
      var burst = document.createElement('div');
      burst.className = 'birthday-burst';
      burst.setAttribute('aria-hidden', 'true');
      for (var i = 0; i < 12; i++) {
        var spark = document.createElement('i');
        spark.textContent = i % 2 ? '\u2726' : '\u00b7';
        spark.style.setProperty('--spark-index', i);
        burst.appendChild(spark);
      }
      dialog.appendChild(burst);
    });
    dialog.appendChild(kicker);
    dialog.appendChild(gift);
    dialog.appendChild(title);
    dialog.appendChild(message);
    dialog.appendChild(reveal);
    overlay.appendChild(dialog);
    document.body.appendChild(overlay);
    reveal.focus();
  }

  var countdownDays = null;

  function buildCountdownCard(days) {
    var card = document.createElement('div');
    card.className = 'birthday-countdown';
    card.setAttribute('role', 'status');
    var icon = document.createElement('span');
    icon.className = 'birthday-countdown-icon';
    icon.setAttribute('aria-hidden', 'true');
    icon.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 11.5c0-1.8 2.7-3 6-3s6 1.2 6 3v1H6z" fill="var(--tint)" stroke="var(--t1)" stroke-width="1.2"/><path d="M5.5 12.5h13v5.8c0 1-.7 1.7-1.7 1.7H7.2c-.9 0-1.7-.7-1.7-1.7z" fill="var(--btnbg)" stroke="var(--t1)" stroke-width="1.2"/><path d="M3 20.5h18" stroke="var(--t1)" stroke-width="1.4" stroke-linecap="round"/><path d="M8 8V5m4 3V4m4 4V5" stroke="var(--t1)" stroke-width="1.3" stroke-linecap="round"/><path d="M7.2 5c-.6-.8 1.1-1.3.8-2.2 1.2 1 .8 1.7.3 2.2zm4 0c-.6-.8 1.1-1.3.8-2.2 1.2 1 .8 1.7.3 2.2zm4 0c-.6-.8 1.1-1.3.8-2.2 1.2 1 .8 1.7.3 2.2z" fill="#d99b42"/><circle cx="8" cy="14.6" r=".7" fill="var(--btntx)"/><circle cx="12" cy="16.4" r=".7" fill="var(--btntx)"/><circle cx="16" cy="14.6" r=".7" fill="var(--btntx)"/></svg>';
    var text = document.createElement('span');
    text.textContent = days === 0
      ? '\u751f\u65e5\u5c31\u5728\u4eca\u5929\uff01'
      : '\u751f\u65e5\u5012\u8ba1\u65f6  /  ' + days + ' \u5929';
    card.appendChild(icon);
    card.appendChild(text);
    return card;
  }

  /* 倒计时卡片挂在「最近在做」下面：切板块会重建 DOM，卡片跟着被删掉。
     v186：每次 DOM 变化后自动补回来，刷新感消失 —— 手机上换板块再回关于也在。 */
  var hadAnchors = document.querySelectorAll('.hnow').length > 0;
  function ensureCountdown() {
    if (countdownDays === null) return;
    var anchors = document.querySelectorAll('.hnow');
    if (!anchors.length) {
      /* 当前板块没有「最近在做」：不挂浮动卡片；整站本来就没这个位置时
         挂到侧栏口号下方（桌面侧栏 / 手机关于页 hero 都可见），不再挂 body 被窗口盖住 */
      if (!hadAnchors) {
        var side = document.querySelector('.side');
        var stray = document.querySelector('body > .birthday-countdown');
        if (stray && stray.parentNode) stray.parentNode.removeChild(stray);
        if (side && !side.querySelector('.birthday-countdown')) {
          var slogan = side.querySelector('.dslogan');
          if (slogan) slogan.insertAdjacentElement('afterend', buildCountdownCard(countdownDays));
          else side.appendChild(buildCountdownCard(countdownDays));
        } else if (!side && !document.querySelector('.birthday-countdown')) {
          document.body.appendChild(buildCountdownCard(countdownDays));
        }
      }
      return;
    }
    var alive = 0;
    for (var i = 0; i < anchors.length; i++) {
      var next = anchors[i].nextElementSibling;
      if (next && next.classList.contains('birthday-countdown')) alive++;
    }
    if (alive >= anchors.length) return;
    var old = document.querySelectorAll('.birthday-countdown');
    for (var k = 0; k < old.length; k++) if (old[k].parentNode) old[k].parentNode.removeChild(old[k]);
    for (var j = 0; j < anchors.length; j++) {
      anchors[j].insertAdjacentElement('afterend', buildCountdownCard(countdownDays));
    }
  }

  var ensureTimer = null;
  function scheduleEnsure() {
    if (ensureTimer) return;
    ensureTimer = setTimeout(function () {
      ensureTimer = null;
      ensureCountdown();
    }, 60);
  }

  function boot() {
    var today = shanghaiToday();
    var target = config.calendar === 'lunar' ? nextLunarBirthday(today) : nextSolarBirthday(today);
    if (!target) return;

    var remaining = dayNumber(target[0], target[1], target[2]) - dayNumber(today[0], today[1], today[2]);
    if (remaining === 0) {
      countdownDays = 0;
      showBirthdayDialog();
      ensureCountdown();
    } else {
      countdownDays = remaining;
      ensureCountdown();
    }
    if (window.MutationObserver) {
      new MutationObserver(function () { scheduleEnsure(); })
        .observe(document.body, { childList: true, subtree: true });
    }
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
  else boot();
})();
