/* 社交图标实时预览 + 社交链接拖拽排序（后台 站点设置）
   依赖页面注入的 window.SIM（名称→SVG）与 window.SIFB（未匹配兜底图标）。 */
(function () {
  if (!document.querySelectorAll) return;
  var SIM = window.SIM || {};
  var FB = window.SIFB || '';
  var keys = Object.keys(SIM);

  /* ---------- 图标实时预览 ---------- */
  function uri(svg) { return 'data:image/svg+xml;utf8,' + encodeURIComponent(svg); }
  function draw(inp) {
    var v = (inp.value || '').trim(), svg;
    inp.classList.remove('bad');
    inp.removeAttribute('title');
    if (v === '') { inp.style.backgroundImage = ''; return; }
    if (SIM[v]) { svg = SIM[v]; }
    else {
      svg = FB;
      inp.classList.add('bad');
      inp.title = '未匹配到图标，可用名称：' + keys.join(' / ');
    }
    var color = 'rgba(150,160,180,.9)';
    try { var cs = getComputedStyle(inp).color; if (cs) color = cs.trim(); } catch (e) {}
    inp.style.backgroundImage = 'url("' + uri(String(svg).replace(/currentColor/g, color)) + '")';
  }
  var nameInputs = document.querySelectorAll('.srow .sname');
  for (var i = 0; i < nameInputs.length; i++) (function (el) {
    if (keys.length) el.setAttribute('list', 'socKeys');
    el.addEventListener('input', function () { draw(el); });
    el.addEventListener('change', function () { draw(el); });
    draw(el);
  })(nameInputs[i]);
  if (keys.length) {
    var dl = document.createElement('datalist');
    dl.id = 'socKeys';
    keys.forEach(function (k) { var o = document.createElement('option'); o.value = k; dl.appendChild(o); });
    document.body.appendChild(dl);
  }

  /* ---------- 拖拽排序（把手按住拖动；松手按新顺序重编号，保存即生效） ---------- */
  function renumber() {
    var rows = document.querySelectorAll('.srow');
    for (var i = 0; i < rows.length; i++) {
      var ins = rows[i].querySelectorAll('input');
      var nm = null, url = null;
      for (var j = 0; j < ins.length; j++) {
        if (ins[j].classList.contains('sname')) nm = ins[j];
        else url = ins[j];
      }
      if (nm) nm.name = 'social_label[' + i + ']';
      if (url) url.name = 'social_url[' + i + ']';
    }
  }

  var drag = null;
  function resetTo(y) {
    drag.row.style.transform = '';
    drag.y = y;
  }
  document.addEventListener('pointerdown', function (e) {
    var h = e.target && e.target.closest ? e.target.closest('.sh') : null;
    if (!h) return;
    var row = h.closest('.srow');
    if (!row) return;
    e.preventDefault();
    drag = { row: row, y: e.clientY };
    row.classList.add('dragging');
    document.body.classList.add('dragging-on');
    try { h.setPointerCapture(e.pointerId); } catch (err) {}
  });
  document.addEventListener('pointermove', function (e) {
    if (!drag) return;
    drag.row.style.transform = 'translateY(' + (e.clientY - drag.y) + 'px)';
    var rows = document.querySelectorAll('.srow');
    for (var i = 0; i < rows.length; i++) {
      var r = rows[i];
      if (r === drag.row) continue;
      var rect = r.getBoundingClientRect();
      var mid = rect.top + rect.height / 2;
      var dIdx = -1, rIdx = -1;
      for (var k = 0; k < rows.length; k++) {
        if (rows[k] === drag.row) dIdx = k;
        if (rows[k] === r) rIdx = k;
      }
      if (dIdx < 0 || rIdx < 0) continue;
      if (dIdx > rIdx && e.clientY < mid) {
        r.parentNode.insertBefore(drag.row, r);
        resetTo(e.clientY);
        break;
      }
      if (dIdx < rIdx && e.clientY > mid) {
        r.parentNode.insertBefore(drag.row, r.nextSibling);
        resetTo(e.clientY);
        break;
      }
    }
  });
  function endDrag() {
    if (!drag) return;
    drag.row.style.transform = '';
    drag.row.classList.remove('dragging');
    document.body.classList.remove('dragging-on');
    drag = null;
    renumber();
  }
  document.addEventListener('pointerup', endDrag);
  document.addEventListener('pointercancel', endDrag);

  var firstRow = document.querySelector('.srow');
  var form = firstRow ? firstRow.closest('form') : null;
  if (form) form.addEventListener('submit', renumber);
})();
