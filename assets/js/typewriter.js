/* DSJIE 口号打字机（typewriter）：原 index_part3 内联脚本抽出。一套 DOM 只有一个 [data-typed]。 */
/* 口号打字机：第一句从左到右打出 → 停留 → 整句退回 → 显示第二句 → 循环 */
(function(){
  var lines = window.SLOGANS || [];
  var els = document.querySelectorAll('[data-typed]');
  if (!lines.length || !els.length) return;
  var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  if (reduce) return;
  Array.prototype.forEach.call(els, function (el) {
    el.textContent = '';
    if (lines.length === 1) {
      (function type1(){
        var n = el.textContent.length;
        if (n < lines[0].length) { el.textContent = lines[0].slice(0, n + 1); setTimeout(type1, 95); }
      })();
      return;
    }
    var li = 0, ci = 0, del = false;
    (function tick(){
      var cur = lines[li];
      if (!del) {
        ci++;
        el.textContent = cur.slice(0, ci);
        if (ci >= cur.length) { del = true; setTimeout(tick, 1800); }
        else setTimeout(tick, 95);
      } else {
        ci--;
        el.textContent = cur.slice(0, ci);
        if (ci <= 0) { del = false; li = (li + 1) % lines.length; setTimeout(tick, 450); }
        else setTimeout(tick, 42);
      }
    })();
  });
})();
