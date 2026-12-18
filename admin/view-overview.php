<?php
/**
 * 后台新增页面：概览 / 媒体库 / 数据中心页签 / 登录日志 / 内容预览
 * 概览回答三个问题：有什么要处理？最近发了什么？站点健康吗？
 */

/** 顶部全局「+ 新增」菜单（仅顶栏一处，选类型直达对应新增表单；列表页按钮直接新增当前类型） */
function admin_new_menu_html(string $cls = 'btn'): string {
    $types = [
        ['works', '作品'], ['essays', '笔记'], ['gallery', '图库图片'],
        ['updates', '动态'], ['downloads', '下载文件'], ['friends', '友链'],
    ];
    $out = '<span class="newmenu"><button type="button" class="' . e($cls) . ' newmenu-btn" aria-haspopup="true" aria-expanded="false">＋ 新增</button>'
        . '<span class="newmenu-pop" role="menu">';
    foreach ($types as [$k, $label]) {
        $out .= '<a role="menuitem" href="index.php?p=' . $k . '&amp;act=new">新增' . e($label) . '</a>';
    }
    $out .= '<a role="menuitem" href="index.php?p=music">新增音乐（去音乐页）</a></span></span>';
    return $out;
}

function view_overview(array $data): void {
    $messages = (array)($data['messages'] ?? []);
    // 待处理留言：还没有站长回复的（最近在前）
    $pendingMsg = array_values(array_filter($messages, static function ($m) {
        return is_array($m) && empty($m['replies']);
    }));
    $pendingFriends = function_exists('fa_pending_count') ? fa_pending_count() : 0;

    $contentTypes = ['works' => '作品', 'essays' => '笔记', 'gallery' => '图库', 'updates' => '动态', 'downloads' => '下载', 'friends' => '友链'];
    $recent = [];
    $counts = [];
    foreach ($contentTypes as $type => $label) {
        $c = ['live' => 0, 'draft' => 0, 'scheduled' => 0];
        foreach ((array)($data[$type] ?? []) as $item) {
            if (!is_array($item)) continue;
            $state = admin_item_state($item);
            $c[$state] = ($c[$state] ?? 0) + 1;
            $recent[] = [
                'type' => $type, 'label' => $label, 'item' => $item, 'state' => $state,
                'ts' => function_exists('content_item_timestamp') ? content_item_timestamp($item) : 0,
            ];
        }
        $counts[$type] = $c;
    }
    usort($recent, static function ($a, $b) { return $b['ts'] <=> $a['ts']; });
    $recent = array_slice($recent, 0, 8);
    $upcoming = function_exists('sched_upcoming') ? sched_upcoming($data, 5) : [];
    // 草稿不算「定时上线」，从 upcoming 里剔除
    $upcoming = array_values(array_filter($upcoming, static function ($r) {
        return ($r['at'] ?? '') !== ADMIN_DRAFT_PUBLISH_AT;
    }));

    $health = admin_health_checks();
    $healthBad = array_values(array_filter($health, static function ($r) { return in_array($r[0], ['bad', 'warn'], true); }));

    // 概览页不再放第二个「＋ 新增」，用顶栏全局菜单即可，避免同菜单重复
    echo '<div class="panel"><div class="ptop"><h2>概览</h2></div>';

    // 开站清单：新站五步引导，自动检测打勾。
    // 显示规则：显式打开（新装示例写 '0' / 站长点「重新打开」）才常驻；
    // 老站升级没有这个字段时，只有还像新站（有示例或完成度低）才显示，
    // 已经在用的老站不突然冒出来。关闭后概览留一个小入口可重新打开。
    $checklistFlag = (string)($data['site']['setup_checklist_hidden'] ?? '');
    $checklist = admin_setup_checklist($data);
    $doneN = count(array_filter($checklist, static function ($r) { return $r['done']; }));
    $sampleN = admin_sample_count($data);
    $looksNew = $sampleN > 0 || $doneN <= 2;
    $showChecklist = $checklistFlag === '0' || ($checklistFlag !== '1' && $looksNew);
    if ($showChecklist) {
        echo '<div class="ov-sec setup-check"><div class="setup-head"><h3>开站清单</h3>'
            . '<span class="setup-prog">已完成 ' . $doneN . '/' . count($checklist) . '</span>'
            . '<form method="post" class="setup-close"><input type="hidden" name="do" value="setup_checklist_hide">'
            . '<input type="hidden" name="p" value="overview">'
            . '<button class="mini" title="关闭后可在本页重新打开">关闭清单</button></form></div>';
        if ($doneN === count($checklist)) {
            echo '<p class="hint">全部完成，站点已经是你的了。点「关闭清单」收起这张卡片。</p>';
        }
        echo '<ul class="setup-list">';
        foreach ($checklist as $row) {
            echo '<li class="' . ($row['done'] ? 'done' : '') . '">'
                . '<span class="setup-box" aria-hidden="true">' . ($row['done'] ? '✓' : '') . '</span>'
                . '<span class="setup-main">';
            if (!$row['done'] && $row['href'] !== '') {
                echo '<a href="' . e($row['href']) . '">' . e($row['label']) . '</a>';
            } else {
                echo '<b>' . e($row['label']) . '</b>';
            }
            echo '<em>' . e($row['hint']) . '</em></span>';
            if ($row['key'] === 'samples' && !$row['done'] && $sampleN > 0) {
                echo '<form method="post" data-confirm="一键清空 ' . $sampleN . ' 条示例内容？它们会移入回收站，7 天内可在「回收站」里恢复；你自己发的内容不会动。" data-confirm-ok="清空示例">'
                    . '<input type="hidden" name="do" value="clear_samples"><input type="hidden" name="p" value="overview">'
                    . '<button class="mini danger">一键清空示例（' . $sampleN . '）</button></form>';
            }
            echo '</li>';
        }
        echo '</ul></div>';
    } else {
        echo '<form method="post" style="margin:0 0 14px"><input type="hidden" name="do" value="setup_checklist_show">'
            . '<input type="hidden" name="p" value="overview">'
            . '<button class="mini ghost">开站清单（已关闭，点此重新打开）</button></form>';
    }

    // 快速发动态：一句话直接发布，不用进表单
    echo '<form method="post" class="ov-quick">'
        . '<input type="hidden" name="do" value="quick_update"><input type="hidden" name="p" value="overview">'
        . '<label class="ov-quick-lb" for="ov-quick-text">快速发动态</label>'
        . '<input id="ov-quick-text" name="quick_text" maxlength="300" required autocomplete="off"'
        . ' placeholder="一句话说说最近在忙什么，发布后直接出现在首页动态">'
        . '<button class="btn">发布</button></form>';

    // 刚上线：近 7 天到点的定时内容（到点时已邮件提醒过站长，这里再露个脸）
    $justLive = function_exists('sched_just_live') ? sched_just_live($data, 7) : [];
    if ($justLive) {
        echo '<div class="ov-sec ov-justlive"><h3>刚上线</h3><ul class="ov-list">';
        foreach (array_slice($justLive, 0, 5) as $r) {
            echo '<li><span class="ov-type">' . e($r['label']) . '</span>'
                . '<a class="ov-title" href="index.php?p=' . e($r['type']) . '&amp;act=edit&amp;id=' . e($r['id']) . '">' . e($r['title']) . '</a>'
                . '<span class="status-badge st-live">刚上线</span>'
                . '<em>' . e($r['at']) . ' 定时上线</em></li>';
        }
        echo '</ul></div>';
    }

    // 本周小结：近 7 天一眼看清
    if (function_exists('insight_weekly_summary')) {
        $week = insight_weekly_summary($data);
        echo '<div class="ov-sec ov-week"><div class="ov-week-top"><h3>本周小结</h3>'
            . '<a class="mini" href="index.php?p=data&amp;tab=insight">看详细数据</a></div>'
            . '<div class="ov-week-nums">'
            . '<span><b>' . (int)$week['pv'] . '</b><em>近 7 天浏览 PV</em></span>'
            . '<span><b>' . (int)$week['uv'] . '</b><em>近 7 天访客 UV</em></span>'
            . '<a href="index.php?p=messages"><b>' . (int)$week['messages'] . '</b><em>新增留言</em></a>'
            . '<a href="index.php?p=friendapps"><b>' . (int)$week['friend_apps'] . '</b><em>新友链申请</em></a>'
            . '</div>';
        if ($week['hot']) {
            echo '<div class="ov-week-hot"><span>热门内容 Top ' . count($week['hot']) . '</span><ol>';
            foreach ($week['hot'] as $h) {
                echo '<li><span class="ov-title">' . e($h['label']) . '</span>'
                    . '<em>' . e($h['sub']) . ' · ' . (int)$h['n'] . ' 次</em></li>';
            }
            echo '</ol></div>';
        } else {
            echo '<p class="hint">近 7 天还没有访问数据，有人打开站点后这里会自动出现热门内容。</p>';
        }
        echo '</div>';
    }

    // 待办
    echo '<div class="ov-grid">'
        . '<a class="ov-card' . ($pendingMsg ? ' ov-hot' : '') . '" href="index.php?p=messages"><span>待回复留言</span><b>' . count($pendingMsg) . '</b><em>共 ' . count($messages) . ' 条留言，点此处理</em></a>'
        . '<a class="ov-card' . ($pendingFriends ? ' ov-hot' : '') . '" href="index.php?p=friendapps"><span>待审核友链</span><b>' . $pendingFriends . '</b><em>访客申请的友链，点此审核</em></a>'
        . '<a class="ov-card' . ($healthBad ? ' ov-warn' : '') . '" href="index.php?p=perf"><span>部署健康提醒</span><b>' . count($healthBad) . '</b><em>' . ($healthBad ? '有项目需要看一下，点此体检' : '一切正常，点此看详情') . '</em></a>'
        . '</div>';

    if ($healthBad) {
        echo '<div class="ov-sec"><h3>健康提醒</h3>';
        foreach (array_slice($healthBad, 0, 3) as $r) {
            echo ui_health_row($r[0], $r[1], $r[2], '<a class="mini" href="index.php?p=perf">去体检页</a>');
        }
        echo '</div>';
    }

    // 内容状态总览
    echo '<div class="ov-sec"><h3>内容状态总览</h3><div class="ov-counts">';
    foreach ($contentTypes as $type => $label) {
        $c = $counts[$type];
        echo '<a class="ov-count" href="index.php?p=' . $type . '"><b>' . e($label) . '</b>'
            . '<span>已发布 ' . $c['live'] . '</span>'
            . ($c['draft'] ? '<span class="t-draft">草稿 ' . $c['draft'] . '</span>' : '')
            . ($c['scheduled'] ? '<span class="t-sched">定时 ' . $c['scheduled'] . '</span>' : '')
            . '</a>';
    }
    echo '</div></div>';

    if ($upcoming) {
        echo '<div class="ov-sec"><h3>即将自动上线</h3><ul class="ov-list">';
        foreach ($upcoming as $r) {
            echo '<li><span>' . e($r['title']) . '</span><em>' . e($r['at']) . ' 自动发布</em></li>';
        }
        echo '</ul></div>';
    }

    // 最近内容
    echo '<div class="ov-sec"><h3>最近内容</h3>';
    if (!$recent) {
        echo '<p class="empty">还没有内容，点右上角「＋ 新增」发布第一条。</p>';
    } else {
        echo '<ul class="ov-list">';
        foreach ($recent as $r) {
            $item = $r['item'];
            echo '<li><span class="ov-type">' . e($r['label']) . '</span>'
                . '<a class="ov-title" href="index.php?p=' . $r['type'] . '&amp;act=edit&amp;id=' . e((string)($item['id'] ?? '')) . '">' . e(admin_item_title($item)) . '</a>'
                . ui_status_badge($r['state'], $r['state'] === 'scheduled' ? (string)($item['publish_at'] ?? '') : '')
                . '<em>' . e((string)($item['date'] ?? '')) . '</em></li>';
        }
        echo '</ul>';
    }
    echo '</div>';

    // 模块显示开关
    $hidden = admin_hidden_modules($data);
    echo '<div class="ov-sec" id="set-modules"><h3>后台模块显示</h3>'
        . '<p class="hint">用不到的模块收起来，导航更清爽。只是隐藏后台入口：数据不删、前台不受影响，随时可重新打开。直接输旧链接仍能进入被隐藏的模块。</p>'
        . '<form method="post" class="modform"><input type="hidden" name="do" value="save_modules"><input type="hidden" name="p" value="overview">';
    foreach (admin_hideable_modules() as $key => $label) {
        $on = !in_array($key, $hidden, true);
        echo '<label class="modrow"><span>' . e($label) . '</span>'
            . '<span class="switch"><input type="checkbox" name="show_module[]" value="' . e($key) . '"' . ($on ? ' checked' : '') . '><i></i></span></label>';
    }
    echo '<div class="fbtns"><button class="btn">保存显示设置</button></div></form></div>';

    // 支持开发者（内置收款码，只在后台展示，前台不显示，站长不可改）
    echo '<div class="ov-sec dev-sponsor"><h3>♥ 支持开发者</h3>'
        . '<p class="hint">这个程序由 <a href="https://github.com/DSJIE375" target="_blank" rel="noopener">DSJIE.</a> 免费开源维护。如果它帮到了你，欢迎请开发者喝杯咖啡，金额随意，赞助时记得备注一下你的站点或昵称。有功能建议也欢迎去 GitHub 提。</p>'
        . '<div class="dev-qr-row">'
        . '<figure><img class="dev-qr" src="' . asset_url('assets/brand/dev-wechat-qr.png', '../') . '" alt="开发者微信收款码" title="点击放大" loading="lazy"><figcaption>微信</figcaption></figure>'
        . '<figure><img class="dev-qr" src="' . asset_url('assets/brand/dev-alipay-qr.jpg', '../') . '" alt="开发者支付宝收款码" title="点击放大" loading="lazy"><figcaption>支付宝</figcaption></figure>'
        . '</div>'
        . '<script>(function(){document.querySelectorAll(".dev-qr").forEach(function(img){img.style.cursor="zoom-in";img.addEventListener("click",function(){var m=document.createElement("div");m.className="dev-qr-mask";m.innerHTML="<button type=\"button\" class=\"dev-qr-x\" aria-label=\"关闭\">×</button><img src=\""+img.src+"\" alt=\""+img.alt+"\">";function close(){m.remove();document.removeEventListener("keydown",onKey);}function onKey(e){if(e.key==="Escape")close();}m.addEventListener("click",close);document.addEventListener("keydown",onKey);document.body.appendChild(m);m.querySelector(".dev-qr-x").focus();});});})();</script></div>';

    echo '</div>';
}

/** 媒体库：uploads/ + 旧目录/引用补录图片，标来源与引用状态，可复用选图、清理 uploads 内无引用 */
function view_media(array $data): void {
    $rows = admin_media_list($data);
    $unused = array_values(array_filter($rows, static function ($r) { return !$r['used']; }));
    // 只有 uploads/ 内的未引用图可清理；旧目录/引用补录的只显示，防误删
    $cleanable = array_values(array_filter($unused, static function ($r) { return !empty($r['deletable']); }));
    $cleanableSize = array_sum(array_column($cleanable, 'size'));
    $legacyCount = count(array_filter($rows, static function ($r) { return empty($r['deletable']); }));

    echo '<div class="panel"><div class="ptop"><h2>媒体库 <span class="num">' . count($rows) . ' 张 · 未引用 ' . count($unused) . ' 张</span></h2>';
    echo '<span class="media-topacts"><a class="btn ghost" href="index.php?p=media&amp;rescan=1">重新扫描</a>';
    if ($cleanable) {
        echo '<form method="post" data-confirm="将删除 uploads/ 内全部 ' . count($cleanable) . ' 张未被引用的图片（' . admin_fmt_size((int)$cleanableSize) . '），删除后无法恢复。旧目录补录的图不会删。继续？">'
            . '<input type="hidden" name="do" value="media_clean_unused"><input type="hidden" name="p" value="media">'
            . '<button class="btn ghost danger-btn">清理未引用（' . count($cleanable) . '）</button></form>';
    }
    echo '</span></div>';
    if (isset($_GET['rescan'])) {
        echo '<div class="flash">重新扫描完成：共扫到 ' . count($rows) . ' 张图片'
            . ($legacyCount > 0 ? '，其中 ' . $legacyCount . ' 张来自旧目录/内容引用补录' : '') . '。</div>';
    }
    echo '<p class="hint">这里汇总站内图片：uploads/ 新上传的图，加上老版本传在 files/、images/ 等旧目录、或内容里引用到的本地图片，打开媒体库会自动扫描补录显示，不用手动搬。「已引用」= 某条内容/设置正在用它；uploads/ 里的「未引用」可以安全清理，旧目录补录的图只显示不删除（防误删，要删用宝塔文件管理）。如果有图不在站内目录里，把它传到 uploads/ 就会出现在这里。写内容时也能在编辑页点「从媒体库选图」复用，或把图片直接拖进编辑框。</p>';

    if (!$rows) {
        echo ui_empty_block('媒体库还是空的', '上传过图片后会出现在这里，可复用、可清理。', 'empty');
        echo '</div>';
        return;
    }
    echo '<div class="media-grid">';
    foreach ($rows as $r) {
        echo '<figure class="media-card">'
            . '<img src="../' . e($r['rel']) . '" alt="" loading="lazy" decoding="async">'
            . '<figcaption><span class="media-name" title="' . e($r['rel']) . '">' . e($r['name']) . '</span>'
            . '<span class="media-meta">' . admin_fmt_size($r['size']) . ' · ' . date('Y-m-d', $r['time']) . '</span>'
            . '<span class="media-meta">来源：' . e((string)($r['source'] ?? 'uploads/')) . (empty($r['deletable']) ? ' · 只显示' : '') . '</span>'
            . ($r['used'] ? '<span class="status-badge st-live">已引用</span>' : '<span class="status-badge st-draft">未引用</span>')
            . '<span class="media-acts">'
            . '<button type="button" class="mini" data-copy="' . e($r['rel']) . '">复制路径</button>'
            . '<a class="mini" href="index.php?p=gallery&amp;act=new&amp;img=' . rawurlencode($r['rel']) . '">用作图库</a>';
        if (!$r['used'] && !empty($r['deletable'])) {
            echo '<form method="post" class="delf" data-confirm="删除这张未引用图片？删除后无法恢复。">'
                . '<input type="hidden" name="do" value="media_delete"><input type="hidden" name="p" value="media">'
                . '<input type="hidden" name="rel" value="' . e($r['rel']) . '"><button class="mini danger">删除</button></form>';
        }
        echo '</span></figcaption></figure>';
    }
    echo '</div></div>';
}

/** 数据中心：访问日志 / 点击统计 / 数据分析 三页签（旧 p=visits/analytics/insight 映射到这里） */
function view_data_center(array $data): void {
    $tab = (string)($_GET['tab'] ?? 'insight');
    if (!in_array($tab, ['visits', 'analytics', 'insight'], true)) $tab = 'insight';
    $tabs = ['insight' => '数据分析', 'visits' => '访问日志', 'analytics' => '点击统计'];
    echo '<div class="datatabs" role="tablist" aria-label="数据中心">';
    foreach ($tabs as $k => $label) {
        echo '<a role="tab" aria-selected="' . ($k === $tab ? 'true' : 'false') . '" class="datatab' . ($k === $tab ? ' on' : '') . '" id="tab-' . $k . '" href="index.php?p=data&amp;tab=' . $k . '">' . e($label) . '</a>';
    }
    echo '</div>';
    if ($tab === 'visits') view_visits();
    elseif ($tab === 'analytics') view_analytics();
    else view_insight($data);
}

/** 登录日志（系统组） */
function view_loginlog(): void {
    $rows = admin_login_log_read(200);
    $fails = count(array_filter($rows, static function ($r) { return empty($r['ok']); }));
    echo '<div class="panel"><div class="ptop"><h2>登录日志 <span class="num">最近 ' . count($rows) . ' 次 · 失败 ' . $fails . ' 次</span></h2>';
    if ($rows) {
        echo '<form method="post" data-confirm="清空全部登录日志？清空后无法恢复。">'
            . '<input type="hidden" name="do" value="loginlog_clear"><input type="hidden" name="p" value="loginlog">'
            . '<button class="btn ghost danger-btn">清空日志</button></form>';
    }
    echo '</div><p class="hint">记录每次后台登录的成功/失败（不记密码）。同一 IP 15 分钟内失败 5 次会被暂时锁定。看到陌生 IP 反复失败，建议立刻改一个更强的密码。</p>';
    if (!$rows) {
        echo ui_empty_block('还没有登录记录', '下次登录后台后，这里会留下记录。', 'empty');
        echo '</div>';
        return;
    }
    echo '<div class="tblwrap"><table class="tbl"><thead><tr><th>时间</th><th>结果</th><th>账号</th><th>IP</th><th>说明</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        echo '<tr><td data-label="时间">' . e((string)($r['t'] ?? '')) . '</td>'
            . '<td data-label="结果">' . (!empty($r['ok']) ? '<span class="status-badge st-live">成功</span>' : '<span class="status-badge st-draft">失败</span>') . '</td>'
            . '<td data-label="账号">' . e((string)($r['user'] ?? '')) . '</td>'
            . '<td data-label="IP">' . e((string)($r['ip'] ?? '')) . '</td>'
            . '<td data-label="说明">' . e((string)($r['note'] ?? '')) . '</td></tr>';
    }
    echo '</tbody></table></div></div>';
}

/** 内容预览页（草稿/定时也能看，明确标注前台是否可见） */
function view_preview_item(string $type, array $defs, array $item): void {
    $state = admin_item_state($item);
    echo '<div class="panel"><div class="ptop"><h2>' . e($defs['label']) . ' · 预览</h2>'
        . '<span class="preview-acts"><a class="btn ghost" href="index.php?p=' . e($type) . '">← 返回列表</a> '
        . '<a class="btn ghost" href="index.php?p=' . e($type) . '&amp;act=edit&amp;id=' . e((string)($item['id'] ?? '')) . '">编辑</a> ';
    if ($state === 'live') {
        echo '<a class="btn" href="' . e(admin_item_front_url($type, $item)) . '" target="_blank" rel="noopener">查看前台 ↗</a>';
    }
    echo '</span></div>';
    echo '<p class="hint">' . ui_status_badge($state, $state === 'scheduled' ? (string)($item['publish_at'] ?? '') . ' 自动上线' : '')
        . ($state === 'draft' ? ' 草稿只在后台可见，前台、搜索与 RSS 都看不到。点「编辑」后选「发布」即可上线。' : '')
        . ($state === 'scheduled' ? ' 到点前前台看不到，到点自动上线。' : '')
        . '</p>';
    echo '<div class="preview-box"><h3>' . e(admin_item_title($item)) . '</h3>';
    foreach ($defs['fields'] as $f) {
        if (($f['type'] ?? '') === 'heading') continue;
        $v = trim((string)($item[$f['key']] ?? ''));
        if ($v === '' || in_array($f['key'], ['title', 'caption', 'name', 'publish_at'], true)) continue;
        echo '<div class="preview-row"><span>' . e(list_col_label($f)) . '</span>';
        if ($f['type'] === 'upload' && preg_match('/\.(jpe?g|png|gif|webp|svg)$/i', $v)) {
            echo '<img class="preview-img" src="../' . e(ltrim($v, '/')) . '" alt="">';
        } elseif (($f['key'] === 'pic' || $f['key'] === 'avatar') && preg_match('#^(https?:)?//#i', $v)) {
            echo '<img class="preview-img" src="' . e($v) . '" alt="">';
        } else {
            echo '<p>' . nl2br(e(mb_substr($v, 0, 2000, 'UTF-8'))) . '</p>';
        }
        echo '</div>';
    }
    echo '</div></div>';
}
