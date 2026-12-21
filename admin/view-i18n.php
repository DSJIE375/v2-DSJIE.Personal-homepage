<?php
/**
 * 后台 · 多语言（kind = i18n）
 * ------------------------------------------------------------------
 * 语言列表：内置 4 种 + 自建语言，显示覆盖率
 * 词条编辑：逐条改译文、只看缺译、新增自定义词条
 * 导入导出：语言包是纯 JSON，换服务器可以直接搬
 *
 * 语言包存放：data/i18n.json（跟着整站备份一起打包，不进程序包，升级不会覆盖）
 */
require_once __DIR__ . '/../inc/i18n.php';

/* ---------------- POST ---------------- */
function admin_post_i18n(string $do, array &$data, string $m): ?string {
    if (strpos($do, 'i18n_') !== 0) return null;

    if ($do === 'i18n_add_lang') {
        $r = i18n_add_lang(
            (string)($_POST['code'] ?? ''),
            (string)($_POST['label'] ?? ''),
            (string)($_POST['html'] ?? ''),
            (string)($_POST['base'] ?? 'en')
        );
        return $r['msg'];
    }

    if ($do === 'i18n_del_lang') {
        $r = i18n_delete_lang((string)($_POST['code'] ?? ''));
        return $r['msg'];
    }

    if ($do === 'i18n_toggle_lang') {
        $r = i18n_set_lang_enabled((string)($_POST['code'] ?? ''), !empty($_POST['enable']));
        return $r['msg'];
    }

    if ($do === 'i18n_save_lang') {
        $code = (string)($_POST['code'] ?? '');
        $langs = i18n_langs();
        if (!isset($langs[$code])) return '没有这个语言。';
        $store = i18n_store();
        if (!isset($store['langs'][$code]) || !is_array($store['langs'][$code])) $store['langs'][$code] = [];
        $label = trim(strip_tags((string)($_POST['label'] ?? '')));
        $html = trim(strip_tags((string)($_POST['html'] ?? '')));
        if ($label !== '') $store['langs'][$code]['label'] = $label;
        if ($html !== '') $store['langs'][$code]['html'] = $html;
        return i18n_store_write($store) ? '语言信息已更新。' : '写入 data/i18n.json 失败，请确认 data/ 目录可写。';
    }

    if ($do === 'i18n_save_dict') {
        $code = (string)($_POST['lang'] ?? '');
        $keys = (array)($_POST['keys'] ?? []);
        $vals = (array)($_POST['tr'] ?? []);
        $map = [];
        foreach ($keys as $i => $k) {
            $k = (string)$k;
            if ($k === '') continue;
            $map[$k] = (string)($vals[$i] ?? '');
        }
        $r = i18n_bulk_set($code, $map);
        return $r['msg'];
    }

    if ($do === 'i18n_add_key') {
        $r = i18n_add_key(
            (string)($_POST['zh'] ?? ''),
            (string)($_POST['lang'] ?? 'en'),
            (string)($_POST['text'] ?? '')
        );
        return $r['msg'];
    }

    if ($do === 'i18n_del_key') {
        $r = i18n_del_key((string)($_POST['zh'] ?? ''));
        return $r['msg'];
    }

    if ($do === 'i18n_fill') {
        $r = i18n_fill_missing((string)($_POST['lang'] ?? ''), (string)($_POST['from'] ?? 'en'));
        return $r['msg'];
    }

    if ($do === 'i18n_import') {
        if (empty($_FILES['file']['tmp_name']) || !is_uploaded_file($_FILES['file']['tmp_name'])) {
            return '没有收到文件，重新选一下语言包（.json）。';
        }
        $raw = (string)@file_get_contents($_FILES['file']['tmp_name']);
        if ($raw === '' || strlen($raw) > 4 * 1024 * 1024) return '文件是空的，或者超过 4MB。';
        $in = json_decode($raw, true);
        if (!is_array($in)) return '这个文件不是合法的 JSON。';
        $r = i18n_import($in);
        return $r['msg'];
    }

    return $m;
}

/* ---------------- 视图 ---------------- */
function view_i18n(): void {
    $langs = i18n_langs();
    $tab = (string)($_GET['tab'] ?? 'langs');
    if ($tab !== 'keys') $tab = 'langs';
    $lang = (string)($_GET['lang'] ?? 'en');
    if (!isset($langs[$lang])) $lang = isset($langs['en']) ? 'en' : 'zh';

    echo '<style>
.i18n-hint{font-size:12.5px;color:var(--t3);line-height:1.8;margin:0 0 14px;}
.i18n-bar{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:0 0 14px;}
.i18n-chip{display:inline-flex;align-items:center;gap:6px;font-size:12.5px;border:1px solid var(--border);border-radius:999px;padding:5px 11px;color:var(--t2);text-decoration:none;background:var(--card);}
.i18n-chip.on{background:var(--t1);color:var(--btntx);border-color:transparent;}
.i18n-tabs{display:flex;gap:8px;margin:0 0 16px;}
.i18n-tabs a{font-size:13px;padding:7px 15px;border-radius:999px;border:1px solid var(--border);color:var(--t2);text-decoration:none;}
.i18n-tabs a.on{background:var(--t1);color:var(--btntx);border-color:transparent;}
.i18n-cov{display:inline-flex;align-items:center;gap:8px;min-width:150px;}
.i18n-cov i{display:block;width:90px;height:6px;border-radius:99px;background:var(--tint);overflow:hidden;}
.i18n-cov i b{display:block;height:100%;background:var(--t1);border-radius:99px;}
.i18n-cov em{font-style:normal;font-size:12px;color:var(--t2);}
.i18n-form{display:flex;flex-wrap:wrap;gap:8px;align-items:flex-end;margin-top:12px;}
.i18n-form label{display:flex;flex-direction:column;gap:5px;font-size:13px;font-weight:700;color:var(--t1);}
.i18n-form input,.i18n-form select{height:32px;border:1px solid var(--border);border-radius:8px;background:var(--card);color:var(--t1);font-size:12.5px;padding:0 9px;outline:none;}
.i18n-form input[type=text]{min-width:140px;}
.i18n-tbl textarea{width:100%;min-height:36px;border:1px solid var(--border);border-radius:8px;background:var(--card);color:var(--t1);font-size:12.5px;line-height:1.6;padding:7px 9px;outline:none;resize:vertical;font-family:inherit;}
.i18n-tbl textarea:focus{border-color:var(--t1);}
.i18n-src{font-size:13px;color:var(--t1);line-height:1.6;word-break:break-word;max-width:340px;}
.i18n-badge{display:inline-block;font-size:10.5px;padding:1px 7px;border-radius:999px;border:1px solid var(--border);color:var(--t3);margin-left:6px;vertical-align:middle;}
.i18n-badge.mine{border-color:var(--t1);color:var(--t1);}
.i18n-pager{display:flex;gap:6px;flex-wrap:wrap;margin:12px 0 0;font-size:12.5px;align-items:center;}
.i18n-pager a,.i18n-pager span{padding:4px 10px;border-radius:8px;border:1px solid var(--border);color:var(--t2);text-decoration:none;}
.i18n-pager .on{background:var(--t1);color:var(--btntx);border-color:transparent;}
.i18n-tbl td{vertical-align:middle;}
.i18n-act{display:flex;gap:6px;flex-wrap:wrap;align-items:center;}
.i18n-note{background:var(--tint);border-radius:12px;padding:11px 14px;font-size:12.5px;color:var(--t2);line-height:1.8;margin:0 0 14px;}
.i18n-note b{color:var(--t1);}
@media(max-width:767px){.i18n-src{max-width:none;}.i18n-tbl textarea{min-height:44px;font-size:14px;}}
</style>';

    echo '<div class="panel"><div class="ptop"><h2>多语言 <span class="num">' . count($langs) . ' 种语言 · 词条 ' . count(i18n_dict()) . ' 条</span></h2></div>'
        . '<p class="i18n-hint">语言包保存在 data/i18n.json，随整站备份打包，升级不会覆盖。</p>'
        . '<div class="i18n-tabs">'
        . '<a class="' . ($tab === 'langs' ? 'on' : '') . '" href="index.php?p=langs">语言与覆盖率</a>'
        . '<a class="' . ($tab === 'keys' ? 'on' : '') . '" href="index.php?p=langs&amp;tab=keys&amp;lang=' . e($lang) . '">词条编辑</a>'
        . '</div>';

    if ($tab === 'langs') view_i18n_langs($langs);
    else view_i18n_keys($langs, $lang);

    echo '</div>';
}

/* ---------------- 语言列表 ---------------- */
function view_i18n_langs(array $langs): void {
    echo '<div class="i18n-note"><b>为什么有些字切换了还是中文？</b><br>'
        . '① 自行撰写的内容默认保留原文；如需翻译，请在「词条编辑」中添加。<br>'
        . '② 新增语言需补充译文，建议先复制 English 再逐条修改。</div>';

    echo '<table class="tbl i18n-tbl"><tr><th>语言</th><th>代码</th><th>HTML lang</th><th>覆盖率</th><th>状态</th><th class="ops">操作</th></tr>';
    foreach ($langs as $code => $meta) {
        $cov = i18n_coverage($code);
        $pct = $code === 'zh' ? 100 : $cov['percent'];
        echo '<tr>'
            . '<td data-label="语言"><b>' . e((string)$meta['label']) . '</b>' . (!empty($meta['builtin']) ? '<span class="i18n-badge">内置</span>' : '<span class="i18n-badge mine">自建</span>') . '</td>'
            . '<td data-label="代码"><code>' . e((string)$code) . '</code></td>'
            . '<td data-label="HTML lang">' . e((string)$meta['html']) . '</td>'
            . '<td data-label="覆盖率"><span class="i18n-cov"><i><b style="width:' . (int)$pct . '%"></b></i><em>' . (int)$pct . '%（' . ($code === 'zh' ? (int)$cov['total'] : (int)$cov['done']) . '/' . (int)$cov['total'] . '）</em></span></td>'
            . '<td data-label="状态">' . (!empty($meta['enabled']) ? '启用' : '<span style="color:var(--t3)">已停用</span>') . '</td>'
            . '<td class="ops"><div class="i18n-act">'
            . '<a class="mini" href="index.php?p=langs&amp;tab=keys&amp;lang=' . e((string)$code) . '">编辑词条</a>';

        if ($code !== 'zh') {
            echo '<form method="post"><input type="hidden" name="do" value="i18n_toggle_lang"><input type="hidden" name="p" value="langs">'
                . '<input type="hidden" name="code" value="' . e((string)$code) . '">'
                . (!empty($meta['enabled'])
                    ? '<input type="hidden" name="enable" value="0"><button class="mini" type="submit" formnovalidate>停用</button>'
                    : '<input type="hidden" name="enable" value="1"><button class="mini" type="submit" formnovalidate>启用</button>')
                . '</form>';
        }
        if (empty($meta['builtin'])) {
            echo '<form method="post" data-confirm="删除这个语言？它的全部译文会一起删除，无法恢复。"><input type="hidden" name="do" value="i18n_del_lang"><input type="hidden" name="p" value="langs">'
                . '<input type="hidden" name="code" value="' . e((string)$code) . '"><button class="mini danger" type="submit" formnovalidate>删除</button></form>';
        }
        echo '</div></td></tr>';
    }
    echo '</table>';

    // 新增语言
    echo '<div style="border-top:1px solid var(--border);margin-top:20px;padding-top:18px;">'
        . '<h3 style="font-size:14px;margin:0 0 6px;">添加语言</h3>'
        . '<p class="i18n-hint" style="margin-bottom:8px;">语言代码使用标准小写形式（如 fr、es、de、ru），中文地区可用 zh-TW。「复制自」建议保留 English，避免切换后无译文。</p>'
        . '<form method="post" class="i18n-form"><input type="hidden" name="do" value="i18n_add_lang"><input type="hidden" name="p" value="langs">'
        . '<label>语言代码<input type="text" name="code" placeholder="fr" maxlength="12" required></label>'
        . '<label>显示名称<input type="text" name="label" placeholder="Français" maxlength="24" required></label>'
        . '<label>HTML lang<input type="text" name="html" placeholder="fr（留空=同代码）" maxlength="16"></label>'
        . '<label>复制自<select name="base">';
    foreach ($langs as $code => $meta) {
        if ($code === 'zh') continue;
        echo '<option value="' . e((string)$code) . '"' . ($code === 'en' ? ' selected' : '') . '>' . e((string)$meta['label']) . '</option>';
    }
    echo '</select></label><button class="btn" type="submit">添加语言</button></form></div>';

    // 导入导出
    echo '<div style="border-top:1px solid var(--border);margin-top:20px;padding-top:18px;">'
        . '<h3 style="font-size:14px;margin:0 0 6px;">导入 / 导出语言包</h3>'
        . '<p class="i18n-hint" style="margin-bottom:8px;">导出的 JSON 仅含自建语言与已修改译文，可在其他服务器直接导入。</p>'
        . '<div class="i18n-bar">'
        . '<a class="mini" href="index.php?p=langs&amp;export=1">导出语言包</a>'
        . '<form method="post" enctype="multipart/form-data" class="i18n-form" style="margin:0;">'
        . '<input type="hidden" name="do" value="i18n_import"><input type="hidden" name="p" value="langs">'
        . '<label>选择 JSON<input type="file" name="file" accept=".json,application/json" required style="height:auto;padding:6px;"></label>'
        . '<button class="mini" type="submit">导入（合并）</button></form>'
        . '</div></div>';
}

/* ---------------- 词条编辑 ---------------- */
function view_i18n_keys(array $langs, string $lang): void {
    $dict = i18n_dict();
    $custom = array_flip(i18n_custom_keys());
    $meta = $langs[$lang];

    $q = trim((string)($_GET['q'] ?? ''));
    $onlyMissing = !empty($_GET['missing']);
    $rows = [];
    foreach ($dict as $zh => $trans) {
        $text = (string)($trans[$lang] ?? '');
        if ($q !== '' && mb_stripos((string)$zh, $q, 0, 'UTF-8') === false && mb_stripos($text, $q, 0, 'UTF-8') === false) continue;
        if ($onlyMissing && $text !== '') continue;
        $rows[] = ['zh' => (string)$zh, 'text' => $text];
    }

    $total = count($rows);
    $per = 40;
    $pages = max(1, (int)ceil($total / $per));
    $page = max(1, min($pages, (int)($_GET['pg'] ?? 1)));
    $slice = array_slice($rows, ($page - 1) * $per, $per);
    $cov = i18n_coverage($lang);

    // 语言切换 chips
    echo '<div class="i18n-bar">';
    foreach ($langs as $code => $m) {
        echo '<a class="i18n-chip' . ($code === $lang ? ' on' : '') . '" href="index.php?p=langs&amp;tab=keys&amp;lang=' . e((string)$code) . '">'
            . e((string)$m['label']) . '<span style="opacity:.65">' . ($code === 'zh' ? '' : i18n_coverage((string)$code)['percent'] . '%') . '</span></a>';
    }
    echo '</div>';

    if ($lang === 'zh') {
        echo '<div class="i18n-note">中文为原文语言，无需翻译。切换到其他语言后可编辑译文。</div>';
    } else {
        echo '<p class="i18n-hint">正在编辑 <b>' . e((string)$meta['label']) . '</b>：已翻译 ' . (int)$cov['done'] . ' / ' . (int)$cov['total'] . ' 条。'
            . '留空 = 自动回退到 ' . e((string)($langs[$meta['base'] ?? 'en']['label'] ?? 'English')) . '，再缺就回退中文。</p>';
    }

    // 搜索 / 过滤
    echo '<form method="get" class="i18n-form" style="margin:0 0 14px;">'
        . '<input type="hidden" name="p" value="langs"><input type="hidden" name="tab" value="keys"><input type="hidden" name="lang" value="' . e($lang) . '">'
        . '<label>搜索原文或译文<input type="text" name="q" value="' . e($q) . '" placeholder="例如：留言 / Message"></label>'
        . '<label style="flex-direction:row;align-items:center;gap:6px;height:32px;color:var(--t2);font-size:12.5px;">'
        . '<input type="checkbox" name="missing" value="1"' . ($onlyMissing ? ' checked' : '') . ' style="height:auto;"> 只看未翻译</label>'
        . '<button class="mini" type="submit">筛选</button>'
        . '<a class="mini" href="index.php?p=langs&amp;tab=keys&amp;lang=' . e($lang) . '">重置</a></form>';

    if (!$slice) {
        $clearUrl = 'index.php?p=langs&amp;tab=keys&amp;lang=' . e($lang);
        if ($q !== '') {
            echo '<div class="i18n-note">没有找到和「' . e($q) . '」匹配的词条。换个关键词试试（原文或译文都能搜），'
                . '或<a href="' . $clearUrl . '">清除搜索</a>看全部词条。</div>';
        } elseif ($onlyMissing) {
            echo '<div class="i18n-note">没有未翻译的词条，这一页已经翻完了。'
                . '<a href="' . $clearUrl . '">清除筛选</a>看全部词条。</div>';
        } else {
            echo '<div class="i18n-note">没有匹配的词条。<a href="' . $clearUrl . '">清除筛选</a>看全部词条。</div>';
        }
    } else {
        echo '<form method="post"><input type="hidden" name="do" value="i18n_save_dict"><input type="hidden" name="p" value="langs">'
            . '<input type="hidden" name="lang" value="' . e($lang) . '">'
            . '<input type="hidden" name="ret_tab" value="keys"><input type="hidden" name="ret_lang" value="' . e($lang) . '">'
            . '<input type="hidden" name="ret_q" value="' . e($q) . '"><input type="hidden" name="ret_pg" value="' . (int)$page . '">'
            . ($onlyMissing ? '<input type="hidden" name="ret_missing" value="1">' : '')
            . '<div class="tblwrap"><table class="tbl i18n-tbl"><thead><tr><th style="width:42%">原文</th><th style="width:48%">译文（' . e((string)$meta['label']) . '）</th><th style="width:10%"></th></tr></thead><tbody>';
        foreach ($slice as $row) {
            $isCustom = isset($custom[$row['zh']]);
            echo '<tr><td data-label="原文"><div class="i18n-src">' . e($row['zh'])
                . ($isCustom ? '<span class="i18n-badge mine">自定义</span>' : '') . '</div>'
                . '<input type="hidden" name="keys[]" value="' . e($row['zh']) . '"></td>'
                . '<td data-label="译文"><textarea name="tr[]" inputmode="text" spellcheck="false">' . e($row['text']) . '</textarea></td>'
                . '<td class="ops">' . ($isCustom
                    ? '<button class="mini danger js-i18n-del" type="submit" name="do" value="i18n_del_key" formnovalidate data-key="' . e($row['zh']) . '">删除</button>'
                    : '') . '</td></tr>';
        }
        echo '</tbody></table></div>'
            . '<input type="hidden" name="zh" value="" id="i18nDelKey">'
            . '<div style="display:flex;gap:8px;align-items:center;margin-top:12px;"><button class="btn" type="submit">保存本页译文</button>'
            . '<span class="i18n-hint" style="margin:0;">' . count($slice) . ' 条 / 共 ' . $total . ' 条</span></div>'
            . '</form>'
            . '<script>(function(){document.querySelectorAll(".js-i18n-del").forEach(function(b){b.addEventListener("click",function(){var f=document.getElementById("i18nDelKey");if(f)f.value=b.getAttribute("data-key")||"";});});})();</script>';
    }

    // 分页
    if ($pages > 1) {
        echo '<div class="i18n-pager">';
        $qs = 'index.php?p=langs&tab=keys&lang=' . rawurlencode($lang) . '&q=' . rawurlencode($q) . ($onlyMissing ? '&missing=1' : '');
        if ($page > 1) echo '<a href="' . e($qs . '&pg=' . ($page - 1)) . '">上一页</a>';
        $from = max(1, $page - 3); $to = min($pages, $page + 3);
        if ($from > 1) echo '<a href="' . e($qs . '&pg=1') . '">1</a>' . ($from > 2 ? '<span>…</span>' : '');
        for ($i = $from; $i <= $to; $i++) {
            echo $i === $page ? '<span class="on">' . $i . '</span>' : '<a href="' . e($qs . '&pg=' . $i) . '">' . $i . '</a>';
        }
        if ($to < $pages) echo ($to < $pages - 1 ? '<span>…</span>' : '') . '<a href="' . e($qs . '&pg=' . $pages) . '">' . $pages . '</a>';
        if ($page < $pages) echo '<a href="' . e($qs . '&pg=' . ($page + 1)) . '">下一页</a>';
        echo '</div>';
    }

    // 补齐 + 新增词条
    if ($lang !== 'zh') {
        echo '<div style="border-top:1px solid var(--border);margin-top:20px;padding-top:18px;">'
            . '<h3 style="font-size:14px;margin:0 0 6px;">补齐未翻译</h3>'
            . '<p class="i18n-hint" style="margin-bottom:8px;">将其他语言的译文复制到空缺处，不覆盖已修改内容。</p>'
            . '<form method="post" class="i18n-form" style="margin:0;"><input type="hidden" name="do" value="i18n_fill"><input type="hidden" name="p" value="langs">'
            . '<input type="hidden" name="lang" value="' . e($lang) . '">'
            . '<label>从<select name="from">';
        foreach ($langs as $code => $m) {
            if ($code === $lang) continue;
            echo '<option value="' . e((string)$code) . '"' . ($code === ($meta['base'] ?? 'en') ? ' selected' : '') . '>' . e((string)$m['label']) . '</option>';
        }
        echo '</select></label><button class="mini" type="submit">补齐</button></form></div>';
    }

    echo '<div style="border-top:1px solid var(--border);margin-top:20px;padding-top:18px;">'
        . '<h3 style="font-size:14px;margin:0 0 6px;">添加自定义词条</h3>'
        . '<p class="i18n-hint" style="margin-bottom:8px;">可添加站点名、口号、板块标题、笔记正文等任意文本。原文须与页面显示一致（标点、空格计入）；首尾标点差异会自动忽略。</p>'
        . '<form method="post" class="i18n-form" style="margin:0;"><input type="hidden" name="do" value="i18n_add_key"><input type="hidden" name="p" value="langs">'
        . '<input type="hidden" name="lang" value="' . e($lang) . '">'
        . '<input type="hidden" name="ret_tab" value="keys"><input type="hidden" name="ret_lang" value="' . e($lang) . '">'
        . '<input type="hidden" name="ret_q" value="' . e($q) . '">'
        . '<label>原文<input type="text" name="zh" placeholder="例如：欢迎来到我的主页" maxlength="200" required style="min-width:220px;"></label>'
        . '<label>译文（' . e((string)$meta['label']) . '）<input type="text" name="text" placeholder="Translation" maxlength="300" style="min-width:220px;"></label>'
        . '<button class="btn" type="submit">添加</button></form></div>';
}
