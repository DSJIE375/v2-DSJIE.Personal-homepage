<?php
/* ---------- 后台布局与分发：7 组导航 + 全局搜索 + 单页切换 ---------- */
if (!$logged) { view_login($err); exit; }
try {
    $data = load_data();
} catch (DsjieStorageException $e) {
    // 主数据损坏恢复页：不进正常后台（避免拿空数据保存清空），
    // 只提供从备份恢复 / 下载备份 / 退出。原损坏文件与隔离副本都保留。
    if ((string)($_GET['p'] ?? '') === 'backup' && isset($_GET['download'])) { backup_download(); }
    require_once __DIR__ . '/../inc/backup.php';
    $backups = backup_list();
    $flash = (string)($_GET['msg'] ?? '');
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<meta name="referrer" content="never"><title>数据恢复 · 后台</title>'
        . '<link rel="stylesheet" href="' . asset_url('admin/style.css', '../') . '">'
        . '<style>body{font-family:system-ui,"PingFang SC","Microsoft YaHei",sans-serif;margin:0;padding:32px 16px;background:var(--bg,#fafafa);color:var(--t1,#111)}'
        . '.rec{max-width:720px;margin:0 auto;background:var(--card,#fff);border:1px solid var(--border,#e5e5e5);border-radius:16px;padding:26px 24px}'
        . '.rec h1{font-size:21px;margin:0 0 10px}.rec p{line-height:1.8;color:var(--t2,#555);font-size:14px}'
        . '.rec .row{display:flex;gap:10px;flex-wrap:wrap;align-items:center;padding:12px 0;border-bottom:1px solid var(--border,#eee)}'
        . '.rec code{word-break:break-all;font-size:12.5px}.rec .meta{color:var(--t3,#888);font-size:12px}'
        . '.rec button{height:36px;padding:0 16px;border:0;border-radius:9px;background:var(--btnbg,#111);color:var(--btntx,#fff);cursor:pointer;font-size:14px}'
        . '.rec input[type=password]{height:36px;border:1px solid var(--border,#ddd);border-radius:9px;padding:0 10px;background:var(--card,#fff);color:var(--t1,#111)}'
        . '.rec .flash{border:1px solid var(--border,#ddd);border-radius:10px;padding:11px 14px;margin:0 0 16px;font-size:14px}</style>'
        . '</head><body><div class="rec"><h1>站点数据文件已损坏</h1>'
        . '<p>' . e($e->getMessage()) . '</p>'
        . '<p>损坏的原文件、隔离副本和上一版备份（content.json.prev）均已保留，未被空数据覆盖。请从下方备份恢复，恢复前将自动保存当前状态快照。</p>';
    if ($flash !== '') echo '<div class="flash">' . e($flash) . '</div>';
    if (!$backups) {
        echo '<p>data/backups/ 中尚无备份文件。请将备份放回该目录后刷新本页，或检查 content.json.prev 与 content.json.corrupt-*，确认可用后改名为 content.json。</p>';
    }
    foreach ($backups as $b) {
        echo '<div class="row"><div style="flex:1;min-width:220px"><code>' . e($b['name']) . '</code>'
            . '<div class="meta">' . e($b['type']) . ($b['encrypted'] ? ' · 加密' : '')
            . ' · ' . backup_human((int)$b['bytes']) . ' · ' . date('Y-m-d H:i', (int)$b['time']) . '</div></div>'
            . '<a href="index.php?p=backup&amp;download=' . rawurlencode($b['name']) . '">下载</a>'
            . '<form method="post" action="index.php?p=backup" data-confirm="恢复这份备份？当前状态会先自动存一份快照。">'
            . '<input type="hidden" name="do" value="backup_restore"><input type="hidden" name="p" value="backup">'
            . '<input type="hidden" name="name" value="' . e($b['name']) . '">';
        if ($b['encrypted']) echo '<input type="password" name="backup_password" placeholder="备份口令" required autocomplete="off"> ';
        echo '<button type="submit">恢复这份备份</button></form></div>';
    }
    echo '<form method="post" style="margin-top:18px"><button name="do" value="logout" type="submit">退出登录</button></form>'
        . '</div></body></html>';
    exit;
}
$GLOBALS['data'] = $data;
$kind = $TYPES[$pnow]['kind'];

// 备份下载 / 统计导出：二进制输出，必须在任何 HTML 之前结束
if ($pnow === 'backup' && isset($_GET['download'])) { backup_download(); }
if ((string)($_GET['p'] ?? '') === 'insight' && isset($_GET['export'])) { insight_export(); }
if ($pnow === 'langs' && isset($_GET['export'])) {
    require_once __DIR__ . '/../inc/i18n.php';
    $body = json_encode(i18n_export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="i18n-' . date('Ymd-Hi') . '.json"');
    header('Content-Length: ' . strlen((string)$body));
    header('Cache-Control: no-store');
    echo $body;
    exit;
}
if ($pnow === 'export' && isset($_GET['download'])) {
    require_once __DIR__ . '/../inc/export.php';
    $types = (array)($_GET['types'] ?? []);
    $fmt = (string)($_GET['fmt'] ?? 'json');
    $file = export_build($data, $types, $fmt);
    if ($file === null) {
        header('Location: index.php?p=export&msg=' . urlencode('请先勾选要导出的内容'));
        exit;
    }
    header('Content-Type: ' . $file['mime']);
    header('Content-Disposition: attachment; filename="' . $file['name'] . '"');
    header('Content-Length: ' . strlen($file['body']));
    header('Cache-Control: no-store');
    echo $file['body'];
    exit;
}

$item = null;
if ($kind === 'list' && in_array($act, ['edit', 'new', 'preview'], true)) {
    if ($act === 'edit' || $act === 'preview') {
        $want = (string)($_GET['id'] ?? '');
        foreach ((array)$data[$pnow] as $it) if (($it['id'] ?? '') === $want) { $item = $it; break; }
        if ($item === null) { header('Location: index.php?p=' . $pnow . '&msg=' . urlencode('条目不存在，可能已经被删除')); exit; }
    } else {
        $item = ['id' => ''];
    }
}

$hiddenModules = admin_hidden_modules($data);
$navGroups = admin_nav_groups();
$pendingMsgCount = 0;
foreach ((array)($data['messages'] ?? []) as $m) {
    if (!is_array($m)) continue;
    if ((string)($m['status'] ?? '') === 'pending') { $pendingMsgCount++; continue; }
    foreach ((array)($m['replies'] ?? []) as $r) {
        if (is_array($r) && (string)($r['status'] ?? '') === 'pending') $pendingMsgCount++;
    }
    if (empty($m['replies'])) $pendingMsgCount++;
}
$pendingFriendCount = function_exists('fa_pending_count') ? fa_pending_count() : 0;

$ICONS = [
    'overview'  => "<rect x='3' y='3' width='8' height='8' rx='2'/><rect x='13' y='3' width='8' height='5' rx='2'/><rect x='13' y='10' width='8' height='11' rx='2'/><rect x='3' y='13' width='8' height='8' rx='2'/>",
    'site'      => "<rect x='3' y='4' width='18' height='13' rx='2'/><path d='M8 21h8M12 17v4'/>",
    'about'     => "<circle cx='12' cy='8' r='4'/><path d='M4 20c0-4 3.5-6 8-6s8 2 8 6'/>",
    'works'     => "<rect x='3' y='7' width='18' height='13' rx='2'/><path d='M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2'/>",
    'essays'    => "<path d='M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z'/><path d='M14 3v5h5'/><path d='M9 13h6M9 17h6'/>",
    'gallery'   => "<rect x='3' y='3' width='18' height='18' rx='2'/><circle cx='8.5' cy='8.5' r='1.5'/><path d='M21 15l-5-5L5 21'/>",
    'downloads' => "<path d='M12 3v12'/><path d='M7 10l5 5 5-5'/><path d='M5 21h14'/>",
    'music'     => "<path d='M9 18V6l10-2v12'/><circle cx='6.5' cy='18' r='2.5'/><circle cx='16.5' cy='16' r='2.5'/>",
    'updates'   => "<polyline points='22 12 18 12 15 21 9 3 6 12 2 12'/>",
    'friends'   => "<path d='M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71'/><path d='M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71'/>",
    'media'     => "<rect x='3' y='5' width='18' height='14' rx='2'/><circle cx='8.5' cy='10' r='1.5'/><path d='M21 16l-5-5-9 9'/>",
    'data'      => "<path d='M3 21h18'/><path d='M7 21v-6'/><path d='M12 21V8'/><path d='M17 21v-9'/>",
    'messages'  => "<path d='M4 5h16v11H9l-5 4z'/><path d='M8 10h8'/>",
    'account'   => "<rect x='4' y='11' width='16' height='9' rx='2'/><path d='M8 11V8a4 4 0 0 1 8 0v3'/>",
    'perf'      => "<path d='M12 3v3M12 18v3M3 12h3M18 12h3'/><circle cx='12' cy='12' r='4'/>",
    'loginlog'  => "<circle cx='12' cy='12' r='9'/><path d='M12 7v5l3 2'/>",
    'studio'    => "<circle cx='12' cy='12' r='9'/><circle cx='9' cy='9.5' r='1.2' fill='currentColor' stroke='none'/><circle cx='15' cy='9.5' r='1.2' fill='currentColor' stroke='none'/><circle cx='9.5' cy='15' r='1.2' fill='currentColor' stroke='none'/><path d='M12.5 15.2c1.8 0 2.8 1 2.8 2.2 0 1-.8 1.6-1.8 1.6'/>",
    'release'   => "<path d='M12 3c3.5 2.5 5 5.8 5 9l-2.5 2.5h-5L7 12c0-3.2 1.5-6.5 5-9z'/><circle cx='12' cy='9.5' r='1.6'/><path d='M9.5 14.5 7 20l3-1.2M14.5 14.5 17 20l-3-1.2'/>",
    'backup'    => "<ellipse cx='12' cy='6' rx='8' ry='3'/><path d='M4 6v6c0 1.7 3.6 3 8 3s8-1.3 8-3V6'/><path d='M4 12v6c0 1.7 3.6 3 8 3s8-1.3 8-3v-6'/>",
    'trash'     => "<path d='M4 7h16'/><path d='M9 7V5a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2'/><path d='M6 7l1 13a1 1 0 0 0 1 1h8a1 1 0 0 0 1-1l1-13'/><path d='M10 11v6M14 11v6'/>",
    'langs'     => "<circle cx='12' cy='12' r='9'/><path d='M3 12h18'/><path d='M12 3c2.6 3.4 2.6 14.6 0 18'/><path d='M12 3c-2.6 3.4-2.6 14.6 0 18'/>",
    'seo'       => "<circle cx='11' cy='11' r='6.5'/><path d='M20 20l-4.2-4.2'/><path d='M8.4 12.4l1.8-2.2 1.6 1.5 2.2-3'/>",
    'mail'      => "<rect x='3' y='5' width='18' height='14' rx='2'/><path d='M3 7l9 6 9-6'/>",
    'export'    => "<path d='M12 3v12'/><path d='M7 10l5 5 5-5'/><path d='M4 19h16'/><path d='M4 21h16'/>",
    'friendapps'=> "<circle cx='9' cy='8' r='3.2'/><path d='M3 19c0-3.2 2.7-5 6-5s6 1.8 6 5'/><path d='M17 8h4M19 6v4'/>",
    'pages'     => "<path d='M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z'/><path d='M14 3v5h5'/><path d='M12 18s-3.5-2.2-3.5-4.5A1.9 1.9 0 0 1 12 12a1.9 1.9 0 0 1 3.5 1.5C15.5 15.8 12 18 12 18z'/>",
    'subscribers'=> "<rect x='3' y='5' width='18' height='14' rx='2'/><path d='M3 7l9 6 9-6'/><path d='M16 15l5 5M21 15l-5 5'/>",
];

function admin_nav_badge(string $key, int $pendingMsg, int $pendingFriends): string {
    if ($key === 'messages' && $pendingMsg > 0) return '<b class="cnt" title="待回复留言">' . $pendingMsg . '</b>';
    if ($key === 'friendapps' && $pendingFriends > 0) return '<b class="cnt" title="待审核友链">' . $pendingFriends . '</b>';
    if ($key === 'overview' && ($pendingMsg + $pendingFriends) > 0) return '<b class="cnt" title="待处理事项">' . ($pendingMsg + $pendingFriends) . '</b>';
    return '';
}

/* 搜索索引：手工条目 + 字段条目合并去重（同页同锚点只留一条），去掉被隐藏模块的条目 */
$searchIndex = admin_search_merge(admin_search_index(), admin_search_index_from_types($TYPES));
$searchIndex = array_values(array_filter($searchIndex, static function ($r) use ($hiddenModules) {
    if (in_array($r['p'], $hiddenModules, true)) return false;
    if (in_array('app', $hiddenModules, true)
        && (strpos((string)$r['a'], 'set-app_') === 0 || (string)$r['a'] === 'set-grp_app')) return false;
    return true;
}));

/* 当前模块显示名：以左导航无锚点入口为准（留言/音乐/账号等与内部 label 对齐到导航说法）；
   带锚点入口（如社交账号）进来时由 admin.js 按锚点入口再校正标题与当前模块。 */
$moduleLabel = (string)($TYPES[$pnow]['label'] ?? '后台');
foreach ($navGroups as $entries) {
    foreach ($entries as $en) {
        if ($en[0] === $pnow && empty($en[2])) { $moduleLabel = (string)$en[1]; break 2; }
    }
}

/* 动画属性（装修中心统一管理，后台与前台同一套）：白名单校验后输出到 <html> */
$__animAttrs = '';
foreach ([
    'anim_enter' => ['rise', 'fade', 'zoom', 'slide', 'none'],
    'anim_exit' => ['drop', 'fade', 'zoom', 'slide', 'none'],
    'anim_speed' => ['slow', 'normal', 'fast'],
    'anim_section' => ['rise', 'fade', 'zoom', 'slide', 'none'],
    'anim_modal' => ['rise', 'fade', 'zoom', 'slide', 'none'],
    'anim_theme' => ['fade', 'none'], 'anim_bg' => ['fade', 'none'],
    'anim_loader' => ['breathe', 'bar', 'skeleton', 'spinner', 'none'],
    'anim_reveal' => ['on', 'off'], 'anim_press' => ['scale', 'opacity', 'none'],
    'anim_imgfade' => ['on', 'off'],
] as $__k => $__allow) {
    $__v = (string)($s[$__k] ?? '');
    $__def = ['anim_enter' => 'rise', 'anim_exit' => 'drop', 'anim_speed' => 'slow',
              'anim_section' => 'rise', 'anim_modal' => 'rise'];
    if (!in_array($__v, $__allow, true)) $__v = $__def[$__k] ?? $__allow[0];
    $__animAttrs .= ' data-' . str_replace('_', '-', $__k) . '="' . e($__v) . '"';
}
if ((string)($s['ui_motion'] ?? 'on') === 'off') $__animAttrs .= ' data-motion="off"';
header('Content-Type: text/html; charset=utf-8');
echo '<!DOCTYPE html><html lang="zh-CN"' . $__animAttrs . '><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><!--解除QQ空间限制图片外链-->'
   . '<meta name="referrer" content="never">'
   . '<title>' . e($moduleLabel) . ' · 后台 · ' . e($s['name']) . '</title>'
   . '<script>(function(){var m=null;try{m=localStorage.getItem("dsjie_theme")}catch(e){}var d=m==="dark"||(m!=="light"&&window.matchMedia&&window.matchMedia("(prefers-color-scheme: dark)").matches);document.documentElement.setAttribute("data-theme",d?"dark":"light");})();</script>'
   . '<link rel="stylesheet" href="' . asset_url('assets/misans/MiSans.min.css', '../') . '"><link rel="stylesheet" href="' . asset_url('assets/css/tokens.css', '../') . '"><link rel="stylesheet" href="' . asset_url('assets/css/base.css', '../') . '">'
   . '<link rel="stylesheet" href="' . asset_url('admin/style.css', '../') . '"><script src="' . asset_url('admin/editor.js', '../') . '" defer></script><script src="' . asset_url('admin/admin.js', '../') . '" defer></script>'
   . admin_palette() . $site_bg_js
   /* 内联兜底只保 .stage 可见与选中文字色；导航选中底色由滑块 .navslid 唯一提供，
      不再内联 .navbtn.on 底色，避免与滑块叠成两个黑块。 */
   /* .stage 可见性内联兜底：base.css 有 .stage{opacity:0}（等前台 data-loaded），
      后台靠 admin/style.css 覆盖；万一该文件没加载上，整页会白屏只剩跳过链接。
      内联规则保证后台永远可见，不依赖外部文件。 */
   . '<style id="adminNavOnFix">body.apage .stage{opacity:1!important;}'
   . '.navcol .navbtn.on svg,.navcol .navbtn.on span{color:inherit!important;}'
   . '.mmenu-panel .mitem.on{background:var(--navon,#111827)!important;color:var(--navtx,#ffffff)!important;border-color:var(--navon,#111827)!important;}'
   . '.mmenu-panel .mitem.on span{color:inherit!important;}'
   . '.prog .pd.on{background:var(--t1,#111827)!important;}</style>'
   . '<script>window.ADMIN_SEARCH=' . json_encode($searchIndex, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE)
   . ';window.ADMIN_SITE_NAME=' . json_encode((string)($s['name'] ?? ''), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) . ';</script>'
   . '</head><body class="apage"><a class="skip-link" href="#aMain">跳到管理内容</a>';

echo '<div class="stage"><div class="desk"><div class="window">'
   . '<div class="winbar"><div class="dots"><i></i><i></i><i></i></div>'
   /* 顶栏左侧站名小字 + 当前模块：站名段可截断、模块段不截断
      （模块是最有用的信息，不能先被省略号吃掉）；title 给全称，JS 切换模块时同步 */
   . '<div class="wintitle" title="' . e($s['name'] . ' 后台 · ' . $moduleLabel) . '"><span class="win-site">' . e($s['name']) . ' 后台</span><span class="win-module"><span class="win-sep"> · </span><strong id="adminCurrentModule">' . e($moduleLabel) . '</strong></span></div>'
   . '<div class="admin-search"><input id="adminSearch" type="search" placeholder="搜设置…" title="搜设置：邮箱 / 备案 / 背景 / SMTP…" autocomplete="off" aria-label="后台全局搜索">'
   . '<div class="admin-search-pop" id="adminSearchPop" hidden></div></div>'
   . admin_new_menu_html('btn newmenu-top')
   /* 常用收藏手机入口：桌面收藏在导航列底部，手机导航列隐藏，故顶栏加「常用」钮
      打开收藏面板（仅手机显示，见 admin/style.css .fav-btn；逻辑在 admin.js） */
   . '<button type="button" class="fav-btn" id="favBtn" aria-haspopup="true" aria-expanded="false" aria-label="常用设置"><span class="fav-star" aria-hidden="true">★</span>常用</button>'
   . '<button class="theme-btn mmenu" id="mMenuBtn" aria-label="菜单"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h16"/></svg></button>'
   . '<button class="theme-btn font-btn" id="fontBtnDesk" aria-label="外观设置">Aa</button>'
   . '<button class="theme-btn" id="aTheme" aria-label="切换主题">' . $themetog . '</button>'
   /* 查看前台 / 退出登录：顶栏右侧紧凑小按钮。两钮图标刻意拉开长相
      （前台=眼睛、退出=门+箭头），手机纯图标时也不容易认错/误触；
      手机端退出另有确认弹窗（admin.js），桌面带文字一键退出。 */
   . '<a class="win-act" href="../index.php" target="_blank" rel="noopener" title="查看前台" aria-label="查看前台"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12z"/><circle cx="12" cy="12" r="3"/></svg><span>前台</span></a>'
   . '<form method="post" class="logoutf"><button name="do" value="logout" class="win-act" title="退出登录" aria-label="退出登录"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H6a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h3"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/></svg><span>退出</span></button></form>'
   . '</div>';

/* 常用收藏面板（手机顶栏「常用」钮打开；列表由 admin.js 按收藏渲染，
   空收藏时显示添加方法提示，不让入口点了没反应） */
echo '<div class="fav-panel" id="favPanel" hidden>'
   . '<div class="fav-panel-head">常用设置</div>'
   . '<div class="fav-panel-list" id="favPanelList"></div>'
   . '<p class="fav-panel-empty" id="favPanelEmpty" hidden>暂无收藏。在搜索结果中点击 ☆ 即可添加。</p>'
   . '<p class="fav-panel-hint">在搜索结果旁点 ☆ 收藏；点每条右边的 × 取消收藏。</p>'
   . '</div>';

/* 手机端菜单：与桌面同一套 7 组导航 */
echo '<div class="mmenu-panel">';
foreach ($navGroups as $group => $entries) {
    $anyVisible = false;
    foreach ($entries as $en) if (!in_array($en[0], $hiddenModules, true)) $anyVisible = true;
    echo '<div class="admin-nav-group"' . ($anyVisible ? '' : ' style="display:none"') . '>' . e($group) . '</div>';
    foreach ($entries as $en) {
        [$key, $label] = [$en[0], $en[1]];
        $anchor = $en[2] ?? '';
        $modHidden = in_array($key, $hiddenModules, true);
        echo '<a class="mitem' . ($key === $pnow && $anchor === '' ? ' on' : '') . '" href="index.php?p=' . $key . ($anchor !== '' ? '#' . $anchor : '') . '" data-p="' . $key . '" data-anchor="' . e($anchor) . '"' . ($modHidden ? ' style="display:none"' : '') . '>'
            . '<span>' . e($label) . '</span>' . admin_nav_badge($key, $pendingMsgCount, $pendingFriendCount) . '</a>';
    }
}
echo '</div>';

/* 竖排导航保留原样；个人资料栏去掉后导航+内容整体左移，内容区变宽。
   常用收藏（原资料栏里）挪到导航列底部，无收藏时 hidden 不占位。 */
echo '<div class="winbody">'
   . '<nav class="navcol" aria-label="后台导航"><div class="navlogo">' . logo_markup($s, '../') . '</div><div class="navitems">';
foreach ($navGroups as $group => $entries) {
    $anyVisible = false;
    foreach ($entries as $en) if (!in_array($en[0], $hiddenModules, true)) $anyVisible = true;
    echo '<div class="navgroup-title"' . ($anyVisible ? '' : ' style="display:none"') . '>' . e($group) . '</div>';
    foreach ($entries as $en) {
        [$key, $label] = [$en[0], $en[1]];
        $anchor = $en[2] ?? '';
        $icon = $ICONS[$key] ?? $ICONS['site'];
        $modHidden = in_array($key, $hiddenModules, true);
        echo '<a class="navbtn' . ($key === $pnow && $anchor === '' ? ' on' : '') . '" href="index.php?p=' . $key . ($anchor !== '' ? '#' . $anchor : '') . '" data-p="' . $key . '" data-anchor="' . e($anchor) . '" title="' . e($group . ' · ' . $label) . '"' . ($modHidden ? ' style="display:none"' : '') . '>'
           . '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' . $icon . '</svg>'
           . '<span>' . e($label) . '</span>' . admin_nav_badge($key, $pendingMsgCount, $pendingFriendCount) . '</a>';
    }
}
echo '</div>'
   . '<div class="fav-box" id="favBox" hidden><h3>常用</h3><div class="fav-list" id="favList"></div></div>'
   . '</nav>';

/* 手机底部胶囊模块栏（与前台 .prog 同款）：复用同一套导航数据，
   只取无锚点的模块入口并按模块去重（锚点项如「社交账号/背景」不单独占位）；
   桌面端由 CSS 隐藏。点击/高亮/计数由 admin.js 与 go() 同步。 */
$progItems = [];
foreach ($navGroups as $entries) {
    foreach ($entries as $en) {
        if (!empty($en[2]) || isset($progItems[$en[0]])) continue;
        $progItems[$en[0]] = $en[1];
    }
}
$progVisibleKeys = array_values(array_diff(array_keys($progItems), $hiddenModules));
$progIdx = array_search($pnow, $progVisibleKeys, true);
echo '<main class="content"><nav class="prog" aria-label="后台模块切换">'
   . '<span class="pnum">' . ($progIdx === false ? '–' : ($progIdx + 1)) . '/' . count($progVisibleKeys) . '</span>';
foreach ($progItems as $key => $label) {
    echo '<a class="pd' . ($key === $pnow ? ' on' : '') . '" href="index.php?p=' . $key . '" data-p="' . $key . '" data-anchor=""'
       . ($key === $pnow ? ' aria-current="page"' : '')
       . (in_array($key, $hiddenModules, true) ? ' style="display:none"' : '')
       . '><span>' . e($label) . '</span></a>';
}
echo '</nav><div class="scroll" id="aMain" tabindex="-1" role="region" aria-label="管理内容">';

/* 保存反馈：成功/失败一眼分清，发布后给「查看前台 / 再写一篇」 */
if ($msg !== '') {
    $ftype = admin_flash_type($msg);
    echo '<div class="flash flash-' . $ftype . '" role="' . ($ftype === 'err' ? 'alert' : 'status') . '">'
        . '<span class="flash-icon" aria-hidden="true">' . ($ftype === 'ok' ? '✓' : ($ftype === 'err' ? '!' : 'i')) . '</span>'
        . '<span class="flash-text">' . e($msg) . '</span>' . admin_undo_html($msg, $pnow);
    $saved = (string)($_GET['saved'] ?? '');
    if (preg_match('/^([a-z]+):(.+)$/', $saved, $sm) && isset($TYPES[$sm[1]])) {
        $savedType = $sm[1];
        $savedId = rawurldecode($sm[2]);
        $savedItem = null;
        foreach ((array)($data[$savedType] ?? []) as $row) {
            if (($row['id'] ?? '') === $savedId) { $savedItem = $row; break; }
        }
        echo '<span class="flash-acts">';
        if ($savedItem !== null && admin_item_state($savedItem) === 'live') {
            echo '<a href="' . e(admin_item_front_url($savedType, $savedItem)) . '" target="_blank" rel="noopener">查看前台 ↗</a>';
        }
        if ($savedItem !== null) {
            echo '<a href="index.php?p=' . $savedType . '&amp;act=preview&amp;id=' . e($savedId) . '">预览</a>';
        }
        echo '<a href="index.php?p=' . $savedType . '&amp;act=new">再写一篇</a></span>';
    }
    echo '<button type="button" class="flash-close" aria-label="关闭提示">×</button></div>';
}
if (function_exists('release_pending')) {
    $pend = release_pending();
    if ($pend) {
        $ulink = !empty($pend['url']) ? $pend['url'] : ('https://github.com/' . release_repo() . '/releases');
        echo '<div class="updbar"><b>站点有新版本 ' . e($pend['version']) . '</b>'
            . '<span>' . e($pend['title']) . ' · 先备份，再下载源码覆盖程序文件，data/ 和 uploads/ 不会被覆盖</span>'
            . '<a href="' . e($ulink) . '" target="_blank" rel="noopener">去下载 ↗</a>'
            . '<a href="index.php?p=release">升级说明</a></div>';
    }
}

/* 浏览模式：全部模块同屏渲染，点导航只换内容不整页刷新（隐藏模块不渲染，直接输链接仍可达） */
$spa = ($item === null);
if ($spa) {
    foreach ($TYPES as $k => $tdef) {
        if (in_array($k, $hiddenModules, true) && $k !== $pnow) continue;
        echo '<section class="asect' . ($k === $pnow ? ' on' : '') . '" data-p="' . $k . '">';
        if ($tdef['kind'] === 'list') view_list($k, $tdef, ordered_content_items($data, $k));
        elseif ($tdef['kind'] === 'settings') view_settings($k, $tdef, $data);
        elseif ($tdef['kind'] === 'overview') view_overview($data);
        elseif ($tdef['kind'] === 'media') view_media($data);
        elseif ($tdef['kind'] === 'data') view_data_center($data);
        elseif ($tdef['kind'] === 'messages') view_messages($data['messages'], (array)($data['site'] ?? []));
        elseif ($tdef['kind'] === 'account') view_account(admin_creds());
        elseif ($tdef['kind'] === 'perf') view_perf();
        elseif ($tdef['kind'] === 'loginlog') view_loginlog();
        elseif ($tdef['kind'] === 'music') view_music();
        elseif ($tdef['kind'] === 'studio') view_studio();
        elseif ($tdef['kind'] === 'release') view_release();
        elseif ($tdef['kind'] === 'backup') view_backup();
        elseif ($tdef['kind'] === 'trash') view_trash();
        elseif ($tdef['kind'] === 'seo') view_seo($data);
        elseif ($tdef['kind'] === 'i18n') { require_once __DIR__ . '/view-i18n.php'; view_i18n(); }
        elseif ($tdef['kind'] === 'mail') view_mail($data);
        elseif ($tdef['kind'] === 'export') view_export($data);
        elseif ($tdef['kind'] === 'friendapps') view_friendapps();
        elseif ($tdef['kind'] === 'subscribers') view_subscribers();
        echo '</section>';
    }
} elseif ($act === 'preview') {
    view_preview_item($pnow, $TYPES[$pnow], $item);
} elseif ($kind === 'list') {
    view_form($pnow, $TYPES[$pnow], $item);
}

echo '<footer class="afoot">' . e(rtrim((string)$s['name'], " .。\t")) . ' 后台</footer>'
   . '</div></main>'
   . '</div></div></div></div>'
   . '<script src="' . asset_url('assets/js/scrollbar.js', '../') . '"></script>'
   . '</body></html>';
