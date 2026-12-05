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
       . '<title>后台登录 · ' . e($siteName) . '</title><script>(function(){var m=null;try{m=localStorage.getItem("dsjie_theme")}catch(e){}var d=m==="dark"||(m!=="light"&&window.matchMedia&&window.matchMedia("(prefers-color-scheme: dark)").matches);document.documentElement.setAttribute("data-theme",d?"dark":"light");})();</script><link rel="stylesheet" href="../assets/misans/MiSans.min.css"><link rel="stylesheet" href="style.css?v=11">' . admin_palette() . ($GLOBALS['site_bg_js'] ?? '') . '</head><body class="lbody">'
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
function view_list(string $t, array $defs, array $rows): void {
    $sortable = in_array($t, content_sort_types(), true);
    $mode = (string)($GLOBALS['data']['_sort_modes'][$t] ?? 'date');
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
    echo '<table class="tbl"><tr>';
    foreach ($defs['fields'] as $f) echo '<th>' . e($f['label']) . '</th>';
    echo '<th class="ops">操作</th></tr>';
    foreach ($rows as $rowIndex => $r) {
        echo '<tr>';
        foreach ($defs['fields'] as $f) {
            $v = (string)($r[$f['key']] ?? '');
            echo '<td data-label="' . e($f['label']) . '">';
            if ($f['type'] === 'upload' && $v !== '') {
                if (($f['dir'] ?? '') === 'uploads') echo '<img class="thumb" src="../' . e(media_thumb($v, 120)) . '" alt="" loading="lazy" decoding="async">';
                else echo '<a href="../' . e($v) . '" target="_blank">' . e(basename($v)) . '</a>';
            } elseif ($f["key"] === "avatar" && preg_match("#^(https?:)?//#i", $v)) { echo "<img class=\"thumb avth\" src=\"" . e($v) . "\" alt=\"\" loading=\"lazy\">"; } else echo e(mb_substr($v, 0, 56, 'UTF-8'));
            echo '</td>';
        }
        echo '<td class="ops"><a class="mini" href="index.php?p=' . e($t) . '&amp;act=edit&amp;id=' . e($r['id'] ?? '') . '">编辑</a>';
        if ($sortable) {
            $id = (string)($r['id'] ?? '');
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
        echo '<form method="post" class="delf" onsubmit="return confirm(\'确定删除这条内容？\')">'
           . '<input type="hidden" name="do" value="delete_item"><input type="hidden" name="p" value="' . e($t) . '">'
           . '<input type="hidden" name="type" value="' . e($t) . '"><input type="hidden" name="id" value="' . e($r['id'] ?? '') . '">'
           . '<button class="mini danger">删除</button></form></td></tr>';
    }
    echo '</table></div>';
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
