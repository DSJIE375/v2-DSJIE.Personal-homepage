/* DSJIE 口号打字机（typewriter）：原 index_part3 内联脚本抽出。一套 DOM 只有一个 [data-typed]。 */
/* 口号打字机：第一句从左到右打出 → 停留 → 整句退回 → 显示第二句 → 循环。
   高度按所有标语中最占高的一版固定，删字到空行、换句时下方不跳；
   按字素簇切分，emoji / 组合字符不会被切成半截。 */
(function(){
  var lines = window.SLOGANS || [];
  var els = document.querySelectorAll('[data-typed]');
  if (!lines.length || !els.length) return;
  var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  if (reduce) return;
  function graphemes(s) {
    s = String(s || '');
    if (window.Intl && Intl.Segmenter) {
      try {
        return Array.from(new Intl.Segmenter(undefined, { granularity: 'grapheme' }).segment(s), function (x) { return x.segment; });
      } catch (e) { /* 回退到码点切分 */ }
    }
    return Array.from(s);
  }
  var lineParts = lines.map(graphemes);
  Array.prototype.forEach.call(els, function (el) {
    var host = el.closest ? (el.closest('.dslogan') || el) : el;
    var reserveTimer = 0;
    function reserve() {
      var keep = el.textContent, max = 0;
      /* 先解除旧固定高再量，否则量到的永远是旧高度，宽度变窄后第二句会被裁半截 */
      host.style.height = '';
      host.style.minHeight = '';
      lines.forEach(function (s) {
        el.textContent = s;
        max = Math.max(max, host.offsetHeight, host.scrollHeight);
      });
      el.textContent = keep;
      if (max) {
        host.style.height = max + 'px';
        host.style.minHeight = max + 'px';
      }
    }
    function reserveSoon() {
      clearTimeout(reserveTimer);
      reserveTimer = setTimeout(reserve, 60);
    }
    reserve();
    if (document.fonts && document.fonts.ready) document.fonts.ready.then(reserveSoon);
    window.addEventListener('resize', reserveSoon);
    /* 侧栏展开/收起、字号切换会改变可用宽度：盯住宿主宽度变化重算固定高 */
    if (window.ResizeObserver) {
      var lastW = host.clientWidth;
      new ResizeObserver(function () {
        if (Math.abs(host.clientWidth - lastW) > 1) {
          lastW = host.clientWidth;
          reserveSoon();
        }
      }).observe(host);
    }
    el.textContent = '';
    if (lines.length === 1) {
      (function type1(){
        var n = graphemes(el.textContent).length;
        if (n < lineParts[0].length) {
          el.textContent = lineParts[0].slice(0, n + 1).join('');
          setTimeout(type1, 95);
        }
      })();
      return;
    }
    var li = 0, ci = 0, del = false;
    (function tick(){
      var cur = lineParts[li];
      if (!del) {
        ci++;
        el.textContent = cur.slice(0, ci).join('');
        if (ci >= cur.length) { del = true; setTimeout(tick, 1800); }
        else setTimeout(tick, 95);
      } else {
        ci--;
        el.textContent = cur.slice(0, ci).join('');
        if (ci <= 0) { del = false; li = (li + 1) % lines.length; setTimeout(tick, 450); }
        else setTimeout(tick, 42);
      }
    })();
  });
})();
