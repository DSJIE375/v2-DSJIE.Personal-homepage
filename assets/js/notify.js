/* =====================================================================
   访客提示层
   隐私说明提示条：首次访问告知记录范围，可一键查看详情或退出统计
   （v186：版本更新改为只提醒站长，前台不再弹版本提示）
   ===================================================================== */
(function () {
  'use strict';
  if (window.__dsjieNotifyReady) return;
  window.__dsjieNotifyReady = true;

  var K_SEEN_RELEASE = 'dsjie_seen_release';
  var K_PRIVACY = 'dsjie_privacy_ack';
  var privacy = window.__PRIVACY || {};
  var privacyBarOpen = false;

  function lsGet(k) { try { return localStorage.getItem(k) || ''; } catch (e) { return ''; } }
  function lsSet(k, v) { try { localStorage.setItem(k, v); } catch (e) {} }

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return c === '&' ? '&amp;' : c === '<' ? '&lt;' : c === '>' ? '&gt;' : c === '"' ? '&quot;' : '&#39;';
    });
  }

  /* ---------------- 隐私提示条 ---------------- */
  function showPrivacy() {
    if (String(privacy.notice_enabled || '0') !== '1') return;
    if (lsGet(K_PRIVACY)) return;
    privacyBarOpen = true;
    var bar = document.createElement('div');
    bar.className = 'pv-bar';
    bar.setAttribute('role', 'region');
    bar.setAttribute('aria-label', '隐私说明');
    bar.innerHTML = '<p>' + esc(privacy.notice_text || '本站使用匿名统计了解访问情况，不用于广告。') +
      ' <a href="privacy.php">了解详情</a></p>' +
      '<div class="pv-actions">' +
      (String(privacy.allow_optout || '0') === '1' ? '<button type="button" class="pv-btn" data-pv="optout">不参与统计</button>' : '') +
      '<button type="button" class="pv-btn primary" data-pv="ok">知道了</button>' +
      '</div>';
    document.body.appendChild(bar);
    setTimeout(function () { bar.classList.add('on'); }, 900);

    bar.addEventListener('click', function (e) {
      var b = e.target.closest ? e.target.closest('[data-pv]') : null;
      if (!b) return;
      var act = b.getAttribute('data-pv');
      lsSet(K_PRIVACY, '1');
      bar.classList.remove('on');
      setTimeout(function () { if (bar.parentNode) bar.parentNode.removeChild(bar); }, 240);
      privacyBarOpen = false;
      if (act === 'optout') {
        var v = '';
        try { v = localStorage.getItem('dsjie_analytics_visitor') || ''; } catch (e2) {}
        location.href = 'privacy.php?optout=1' + (v ? '&v=' + encodeURIComponent(v) : '');
      }
    });
  }

  /* ---------------- 版本提示 ----------------
     v186 起版本更新只推给站长（后台提醒），前台不再弹任何版本提示。
     这里只保留隐私说明条，避免访客被无关通知打扰。 */

  function boot() {
    if (window.__PREVIEW_MODE__) return;
    showPrivacy();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
