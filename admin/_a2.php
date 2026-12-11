<?php
/** 后台整站配色 <style>：读站点 theme_color（空/非法返回空串 = 默认黑白灰） */
function admin_palette(): string {
    if (!function_exists('load_data') || !function_exists('theme_palette_css')) return '';
    $tc = trim((string)(load_data()['site']['theme_color'] ?? ''));
    if (!preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $tc)) return '';
    $hex = strlen($tc) === 4 ? '#' . $tc[1] . $tc[1] . $tc[2] . $tc[2] . $tc[3] . $tc[3] : $tc;
    return theme_palette_css($hex);
}

/* ---------- 登录页 ---------- */
function view_login(string $err): void {
    $siteName = '';
    if (function_exists('load_data')) {
        $sd = load_data();
        $siteName = trim((string)($sd['site']['name'] ?? ''));
    }
    if ($siteName === '') $siteName = '站点';
    echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"> <!--解除QQ空间限制图片外链-->
<meta name="referrer" content="never">'
       . '<title>后台登录 · ' . e($siteName) . '</title><script>(function(){var m=null;try{m=localStorage.getItem("dsjie_theme")}catch(e){}var d=m==="dark"||(m!=="light"&&window.matchMedia&&window.matchMedia("(prefers-color-scheme: dark)").matches);document.documentElement.setAttribute("data-theme",d?"dark":"light");})();</script><link rel="stylesheet" href="../assets/misans/MiSans.min.css"><link rel="stylesheet" href="style.css?v=285">' . admin_palette() . ($GLOBALS['site_bg_js'] ?? '') . '</head><body class="lbody">'
       . '<form class="lbox" method="post" action="">' . sec_csrf_field()
       . '<h1>' . e($siteName) . ' 后台</h1><p class="lsub">个人主页 · 内容管理</p>'
       . ($err !== '' ? '<p class="lerr">' . e($err) . '</p>' : '')
       . '<input name="user" placeholder="账号" autocomplete="username" required autofocus>'
       . '<input name="pass" type="password" placeholder="密码" autocomplete="current-password" required>'
       . '<button type="submit" name="do" value="login">登 录</button>'
       . '<a class="lback" href="../index.php">← 返回前台</a>'
       . '</form></body></html>';
}

/* ---------- 色盘字段联动 JS（站点设置页与列表编辑表单共用，两处都要输出） ---------- */
function color_js(): void {
    echo '<script>(function(){'
       . 'document.querySelectorAll(".fcolor").forEach(function(c){'
       . 'var row=c.closest(".colorrow"); if(!row) return;'
       . 'var t=row.querySelector(".fctext"), b=row.querySelector(".fcpick_clear");'
       . '["input","change"].forEach(function(ev){ c.addEventListener(ev,function(){ t.value=c.value; }); });'
       . 't.addEventListener("input",function(){ if(/^#[0-9a-fA-F]{6}$/.test(t.value)) c.value=t.value; });'
       . 'if(b) b.addEventListener("click",function(){ t.value=""; t.dispatchEvent(new Event("input")); t.focus(); });'
       . '});})();</script>';
}

/* ---------- 通用字段渲染 ---------- */
function field_input(array $f, string $v): void {
    // 分组标题：独立一行（不包在 label 里），直接返回
    if (($f['type'] ?? '') === 'heading') {
        echo '<div class="fldgroup">' . e($f['label']) . '</div>';
        return;
    }
    echo '<label class="fld"><span>' . e($f['label']) . '</span>';
    $t = $f['type'];
    if ($t === 'birthdaydate') {
        $dateValue = $v;
        if (preg_match('/^\d{4}-(\d{2})-(\d{2})$/', $dateValue, $dateParts)) $dateValue = $dateParts[1] . '-' . $dateParts[2];
        echo '<input type="text" name="' . e($f['key']) . '" value="' . e($dateValue) . '" placeholder="MM-DD" maxlength="5" pattern="(0[1-9]|1[0-2])-(0[1-9]|[12][0-9]|3[01])" inputmode="numeric">'
           . '<small class="hint">公历填月-日，如 08-15；农历八月十五也填 08-15（不填年份）。闰月生日按普通月设置。首页倒计时会全年显示距下次生日的天数，生日当天显示彩蛋。</small>';
    }
    elseif ($t === 'date') echo '<input type="date" name="' . e($f['key']) . '" value="' . e($v) . '">';
    elseif ($t === 'textarea') echo '<textarea name="' . e($f['key']) . '" rows="4">' . e($v) . '</textarea>';
    elseif ($t === 'big') echo '<textarea name="' . e($f['key']) . '" rows="10">' . e($v) . '</textarea>';
    elseif ($t === 'md') {
        echo '<div class="md-editor" data-md-editor>'
           . '<div class="md-tools" role="toolbar" aria-label="Markdown 工具">'
           . '<button type="button" data-md="h2" title="二级标题">H2</button>'
           . '<button type="button" data-md="h3" title="三级标题">H3</button>'
           . '<button type="button" data-md="bold" title="加粗"><b>B</b></button>'
           . '<button type="button" data-md="italic" title="斜体"><i>I</i></button>'
           . '<button type="button" data-md="quote" title="引用">❝</button>'
           . '<button type="button" data-md="ul" title="无序列表">•</button>'
           . '<button type="button" data-md="ol" title="有序列表">1.</button>'
           . '<button type="button" data-md="code" title="代码块">&lt;/&gt;</button>'
           . '<button type="button" data-md="link" title="链接">🔗</button>'
           . '<button type="button" data-md="image" title="图片">🖼</button>'
           . '<button type="button" data-md="table" title="表格">▦</button>'
           . '<button type="button" data-md="hr" title="分割线">—</button>'
           . '<span class="md-sp"></span>'
           . '<button type="button" data-md="preview" class="md-toggle" title="切换预览">预览</button>'
           . '</div>'
           . '<div class="md-panes">'
           . '<textarea name="' . e($f['key']) . '" class="md-src" rows="16" spellcheck="false" placeholder="用 Markdown 写：# 标题、**加粗**、- 列表、```代码```、| 表格 |">' . e($v) . '</textarea>'
           . '<div class="md-preview md-body" aria-live="polite"></div>'
           . '</div>'
           . '<p class="hint md-hint">左边写、右边实时预览。支持的语法：标题 #、加粗 **、斜体 *、删除线 ~~、列表 -、引用 &gt;、代码块 ```、行内代码 `、链接 []()、图片 ![]()、表格 |、分割线 ---。原始 HTML 会被转义，不会被执行。</p>'
           . '</div>';
    }
    elseif ($t === 'datetime') {
        $dv = trim($v);
        if ($dv !== '' && strtotime($dv) !== false) $dv = date('Y-m-d\TH:i', strtotime($dv));
        echo '<input type="datetime-local" name="' . e($f['key']) . '" value="' . e($dv) . '">'
           . '<small class="hint">留空 = 立即发布。到点前前台看不到，后台照常显示「待发布」。</small>';
    }
    elseif ($t === 'html') echo '<textarea name="' . e($f['key']) . '" rows="5">' . e($v) . '</textarea><small class="hint">支持 &lt;strong&gt;、&lt;em&gt;、&lt;br&gt;、&lt;a&gt; 标签，脚本会被自动过滤</small>';
    elseif ($t === 'secret') echo '<input name="' . e($f['key']) . '" type="password" value="" autocomplete="new-password" placeholder="留空保持当前值">';
    elseif ($t === 'select') {
        echo '<select name="' . e($f['key']) . '">';
        foreach (($f['options'] ?? []) as $option) {
            $selected = (string)($option['value'] ?? '') === $v ? ' selected' : '';
            echo '<option value="' . e($option['value'] ?? '') . '"' . $selected . '>' . e($option['label'] ?? '') . '</option>';
        }
        echo '</select>';
    }
    elseif ($t === 'upload') {
        $urlValue = !empty($f['allow_url']) && preg_match('#^(https?://|/(?!/))#i', $v) ? $v : '';
        if ($v !== '') echo '<div class="cur">当前内容：' . e($v) . '</div>';
        echo '<input type="hidden" name="cur" value="' . e($v) . '">';
        echo '<input type="file" name="up" accept="' . e($f['accept'] ?? '*/*') . '">';
        if (!empty($f['allow_url'])) {
            echo '<small class="hint">也可填写文件 URL；上传文件和 URL 二选一，上传文件优先。留空则保留当前内容。</small>'
               . '<input type="text" name="resource_url" value="' . e($urlValue) . '" maxlength="2048" placeholder="https://example.com/file 或 /files/file">';
        }
    }
    elseif ($t === 'color') {
        // 色盘（可视化选择，不参与提交）+ 色值文本框（参与提交，留空=默认黑白灰），input/change 双事件联动
        $cur = preg_match('/^#[0-9a-fA-F]{6}$/', $v) ? $v : '#111827';
        echo '<span class="colorrow">'
           . '<input type="color" class="fcolor" value="' . $cur . '" aria-label="选择颜色">'
           . '<input name="' . e($f['key']) . '" class="fctext" value="' . e($v) . '" placeholder="留空 = 默认黑白灰" spellcheck="false">'
           . '<button type="button" class="fcpick_clear mini" title="清空即恢复默认黑白灰">恢复默认</button></span>';
    }
    else echo '<input name="' . e($f['key']) . '" value="' . e($v) . '">';
    echo '</label>';
}

/* ---------- 列表视图（移动端转卡片式，data-label 供字段名展示） ---------- */
/**
 * 列表表头用的短列名：去掉「（YYYY-MM-DD，留空=创建时间）」这种说明。
 * 说明留在编辑表单里，列表上只留两三个字，表头就不会挤成竖排。
 */
function list_col_label(array $f): string {
    $label = (string)($f['label'] ?? '');
    $short = preg_replace('/[（(][^）)]*[）)]/u', '', $label);
    $short = trim((string)$short);
    if ($short === '') $short = (string)($f['key'] ?? '');
    return mb_substr($short, 0, 8, 'UTF-8');
}

function view_list(string $t, array $defs, array $rows): void {
    $sortable = in_array($t, content_sort_types(), true);
    $mode = (string)($GLOBALS['data']['_sort_modes'][$t] ?? 'date');
    // 表格列：跳过分组标题，跳过标记了 list=>false 的（SEO / 定时这些只在编辑表单里出现）
    $cols = [];
    foreach ($defs['fields'] as $f) {
        if (($f['type'] ?? '') === 'heading') continue;
        if (array_key_exists('list', $f) && $f['list'] === false) continue;
        $cols[] = $f;
    }
    $firstKey = (string)($cols[0]['key'] ?? 'title');

    echo '<div class="panel"><div class="ptop"><h2>' . e($defs['label']) . ' <span class="num">' . count($rows) . ' 条</span></h2>'
       . '<a class="btn" href="index.php?p=' . e($t) . '&amp;act=new">＋ 新增</a></div>';
    if ($sortable) {
        echo '<form method="post" class="sortmode"><input type="hidden" name="do" value="save_sort_mode">'
           . '<input type="hidden" name="p" value="' . e($t) . '"><input type="hidden" name="type" value="' . e($t) . '">'
           . '<label>前台排序 <select name="sort_mode"><option value="date"' . ($mode === 'date' ? ' selected' : '') . '>最新日期优先</option>'
           . '<option value="manual"' . ($mode === 'manual' ? ' selected' : '') . '>手动排序</option></select></label>'
           . '<button class="mini" type="submit">应用</button><small>置顶内容始终显示在最前；手动模式可用上下按钮调整。</small></form>';
    }
    if (!$rows) {
        echo '<p class="empty">还没有内容，点右上角「新增」创建一条。</p></div>';
        return;
    }

    // 批量操作条：勾选表格里的复选框后启用（表单用 form 属性绑定，不会把表格撑坏）
    // 注意：后台所有模块同屏渲染，id 必须带类型后缀，否则不同模块的表单会互相串
    echo '<form method="post" id="batchForm-' . e($t) . '" class="batchbar" onsubmit="return !!document.querySelector(\'.pickitem[form=\\\'batchForm-' . e($t) . '\\\']:checked\')">'
       . '<input type="hidden" name="do" value="batch_action"><input type="hidden" name="p" value="' . e($t) . '">'
       . '<input type="hidden" name="type" value="' . e($t) . '">'
       . '<span class="bcount" id="batchCount-' . e($t) . '">已选 0 条</span>'
       . '<button class="mini danger" name="batch" value="delete" type="submit" onclick="return confirm(\'选中的内容会移入回收站，7 天内可恢复。继续？\')">批量删除</button>'
       . '<span class="bsep"></span>'
       . '<input class="bin" name="value" placeholder="分类名 / 标签（逗号分隔）">'
       . '<select class="binsel" name="mode"><option value="set">覆盖</option><option value="add">追加</option><option value="remove">移除</option></select>'
       . '<button class="mini" name="batch" value="cat" type="submit">改分类</button>'
       . '<button class="mini" name="batch" value="tags" type="submit">改标签</button>'
       . '<span class="bsep"></span>'
       . '<button class="mini" name="batch" value="pin" type="submit">批量置顶</button>'
       . '<button class="mini" name="batch" value="unpin" type="submit">取消置顶</button>'
       . '<span class="bsep"></span>'
       . '<input class="bin" type="datetime-local" name="publish_at" title="定时发布">'
       . '<button class="mini" name="batch" value="publish" type="submit">定时发布</button>'
       . '</form>';

    echo '<div class="tblwrap"><table class="tbl"><thead><tr><th class="pick"><input type="checkbox" class="pickall" data-target="batchForm-' . e($t) . '" aria-label="全选"></th>';
    foreach ($cols as $f) echo '<th title="' . e((string)($f['label'] ?? '')) . '">' . e(list_col_label($f)) . '</th>';
    echo '<th class="ops">操作</th></tr></thead><tbody>';
    foreach ($rows as $rowIndex => $r) {
        $rid = (string)($r['id'] ?? '');
        $state = function_exists('sched_state') ? sched_state($r) : 'live';
        echo '<tr' . ($state === 'scheduled' ? ' class="row-sched"' : '') . '>';
        echo '<td class="pick"><input type="checkbox" class="pickitem" name="ids[]" value="' . e($rid) . '" form="batchForm-' . e($t) . '" aria-label="选中这条"></td>';
        foreach ($cols as $f) {
            $v = (string)($r[$f['key']] ?? '');
            echo '<td data-label="' . e($f['label']) . '">';
            if ($f['type'] === 'upload' && $v !== '') {
                if (($f['dir'] ?? '') === 'uploads') echo '<img class="thumb" src="../' . e(media_thumb($v, 120)) . '" alt="" loading="lazy" decoding="async">';
                else echo '<a href="../' . e($v) . '" target="_blank">' . e(basename($v)) . '</a>';
            } elseif ($f["key"] === "avatar" && preg_match("#^(https?:)?//#i", $v)) { echo "<img class=\"thumb avth\" src=\"" . e($v) . "\" alt=\"\" loading=\"lazy\">"; }
            else {
                if ($f['key'] === $firstKey && $state === 'scheduled') {
                    echo '<span class="sched-tag" title="' . e((string)($r['publish_at'] ?? '')) . '">待发布 ' . e(sched_left($r)) . '</span> ';
                }
                $text = mb_substr($v, 0, 80, 'UTF-8');
                echo $text === '' ? '' : '<span class="cellclamp">' . e($text) . '</span>';
                if ($f['key'] === 'tags' && $v !== '') {
                    $tags = array_filter(array_map('trim', preg_split('/[,，]/u', $v) ?: []));
                    if ($tags) {
                        echo '<div class="tagline">';
                        foreach (array_slice($tags, 0, 4) as $tg) echo '<span class="tg">' . e($tg) . '</span>';
                        echo '</div>';
                    }
                }
            }
            echo '</td>';
        }
        echo '<td class="ops"><a class="mini" href="index.php?p=' . e($t) . '&amp;act=edit&amp;id=' . e($rid) . '">编辑</a>';
        if ($sortable) {
            $id = $rid;
            $pinned = !empty($r['pinned']);
            echo '<form method="post" class="sortaction"><input type="hidden" name="do" value="toggle_pin">'
               . '<input type="hidden" name="p" value="' . e($t) . '"><input type="hidden" name="type" value="' . e($t) . '">'
               . '<input type="hidden" name="id" value="' . e($id) . '"><button class="mini' . ($pinned ? ' pin-on' : '') . '" type="submit">'
               . ($pinned ? '取消置顶' : '置顶') . '</button></form>';
            if ($mode === 'manual') {
                foreach (['up' => '↑', 'down' => '↓'] as $direction => $label) {
                    $disabled = ($direction === 'up' && ($rowIndex === 0 || !empty($rows[$rowIndex - 1]['pinned']) !== $pinned))
                        || ($direction === 'down' && (!isset($rows[$rowIndex + 1]) || !empty($rows[$rowIndex + 1]['pinned']) !== $pinned));
                    echo '<form method="post" class="sortaction"><input type="hidden" name="do" value="move_item">'
                       . '<input type="hidden" name="p" value="' . e($t) . '"><input type="hidden" name="type" value="' . e($t) . '">'
                       . '<input type="hidden" name="id" value="' . e($id) . '"><input type="hidden" name="direction" value="' . $direction . '">'
                       . '<button class="mini" type="submit"' . ($disabled ? ' disabled' : '') . ' aria-label="' . ($direction === 'up' ? '上移' : '下移') . '">' . $label . '</button></form>';
                }
            }
        }
        echo '<form method="post" class="delf" onsubmit="return confirm(\'删除后进回收站，7 天内可恢复。继续？\')">'
           . '<input type="hidden" name="do" value="delete_item"><input type="hidden" name="p" value="' . e($t) . '">'
           . '<input type="hidden" name="type" value="' . e($t) . '"><input type="hidden" name="id" value="' . e($rid) . '">'
           . '<button class="mini danger">删除</button></form></td></tr>';
    }
    echo '</tbody></table></div>';

    echo <<<'HTML'
<script>
(function(){
  var f=document.currentScript.closest('.panel');
  if(!f) return;
  var all=f.querySelector('input.pickall');
  var cnt=f.querySelector('.bcount');
  var items=[].slice.call(f.querySelectorAll('.pickitem'));
  function sync(){
    var n=items.filter(function(x){return x.checked;}).length;
    if(cnt) cnt.textContent='已选 '+n+' 条';
    if(all) all.checked=n>0&&n===items.length;
  }
  items.forEach(function(x){x.addEventListener('change',sync);});
  if(all) all.addEventListener('change',function(){items.forEach(function(x){x.checked=all.checked;});sync();});
  sync();

  // 点「改分类 / 改标签」时如果输入框是空的，别提交（否则会把分类清空）
  f.querySelectorAll('.batchbar button[name="batch"]').forEach(function(b){
    b.addEventListener('click',function(ev){
      var act=b.value;
      if(act==='cat'||act==='tags'){
        var box=f.querySelector('.batchbar input[name="value"]');
        if(!box||box.value.trim()===''){ev.preventDefault();box.focus();return false;}
      }
    });
  });
})();
</script>
HTML;
    echo '</div>';
}

/* ---------- 新增 / 编辑表单 ---------- */
function view_form(string $t, array $defs, array $item): void {
    $isNew = (($item['id'] ?? '') === '');
    echo '<div class="panel"><div class="ptop"><h2>' . e($defs['label']) . ' · ' . ($isNew ? '新增' : '编辑') . '</h2>'
       . '<a class="btn ghost" href="index.php?p=' . e($t) . '">← 返回列表</a></div>'
       . '<form method="post" class="fbox" enctype="multipart/form-data">'
       . '<input type="hidden" name="do" value="save_item"><input type="hidden" name="type" value="' . e($t) . '">'
       . '<input type="hidden" name="p" value="' . e($t) . '"><input type="hidden" name="id" value="' . e($item['id'] ?? '') . '">';
    foreach ($defs['fields'] as $f) field_input($f, (string)($item[$f['key']] ?? ''));
    echo '<div class="fbtns"><button class="btn">保 存</button></div></form></div>';
    color_js();
}
?>
