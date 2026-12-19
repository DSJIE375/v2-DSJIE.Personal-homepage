(function () {
  'use strict';

  var config = window.BIRTHDAY_CONFIG || {};
  var birthdayOn = !!(config.enabled && config.date);

  var zone = 'Asia/Shanghai';
  var dateParts = String(config.date).split('-');
  var month = Number(dateParts.length === 3 ? dateParts[1] : dateParts[0]);
  var day = Number(dateParts.length === 3 ? dateParts[2] : dateParts[1]);
  if (!month || !day || month > 12 || day > 31) { birthdayOn = false; month = 6; day = 15; }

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

  /* 生肖小动物（简笔 SVG，描边跟随主题色） */
  var ZODIAC = [
    { name: '鼠', svg: '<path d="M15 50q-11 3-9-9" fill="none" stroke="#b8b0a6" stroke-width="3"/><circle cx="17" cy="13" r="8" fill="#c9c2b8"/><circle cx="43" cy="13" r="8" fill="#c9c2b8"/><circle cx="17" cy="13" r="4" fill="#f2c4ce" stroke="none"/><circle cx="43" cy="13" r="4" fill="#f2c4ce" stroke="none"/><ellipse cx="30" cy="46" rx="15" ry="11" fill="#c9c2b8"/><ellipse cx="30" cy="27" rx="16" ry="14" fill="#d8d2c8"/><circle cx="24" cy="25" r="1.9" fill="var(--t1)" stroke="none"/><circle cx="36" cy="25" r="1.9" fill="var(--t1)" stroke="none"/><circle cx="18" cy="31" r="3" fill="#f2a9be" stroke="none" opacity=".65"/><circle cx="42" cy="31" r="3" fill="#f2a9be" stroke="none" opacity=".65"/><ellipse cx="30" cy="34" rx="7" ry="5" fill="#fff4df"/><circle cx="30" cy="32" r="2" fill="#e58aa5" stroke="none"/><path d="M14 33l-7-2M14 36l-7 1M46 33l7-2M46 36l7 1" fill="none" stroke-width="1.2"/><ellipse cx="20" cy="56" rx="5" ry="3" fill="#f2c4ce"/><ellipse cx="40" cy="56" rx="5" ry="3" fill="#f2c4ce"/>' },
    { name: '牛', svg: '<path d="M16 17q-9-3-8-12M44 17q9-3 8-12" fill="none" stroke="#e6c58e" stroke-width="4"/><ellipse cx="12" cy="25" rx="6" ry="4" fill="#d9b48c" transform="rotate(-25 12 25)"/><ellipse cx="48" cy="25" rx="6" ry="4" fill="#d9b48c" transform="rotate(25 48 25)"/><ellipse cx="30" cy="46" rx="16" ry="11" fill="#d9b48c"/><circle cx="30" cy="26" r="15" fill="#e3c096"/><path d="M24 13q3-4 6 0q3-4 6 0" fill="none" stroke="#b07a4a" stroke-width="2.4"/><circle cx="24" cy="25" r="1.9" fill="var(--t1)" stroke="none"/><circle cx="36" cy="25" r="1.9" fill="var(--t1)" stroke="none"/><ellipse cx="30" cy="35" rx="10" ry="7" fill="#f7e3c8"/><circle cx="26" cy="35" r="1.6" fill="var(--t1)" stroke="none"/><circle cx="34" cy="35" r="1.6" fill="var(--t1)" stroke="none"/><path d="M25 42q5 5 10 0" fill="none" stroke="#d99b42" stroke-width="2"/>' },
    { name: '虎', svg: '<circle cx="17" cy="14" r="6.5" fill="#eda94f"/><circle cx="43" cy="14" r="6.5" fill="#eda94f"/><circle cx="17" cy="14" r="3" fill="#f2c4ce" stroke="none"/><circle cx="43" cy="14" r="3" fill="#f2c4ce" stroke="none"/><ellipse cx="30" cy="46" rx="16" ry="11" fill="#eda94f"/><circle cx="30" cy="26" r="15" fill="#f2b25c"/><path d="M30 12v6M23 13l2 5M37 13l-2 5M15 26h6M39 26h6" fill="none" stroke="#8a5a3b" stroke-width="2"/><circle cx="24" cy="25" r="1.9" fill="var(--t1)" stroke="none"/><circle cx="36" cy="25" r="1.9" fill="var(--t1)" stroke="none"/><circle cx="18" cy="31" r="3" fill="#f2a9be" stroke="none" opacity=".65"/><circle cx="42" cy="31" r="3" fill="#f2a9be" stroke="none" opacity=".65"/><ellipse cx="30" cy="34" rx="8" ry="6" fill="#fff4df"/><path d="M27 32h6l-3 3.4z" fill="#e58aa5"/><path d="M17 42q4 2 4 6M43 42q-4 2-4 6" fill="none" stroke="#8a5a3b" stroke-width="2"/>' },
    { name: '兔', svg: '<ellipse cx="21" cy="12" rx="5.5" ry="12" fill="#fff8ee" transform="rotate(-9 21 12)"/><ellipse cx="39" cy="12" rx="5.5" ry="12" fill="#fff8ee" transform="rotate(9 39 12)"/><ellipse cx="21" cy="13" rx="2.6" ry="8" fill="#f2c4ce" stroke="none" transform="rotate(-9 21 13)"/><ellipse cx="39" cy="13" rx="2.6" ry="8" fill="#f2c4ce" stroke="none" transform="rotate(9 39 13)"/><ellipse cx="30" cy="47" rx="15" ry="10" fill="#fff8ee"/><circle cx="30" cy="29" r="14" fill="#fffdf6"/><circle cx="24" cy="28" r="1.9" fill="var(--t1)" stroke="none"/><circle cx="36" cy="28" r="1.9" fill="var(--t1)" stroke="none"/><circle cx="18" cy="34" r="3" fill="#f2a9be" stroke="none" opacity=".65"/><circle cx="42" cy="34" r="3" fill="#f2a9be" stroke="none" opacity=".65"/><path d="M27.5 33h5l-2.5 3z" fill="#e58aa5"/><rect x="28" y="36.5" width="4" height="5" rx="1" fill="#fff"/>' },
    { name: '龙', svg: '<path d="M45 48q11 2 10-9" fill="none" stroke="#7fb069" stroke-width="4"/><path d="M55 39l4-6-7 1z" fill="#d99b42"/><path d="M20 14q-4-8-10-9M40 14q4-8 10-9" fill="none" stroke="#d99b42" stroke-width="3.4"/><path d="M15 24l-8-4 2 10zM45 24l8-4-2 10z" fill="#a8d08d"/><ellipse cx="30" cy="46" rx="15" ry="11" fill="#7fb069"/><ellipse cx="30" cy="47" rx="8" ry="8" fill="#eef3d8"/><path d="M23 44h14M24 49h12" fill="none" stroke="#a8d08d" stroke-width="1.6"/><circle cx="30" cy="25" r="15" fill="#8fbf6f"/><path d="M24 11l3-5 3 5 3-5 3 5" fill="none" stroke="#d99b42" stroke-width="2.2"/><circle cx="24" cy="25" r="1.9" fill="var(--t1)" stroke="none"/><circle cx="36" cy="25" r="1.9" fill="var(--t1)" stroke="none"/><circle cx="18" cy="31" r="3" fill="#f2a9be" stroke="none" opacity=".65"/><circle cx="42" cy="31" r="3" fill="#f2a9be" stroke="none" opacity=".65"/><ellipse cx="30" cy="34" rx="9" ry="6" fill="#cfe8b8"/><circle cx="26" cy="33" r="1.5" fill="var(--t1)" stroke="none"/><circle cx="34" cy="33" r="1.5" fill="var(--t1)" stroke="none"/><path d="M16 32q-7 1-9-5M44 32q7 1 9-5" fill="none" stroke="#d99b42" stroke-width="1.8"/>' },
    { name: '蛇', svg: '<ellipse cx="30" cy="51" rx="19" ry="7" fill="#7fb069"/><ellipse cx="30" cy="43" rx="14" ry="6.5" fill="#93c47d"/><path d="M30 40q0-8 0-13" fill="none" stroke="#7fb069" stroke-width="9"/><ellipse cx="30" cy="20" rx="12" ry="10" fill="#8fbf6f"/><circle cx="25" cy="18" r="1.9" fill="var(--t1)" stroke="none"/><circle cx="35" cy="18" r="1.9" fill="var(--t1)" stroke="none"/><circle cx="19" cy="24" r="2.8" fill="#f2a9be" stroke="none" opacity=".65"/><circle cx="41" cy="24" r="2.8" fill="#f2a9be" stroke="none" opacity=".65"/><path d="M30 29v6M30 35l-3.5 4M30 35l3.5 4" fill="none" stroke="#d9536a" stroke-width="1.8"/><circle cx="20" cy="50" r="2" fill="#cfe8b8" stroke="none"/><circle cx="38" cy="52" r="2" fill="#cfe8b8" stroke="none"/><circle cx="30" cy="43" r="2" fill="#eef3d8" stroke="none"/>' },
    { name: '马', svg: '<path d="M44 44q10 4 7 13" fill="none" stroke="#6b4429" stroke-width="4"/><path d="M20 15l-2-9 8 5zM40 15l2-9-8 5z" fill="#c08a54"/><ellipse cx="30" cy="47" rx="15" ry="10" fill="#c08a54"/><path d="M42 12q8 12 3 26l-6-3q4-12 0-20z" fill="#6b4429"/><ellipse cx="29" cy="27" rx="13" ry="16" fill="#cd9660"/><path d="M18 16q6-7 13-5l-2 6q-6-2-9 2z" fill="#6b4429"/><circle cx="23" cy="25" r="1.9" fill="var(--t1)" stroke="none"/><circle cx="35" cy="25" r="1.9" fill="var(--t1)" stroke="none"/><ellipse cx="29" cy="38" rx="9" ry="7" fill="#e8c39a"/><circle cx="25" cy="38" r="1.5" fill="var(--t1)" stroke="none"/><circle cx="33" cy="38" r="1.5" fill="var(--t1)" stroke="none"/>' },
    { name: '羊', svg: '<path d="M17 20q-9-1-8-9 1-6 7-5M43 20q9-1 8-9-1-6-7-5" fill="none" stroke="#cbb59a" stroke-width="3.6"/><ellipse cx="13" cy="29" rx="5" ry="8" fill="#e8cfae" transform="rotate(18 13 29)"/><ellipse cx="47" cy="29" rx="5" ry="8" fill="#e8cfae" transform="rotate(-18 47 29)"/><ellipse cx="30" cy="47" rx="16" ry="10" fill="#fff4df"/><circle cx="19" cy="44" r="6" fill="#fff4df"/><circle cx="30" cy="42" r="6.5" fill="#fff4df"/><circle cx="41" cy="44" r="6" fill="#fff4df"/><ellipse cx="30" cy="29" rx="12" ry="14" fill="#e8cfae"/><circle cx="20" cy="16" r="6" fill="#fff4df"/><circle cx="27" cy="12" r="6.5" fill="#fff4df"/><circle cx="34" cy="12" r="6.5" fill="#fff4df"/><circle cx="41" cy="16" r="6" fill="#fff4df"/><circle cx="24" cy="28" r="1.9" fill="var(--t1)" stroke="none"/><circle cx="36" cy="28" r="1.9" fill="var(--t1)" stroke="none"/><circle cx="19" cy="34" r="2.8" fill="#f2a9be" stroke="none" opacity=".6"/><circle cx="41" cy="34" r="2.8" fill="#f2a9be" stroke="none" opacity=".6"/><path d="M27 36q3 2.4 6 0M30 38v3" fill="none" stroke-width="1.6"/><path d="M26 43h8l-4 6z" fill="#fff4df"/>' },
    { name: '猴', svg: '<path d="M44 50q11 1 10-10" fill="none" stroke="#a9744f" stroke-width="3.4"/><circle cx="13" cy="26" r="7.5" fill="#a9744f"/><circle cx="47" cy="26" r="7.5" fill="#a9744f"/><circle cx="13" cy="26" r="3.6" fill="#f0d3ac" stroke="none"/><circle cx="47" cy="26" r="3.6" fill="#f0d3ac" stroke="none"/><ellipse cx="30" cy="46" rx="15" ry="11" fill="#a9744f"/><ellipse cx="30" cy="47" rx="8" ry="8" fill="#f0d3ac"/><circle cx="30" cy="25" r="15" fill="#b07a4a"/><ellipse cx="30" cy="29" rx="12" ry="11" fill="#f0d3ac"/><path d="M19 24q11-9 22 0" fill="none" stroke="#f0d3ac" stroke-width="5"/><circle cx="24" cy="25" r="1.9" fill="var(--t1)" stroke="none"/><circle cx="36" cy="25" r="1.9" fill="var(--t1)" stroke="none"/><circle cx="18" cy="31" r="3" fill="#f2a9be" stroke="none" opacity=".65"/><circle cx="42" cy="31" r="3" fill="#f2a9be" stroke="none" opacity=".65"/><circle cx="27" cy="32" r="1.3" fill="var(--t1)" stroke="none"/><circle cx="33" cy="32" r="1.3" fill="var(--t1)" stroke="none"/><path d="M25 36q5 3.4 10 0" fill="none" stroke-width="1.6"/>' },
    { name: '鸡', svg: '<path d="M16 42q-12-2-13-14 8 1 11 7-1-9 4-14 4 7 2 13" fill="#7fb5a8"/><path d="M24 56v4M36 56v4M20 60h8M32 60h8" fill="none" stroke="#e8913a" stroke-width="2"/><ellipse cx="31" cy="45" rx="16" ry="12" fill="#fff8ee"/><path d="M22 40q9 8 18 1" fill="none" stroke="#e6c58e" stroke-width="2"/><circle cx="31" cy="23" r="13" fill="#fffdf6"/><circle cx="24" cy="11" r="4.4" fill="#d9536a"/><circle cx="31" cy="8.5" r="5" fill="#d9536a"/><circle cx="38" cy="11" r="4.4" fill="#d9536a"/><circle cx="25" cy="22" r="1.9" fill="var(--t1)" stroke="none"/><circle cx="37" cy="22" r="1.9" fill="var(--t1)" stroke="none"/><path d="M26 27h10l-5 6z" fill="#e8913a"/><ellipse cx="31" cy="36" rx="3.4" ry="4.6" fill="#d9536a"/><circle cx="19" cy="29" r="2.8" fill="#f2a9be" stroke="none" opacity=".6"/><circle cx="43" cy="29" r="2.8" fill="#f2a9be" stroke="none" opacity=".6"/>' },
    { name: '狗', svg: '<path d="M44 48q10-2 9-11" fill="none" stroke="#d9a066" stroke-width="4"/><ellipse cx="14" cy="28" rx="6" ry="12" fill="#8a5a3b" transform="rotate(12 14 28)"/><ellipse cx="46" cy="28" rx="6" ry="12" fill="#8a5a3b" transform="rotate(-12 46 28)"/><ellipse cx="30" cy="46" rx="16" ry="11" fill="#d9a066"/><circle cx="30" cy="26" r="15" fill="#e0aa6e"/><ellipse cx="38" cy="21" rx="7" ry="6" fill="#b07a4a" stroke="none" opacity=".55"/><circle cx="24" cy="25" r="1.9" fill="var(--t1)" stroke="none"/><circle cx="36" cy="25" r="1.9" fill="var(--t1)" stroke="none"/><circle cx="18" cy="31" r="3" fill="#f2a9be" stroke="none" opacity=".65"/><circle cx="42" cy="31" r="3" fill="#f2a9be" stroke="none" opacity=".65"/><ellipse cx="30" cy="34" rx="9" ry="7" fill="#fff4df"/><ellipse cx="30" cy="31.5" rx="3.6" ry="2.6" fill="var(--t1)" stroke="none"/><path d="M30 34v3" fill="none" stroke-width="1.6"/><path d="M26 38h8q0 6-4 6t-4-6z" fill="#f2a9be"/>' },
    { name: '猪', svg: '<path d="M45 47q8-1 6-7-1.6-4.6-6-3" fill="none" stroke="#e58aa5" stroke-width="2.6"/><path d="M18 16l-3-9 10 4zM42 16l3-9-10 4z" fill="#f2b8c6"/><path d="M18.5 14l-1.6-5 5.6 2.4zM41.5 14l1.6-5-5.6 2.4z" fill="#e58aa5" stroke="none"/><ellipse cx="30" cy="46" rx="16" ry="11" fill="#f6c6d3"/><circle cx="30" cy="26" r="15" fill="#f9d0db"/><circle cx="24" cy="25" r="1.9" fill="var(--t1)" stroke="none"/><circle cx="36" cy="25" r="1.9" fill="var(--t1)" stroke="none"/><circle cx="18" cy="31" r="3" fill="#f2a9be" stroke="none" opacity=".65"/><circle cx="42" cy="31" r="3" fill="#f2a9be" stroke="none" opacity=".65"/><ellipse cx="30" cy="33" rx="8.5" ry="6.5" fill="#f2a9be"/><circle cx="26.5" cy="33" r="1.7" fill="#c95d7e" stroke="none"/><circle cx="33.5" cy="33" r="1.7" fill="#c95d7e" stroke="none"/><ellipse cx="20" cy="56" rx="5" ry="3" fill="#f2b8c6"/><ellipse cx="40" cy="56" rx="5" ry="3" fill="#f2b8c6"/>' },
  ];

  function zodiacAnimal() {
    var year = Number(config.year);
    if (!year || year < 1900 || year > 2100) return null;
    var lunarYear = year;
    if (config.calendar !== 'lunar') {
      /* 公历生日：用农历历法换算出生那天所在的农历年，
         春节前出生自动算上一年生肖；换算不了就按年份 */
      try {
        var born = new Date(Date.UTC(year, month - 1, Math.min(day, 28), 12));
        var parts = partsMap(new Intl.DateTimeFormat('en-u-ca-chinese', {
          timeZone: zone, year: 'numeric'
        }), born);
        if (parts.relatedYear) lunarYear = Number(parts.relatedYear);
      } catch (e) { /* 按年份 */ }
    }
    return ZODIAC[((lunarYear - 4) % 12 + 12) % 12];
  }

  function zodiacSvg(animal) {
    return '<g fill="none" stroke="var(--t1)" stroke-width="2" '
      + 'stroke-linecap="round" stroke-linejoin="round">' + animal.svg + '</g>';
  }

  function closeDialog(dialog) {
    dialog.remove();
  }

  function showBirthdayDialog() {
    if (window.dsjieLook && window.dsjieLook.close) window.dsjieLook.close();
    var siteName = String(window.__NICKNAME || window.__SITE_NAME || '').trim() || '\u4f60';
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
      var animal = zodiacAnimal();
      if (animal) {
        gift.innerHTML = gift.innerHTML.replace('</svg>',
          '<g transform="translate(148,85)"><ellipse cx="30" cy="57" rx="17" ry="3.4" fill="rgba(0,0,0,.08)" stroke="none"/>'
          + zodiacSvg(animal) + '</g></svg>');
      }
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
      if (window.dsjieFx && window.dsjieFx.confetti) window.dsjieFx.confetti();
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
    var cardAnimal = zodiacAnimal();
    if (cardAnimal) {
      icon.classList.add('has-zodiac');
      icon.innerHTML = '<svg viewBox="0 0 60 60" aria-hidden="true">' + zodiacSvg(cardAnimal) + '</svg>';
    }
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

  /* 年度回顾板块的生肖槽：切板块重建 DOM 后自动补填（与倒计时同一套图） */
  function fillZodiacSlots() {
    var slots = document.querySelectorAll('[data-zodiac-slot]:not([data-zodiac-done])');
    if (!slots.length) return;
    var animal = zodiacAnimal();
    slots.forEach(function (slot) {
      slot.setAttribute('data-zodiac-done', '1');
      if (animal) {
        slot.innerHTML = '<svg viewBox="0 0 60 60" aria-hidden="true">' + zodiacSvg(animal) + '</svg>';
        slot.title = '属' + animal.name;
      } else {
        slot.style.display = 'none';
      }
    });
  }

  function boot() {
    fillZodiacSlots();
    if (window.MutationObserver) {
      new MutationObserver(function () { fillZodiacSlots(); })
        .observe(document.body, { childList: true, subtree: true });
    }
    if (!birthdayOn) return;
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
