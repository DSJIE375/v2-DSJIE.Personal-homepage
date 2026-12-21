<?php
require_once __DIR__ . '/boot.php';
/** DSJIE 个人主页 - 公共装配：数据加载 + 桌面侧栏/移动端共享变量 */
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/render.php';
require_once __DIR__ . '/render2.php';
require_once __DIR__ . '/lib_heatmap.php';
require_once __DIR__ . '/render_contact.php';
require_once __DIR__ . '/inc/schedule.php';
require_once __DIR__ . '/inc/likes.php';
require_once __DIR__ . '/inc/seo.php';
require_once __DIR__ . '/inc/i18n.php';
require_once __DIR__ . '/inc/markdown.php';
require_once __DIR__ . '/inc/features.php';
require_once __DIR__ . '/theme.php';
try {
    $data = load_data();
} catch (DsjieStorageException $e) {
    // 主数据损坏：后台要能打开登录/恢复页，先给空骨架（layout 会拦截进恢复页，
    // post-router 只放行恢复类动作，不会拿空骨架保存）；前台保持报错，不装成空站。
    $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_FILENAME'] ?? ''));
    if (strpos($script, '/admin/') === false) throw $e;
    $GLOBALS['dsjie_data_corrupt'] = $e->getMessage();
    $data = ['site' => [], 'about' => [], 'works' => [], 'essays' => [],
             'gallery' => [], 'downloads' => [], 'messages' => [],
             'updates' => [], 'friends' => [], '_sort_modes' => []];
}
// 自动备份到期检查（没到期几乎无开销；失败不影响打开页面）
feat_autobackup_maybe();
/* 未发布条数（草稿/定时未到）：过滤前先数好，供装修预览在空壳板块上标注
   「有 N 条还没发布」（helpers.php build_sections 只在 ?preview 时输出，只报条数）。
   公开页不输出这个数，草稿标题/正文任何情况下都不进前台。 */
$GLOBALS['__dsjie_unpublished_counts'] = [];
foreach (['works', 'essays', 'gallery', 'updates', 'downloads', 'friends'] as $__t) {
    $__n = 0;
    foreach ((array)($data[$__t] ?? []) as $__item) {
        if (!is_array($__item)) continue;
        if (strtolower(trim((string)($__item['status'] ?? ''))) === 'draft') { $__n++; continue; }
        // 与 home_filter_unpublished 同一口径（strtotime 解析 publish_at）
        $__at = trim((string)($__item['publish_at'] ?? ''));
        if ($__at !== '') {
            $__ts = strtotime(str_replace(['/', '.'], '-', $__at));
            if ($__ts !== false && $__ts > time()) $__n++;
        }
    }
    if ($__n > 0) $GLOBALS['__dsjie_unpublished_counts'][$__t] = $__n;
}
unset($__t, $__n, $__item, $__at, $__ts);
// 定时发布：还没到点的内容前台一律不出现（后台照常可见）
$data = sched_filter_data($data);
// 草稿兜底：status=draft / 未来 publish_at 的条目首页不渲染（helpers.php，覆盖全部内容类型）
$data = home_filter_unpublished($data);
// 老站缺字段按统一默认值表补齐（只补缺失，已有设置原样保留）
$data['site'] = site_with_defaults((array)($data['site'] ?? []));
$s = $data['site'];
// 旧数据里可能存过 javascript: 等危险链接，展示前统一过协议白名单
$s['contact_url'] = safe_link_url((string)$s['contact_url'], true);
$data['site']['contact_url'] = $s['contact_url'];

/* ---------- 可视化装修：先解析设置，再装配板块（板块显隐要用到） ---------- */
require_once __DIR__ . '/inc/ui.php';
$ui_hide = array_values(array_filter(array_map('trim', explode(',', (string)($s['ui_hide'] ?? '')))));
$ui_sidebar = array_values(array_filter(array_map('trim', explode(',', (string)$s['ui_sidebar']))));
$ui = [
    'hide' => $ui_hide,
    'sidebar' => $ui_sidebar,
    'titles' => (array)($s['section_titles'] ?? []),
    'entitles' => (array)($s['section_entitles'] ?? []),
    'radius' => (string)($s['ui_radius'] ?? '20'),
    'density' => (string)($s['ui_density'] ?? 'cozy'),
    'motion' => (string)($s['ui_motion'] ?? 'on'),
    // 动画（装修中心「动画」区）：白名单校验，非法值回默认；访客 Aa 自选在 theme-init.js 覆盖
    'anim_enter' => in_array((string)($s['anim_enter'] ?? ''), ['rise', 'fade', 'zoom', 'slide', 'none'], true) ? (string)$s['anim_enter'] : 'rise',
    'anim_exit' => in_array((string)($s['anim_exit'] ?? ''), ['drop', 'fade', 'zoom', 'slide', 'none'], true) ? (string)$s['anim_exit'] : 'drop',
    'anim_speed' => in_array((string)($s['anim_speed'] ?? ''), ['slow', 'normal', 'fast'], true) ? (string)$s['anim_speed'] : 'slow',
    'anim_section' => in_array((string)($s['anim_section'] ?? ''), ['rise', 'fade', 'zoom', 'slide', 'none'], true) ? (string)$s['anim_section'] : 'rise',
    'anim_modal' => in_array((string)($s['anim_modal'] ?? ''), ['rise', 'fade', 'zoom', 'slide', 'none'], true) ? (string)$s['anim_modal'] : 'rise',
    'anim_theme' => in_array((string)($s['anim_theme'] ?? ''), ['fade', 'none'], true) ? (string)$s['anim_theme'] : 'fade',
    'anim_bg' => in_array((string)($s['anim_bg'] ?? ''), ['fade', 'none'], true) ? (string)$s['anim_bg'] : 'fade',
    'anim_loader' => in_array((string)($s['anim_loader'] ?? ''), ['breathe', 'bar', 'skeleton', 'spinner', 'none'], true) ? (string)$s['anim_loader'] : 'breathe',
    'anim_reveal' => in_array((string)($s['anim_reveal'] ?? ''), ['on', 'off'], true) ? (string)$s['anim_reveal'] : 'on',
    'anim_press' => in_array((string)($s['anim_press'] ?? ''), ['scale', 'opacity', 'none'], true) ? (string)$s['anim_press'] : 'scale',
    'anim_imgfade' => in_array((string)($s['anim_imgfade'] ?? ''), ['on', 'off'], true) ? (string)$s['anim_imgfade'] : 'on',
    'bg_auto' => ((string)($s['bg_auto'] ?? '0') === '1') ? '1' : '0',
    'bg_auto_interval' => (string)max(10, min(600, (int)($s['bg_auto_interval'] ?? 30))),
    'bg_image' => trim((string)($s['bg_image'] ?? '')),
    'font_scale' => (string)($s['ui_font_scale'] ?? '100'),
    'default_theme' => (string)($s['ui_default_theme'] ?? 'system'),
];
$GLOBALS['__dsjie_ui'] = $ui;
$sections = build_sections($data);
$radar = parse_radar($data['about']['radar'] ?? '');
$gbook = public_messages($data);
$content_version = is_file(DATA_FILE) ? (string)hash_file('sha256', DATA_FILE) : '';
$site_version = hash('sha256', (string)json_encode($s, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
/* 首屏预渲染第一个可见板块（「关于」可被隐藏/空隐藏，不再假设它排第一；
   build_sections 已兜底至少返回一个板块，这里仍防空数组） */
$about_html = $sections[0]['html'] ?? '';
$enc = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;

// 头像：优先显示上传的图片，未上传则显示文字。
// 例外：头像图还是示例默认 logo、站长又填了文字头像时，文字优先——
// 否则清单打了勾，前台却一直是默认 logo。
$avimg = trim((string)($s['avatar_img'] ?? ''));
$avtext = trim((string)($s['avatar'] ?? ''));
if ($avtext !== '' && strpos($avimg, 'assets/brand/dsjie-logo') !== false) $avimg = '';
if ($avimg !== '' && safe_link_url($avimg) === '') $avimg = '';
$avatar_html = $avimg !== ''
    ? "<img src='" . e($avimg) . "' alt='" . e($s['name']) . "'>"
    : e($avtext);

// 口号（打字机两句）/ 欢迎语 / 博客按钮 / ICP + 公安备案
$sl1 = trim((string)($s['slogan1'] ?? ($s['slogan'] ?? '')));
$sl2 = trim((string)($s['slogan2'] ?? ''));
$welcome = trim((string)($s['welcome'] ?? ''));
$blog_text = trim((string)($s['blog_text'] ?? ''));
$blog_url = safe_link_url((string)($s['blog_url'] ?? ''), true);
$icp_t = trim((string)($s['icp_text'] ?? ''));
$icp_u = safe_link_url((string)($s['icp_url'] ?? ''), true);
if ($icp_u === '') $icp_u = 'https://beian.miit.gov.cn/';
$gp_t = trim((string)($s['gp_text'] ?? ''));
$gp_u = safe_link_url((string)($s['gp_url'] ?? ''), true);
if ($gp_u === '') $gp_u = 'https://beian.mps.gov.cn/#/query/webSearch/';

$icp_links = [];
if ($icp_t !== '') {
    $icp_links[] = "<a href='" . e($icp_u) . "' target='_blank' rel='noopener nofollow'>" . '<img src="assets/icplogo.svg" alt="" class="icplogo" onerror="this.remove()">' . e($icp_t) . '</a>';
}
if ($gp_t !== '') {
    $icp_links[] = "<a href='" . e($gp_u) . "' target='_blank' rel='noopener nofollow'>" . '<img src="assets/gonganlogo.svg" alt="" class="icplogo" onerror="this.remove()">' . e($gp_t) . '</a>';
}
$icp_html = ($icp_links && in_array('icp', $ui_sidebar, true)) ? "<div class='icp'>" . implode('', array_map(function ($x) { return '<div>' . $x . '</div>'; }, $icp_links)) . '</div>' : '';
$slogans_js = json_encode(array_values(array_filter([$sl1, $sl2], function ($x) { return $x !== ''; })), $enc);

// 站长自定义整站配色（后台 theme_color 字段；空 = 默认黑白灰）
// 宽容解析：接受 #abc / #rrggbb / 无 # 的 rrggbb / 大小写混写，全部归一化后由 theme.php 派生两套色板
$tc = trim((string)($s['theme_color'] ?? ''));
$raw = ltrim($tc, '#');
// 2.8.2：没设主色也要输出一整套色板（中性深灰蓝），否则独立页上的按钮会白底白字
$theme_css = site_theme_css($s);

/* ---------- 装修中心产出：只生成变量 ---------- */
$ui_radius = in_array($ui['radius'], ['0', '8', '14', '20', '26'], true) ? (int)$ui['radius'] : 20;
// 装修中心只生成变量：圆角/密度等规则在 assets/css/layout.css、components.css 链尾消费变量；
// 侧栏显隐（online/socials/icp）由 templates/home/sidebar.php 按 $ui_sidebar 条件输出，不再注入隐藏样式。
$ui_css = '<style id="siteUiCss">:root{--ui-radius:' . $ui_radius . 'px;}</style>';
$ui['fx_defaults'] = (string)($s['fx_defaults'] ?? '');
$ui_js = '<script>window.__UI=' . json_encode($ui, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';</script>';

// 后台 head 输出变量：登录页（_a2 view_login）与管理页（_a3b）在 admin_palette() 后输出它；
// 未设置背景图时为空串（后台回原样卡片底）。内容 = 背景图 + 明暗遮罩 + 后台面板半透明规则。
$site_bg_js = '';

// 全站背景图（后台 bg_image 字段：图片链接或 uploads/xx.jpg 路径；留空 = 不显示背景图）
// 关键：palette 自带 <style> 标签且 layout 是裸输出，背景块必须自带完整 <style> 否则不执行
// 背景图模式专属适配（只在设置了背景图时输出，未设置时对原样式零影响）：
//   手机端 .window 透明化 —— 原是实底 var(--bg)，会把背景图整块盖死
//   .window 毛玻璃 —— 桌面主窗原是实底卡片色，改半透明+模糊让图透进来，文字仍可读
//   内容小卡保持实底（--tint），文字不直接压图
// 安全：拒绝引号/反斜杠/控制字符后单引号包裹注入 url()；明暗两主题分别配遮罩保证正文可读
// 子目录部署兼容：/uploads/... 绝对根路径在站点挂子目录时会 404，统一转为相对当前页面的路径
$bg = trim((string)($s['bg_image'] ?? ''));
if ($bg !== '' && !preg_match('/[\x00-\x1f\'"\\\\]/', $bg)) {
    if (strpos($bg, '/uploads/') === 0 && strpos($bg, '//') !== 0) {
        $bg = substr($bg, 1);
    }
    /* 背景调节（装修中心站长默认，访客可在外观面板本地覆盖）：
       bg_blur = 毛玻璃模糊 0-20px（默认 0）；bg_opacity = 面板实底程度 0-90%（默认 40，越小壁纸透出越多，可调到 0 全透明）。
       遮罩随面板联动，面板调透遮罩同步减淡。 */
    $bgBlur = isset($s['bg_blur']) && is_numeric($s['bg_blur']) ? max(0, min(20, (int)$s['bg_blur'])) : 0;
    $bgPanel = isset($s['bg_opacity']) && is_numeric($s['bg_opacity']) ? max(0, min(90, (int)$s['bg_opacity'])) : 40;
    $bgVars = ':root{--bg-blur:' . $bgBlur . 'px;--bg-panel:' . $bgPanel . '%;'
            . '--bg-mask:calc(var(--bg-panel)*0.67);--bg-mask-m:calc(var(--bg-panel)*0.71);'
            . '--bg-panel-strong:calc(var(--bg-panel) + 10%);}';
    $theme_css .= '<style id="siteBgCss">/*DSJIE-BG*/' . $bgVars
                . 'body::before{content:"";position:fixed;inset:0;background:url(\'' . $bg . '\') center/cover no-repeat;z-index:-2;}'
                . 'body::after{content:"";position:fixed;inset:0;z-index:-1;pointer-events:none;background:color-mix(in srgb,var(--bg) var(--bg-mask),transparent);}'
                . '.window{background:color-mix(in srgb,var(--card) var(--bg-panel),transparent);backdrop-filter:blur(var(--bg-blur));-webkit-backdrop-filter:blur(var(--bg-blur));}'
                . '.lbox,.awin,.aside,.panel,.ahead,.anav{background:color-mix(in srgb,var(--card) var(--bg-panel),transparent);backdrop-filter:blur(var(--bg-blur));-webkit-backdrop-filter:blur(var(--bg-blur));}'
                . '.msgbox{background:color-mix(in srgb,var(--tint) var(--bg-panel-strong),transparent);backdrop-filter:blur(var(--bg-blur));-webkit-backdrop-filter:blur(var(--bg-blur));}'
                /* 手机端必须放在桌面规则之后（同优先级后写胜出）：整窗透明、遮罩减淡，
                   只让小卡片半透明，壁纸才能透出来；文字靠卡片底+轻遮罩保可读 */
                . '@media(max-width:767px){body::after{background:color-mix(in srgb,var(--bg) var(--bg-mask-m),transparent);}'
                . '.window{background:transparent;backdrop-filter:none;-webkit-backdrop-filter:none;box-shadow:none;}'
                . '.stage,.winbody{background:transparent;}'
                . '.side,.panel{background:transparent;backdrop-filter:none;-webkit-backdrop-filter:none;}'
                . '.winbar{background:color-mix(in srgb,var(--bg) var(--bg-panel-strong),transparent);backdrop-filter:blur(var(--bg-blur));-webkit-backdrop-filter:blur(var(--bg-blur));}}'
                . '</style>';
    $site_bg_js = '<style id="siteBgBackend">/*DSJIE-BG*/' . $bgVars
                . 'body::before{content:"";position:fixed;inset:0;background:url(\'' . $bg . '\') center/cover no-repeat;z-index:-2;}'
                . 'body::after{content:"";position:fixed;inset:0;z-index:-1;pointer-events:none;background:color-mix(in srgb,var(--bg) calc(var(--bg-panel) + 13%),transparent);}'
                . 'body{background:transparent;}'
                . '.lbox,.window,.side,.navcol,.panel{background:color-mix(in srgb,var(--card) var(--bg-panel),transparent);}'
                . '.msgbox{background:color-mix(in srgb,var(--tint) var(--bg-panel-strong),transparent);}'
                . '</style>';
}
// 社交图标（动态条目：图标+名称胶囊；条目来自 content.json 的 socials，后台可增删）
require_once __DIR__ . "/inc/social_icons.php";
$ico = social_icon_ico();
$svgmap = social_icon_map();
/* 旧图标表已由 inc/social_icons.php 接管（保留注释备查）：
$ico = "viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='1.7' stroke-linecap='round' stroke-linejoin='round'";
$svgs = [
  "<svg $ico><path d='M9 19c-4 1.5-4-2-6-2.5M15 21v-3.2c0-1 .3-1.6.9-2.2C19 14.6 21 12.6 21 9.6A5.4 5.4 0 0 0 19.3 5.4 5 5 0 0 0 19.4 2s-1.6-.2-4.4 1.6A13 13 0 0 0 4.6 2S4 1.6 2 2a5 5 0 0 0 .1 3.4A5.4 5.4 0 0 0 .5 9.6c0 3 2 5 6 6.2.6.6.9 1.2.9 2.2V21'/></svg>",
  "<svg $ico><rect x='3' y='5' width='18' height='14' rx='2'/><path d='M3 7l9 6 9-6'/></svg>",
  "<svg $ico><path d='M12 20h9'/><path d='M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1.4-4-1.4z'/></svg>",
  "<svg $ico><path d='M4 11a9 9 0 0 1 9 9M4 4a16 16 0 0 1 16 16'/><circle cx='5.9' cy='9.9' r='1.4' fill='currentColor' stroke='none'/><circle cx='14.1' cy='9.9' r='1.4' fill='currentColor' stroke='none'/><circle cx='9.9' cy='14.1' r='1.4' fill='currentColor' stroke='none'/></svg>",
  "<svg $ico><path d='M8.5 3.5C4.9 3.5 2 5.9 2 8.9c0 1.7 1 3.2 2.4 4.1l-.7 2.3 2.7-1.4c.7.2 1.4.3 2.1.3 3.6 0 6.5-2.4 6.5-5.3S12.1 3.5 8.5 3.5z'/><path d='M15.5 9c-3.1 0-5.6 2.1-5.6 4.6 0 1.4.8 2.7 2.1 3.5l-.6 1.9 2.3-1.2c.6.2 1.2.2 1.8.2 3.1 0 5.6-2.1 5.6-4.6S18.6 9 15.5 9z'/></svg>",
  "<svg $ico><path d='M10.5 3.5v10.4a3.6 3.6 0 1 1-3.6-3.6'/><path d='M10.5 3.5c.5 2.7 2.5 4.7 5.3 5'/></svg>",
];
$svgmap = [
  'GitHub' => $svgs[0], '邮箱' => $svgs[1], '博客' => $svgs[2], 'RSS' => $svgs[3],
  '微信' => $svgs[4], '抖音' => $svgs[5], 'QQ' => "<svg $ico><circle cx='11' cy='13' r='7.5'/><path d='M16.3 18.3 19.5 21.5'/></svg>",
  'Bilibili' => "<svg $ico><rect x='3' y='7' width='18' height='13' rx='3'/><path d='M7.5 3l3 4M16.5 3l-3 4'/><path d='M9 12.5v2M15 12.5v2'/></svg>",
  '微博' => "<svg $ico><ellipse cx='10.5' cy='14' rx='7.5' ry='5.5'/><circle cx='10.5' cy='14' r='2'/><path d='M16.5 4.5a5 5 0 0 1 4.5 5'/><path d='M17 8a2 2 0 0 1 1.8 1.8'/></svg>",
  '小红书' => "<svg $ico><rect x='5' y='3' width='14' height='18' rx='2.5'/><path d='M8.5 8.5h7M8.5 12h7M8.5 15.5h4'/></svg>",
  '知乎' => "<svg $ico><path d='M4.5 6h10L4.5 18h10'/><circle cx='18' cy='6.5' r='1.6'/></svg>",
  'X' => "<svg $ico><path d='M4.5 4.5l15 15M19.5 4.5l-15 15'/></svg>",
  'YouTube' => "<svg $ico><rect x='2.5' y='5.5' width='19' height='13' rx='4'/><path d='M10.2 9.3l4.6 2.7-4.6 2.7z'/></svg>",
  'Telegram' => "<svg $ico><path d='M21 4L3.5 10.8l5.6 1.9 2.2 5.6 2.8-3.4 4.6 3.4z'/><path d='M9.1 12.7L17.5 6'/></svg>",
  'Instagram' => "<svg $ico><rect x='3' y='3' width='18' height='18' rx='5'/><circle cx='12' cy='12' r='4.2'/><circle cx='17.2' cy='6.8' r='1.1' fill='currentColor' stroke='none'/></svg>",
  'Discord' => "<svg $ico><path d='M8.2 17.6c-2.1-2.6-2.6-6.3-1.8-9.2.6-1.1 2.1-1.9 4-2.2l.6 1.1c1.2-.2 2.5-.2 3.7 0l.6-1.1c1.9.3 3.4 1.1 4 2.2.8 2.9.3 6.6-1.8 9.2L15 16a8.6 8.6 0 0 1-4.4 0z'/><circle cx='9.8' cy='12.3' r='1.3' fill='currentColor' stroke='none'/><circle cx='14.2' cy='12.3' r='1.3' fill='currentColor' stroke='none'/></svg>",
  'LinkedIn' => "<svg $ico><rect x='3' y='3' width='18' height='18' rx='3'/><path d='M7.2 10.5V17'/><circle cx='7.2' cy='7.6' r='1.1' fill='currentColor' stroke='none'/><path d='M11.5 17v-4a2.4 2.4 0 0 1 4.8 0v4M11.5 10.5V17'/></svg>",
];
*/
$socials_html = '';
foreach ((array)($s['socials'] ?? []) as $it) {
  if (!is_array($it)) continue;
  $url = safe_link_url((string)($it['url'] ?? ''), true);
  $lb  = trim((string)($it['label'] ?? ''));
  if ($lb === '') continue;
  if ($url === '') $url = '#';
  $sv = $svgmap[$lb] ?? "<svg $ico><path d='M14 4h6v6'/><path d='M20 4 10 14'/><path d='M18 13v5a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2h6'/></svg>";
  $socials_html .= "<a class='sico' href='" . e($url) . "' aria-label='" . e($lb) . "' title='" . e($lb) . "'>" . $sv . '<span>' . e($lb) . '</span></a>';
}
$themetog = "<svg viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='1.8' stroke-linecap='round'><circle cx='12' cy='12' r='4'/><path d='M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4-1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4'/></svg>";
$first = mb_substr((string)$s['name'], 0, 1, 'UTF-8');/* v154.2: 首屏「最近在做」状态行 + 品牌强调色（设置了 theme_color 时 accent 跟随主色派生） */
$hero_now = trim((string)($s['hero_now'] ?? ''));
$hero_now_html = $hero_now !== '' ? '<p class="hnow"><b>最近在做：</b><span class="hnow-text">' . e($hero_now) . '</span></p>' : '';$accHex = '';
if (preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $tc)) {
    $accHex = strlen($tc) === 4 ? '#' . $tc[1] . $tc[1] . $tc[2] . $tc[2] . $tc[3] . $tc[3] : $tc;
} elseif (preg_match('/^[0-9a-fA-F]{6}$/', $raw)) {
    $accHex = '#' . $raw;
} elseif (preg_match('/^[0-9a-fA-F]{3}$/', $raw)) {
    $accHex = '#' . $raw[0] . $raw[0] . $raw[1] . $raw[1] . $raw[2] . $raw[2];
}
if ($accHex !== '') {
    $darkAccent = _mix($accHex, '#ffffff', 0.70);
    $accentText = _contrast_text($accHex);
    $darkAccentText = _contrast_text($darkAccent);
    $theme_css .= '<style id="accentCss">:root{--accent:' . $accHex . ';--accent-tx:' . $accentText . ';}html[data-theme="dark"]{--accent:' . $darkAccent . ';--accent-tx:' . $darkAccentText . ';}</style>';
}

/* ---------- v3：多语言字典 + 第三方统计代码 ---------- */
$__i18n_v = substr(md5((string)@filemtime(__DIR__ . '/inc/i18n.php') . ':' . (string)@filemtime(__DIR__ . '/data/i18n.json')), 0, 12);
$i18n_js = '<script defer src="page_data.php?type=i18n&v=' . $__i18n_v . '"></script>';
$stat_js = seo_analytics_snippet($s);