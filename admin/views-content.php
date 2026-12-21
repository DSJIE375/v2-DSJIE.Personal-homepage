<?php
/** 后台整站配色 <style>：读站点 theme_color（空/非法返回空串 = 默认黑白灰） */
function admin_palette(): string {
    if (!function_exists('load_data') || !function_exists('theme_palette_css')) return '';
    try {
        $tc = trim((string)(load_data()['site']['theme_color'] ?? ''));
    } catch (Throwable $e) {
        return ''; // 主数据损坏时登录/恢复页照常打开，不在这里打挂
    }
    if (!preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $tc)) return '';
    $hex = strlen($tc) === 4 ? '#' . $tc[1] . $tc[1] . $tc[2] . $tc[2] . $tc[3] . $tc[3] : $tc;
    return theme_palette_css($hex);
}

/* ---------- 登录页 ---------- */
function view_login(string $err): void {
    $siteName = '';
    $site = [];
    if (function_exists('load_data')) {
        try {
            $sd = load_data();
            $site = (array)($sd['site'] ?? []);
            $siteName = trim((string)($site['name'] ?? ''));
        } catch (Throwable $e) {
            // 主数据损坏也要能登录，登录后进恢复页从备份恢复
            if ($err === '') $err = '站点数据文件已损坏：先登录，登录后会进入恢复页，可从备份恢复（原文件已保留，不会被清空）。';
        }
    }
    if ($siteName === '') $siteName = '站点';
    if (trim((string)($site['name'] ?? '')) === '') $site['name'] = $siteName;
    echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"> <!--解除QQ空间限制图片外链-->
<meta name="referrer" content="never">'
       . '<title>后台登录 · ' . e($siteName) . '</title><script>(function(){var m=null;try{m=localStorage.getItem("dsjie_theme")}catch(e){}var d=m==="dark"||(m!=="light"&&window.matchMedia&&window.matchMedia("(prefers-color-scheme: dark)").matches);document.documentElement.setAttribute("data-theme",d?"dark":"light");})();</script><link rel="stylesheet" href="' . asset_url('assets/misans/MiSans.min.css', '../') . '"><link rel="stylesheet" href="' . asset_url('admin/style.css', '../') . '">' . admin_palette() . ($GLOBALS['site_bg_js'] ?? '') . '</head><body class="lbody">'
       . '<form class="lbox" method="post" action="">' . sec_csrf_field()
       . '<div class="llogo" aria-hidden="true">' . logo_markup($site, '../') . '</div>'
       . '<h1>' . e($siteName) . ' 后台</h1><p class="lsub">个人主页 · 内容管理</p>'
       . ($err !== '' ? '<p class="lerr">' . e($err) . '</p>' : '')
       . ((function_exists('feat_totp_enabled') && feat_totp_enabled())
           ? '<div class="ltabs" role="tablist"><button type="button" class="ltab on" data-lmode="pass">密码登录</button><button type="button" class="ltab" data-lmode="code">动态码登录</button></div>'
             . '<input type="hidden" name="login_mode" id="login_mode" value="pass">'
             . '<input name="user" placeholder="账号" autocomplete="username" required autofocus>'
             . '<input name="pass" id="login_pass" type="password" placeholder="密码" autocomplete="current-password" required>'
             . '<input name="totp_code" id="login_code" placeholder="输入6位动态码" autocomplete="one-time-code" inputmode="numeric" style="display:none">'
             . '<script>(function(){var m=document.getElementById("login_mode"),pw=document.getElementById("login_pass"),cd=document.getElementById("login_code");document.querySelectorAll(".ltab").forEach(function(b){b.addEventListener("click",function(){document.querySelectorAll(".ltab").forEach(function(x){x.classList.toggle("on",x===b)});var code=b.dataset.lmode==="code";m.value=code?"code":"pass";pw.style.display=code?"none":"";pw.required=!code;cd.style.display=code?"":"none";cd.required=code;var el=code?cd:pw;el.classList.remove("login-fade");void el.offsetWidth;el.classList.add("login-fade");el.focus();});});})();</script>'
           : '<input name="user" placeholder="账号" autocomplete="username" required autofocus>'
             . '<input name="pass" type="password" placeholder="密码" autocomplete="current-password" required>')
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

/* ---------- 通用字段渲染（短标题 + 人话说明 + 前台位置） ---------- */
function field_input(array $f, string $v, array $ctx = []): void {
    if (($f['type'] ?? '') === 'heading') {
        echo '<div class="fldgroup" id="set-' . e((string)($f['key'] ?? '')) . '">' . e($f['label']) . '</div>';
        return;
    }
    $key = (string)$f['key'];
    echo '<label class="fld" id="set-' . e($key) . '"><span class="fld-title">' . e($f['label']);
    if (!empty($f['where'])) echo ' <em class="fld-where">前台：' . e($f['where']) . '</em>';
    echo '</span>';
    $t = $f['type'];
    if ($t === 'birthdaydate') {
        $dateValue = $v;
        if (preg_match('/^\d{4}-(\d{2})-(\d{2})$/', $dateValue, $dateParts)) $dateValue = $dateParts[1] . '-' . $dateParts[2];
        echo '<input type="text" name="' . e($key) . '" value="' . e($dateValue) . '" placeholder="MM-DD" maxlength="5" pattern="(0[1-9]|1[0-2])-(0[1-9]|[12][0-9]|3[01])" inputmode="numeric">';
    }
    elseif ($t === 'year') echo '<input type="number" name="' . e($key) . '" value="' . e($v) . '" placeholder="例如 2003" min="1900" max="2100" inputmode="numeric">';
    elseif ($t === 'range') {
        $min = (int)($f['min'] ?? 0); $max = (int)($f['max'] ?? 100);
        $cur = is_numeric($v) ? max($min, min($max, (int)$v)) : max($min, min($max, (int)($f['default'] ?? $min)));
        echo '<span class="rangerow" style="display:flex;align-items:center;gap:10px;">'
           . '<input type="range" name="' . e($key) . '" min="' . $min . '" max="' . $max . '" step="1" value="' . $cur . '" style="flex:1;accent-color:var(--t1);height:28px;" aria-label="' . e($f['label']) . '" oninput="this.nextElementSibling.textContent=this.value+\'' . e((string)($f['unit'] ?? '')) . '\'">'
           . '<b style="min-width:44px;text-align:right;font-variant-numeric:tabular-nums;">' . $cur . e((string)($f['unit'] ?? '')) . '</b></span>';
    }
    elseif ($t === 'date') echo '<input type="date" name="' . e($key) . '" value="' . e($v) . '">';
    elseif ($t === 'textarea') echo '<textarea name="' . e($key) . '" rows="4">' . e($v) . '</textarea>';
    elseif ($t === 'big') echo '<textarea name="' . e($key) . '" rows="10">' . e($v) . '</textarea>';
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
           . '<textarea name="' . e($key) . '" class="md-src" rows="16" spellcheck="false" placeholder="支持 Markdown（标题、加粗、列表、代码、表格）；图片可拖入或粘贴。">' . e($v) . '</textarea>'
           . '<div class="md-preview md-body" aria-live="polite"></div>'
           . '</div></div>';
    }
    elseif ($t === 'datetime') {
        $dv = trim($v);
        if ($dv === ADMIN_DRAFT_PUBLISH_AT) $dv = (string)($ctx['publish_at_plan'] ?? '');
        if ($dv !== '' && strtotime($dv) !== false) $dv = date('Y-m-d\TH:i', strtotime($dv));
        echo '<input type="datetime-local" name="' . e($key) . '" value="' . e($dv) . '">';
    }
    elseif ($t === 'html') echo '<textarea name="' . e($key) . '" rows="5">' . e($v) . '</textarea>';
    elseif ($t === 'secret') echo '<input name="' . e($key) . '" type="password" value="" autocomplete="new-password" placeholder="留空保持当前值" data-no-autosave="1">';
    elseif ($t === 'static') echo '<input value="' . e($v) . '" readonly aria-readonly="true" data-no-autosave="1">';
    elseif ($t === 'select') {
        echo '<select name="' . e($key) . '"' . (!empty($ctx['instant']) ? ' data-instant="site:' . e($key) . '"' : '') . '>';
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
            echo '<input type="text" name="resource_url" value="' . e($urlValue) . '" maxlength="2048" placeholder="或填链接：https://example.com/file">';
            if (strpos((string)($f['accept'] ?? ''), 'image') !== false) {
                echo '<button type="button" class="mini media-pick-btn" data-target="resource_url">从媒体库选图</button>';
            }
        }
    }
    elseif ($t === 'color') {
        $cur = preg_match('/^#[0-9a-fA-F]{6}$/', $v) ? $v : '#111827';
        echo '<span class="colorrow">'
           . '<input type="color" class="fcolor" value="' . $cur . '" aria-label="选择颜色">'
           . '<input name="' . e($key) . '" class="fctext" value="' . e($v) . '" placeholder="留空 = 默认黑白灰" spellcheck="false">'
           . '<button type="button" class="fcpick_clear mini" title="清空即恢复默认黑白灰">恢复默认</button></span>';
    }
    else {
        echo '<input name="' . e($key) . '" value="' . e($v) . '"'
           . (in_array($key, ['pic', 'avatar_img', 'bg_image', 'logo', 'avatar'], true) ? ' data-img-field="1"' : '') . '>';
        if (in_array($key, ['pic', 'avatar_img', 'bg_image', 'logo'], true)) {
            echo '<button type="button" class="mini media-pick-btn" data-target="' . e($key) . '">从媒体库选图</button>';
        }
    }
    if (!empty($f['help'])) echo '<small class="hint">' . e($f['help']) . '</small>';
    // 字数上限明示（不加 maxlength 静默截断粘贴；超了保存时会明确提醒并截断）
    if (in_array($t, ['text', 'textarea', 'html', 'big', 'md'], true) && function_exists('fld_limit')) {
        echo '<small class="hint hint-limit">最多 ' . fld_limit($f) . ' 字，超了保存时会提醒并截断</small>';
    }
    // 分类/标签常用项点选
    if (!empty($ctx['chips']) && is_array($ctx['chips'])) {
        echo '<span class="chips" data-chip-for="' . e($key) . '" data-chip-mode="' . e($ctx['chip_mode'] ?? 'single') . '">';
        foreach ($ctx['chips'] as $chip) {
            echo '<button type="button" class="chip" data-chip="' . e($chip) . '">' . e($chip) . '</button>';
        }
        echo '</span>';
    }
    echo '</label>';
}

/** 媒体库选图面板（编辑页内嵌，点图填入目标字段） */
function media_picker_html(array $data): void {
    // 选图面板只列图片（媒体库现在含音乐/歌词/文件等，不能混进来）
    $rows = array_values(array_filter(admin_media_list($data), static function ($r) {
        return ($r['kind'] ?? 'image') === 'image' && empty($r['external']) && empty($r['missing']);
    }));
    echo '<div class="media-picker" hidden><div class="media-picker-head"><b>从媒体库选图</b>'
        . '<button type="button" class="mini media-picker-close">关闭</button></div>';
    if (!$rows) {
        echo '<p class="hint">媒体库还没有图片，先上传一张，或直接把图片拖进编辑框。</p>';
    } else {
        echo '<div class="media-picker-grid">';
        foreach (array_slice($rows, 0, 60) as $r) {
            echo '<button type="button" class="media-pick-item" data-path="' . e($r['rel']) . '" title="' . e($r['rel']) . '">'
                . '<img src="../' . e($r['rel']) . '" alt="" loading="lazy"></button>';
        }
        echo '</div>';
    }
    echo '</div>';
}

/** 列表表头短列名 */
function list_col_label(array $f): string {
    $label = (string)($f['label'] ?? '');
    $short = preg_replace('/[（(][^）)]*[）)]/u', '', $label);
    $short = trim((string)$short);
    if ($short === '') $short = (string)($f['key'] ?? '');
    return mb_substr($short, 0, 8, 'UTF-8');
}

/* ---------- 列表视图：状态一眼可见，可预览/复制/编辑/删除 ---------- */
function view_list(string $t, array $defs, array $rows): void {
    $sortable = in_array($t, content_sort_types(), true);
    $mode = (string)($GLOBALS['data']['_sort_modes'][$t] ?? 'date');
    $cols = [];
    foreach ($defs['fields'] as $f) {
        if (($f['type'] ?? '') === 'heading') continue;
        if (array_key_exists('list', $f) && $f['list'] === false) continue;
        $cols[] = $f;
    }
    // 列表只留最要紧的几列，手机上不挤
    $cols = array_slice($cols, 0, 4);
    $firstKey = (string)($cols[0]['key'] ?? 'title');
    $stateCounts = ['live' => 0, 'draft' => 0, 'scheduled' => 0];
    foreach ($rows as $r) $stateCounts[admin_item_state($r)]++;

    // 列表页按钮直接新增当前类型，不再弹与顶部全局「＋ 新增」相同的全菜单
    $newLabels = ['works' => '作品', 'essays' => '笔记', 'gallery' => '图库图片',
        'updates' => '动态', 'downloads' => '下载文件', 'friends' => '友链'];
    $newLabel = $newLabels[$t] ?? $defs['label'];
    echo '<div class="panel"><div class="ptop"><h2>' . e($defs['label']) . ' <span class="num">共 ' . count($rows) . ' 条 · 已发布 ' . $stateCounts['live']
        . ($stateCounts['draft'] ? ' · 草稿 ' . $stateCounts['draft'] : '')
        . ($stateCounts['scheduled'] ? ' · 定时 ' . $stateCounts['scheduled'] : '') . '</span></h2>'
        . '<a class="btn" href="index.php?p=' . e($t) . '&amp;act=new">＋ 新增' . e($newLabel) . '</a></div>';
    if ($sortable) {
        echo '<form method="post" class="sortmode"><input type="hidden" name="do" value="save_sort_mode">'
           . '<input type="hidden" name="p" value="' . e($t) . '"><input type="hidden" name="type" value="' . e($t) . '">'
           . '<label>前台排序 <select name="sort_mode" data-instant="sort:' . e($t) . '" data-instant-reload="1"><option value="date"' . ($mode === 'date' ? ' selected' : '') . '>最新日期优先</option>'
           . '<option value="manual"' . ($mode === 'manual' ? ' selected' : '') . '>手动排序</option></select></label>'
           . '<small>切换后自动保存。置顶最前，其次精选；手动模式可用上下按钮调整。</small></form>';
    }
    if (!$rows) {
        $emptyHints = [
            'works' => '填标题和简介就能发布。',
            'essays' => '只填标题和正文就能发布。',
            'gallery' => '上传图片、写一句图片说明就能发布。',
            'updates' => '填标题就能发布，补充说明可留空。',
            'downloads' => '上传文件（或填文件链接）、填文件名就能发布。',
            'friends' => '填对方站点名称和网址就能发布。',
        ];
        echo ui_empty_block('还没有' . $defs['label'], '点右上角「＋ 新增' . $newLabel . '」，' . ($emptyHints[$t] ?? '填好必填项就能发布。'), 'empty',
            '<a class="btn" href="index.php?p=' . e($t) . '&amp;act=new">＋ 新增' . e($newLabel) . '</a>');
        echo '</div>';
        return;
    }

    echo '<form method="post" id="batchForm-' . e($t) . '" class="batchbar" onsubmit="return !!document.querySelector(\'.pickitem[form=\\\'batchForm-' . e($t) . '\\\']:checked\')">'
       . '<input type="hidden" name="do" value="batch_action"><input type="hidden" name="p" value="' . e($t) . '">'
       . '<input type="hidden" name="type" value="' . e($t) . '">'
       . '<span class="bcount" id="batchCount-' . e($t) . '">已选 0 条</span>'
       . '<button class="mini danger" name="batch" value="delete" type="submit" disabled data-confirm="选中的内容会移入回收站，7 天内可恢复。继续？">批量删除</button>'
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

    echo '<div class="tblwrap"><table class="tbl tbl-list"><thead><tr><th class="pick"><input type="checkbox" class="pickall" data-target="batchForm-' . e($t) . '" aria-label="全选"></th><th class="col-status">状态</th>';
    foreach ($cols as $f) echo '<th class="col-' . e(preg_replace('/[^a-z0-9_-]/i', '', (string)$f['key'])) . '" title="' . e((string)($f['label'] ?? '')) . '">' . e(list_col_label($f)) . '</th>';
    echo '<th class="ops">操作</th></tr></thead><tbody>';
    foreach ($rows as $rowIndex => $r) {
        $rid = (string)($r['id'] ?? '');
        $state = admin_item_state($r);
        echo '<tr' . ($state !== 'live' ? ' class="row-' . $state . '"' : '') . '>';
        echo '<td class="pick" data-label="选择"><input type="checkbox" class="pickitem" name="ids[]" value="' . e($rid) . '" form="batchForm-' . e($t) . '" aria-label="选中这条"></td>';
        echo '<td class="col-status" data-label="状态">' . ui_status_badge($state, $state === 'scheduled' ? (string)($r['publish_at'] ?? '') : '') . '</td>';
        foreach ($cols as $f) {
            $v = (string)($r[$f['key']] ?? '');
            echo '<td class="col-' . e(preg_replace('/[^a-z0-9_-]/i', '', (string)$f['key'])) . '" data-label="' . e($f['label']) . '">';
            if ($f['type'] === 'upload' && $v !== '') {
                if (($f['dir'] ?? '') === 'uploads') echo '<img class="thumb" src="../' . e(media_thumb($v, 120)) . '" alt="" loading="lazy" decoding="async">';
                else echo '<a href="../' . e($v) . '" target="_blank">' . e(basename($v)) . '</a>';
            } elseif ($f['key'] === 'avatar' && preg_match('#^(https?:)?//#i', $v)) {
                echo '<img class="thumb avth" src="' . e($v) . '" alt="" loading="lazy">';
            } else {
                // 日期列与前台统一 YYYY-MM-DD；长文本截断带省略号（CSS 两行截断之外，80 字硬切也不能静默）
                if ($f['key'] === 'date') $v = content_date_display($v);
                $text = mb_substr($v, 0, 80, 'UTF-8') . (mb_strlen($v, 'UTF-8') > 80 ? '…' : '');
                echo $text === '' ? '<span class="cell-empty">—</span>' : '<span class="cellclamp">' . e($text) . '</span>';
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
        echo '<td class="ops">'
            . '<a class="mini" href="index.php?p=' . e($t) . '&amp;act=preview&amp;id=' . e($rid) . '">预览</a>'
            . '<a class="mini" href="index.php?p=' . e($t) . '&amp;act=edit&amp;id=' . e($rid) . '">编辑</a>'
            . '<form method="post" class="sortaction"><input type="hidden" name="do" value="copy_item">'
            . '<input type="hidden" name="p" value="' . e($t) . '"><input type="hidden" name="type" value="' . e($t) . '">'
            . '<input type="hidden" name="id" value="' . e($rid) . '"><button class="mini" type="submit" title="复制一份为草稿">复制</button></form>';
        if ($sortable) {
            $pinned = !empty($r['pinned']);
            echo '<form method="post" class="sortaction"><input type="hidden" name="do" value="toggle_pin">'
               . '<input type="hidden" name="p" value="' . e($t) . '"><input type="hidden" name="type" value="' . e($t) . '">'
               . '<input type="hidden" name="id" value="' . e($rid) . '"><button class="mini' . ($pinned ? ' pin-on' : '') . '" type="submit">'
               . ($pinned ? '取消置顶' : '置顶') . '</button></form>';
            $featured = !empty($r['featured']);
            echo '<form method="post" class="sortaction"><input type="hidden" name="do" value="toggle_featured">'
               . '<input type="hidden" name="p" value="' . e($t) . '"><input type="hidden" name="type" value="' . e($t) . '">'
               . '<input type="hidden" name="id" value="' . e($rid) . '"><button class="mini' . ($featured ? ' pin-on' : '') . '" type="submit" title="精选会排在置顶之后、普通内容之前，前台带「精选」角标">'
               . ($featured ? '取消精选' : '精选') . '</button></form>';
            if ($mode === 'manual') {
                // 手动移动不能跨越置顶/精选分组（分组由排序规则决定）
                $rank = static function (array $row): int {
                    return !empty($row['pinned']) ? 2 : (!empty($row['featured']) ? 1 : 0);
                };
                foreach (['up' => '↑', 'down' => '↓'] as $direction => $label) {
                    $disabled = ($direction === 'up' && ($rowIndex === 0 || $rank($rows[$rowIndex - 1]) !== $rank($r)))
                        || ($direction === 'down' && (!isset($rows[$rowIndex + 1]) || $rank($rows[$rowIndex + 1]) !== $rank($r)));
                    echo '<form method="post" class="sortaction"><input type="hidden" name="do" value="move_item">'
                       . '<input type="hidden" name="p" value="' . e($t) . '"><input type="hidden" name="type" value="' . e($t) . '">'
                       . '<input type="hidden" name="id" value="' . e($rid) . '"><input type="hidden" name="direction" value="' . $direction . '">'
                       . '<button class="mini" type="submit" data-no-dirty="1" ' . ($disabled ? 'disabled' : '') . ' aria-label="' . ($direction === 'up' ? '上移' : '下移') . '">' . $label . '</button></form>';
                }
            }
        }
        echo '<form method="post" class="delf" data-confirm="删除后进回收站，7 天内可恢复。继续？">'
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

/* ---------- 新增 / 编辑表单：先露核心字段，高级选项折叠 ---------- */
function view_form(string $t, array $defs, array $item): void {
    $isNew = (($item['id'] ?? '') === '');
    $data = $GLOBALS['data'] ?? load_data();
    // 校验失败回填（post-router 把刚填的内容暂存 session）
    $old = $_SESSION['admin_old'] ?? null;
    if (is_array($old) && ($old['type'] ?? '') === $t && (string)($old['id'] ?? '') === (string)($item['id'] ?? '')) {
        $item = array_merge($item, (array)($old['item'] ?? []));
        unset($_SESSION['admin_old']);
    }
    // 新增默认值：日期填今天；图库可从媒体库带图进来
    if ($isNew) {
        if (empty($item['date'])) {
            $item['date'] = $t === 'gallery' ? date('Y-m') : date('Y-m-d');
        }
        if ($t === 'gallery' && !empty($_GET['img'])) {
            $img = ltrim((string)$_GET['img'], '/');
            if (strpos($img, 'uploads/') === 0 && strpos($img, '..') === false) $item['img'] = $img;
        }
    }
    $state = $isNew ? 'new' : admin_item_state($item);
    echo '<div class="panel"><div class="ptop"><h2>' . e($defs['label']) . ' · ' . ($isNew ? '新增' : '编辑')
        . ($state === 'draft' ? ' ' . ui_status_badge('draft') : '') . '</h2>'
        . '<a class="btn ghost" href="index.php?p=' . e($t) . '">← 返回列表</a></div>'
        . '<p class="hint form-lead">' . e([
            'works' => '填写标题和简介即可发布，日期已设为今天。SEO 与定时发布见「高级选项」；草稿自动保存到本机。',
            'essays' => '填写标题和正文即可发布，日期已设为今天，摘要留空自动生成。SEO 与定时发布见「高级选项」；草稿自动保存到本机。',
            'gallery' => '上传图片并填写说明即可发布，日期已设为本月。定时发布见「高级选项」；草稿自动保存到本机。',
            'updates' => '填写标题即可发布，补充说明可留空，日期已设为今天。定时发布见「高级选项」；草稿自动保存到本机。',
            'downloads' => '上传文件（或填写链接）并填写文件名即可发布，日期已设为今天。定时发布见「高级选项」；草稿自动保存到本机。',
            'friends' => '填写名称和网址即可发布，日期已设为今天；草稿自动保存到本机。',
        ][$t] ?? '填写必填项即可发布；草稿自动保存到本机。') . '</p>'
        . '<form method="post" class="fbox" enctype="multipart/form-data" data-autosave="item-' . e($t) . '-' . e((string)($item['id'] ?? 'new')) . '">'
        . '<input type="hidden" name="do" value="save_item"><input type="hidden" name="type" value="' . e($t) . '">'
        . '<input type="hidden" name="p" value="' . e($t) . '"><input type="hidden" name="id" value="' . e($item['id'] ?? '') . '">'
        . '<div class="autosave-bar" hidden></div>';

    $inAdv = false;
    foreach ($defs['fields'] as $f) {
        if (($f['type'] ?? '') === 'heading') {
            if (!empty($f['adv']) && !$inAdv) {
                echo '<details class="adv-box"><summary>' . e($f['label']) . '<span>不填也能发布，点开再改</span></summary>';
                $inAdv = true;
                continue;
            }
            if ($inAdv) { echo '</details>'; $inAdv = false; }
            field_input($f, '');
            continue;
        }
        $ctx = ['publish_at_plan' => (string)($item['publish_at_plan'] ?? '')];
        if ($f['key'] === 'cat') $ctx += ['chips' => admin_common_terms($data, $t, 'cat'), 'chip_mode' => 'single'];
        if ($f['key'] === 'tags') $ctx += ['chips' => admin_common_terms($data, $t, 'tags'), 'chip_mode' => 'multi'];
        field_input($f, (string)($item[$f['key']] ?? ''), $ctx);
    }
    if ($inAdv) echo '</details>';

    echo '<div class="fbtns sticky-save">'
        . '<button class="btn ghost" name="save_mode" value="draft" type="submit">存草稿</button>'
        . '<button class="btn" name="save_mode" value="publish" type="submit">' . ($state === 'draft' || $isNew ? '发布' : '保存并发布') . '</button>'
        . '<span class="save-note">草稿仅后台可见；发布后立即或按定时时间在前台显示。</span>'
        . '</div></form>';
    media_picker_html($data);
    echo '</div>';
    if (!$isNew) feat_versions_admin_html($t, (string)($item['id'] ?? ''));
    color_js();
}
