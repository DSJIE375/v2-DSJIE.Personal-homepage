<?php
/**
 * 后台 · 可视化装修中心（kind = studio）
 * ------------------------------------------------------------------
 * 左边是真站点预览（iframe 直连前台），右边改一个值预览里立刻变；
 * 保存后写入 content.json 的 site 字段，前台访问时由 setup.php 应用。
 * 可调项：主色、背景图、圆角、密度、动效、默认主题、正文字号、
 *         板块显隐、板块中英文标题、侧栏显示项
 */
require_once __DIR__ . '/../inc/ui.php';

/** 装修项默认值（统一取 site_defaults，老站缺字段时与前台表现一致，如侧栏含备案入口） */
function studio_defaults(): array {
    $d = site_defaults();
    return [
        'ui_radius' => $d['ui_radius'],
        'ui_density' => $d['ui_density'],
        'ui_motion' => $d['ui_motion'],
        'ui_default_theme' => $d['ui_default_theme'],
        'ui_font_scale' => $d['ui_font_scale'],
        'ui_hide' => $d['ui_hide'],
        'ui_sidebar' => $d['ui_sidebar'],
        'theme_color' => $d['theme_color'],
        'bg_image' => $d['bg_image'],
        'bg_blur' => $d['bg_blur'],
        'bg_opacity' => $d['bg_opacity'],
        'bg_auto' => $d['bg_auto'], 'bg_auto_interval' => $d['bg_auto_interval'],
        'map_enabled' => $d['map_enabled'], 'map_name' => $d['map_name'],
        'map_lat' => $d['map_lat'], 'map_lng' => $d['map_lng'],
        'map_amap_key' => $d['map_amap_key'], 'map_amap_security' => $d['map_amap_security'],
        'festival_theme' => $d['festival_theme'],
        'anim_enter' => $d['anim_enter'], 'anim_exit' => $d['anim_exit'],
        'anim_speed' => $d['anim_speed'], 'anim_section' => $d['anim_section'],
        'anim_modal' => $d['anim_modal'], 'anim_theme' => $d['anim_theme'],
        'anim_bg' => $d['anim_bg'], 'anim_loader' => $d['anim_loader'],
        'anim_reveal' => $d['anim_reveal'], 'anim_press' => $d['anim_press'],
        'anim_imgfade' => $d['anim_imgfade'],
    ];
}

/** 板块列表（key => 默认中文名） */
function studio_sections(): array {
    return [
        'about' => '关于我',
        'works' => '作品',
        'essays' => '笔记',
        'gallery' => '图库',
        'updates' => '动态',
        'friends' => '友链',
        'downloads' => '下载',
        'guestbook' => '留言板',
        'app' => 'App 下载',
        'year' => '年度回顾',
        'copyright' => '版权',
    ];
}

/**
 * 主题包一键换装（A3）：配色 + 圆角 + 默认主题 + 背景模糊/实底建议值
 * + 特效默认（site.fx_defaults，逗号分隔的特效 key；'none' = 全关，
 *   未设置/空 = 程序默认）。背景图本身不动，只给建议，避免覆盖站长自己的图。
 * 两份快照：site.theme_pack_prev = 第一次应用前的最初外观（只存第一次，
 * 连换几个包也不覆盖，撤销回最初）；site.theme_pack_last = 最近一次应用前
 * 的上一套外观（每次应用都更新，撤销回上一套，含在上一包基础上手动调的）。
 */
function studio_theme_packs(): array {
    return [
        'sakura' => [
            'name' => '樱花季', 'desc' => '浅粉主色配大圆角，温柔明亮',
            'theme_color' => '#d94f7a', 'ui_radius' => '26', 'ui_default_theme' => 'light',
            'ui_density' => 'cozy', 'bg_blur' => '6', 'bg_opacity' => '55',
            'fx_defaults' => 'sakura,heart,sparkle,confetti', 'fx_label' => '樱花飘落 · 点击爱心 · 星光拖尾 · 生日纸屑',
            'bg_tip' => '背景建议：浅粉色樱花或浅色风景图，面板实底 55% 保证文字清楚',
        ],
        'firefly' => [
            'name' => '深夜萤火虫', 'desc' => '深色底配萤火绿，夜里看最舒服',
            'theme_color' => '#65a30d', 'ui_radius' => '20', 'ui_default_theme' => 'dark',
            'ui_density' => 'cozy', 'bg_blur' => '8', 'bg_opacity' => '45',
            'fx_defaults' => 'firefly,sparkle', 'fx_label' => '萤火虫 · 星光拖尾',
            'bg_tip' => '背景建议：深色森林、夜空或深蓝渐变图，模糊 8px 做毛玻璃',
        ],
        'xiaomi' => [
            'name' => '小米橙', 'desc' => '活力橙主色，中圆角，跟随系统明暗',
            'theme_color' => '#FF6900', 'ui_radius' => '14', 'ui_default_theme' => 'system',
            'ui_density' => 'cozy', 'bg_blur' => '0', 'bg_opacity' => '40',
            'fx_defaults' => 'bubble,heart,sparkle,confetti,season', 'fx_label' => '点击气泡 · 点击爱心 · 星光拖尾 · 生日纸屑 · 季节自动',
            'bg_tip' => '背景建议：留空最干净，或浅灰简洁图',
        ],
        'minimal' => [
            'name' => '简约白', 'desc' => '默认黑白灰，小圆角，特效全关',
            'theme_color' => '', 'ui_radius' => '8', 'ui_default_theme' => 'light',
            'ui_density' => 'compact', 'bg_blur' => '0', 'bg_opacity' => '40',
            'fx_defaults' => 'none', 'fx_label' => '全部关闭（访客仍可在外观面板自己开）',
            'bg_tip' => '背景建议：不放背景图，纯白最简约',
        ],
    ];
}

/** 主题包会改动的外观字段（快照/撤销共用一份清单） */
function studio_theme_pack_fields(): array {
    return ['theme_color', 'bg_blur', 'bg_opacity', 'ui_radius', 'ui_density',
            'ui_default_theme', 'fx_defaults', 'theme_pack'];
}

/** POST：保存装修设置 / 应用主题包 / 撤销主题包 */
function admin_post_studio(string $do, array &$data, string $m): ?string {
    if ($do === 'apply_theme_pack') {
        $key = (string)($_POST['pack'] ?? '');
        $packs = studio_theme_packs();
        if (!isset($packs[$key])) return '主题包不存在，未应用';
        $pack = $packs[$key];
        if (!isset($data['site']) || !is_array($data['site'])) $data['site'] = [];
        // 两份快照互不覆盖：最初快照只存第一次（连点两次/先 A 后 B 都不覆盖，
        // 撤销回最初永远是那份）；上一套快照每次应用都更新为应用前的当前外观
        // （含在上一包基础上手动调的），撤销回上一套用它。
        $snapshot = [];
        foreach (studio_theme_pack_fields() as $f) {
            $snapshot[$f] = $data['site'][$f] ?? null;
        }
        if (!is_array($data['site']['theme_pack_prev'] ?? null)) {
            $data['site']['theme_pack_prev'] = $snapshot;
        }
        $data['site']['theme_pack_last'] = $snapshot;
        foreach (['theme_color', 'bg_blur', 'bg_opacity', 'ui_radius', 'ui_density', 'ui_default_theme', 'fx_defaults'] as $f) {
            $data['site'][$f] = $pack[$f];
        }
        $data['site']['theme_pack'] = $key;
        return '已应用主题包「' . $pack['name'] . '」。可在装修中心撤销。本机外观偏好已清除。';
    }
    if ($do === 'undo_theme_pack' || $do === 'undo_theme_pack_last') {
        $toLast = $do === 'undo_theme_pack_last';
        $prev = $data['site'][$toLast ? 'theme_pack_last' : 'theme_pack_prev'] ?? null;
        if (!is_array($prev)) return '没有可撤销的主题包记录';
        foreach (studio_theme_pack_fields() as $f) {
            if (!array_key_exists($f, $prev) || $prev[$f] === null) unset($data['site'][$f]);
            else $data['site'][$f] = $prev[$f];
        }
        if (!$toLast) {
            // 回最初：两份快照一起清，下一次应用再重新存当时的外观。
            unset($data['site']['theme_pack_prev'], $data['site']['theme_pack_last']);
            return '已撤销主题包，恢复到最初外观';
        }
        // 回上一套：上一套快照用完即清（想再往前退还有最初快照）；
        // 若上一套就是最初外观（只应用过一次），等同回最初，两份一起清。
        $original = $data['site']['theme_pack_prev'] ?? null;
        unset($data['site']['theme_pack_last']);
        if (is_array($original) && $original === $prev) {
            unset($data['site']['theme_pack_prev']);
            return '已撤销主题包，恢复到最初外观';
        }
        return '已撤销回上一套外观（最初外观的快照还在，还可撤销到最初）';
    }
    if ($do !== 'save_studio') return null;
    $s = &$data['site'];
    $radius = (string)($_POST['ui_radius'] ?? '20');
    $s['ui_radius'] = in_array($radius, ['0', '8', '14', '20', '26'], true) ? $radius : '20';
    $density = (string)($_POST['ui_density'] ?? 'cozy');
    $s['ui_density'] = in_array($density, ['cozy', 'compact'], true) ? $density : 'cozy';
    $s['ui_motion'] = ((string)($_POST['ui_motion'] ?? 'on') === 'off') ? 'off' : 'on';
    // 动画（装修中心「动画」区统一管理）：逐项白名单，非法值回默认
    foreach ([
        'anim_enter' => [['rise', 'fade', 'zoom', 'slide', 'none'], 'rise'],
        'anim_exit' => [['drop', 'fade', 'zoom', 'slide', 'none'], 'drop'],
        'anim_speed' => [['slow', 'normal', 'fast'], 'slow'],
        'anim_section' => [['rise', 'fade', 'zoom', 'slide', 'none'], 'rise'],
        'anim_modal' => [['rise', 'fade', 'zoom', 'slide', 'none'], 'rise'],
        'anim_theme' => [['fade', 'none'], 'fade'],
        'anim_bg' => [['fade', 'none'], 'fade'],
        'anim_loader' => [['breathe', 'bar', 'skeleton', 'spinner', 'none'], 'breathe'],
        'anim_reveal' => [['on', 'off'], 'on'],
        'anim_press' => [['scale', 'opacity', 'none'], 'scale'],
        'anim_imgfade' => [['on', 'off'], 'on'],
    ] as $ak => [$allow, $def]) {
        $av = (string)($_POST[$ak] ?? $def);
        $s[$ak] = in_array($av, $allow, true) ? $av : $def;
    }
    $theme = (string)($_POST['ui_default_theme'] ?? 'system');
    $s['ui_default_theme'] = in_array($theme, ['system', 'light', 'dark'], true) ? $theme : 'system';
    $fs = (string)($_POST['ui_font_scale'] ?? '100');
    $s['ui_font_scale'] = in_array($fs, ['90', '100', '110', '120'], true) ? $fs : '100';

    $hide = [];
    foreach (studio_sections() as $key => $_) {
        if (!empty($_POST['hide_' . $key])) $hide[] = $key;
    }
    $s['ui_hide'] = implode(',', $hide);
    $s['auto_hide_empty'] = !empty($_POST['auto_hide_empty']) ? '1' : '0';
    // 年度回顾显隐统一归这里的板块显隐；旧开关 year_review_enabled 迁移后置 1，避免两处打架
    $s['year_review_enabled'] = '1';

    $side = [];
    foreach (['online' => '在线统计', 'socials' => '社交图标', 'icp' => '备案信息'] as $k => $_) {
        if (!empty($_POST['side_' . $k])) $side[] = $k;
    }
    $s['ui_sidebar'] = implode(',', $side);

    // 板块标题（中英分开存，英文空则自动使用默认大小写；超长截断会提示）
    $titles = [];
    $entitles = [];
    $truncatedTitles = [];
    foreach (studio_sections() as $key => $label) {
        $zh = trim(strip_text_tags((string)($_POST['t_' . $key] ?? '')));
        if ($zh !== '' && $zh !== $label) {
            $titles[$key] = text_truncate($zh, 12);
            if (text_grapheme_len($zh) > 12) $truncatedTitles[] = $label . '中文标题（最多 12 字）';
        }
        $en = trim(strip_text_tags((string)($_POST['e_' . $key] ?? '')));
        if ($en !== '') {
            $entitles[$key] = text_truncate($en, 16);
            if (text_grapheme_len($en) > 16) $truncatedTitles[] = $label . '英文标题（最多 16 字）';
        }
    }
    $s['section_titles'] = $titles;
    $s['section_entitles'] = $entitles;

    // 主色与背景图（沿用原有字段，前台已有对应逻辑）
    $tc = !empty($_POST['theme_color_default']) ? '' : trim((string)($_POST['theme_color'] ?? ''));
    if ($tc === '' || preg_match('/^#?[0-9a-fA-F]{3}([0-9a-fA-F]{3})?$/', $tc)) {
        $s['theme_color'] = $tc;
    }
    $bg = trim((string)($_POST['bg_image'] ?? ''));
    if ($bg === '' || valid_resource_url($bg) || safe_link_url($bg) !== '') {
        $s['bg_image'] = $bg;
    }
    // 背景模糊/面板实底：没填背景图时滑杆是禁用状态、不会提交这两个字段，
    // 此时必须保留原值（主题包给的建议值不能被一次无背景保存悄悄重置）。
    if (isset($_POST['bg_blur'])) {
        $s['bg_blur'] = (string)max(0, min(20, (int)$_POST['bg_blur']));
    }
    if (isset($_POST['bg_opacity'])) {
        $s['bg_opacity'] = (string)max(0, min(90, (int)$_POST['bg_opacity'])); // 面板实底 0-90%，默认 40
    }
    // 背景自动更换：开关 + 间隔秒数（10-600）；关 = 刷新时更换（现状）
    if ($bg !== '') {
        $s['bg_auto'] = !empty($_POST['bg_auto']) ? '1' : '0';
        if (isset($_POST['bg_auto_interval'])) {
            $s['bg_auto_interval'] = (string)max(10, min(600, (int)$_POST['bg_auto_interval']));
        }
    }
    // 节日主题：春节/中秋/国庆/圣诞/元旦按日期自动装饰，访客可自行关掉
    $s['festival_theme'] = !empty($_POST['festival_theme']) ? '1' : '0';
    // 地图距离：开关走即时保存，这里只在整表保存时同步；经纬度按高德坐标（GCJ-02），
    // 合法范围外的值不写入（保留原值），避免手误把入口弄没还找不到原因
    if (isset($_POST['map_enabled'])) {
        $s['map_enabled'] = !empty($_POST['map_enabled']) ? '1' : '0';
    }
    if (isset($_POST['map_name'])) {
        $s['map_name'] = text_truncate(trim(strip_text_tags((string)$_POST['map_name'])), 40);
    }
    foreach (['map_lat' => 90, 'map_lng' => 180] as $mk => $mMax) {
        if (!isset($_POST[$mk])) continue;
        $mv = trim((string)$_POST[$mk]);
        if ($mv === '') { $s[$mk] = ''; continue; }
        if (is_numeric($mv) && abs((float)$mv) <= $mMax) {
            $s[$mk] = rtrim(rtrim(number_format((float)$mv, 6, '.', ''), '0'), '.');
        }
    }
    foreach (['map_amap_key', 'map_amap_security'] as $mk) {
        if (!isset($_POST[$mk])) continue;
        $s[$mk] = substr(preg_replace('/[^A-Za-z0-9_-]/', '', trim((string)$_POST[$mk])) ?? '', 0, 64);
    }
    $msg = '装修设置已保存';
    if ($truncatedTitles) $msg .= '。注意：以下标题太长，已截断保存：' . implode('、', $truncatedTitles) . '。';
    return $msg;
}

/** 主视图 */
function view_studio(): void {
    $data = load_data();
    $s = array_merge(studio_defaults(), (array)($data['site'] ?? []));
    $hide = array_filter(array_map('trim', explode(',', (string)($s['ui_hide'] ?? ''))));
    // 旧版在站点设置关掉过年度回顾的，这里也显示为隐藏，保存后统一
    if ((string)($s['year_review_enabled'] ?? '1') === '0' && !in_array('year', $hide, true)) $hide[] = 'year';
    $side = array_filter(array_map('trim', explode(',', (string)($s['ui_sidebar'] ?? ''))));
    $titles = (array)($s['section_titles'] ?? []);
    $entitles = (array)($s['section_entitles'] ?? []);
    $useDefaultColor = trim((string)($s['theme_color'] ?? '')) === '';
    $bgBlur = max(0, min(20, (int)($s['bg_blur'] ?? 0)));
    $bgOpacity = max(0, min(90, (int)($s['bg_opacity'] ?? 40)));
    $hasBg = trim((string)($s['bg_image'] ?? '')) !== '';
    $bgAuto = (string)($s['bg_auto'] ?? '0') === '1';
    $bgAutoInterval = max(10, min(600, (int)($s['bg_auto_interval'] ?? 30)));

    echo '<style>
.stg-warn{background:var(--tint);border:1px solid var(--border);border-radius:12px;padding:10px 14px;font-size:12.5px;color:var(--t2);margin-bottom:14px;line-height:1.7;}
/* 预览优先：右侧面板收窄到 272px，预览列拿走其余全部宽度（minmax(0,1fr) 防溢出） */
.stg-wrap{display:grid;grid-template-columns:minmax(0,1fr) 272px;gap:14px;align-items:start;}
.stg-preview{border:1px solid var(--border);border-radius:16px;overflow:hidden;background:var(--tint);position:sticky;top:0;min-width:0;}
/* 工具栏可换行、按钮不收缩不裁切；「新窗口打开」靠右，窄了自动掉到下一行 */
.stg-bar{display:flex;align-items:center;flex-wrap:wrap;gap:8px;padding:8px 10px;border-bottom:1px solid var(--border);background:var(--card);}
.stg-bar .sp{flex:1;min-width:0;}
.stg-dev{flex:none;white-space:nowrap;border:1px solid var(--border);background:transparent;color:var(--t2);font-size:12px;border-radius:8px;padding:4px 10px;cursor:pointer;}
.stg-dev.on{background:var(--t1);color:var(--btntx);border-color:transparent;}
.stg-open{flex:none;white-space:nowrap;margin-left:auto;font-size:12px;color:var(--t2);text-decoration:none;border:1px solid var(--border);border-radius:8px;padding:4px 10px;}
.stg-open:hover{color:var(--t1);border-color:var(--t1);}
/* 盒子高度由 JS 按缩放后的画面高度设置（见 fit()），不再固定 58vh 留大片灰空白；
   这里的 clamp 只是 JS 算好之前的兜底高度 */
.stg-frame-box{position:relative;height:clamp(360px,52vh,560px);display:flex;align-items:center;justify-content:center;overflow:hidden;padding:8px;transition:height .25s;}
.stg-frame-box.actual{display:block;overflow:auto;padding:12px;height:clamp(420px,64vh,700px);}
.stg-frame-box.actual iframe{margin:0 auto;transform:none!important;display:block;}
.stg-zoom{display:inline-flex;flex:none;border:1px solid var(--border);border-radius:8px;overflow:hidden;margin-left:6px;}
.stg-zoom button{border:0;background:transparent;color:var(--t2);font-size:12px;padding:4px 9px;cursor:pointer;white-space:nowrap;}
.stg-zoom button.on{background:var(--t1);color:var(--btntx);}
.stg-frame-box iframe{border:0;background:var(--bg);border-radius:10px;box-shadow:0 8px 24px rgba(0,0,0,.12);width:1040px;height:700px;transform-origin:center center;flex:none;transition:width .25s,height .25s,transform .25s;}
.stg-frame-box.mobile iframe{width:390px;height:780px;}
.stg-side{display:flex;flex-direction:column;gap:14px;}
.stg-sec{border:1px solid var(--border);border-radius:14px;padding:13px 14px;background:var(--card);}
.stg-sec h3{font-size:12.5px;color:var(--t3);font-weight:600;letter-spacing:.5px;margin:0 0 10px;}
.stg-row{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:11px;font-size:13.5px;font-weight:600;color:var(--t1);}
.stg-row:last-child{margin-bottom:0;}
.stg-row>span{color:var(--t1);}
.stg-row input[type=color]{width:44px;height:28px;border:1px solid var(--border);border-radius:8px;background:transparent;padding:2px;cursor:pointer;}
.stg-color-control{display:flex;align-items:center;gap:8px;}
.stg-color-control input[type=color]:disabled{opacity:.55;cursor:not-allowed;}
.stg-default-color{display:inline-flex;align-items:center;height:26px;box-sizing:border-box;gap:4px;color:var(--t3);font-size:11px;white-space:nowrap;cursor:pointer;}
.stg-default-color input{margin:0;accent-color:var(--t1);}
.stg-row input[type=text],.stg-row input[type=number],.stg-row select{width:130px;height:30px;border:1px solid var(--border);border-radius:8px;background:var(--card);color:var(--t1);font-size:12px;padding:0 8px;outline:none;}
.stg-range{display:flex;align-items:center;gap:8px;flex:1;min-width:0;}
.stg-range input[type=range]{flex:1;min-width:0;accent-color:var(--t1);height:28px;cursor:pointer;}
.stg-range input[type=range]:disabled{opacity:.4;cursor:not-allowed;}
.stg-range b{font-size:12px;color:var(--t1);font-variant-numeric:tabular-nums;min-width:38px;text-align:right;flex:none;}
.stg-row.off span{color:var(--t3);}
.stg-row select{width:110px;}
.stg-seg{display:flex;border:1px solid var(--border);border-radius:9px;overflow:hidden;}
.stg-seg label{font-size:11.5px;padding:5px 9px;cursor:pointer;color:var(--t2);border-right:1px solid var(--border);}
.stg-seg label:last-child{border-right:0;}
.stg-seg input{display:none;}
.stg-seg input:checked+span{color:var(--btntx);}
.stg-seg label.on,.stg-seg label:has(input:checked){background:var(--t1);color:var(--btntx);}
.stg-chips{display:flex;flex-wrap:wrap;gap:6px;}
.stg-chip{display:inline-flex;align-items:center;height:26px;box-sizing:border-box;gap:5px;font-size:11.5px;border:1px solid var(--border);border-radius:999px;padding:4px 9px;cursor:pointer;color:var(--t2);}
.stg-chip input{accent-color:var(--t1);}
/* 板块标题：每板块一行（中文+英文并排），不再中英各占一行拉长条 */
.stg-titles{display:grid;grid-template-columns:minmax(0,1fr);gap:8px 12px;}
.stg-title-item{min-width:0;}
.stg-title-item>label{display:block;font-size:12.5px;font-weight:700;color:var(--t1);margin-bottom:4px;}
.stg-title-inputs{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:6px;}
.stg-title-inputs input{height:28px;border:1px solid var(--border);border-radius:7px;background:var(--card);color:var(--t1);font-size:12px;padding:0 8px;outline:none;width:100%;min-width:0;box-sizing:border-box;}
.stg-fbtns{display:flex;gap:8px;margin-top:4px;}
.stg-reset-btn{font:inherit;font-size:12.5px;border:1px solid var(--border);border-radius:8px;padding:6px 14px;color:var(--t2);background:transparent;cursor:pointer;white-space:nowrap;}
.stg-reset-btn:hover{color:var(--t1);border-color:var(--t1);}
.stg-reset-row{margin-top:10px;}
.stg-pack-toggle{display:flex;align-items:center;justify-content:space-between;gap:10px;width:100%;border:0;background:transparent;padding:0;cursor:pointer;font:inherit;text-align:left;}
.stg-pack-toggle h3{margin:0;}
.stg-pack-toggle .stg-pack-arrow{font-size:12px;color:var(--t3);white-space:nowrap;}
.stg-pack-body{margin-top:10px;}
.stg-fbtns .btn{flex:1;}
.stg-tip{font-size:11px;color:var(--t3);line-height:1.7;margin:8px 0 0;}
.map-pick-btns{display:flex;gap:8px;margin-bottom:9px;}
.map-pick-btns .mini{flex:1;cursor:pointer;font:inherit;}
.map-pick-btns .mini:disabled{opacity:.55;cursor:not-allowed;}
.map-search{margin-bottom:9px;}
.map-search[hidden]{display:none;}
.map-search-row{display:flex;gap:8px;}
.map-search-row input{flex:1;min-width:0;height:36px;border:1px solid var(--border);border-radius:9px;background:var(--card);color:var(--t1);font:inherit;font-size:13px;padding:0 10px;outline:none;box-sizing:border-box;}
.map-search-row input:focus{border-color:var(--t2);}
.map-search-row .mini{flex:none;min-width:72px;cursor:pointer;font:inherit;}
.map-search-row .mini:disabled{opacity:.55;cursor:not-allowed;}
.map-search-results{margin-top:8px;border:1px solid var(--border);border-radius:11px;overflow:hidden;background:var(--card);}
.map-search-results[hidden]{display:none;}
.map-search-result{display:block;width:100%;border:0;border-bottom:1px solid var(--border);background:transparent;color:var(--t1);font:inherit;text-align:left;padding:9px 11px;cursor:pointer;box-sizing:border-box;}
.map-search-result:last-child{border-bottom:0;}
.map-search-result:hover,.map-search-result:focus{background:var(--tint);}
.map-search-result b{display:block;font-size:13px;font-weight:600;line-height:1.45;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
.map-search-result small{display:block;font-size:11px;color:var(--t3);line-height:1.5;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
#mapPickModal{position:fixed;inset:0;z-index:9999;display:flex;align-items:center;justify-content:center;background:rgba(0,0,0,.55);padding:12px;box-sizing:border-box;}
#mapPickModal[hidden]{display:none;}
.map-pick-box{width:min(920px,96vw);height:min(760px,92dvh);display:flex;flex-direction:column;background:var(--card);border-radius:18px;overflow:hidden;box-shadow:0 18px 60px rgba(0,0,0,.35);}
.map-pick-head{display:flex;align-items:center;gap:8px;padding:12px 14px;border-bottom:1px solid var(--border);}
.map-pick-head b{font-size:15px;flex:none;}
.map-pick-head .map-search{flex:1;margin:0;}
.map-pick-close{flex:none;width:34px;height:34px;border:0;border-radius:50%;background:var(--tint);color:var(--t1);font-size:16px;cursor:pointer;}
#mapPicker{flex:1;min-height:0;width:100%;position:relative;z-index:0;}
.map-pick-foot{display:flex;align-items:center;gap:10px;padding:10px 14px;border-top:1px solid var(--border);}
.map-pick-foot .stg-tip{flex:1;margin:0;}
.map-pick-done{flex:none;min-width:96px;height:38px;border:0;border-radius:10px;background:var(--accent,#2563eb);color:#fff;font:inherit;font-weight:700;cursor:pointer;}
@media(max-width:640px){.map-pick-head{flex-wrap:wrap;}.map-pick-head .map-search{order:3;flex-basis:100%;}}

#mapPicker .amap-copyright{bottom:10px!important;left:12px!important;white-space:nowrap;line-height:1;display:inline-flex;align-items:center;height:26px;box-sizing:border-box;padding:0;font-size:11px;background:transparent;color:#555;}
#mapPicker .amap-logo{bottom:32px!important;left:12px!important;}
#mapPicker .leaflet-control-attribution{bottom:8px;}
.map-credit{display:inline-flex;align-items:center;height:26px;box-sizing:border-box;gap:5px;line-height:1;margin-left:2px;font-weight:600;letter-spacing:.02em;}
.map-credit-logo{width:15px;height:15px;border-radius:3px;vertical-align:middle;display:block;}
/* ≤1240px：后台窗口上限 1040（≥1200 才放宽），左右分栏时预览列只剩
   三四百像素、缩得看不清，改为上下布局——预览占满整行（缩放接近翻倍），
   设置面板在下方多列排布；>1240 预览列能到 540px 以上才恢复左右分栏 */

/* 弹性换行：末行不满时卡片自动拉宽填满，不留空格（如 5 包三列时第二行空一格） */
.stg-packs{display:flex;flex-wrap:wrap;gap:12px;margin-bottom:14px;}
.stg-pack{flex:1 1 210px;border:1px solid var(--border);border-radius:14px;padding:13px 14px;background:var(--card);display:flex;flex-direction:column;gap:7px;}
.stg-pack.on{border-color:var(--t1);}
.stg-pack h4{margin:0;font-size:14px;color:var(--t1);display:flex;align-items:center;gap:8px;}
.stg-pack h4 i{width:16px;height:16px;border-radius:50%;flex:none;border:1px solid var(--border);}
.stg-pack h4 em{font-style:normal;font-size:11px;color:var(--t3);font-weight:400;margin-left:auto;}
.stg-pack p{margin:0;font-size:12px;color:var(--t2);line-height:1.65;}
.stg-pack .pk-meta{font-size:11.5px;color:var(--t3);line-height:1.7;}
.stg-pack .pk-btns{display:flex;gap:8px;margin-top:auto;padding-top:4px;}
.stg-pack .pk-btns .mini{flex:1;min-height:38px;}
.stg-pack-note{font-size:12px;color:var(--t2);margin:0 0 10px;line-height:1.7;}
@media (max-width:1240px){
  .stg-wrap{grid-template-columns:minmax(0,1fr);}
  .stg-preview{position:static;}
  /* 设置卡改两列瀑布：按高度配平填充（配色/节日/排版叠左列对动画右列），
     不再网格按行对齐——短卡同行被长卡撑高、下面留大片空白 */
  .stg-side{display:block;columns:2;column-gap:14px;}
  .stg-side>.stg-sec{break-inside:avoid;margin-bottom:14px;}
  /* 长列表区（板块标题/显隐/侧栏/保存）整行跨列，内部再两列排布，不再一长条滚半天 */
  .stg-sec-wide{column-span:all;}
  .stg-titles{grid-template-columns:repeat(2,minmax(0,1fr));}
  .stg-frame-box{height:clamp(340px,50vh,520px);}
  .stg-frame-box.actual{height:clamp(400px,62vh,640px);}
}
@media (max-width:767px){
  .stg-side{display:flex;columns:auto;}
  .stg-side>.stg-sec{margin-bottom:0;}
  .stg-titles{grid-template-columns:minmax(0,1fr);}
  .stg-bar{gap:6px;padding:8px;}
  .stg-zoom{margin-left:0;}
}
</style>';

    echo '<div class="panel"><div class="ptop"><h2>可视化装修中心 <span class="num">改一个值，左边立刻变</span></h2></div>';
    echo '<div class="stg-warn">改动自动保存，左边预览即真实效果。</div>';


    // 主题包一键换装：独立表单（不能嵌进下面的装修表单），应用前可预览、可撤销
    $curPack = (string)($s['theme_pack'] ?? '');
    $packs = studio_theme_packs();
    echo '<div class="stg-sec" style="margin-bottom:14px">'
        . '<button type="button" class="stg-pack-toggle" id="packToggle" aria-expanded="false" aria-controls="packBody"><h3>主题包一键换装</h3><span class="stg-pack-arrow" id="packArrow">展开 ▾</span></button>'
        . '<div class="stg-pack-body" id="packBody" hidden>'
        . '<p class="stg-pack-note">预览不保存；应用后可撤销，背景图不受影响。</p>';
    $packPrev = $s['theme_pack_prev'] ?? null;
    $packLast = $s['theme_pack_last'] ?? null;
    if (is_array($packPrev) || is_array($packLast)) {
        echo '<div style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:10px">';
        // 上一套与最初是同一份（只应用过一次）时只显示回最初，避免两个按钮做同一件事
        if (is_array($packLast) && $packLast !== $packPrev) {
            echo '<form method="post" data-clear-look="1" data-confirm="确认撤销回上一套外观？本机外观偏好将同时清除。" data-confirm-ok="撤销回上一套">'
                . '<input type="hidden" name="do" value="undo_theme_pack_last"><input type="hidden" name="p" value="studio">'
                . '<button class="mini">↩ 撤销回上一套外观</button></form>';
        }
        if (is_array($packPrev)) {
            echo '<form method="post" data-clear-look="1" data-confirm="确认恢复到最初外观？外观快照与本机偏好将同时清除。" data-confirm-ok="撤销到最初">'
                . '<input type="hidden" name="do" value="undo_theme_pack"><input type="hidden" name="p" value="studio">'
                . '<button class="mini">↩ 撤销到最初外观</button></form>';
        }
        echo '</div>';
    }
    echo '<div class="stg-packs">';
    $themeLabels = ['light' => '始终浅色', 'dark' => '始终深色', 'system' => '跟随系统'];
    foreach ($packs as $key => $pack) {
        $swatch = $pack['theme_color'] !== '' ? $pack['theme_color'] : '#ffffff';
        $confirm = '应用主题包「' . $pack['name'] . '」？将一次更换配色、圆角、默认主题与特效，并保存当前外观以便撤销。本机外观偏好将清除，背景图不受影响。';
        echo '<div class="stg-pack' . ($curPack === $key ? ' on' : '') . '">'
            . '<h4><i style="background:' . e($swatch) . '"></i>' . e($pack['name'])
            . ($curPack === $key ? '<em>当前使用</em>' : '') . '</h4>'
            . '<p>' . e($pack['desc']) . '</p>'
            . '<p class="pk-meta">主色 ' . e($pack['theme_color'] !== '' ? $pack['theme_color'] : '默认黑白灰')
            . ' · 圆角 ' . e($pack['ui_radius']) . 'px · ' . e($themeLabels[$pack['ui_default_theme']] ?? '')
            . '<br>特效：' . e($pack['fx_label'])
            . '<br>' . e($pack['bg_tip']) . '</p>'
            . '<div class="pk-btns">'
            . '<button type="button" class="mini stg-pack-preview" data-pack-name="' . e($pack['name'])
            . '" data-color="' . e($pack['theme_color']) . '" data-radius="' . e($pack['ui_radius'])
            . '" data-theme="' . e($pack['ui_default_theme']) . '" data-density="' . e($pack['ui_density'])
            . '" data-bg-blur="' . e($pack['bg_blur']) . '" data-bg-opacity="' . e($pack['bg_opacity'])
            . '">预览效果</button>'
            . '<form method="post" data-clear-look="1" data-confirm="' . e($confirm) . '" data-confirm-ok="应用主题包" style="flex:1;display:flex">'
            . '<input type="hidden" name="do" value="apply_theme_pack"><input type="hidden" name="p" value="studio">'
            . '<input type="hidden" name="pack" value="' . e($key) . '">'
            . '<button class="mini primary" style="flex:1;min-height:38px">应用</button></form>'
            . '</div></div>';
    }
    echo '</div><p class="stg-tip" id="packPreviewNote"></p></div></div>';

    echo '<form method="post" id="studioForm" autocomplete="off"><input type="hidden" name="do" value="save_studio"><input type="hidden" name="p" value="studio">';
    echo '<div class="stg-wrap">';

    // 预览
    echo '<div class="stg-preview"><div class="stg-bar">'
        . '<button type="button" class="stg-dev on" data-dev="desk">桌面</button>'
        . '<button type="button" class="stg-dev" data-dev="mobile">手机</button>'
        . '<span class="stg-zoom"><button type="button" data-zoom="fit" class="on">适应</button><button type="button" data-zoom="actual">100%</button></span>'
        . '<span class="sp"></span>'
        . '<a class="stg-open" href="../index.php?preview=1" target="_blank" rel="noopener">新窗口打开 ↗</a>'
        . '</div><div class="stg-frame-box" id="stgBox"><iframe id="studioFrame" data-src="../index.php?preview=1" title="站点预览"></iframe></div></div>';

    // 面板
    echo '<div class="stg-side">';

    echo '<div class="stg-sec"><h3>配色与背景</h3>'
        . '<div class="stg-row"><span>整站主色</span><div class="stg-color-control"><input type="color" name="theme_color" id="fColor" data-instant="studio:theme_color" value="' . e(($s['theme_color'] ?: '#111827')) . '"' . ($useDefaultColor ? ' disabled' : '') . '><label class="stg-default-color"><input type="checkbox" name="theme_color_default" value="1" id="fColorDefault" data-instant="studio:theme_color"' . ($useDefaultColor ? ' checked' : '') . '> 默认配色</label></div></div>'
        . '<div class="stg-row"><span>背景图链接</span><input type="text" name="bg_image" id="fBg" data-instant="studio:bg_image" placeholder="留空不显示" value="' . e((string)$s['bg_image']) . '"></div>'
        . '<div class="stg-row' . ($hasBg ? '' : ' off') . '" id="rowBgBlur"><span>背景模糊</span><span class="stg-range"><input type="range" name="bg_blur" id="fBgBlur" data-instant="studio:bg_blur" min="0" max="20" step="1" value="' . $bgBlur . '"' . ($hasBg ? '' : ' disabled') . ' aria-label="背景模糊"><b id="vBgBlur">' . $bgBlur . 'px</b></span></div>'
        . '<div class="stg-row' . ($hasBg ? '' : ' off') . '" id="rowBgOpacity"><span>面板实底</span><span class="stg-range"><input type="range" name="bg_opacity" id="fBgOpacity" data-instant="studio:bg_opacity" min="0" max="90" step="1" value="' . $bgOpacity . '"' . ($hasBg ? '' : ' disabled') . ' aria-label="面板实底程度"><b id="vBgOpacity">' . $bgOpacity . '%</b></span></div>'
        . '<div class="stg-row' . ($hasBg ? '' : ' off') . '" id="rowBgAuto"><span>自动更换背景</span><label class="stg-chip"><input type="checkbox" name="bg_auto" value="1" id="fBgAuto" data-instant="studio:bg_auto"' . ($bgAuto ? ' checked' : '') . ($hasBg ? '' : ' disabled') . '>开启</label></div>'
        . '<div class="stg-row' . ($hasBg && $bgAuto ? '' : ' off') . '" id="rowBgAutoInterval"><span>更换间隔（秒）</span><input type="number" name="bg_auto_interval" id="fBgAutoInterval" data-instant="studio:bg_auto_interval" min="10" max="600" step="1" value="' . $bgAutoInterval . '"' . ($hasBg && $bgAuto ? '' : ' disabled') . ' aria-label="更换间隔（秒）"></div>'
        . '<div class="stg-row stg-reset-row"><span></span><button type="button" class="stg-reset-btn" data-reset="color">恢复默认</button></div>'
        . '<p class="stg-tip">开启后，前台按间隔自动更换背景图，无需刷新，适用于随机图链接。关闭后，刷新页面时更换。</p>'
        . '<p class="stg-tip" id="bgTip">' . ($hasBg ? '数值越低，面板越透明（建议最低 35%，不影响观看）。' : '先填背景图链接，才能调模糊和实底。') . '</p>'
        . '</div>';

    $festivalOn = (string)($s['festival_theme'] ?? '1') !== '0';
    echo '<div class="stg-sec"><h3>节日主题</h3>'
        . '<div class="stg-row"><span>节日自动装饰</span><label class="stg-chip"><input type="checkbox" name="festival_theme" value="1" id="fFestival" data-instant="studio:festival_theme"' . ($festivalOn ? ' checked' : '') . '>开启</label></div>'
        . '<div class="stg-row"><span>预览节日</span><select id="fFestivalPreview">'
        . '<option value="">按今天日期</option><option value="spring">春节</option><option value="midautumn">中秋</option>'
        . '<option value="national">国庆</option><option value="christmas">圣诞</option><option value="newyear">元旦</option>'
        . '</select></div>'
        . '<p class="stg-tip">节日期间自动换配色和祝福语，节后恢复。</p>'
        . '<div class="stg-row stg-reset-row"><span></span><button type="button" class="stg-reset-btn" data-reset="festival">恢复默认</button></div>'
        . '</div>';

    // 地图距离：站长位置 + 高德 Key（留空用免费地图）；开关即时保存，文字填完点「保存装修」
    $mapOn = (string)($s['map_enabled'] ?? '0') === '1';
    echo '<div class="stg-sec"><h3>地图</h3>'
        . '<div class="stg-row"><span>显示距离入口</span><label class="stg-chip"><input type="checkbox" name="map_enabled" value="1" id="fMapEnabled" data-instant="studio:map_enabled"' . ($mapOn ? ' checked' : '') . '>开启</label></div>'
        . '<div class="stg-row"><span>位置名称</span><input type="text" name="map_name" id="fMapName" data-instant="studio:map_name" maxlength="40" placeholder="如：广州" value="' . e((string)($s['map_name'] ?? '')) . '" style="flex:1;width:auto;min-width:0" aria-label="位置名称"></div>'
        . '<div class="stg-row"><span>纬度</span><input type="text" name="map_lat" id="fMapLat" data-instant="studio:map_lat" inputmode="decimal" placeholder="如：23.129110" value="' . e((string)($s['map_lat'] ?? '')) . '" aria-label="纬度"></div>'
        . '<div class="stg-row"><span>经度</span><input type="text" name="map_lng" id="fMapLng" data-instant="studio:map_lng" inputmode="decimal" placeholder="如：113.264385" value="' . e((string)($s['map_lng'] ?? '')) . '" aria-label="经度"></div>'
        . '<div class="map-pick-btns"><button type="button" class="mini" id="mapLocateBtn">获取当前位置</button><button type="button" class="mini" id="mapPickBtn">地图选点</button></div>'
        . '<p class="stg-tip" id="mapPickStatus" role="status"></p>'
        . '<div id="mapPickModal" hidden role="dialog" aria-modal="true" aria-label="地图选点"><div class="map-pick-box">'
        . '<div class="map-pick-head"><b>地图选点</b><div class="map-search" id="mapSearchWrap"><div class="map-search-row"><input type="search" id="mapSearchInput" placeholder="输入地名搜索，如：北流市" aria-label="搜索地点" autocomplete="off"><button type="button" class="mini" id="mapSearchBtn">搜索</button></div><div class="map-search-results" id="mapSearchResults" role="listbox" hidden></div></div><button type="button" class="map-pick-close" id="mapPickClose" aria-label="关闭">✕</button></div>'
        . '<div id="mapPicker"></div>'
        . '<div class="map-pick-foot"><p class="stg-tip" id="mapPickStatusIn" role="status">点击地图或拖动标记选择位置。</p><button type="button" class="map-pick-done" id="mapPickDone">选好了</button></div>'
        . '</div></div>'
        . '<div class="stg-row"><span>高德地图 Key</span><input type="password" name="map_amap_key" id="fMapKey" data-instant="studio:map_amap_key" placeholder="留空用免费地图" value="' . e((string)($s['map_amap_key'] ?? '')) . '" style="flex:1;width:auto;min-width:0" aria-label="高德地图 Key" autocomplete="off"></div>'
        . '<div class="stg-row"><span>高德安全密钥</span><input type="password" name="map_amap_security" id="fMapSecurity" data-instant="studio:map_amap_security" placeholder="与 Key 一同申请" value="' . e((string)($s['map_amap_security'] ?? '')) . '" style="flex:1;width:auto;min-width:0" aria-label="高德安全密钥" autocomplete="off"><button type="button" class="mini" data-show-secret="fMapKey,fMapSecurity">显示</button></div>'
        . '<p class="stg-tip">开启后侧栏显示距离入口，访客同意定位才记录位置；Key 在<a href="https://lbs.amap.com/" target="_blank" rel="noopener">高德开放平台</a>申请，留空用免费地图。</p>'
        . '<script src="' . asset_url('admin/map-picker.js', '../') . '" defer></script>'
        . '<div class="stg-row stg-reset-row"><span></span><button type="button" class="stg-reset-btn" data-reset="map">恢复默认</button></div>'
        . '</div>';

    echo '<div class="stg-sec"><h3>排版</h3>'
        . '<div class="stg-row"><span>卡片圆角</span><span class="stg-seg">';
    foreach (['0' => '直角', '8' => '小', '14' => '中', '20' => '标准', '26' => '大'] as $v => $lab) {
        echo '<label><input type="radio" name="ui_radius" data-instant="studio:ui_radius" value="' . $v . '"' . ((string)$s['ui_radius'] === (string)$v ? ' checked' : '') . '><span>' . $lab . '</span></label>';
    }
    echo '</span></div>'
        . '<div class="stg-row"><span>内容密度</span><span class="stg-seg">'
        . '<label><input type="radio" name="ui_density" data-instant="studio:ui_density" value="cozy"' . ($s['ui_density'] === 'cozy' ? ' checked' : '') . '><span>宽松</span></label>'
        . '<label><input type="radio" name="ui_density" data-instant="studio:ui_density" value="compact"' . ($s['ui_density'] === 'compact' ? ' checked' : '') . '><span>紧凑</span></label>'
        . '</span></div>'
        . '<div class="stg-row"><span>正文字号</span><select name="ui_font_scale" id="fFs" data-instant="studio:ui_font_scale">';
    foreach (['90' => '小 90%', '100' => '标准 100%', '110' => '大 110%', '120' => '特大 120%'] as $v => $lab) {
        echo '<option value="' . $v . '"' . ((string)$s['ui_font_scale'] === (string)$v ? ' selected' : '') . '>' . $lab . '</option>';
    }
    echo '</select></div>'
        . '<div class="stg-row"><span>默认主题</span><select name="ui_default_theme" id="fTheme" data-instant="studio:ui_default_theme">';
    foreach (['system' => '跟随系统', 'light' => '始终浅色', 'dark' => '始终深色'] as $v => $lab) {
        echo '<option value="' . $v . '"' . ((string)$s['ui_default_theme'] === $v ? ' selected' : '') . '>' . $lab . '</option>';
    }
    echo '</select></div>'
        . '<div class="stg-row stg-reset-row"><span></span><button type="button" class="stg-reset-btn" data-reset="layout">恢复默认</button></div>'
        . '</div>';

    // 动画区：入场/退场/速度/板块切换/弹窗/过渡/加载/滚动显现/按钮反馈/图片淡入统一管理。
    // 访客可在前台外观面板自选覆盖（跟随站长为默认）。改动即时同步到左侧预览。
    $animSel = function (string $name, array $opts) use ($s): string {
        $h = '<select name="' . $name . '" data-anim="' . $name . '" data-instant="studio:' . $name . '">';
        foreach ($opts as $v => $lab) {
            $h .= '<option value="' . $v . '"' . ((string)($s[$name] ?? '') === $v ? ' selected' : '') . '>' . $lab . '</option>';
        }
        return $h . '</select>';
    };
    $enterOpts = ['rise' => '淡入上浮', 'fade' => '淡入', 'zoom' => '缩放', 'slide' => '滑入', 'none' => '无动画'];
    echo '<div class="stg-sec"><h3>动画</h3>'
        . '<div class="stg-row"><span>页面动效</span><span class="stg-seg">'
        . '<label><input type="radio" name="ui_motion" data-instant="studio:ui_motion" value="on"' . ($s['ui_motion'] === 'on' ? ' checked' : '') . '><span>开启</span></label>'
        . '<label><input type="radio" name="ui_motion" data-instant="studio:ui_motion" value="off"' . ($s['ui_motion'] === 'off' ? ' checked' : '') . '><span>减少</span></label>'
        . '</span></div>'
        . '<div class="stg-row"><span>入场效果</span>' . $animSel('anim_enter', $enterOpts) . '</div>'
        . '<div class="stg-row"><span>退场效果</span>' . $animSel('anim_exit', ['drop' => '下沉', 'fade' => '淡出', 'zoom' => '缩放', 'slide' => '滑入', 'none' => '无动画']) . '</div>'
        . '<div class="stg-row"><span>动画速度</span>' . $animSel('anim_speed', ['slow' => '慢', 'normal' => '标准', 'fast' => '快']) . '</div>'
        . '<div class="stg-row"><span>板块切换</span>' . $animSel('anim_section', $enterOpts) . '</div>'
        . '<div class="stg-row"><span>弹窗动画</span>' . $animSel('anim_modal', $enterOpts) . '</div>'
        . '<div class="stg-row"><span>明暗切换</span>' . $animSel('anim_theme', ['fade' => '淡入', 'none' => '无动画']) . '</div>'
        . '<div class="stg-row"><span>背景切换</span>' . $animSel('anim_bg', ['fade' => '淡入', 'none' => '无动画']) . '</div>'
        . '<div class="stg-row"><span>加载动画</span>' . $animSel('anim_loader', ['breathe' => '呼吸头像', 'bar' => '进度条', 'skeleton' => '骨架屏', 'spinner' => '转圈', 'none' => '无动画']) . '</div>'
        . '<div class="stg-row"><span>滚动显现</span>' . $animSel('anim_reveal', ['on' => '开启', 'off' => '关闭']) . '</div>'
        . '<div class="stg-row"><span>按钮反馈</span>' . $animSel('anim_press', ['scale' => '缩放', 'opacity' => '透明度', 'none' => '无动画']) . '</div>'
        . '<div class="stg-row"><span>图片淡入</span>' . $animSel('anim_imgfade', ['on' => '开启', 'off' => '关闭']) . '</div>'
        . '<p class="stg-tip">切换自动保存；访客可在前台自选或关闭。</p>'
        . '<div class="stg-row stg-reset-row"><span></span><button type="button" class="stg-reset-btn" data-reset="anim">恢复默认</button></div>'
        . '</div>';

    echo '<div class="stg-sec stg-sec-wide"><h3>板块显隐 <span style="font-weight:400">（勾选 = 前台隐藏，不勾选 = 显示）</span></h3><div class="stg-chips">';
    foreach (studio_sections() as $key => $label) {
        $isHidden = in_array($key, $hide, true);
        echo '<label class="stg-chip"><input type="checkbox" name="hide_' . $key . '" value="1"' . ($isHidden ? ' checked' : '') . ' data-hide="' . $key . '" data-instant="studio:hide_' . $key . '">' . e($label) . '</label>';
    }
    $autoHideEmpty = (string)($s['auto_hide_empty'] ?? '1') !== '0';
    echo '</div><p class="stg-tip">勾选后该板块不在前台显示，取消勾选即恢复。</p>'
        . '<label class="stg-chip" style="margin-top:8px"><input type="checkbox" name="auto_hide_empty" value="1" data-instant="studio:auto_hide_empty"' . ($autoHideEmpty ? ' checked' : '') . '>空板块自动隐藏（有内容后自动显示；友链与版权除外）</label>'
        . '<div class="stg-row stg-reset-row"><span></span><button type="button" class="stg-reset-btn" data-reset="sections">恢复默认</button></div></div>';

    echo '<div class="stg-sec stg-sec-wide"><h3>侧栏显示项</h3><div class="stg-chips">';
    foreach (['online' => '在线统计', 'socials' => '社交图标', 'icp' => '备案信息'] as $key => $label) {
        $on = in_array($key, $side, true);
        echo '<label class="stg-chip"><input type="checkbox" name="side_' . $key . '" value="1"' . ($on ? ' checked' : '') . ' data-instant="studio:side_' . $key . '">' . e($label) . '</label>';
    }
    echo '</div><div class="stg-row stg-reset-row"><span></span><button type="button" class="stg-reset-btn" data-reset="sidebar">恢复默认</button></div></div>';

    echo '<div class="stg-sec stg-sec-wide"><h3>板块标题 <span style="font-weight:400">（左中文 · 右英文，英文留空自动）</span></h3><div class="stg-titles">';
    foreach (studio_sections() as $key => $label) {
        echo '<div class="stg-title-item"><label>' . e($label) . '</label><div class="stg-title-inputs">'
            . '<input type="text" name="t_' . $key . '" data-instant="studio:title_' . $key . '" value="' . e((string)($titles[$key] ?? '')) . '" placeholder="' . e($label) . '" maxlength="12" aria-label="' . e($label) . '中文标题">'
            . '<input type="text" name="e_' . $key . '" data-instant="studio:etitle_' . $key . '" value="' . e((string)($entitles[$key] ?? '')) . '" placeholder="英文默认自动" maxlength="16" aria-label="' . e($label) . '英文标题">'
            . '</div></div>';
    }
    echo '</div><div class="stg-row stg-reset-row"><span></span><button type="button" class="stg-reset-btn" data-reset="titles">恢复默认</button></div></div>';

    echo '<div class="stg-sec stg-sec-wide"><div class="stg-fbtns"><button class="btn" type="submit">保存装修</button></div>'
        . '<p class="stg-tip">每个调节区都有「恢复默认」按钮，点击后会先弹窗列明将改动的内容，确认后才恢复并自动保存。</p></div>';

    echo '</div></div></form>';

    // 预览联动脚本
    echo <<<'HTML'
<script>
(function(){
  /* 主题包应用/撤销（data-clear-look 表单）真正提交时，清掉这台浏览器里会盖住
     主题包的本地偏好：主色 dsjie_accent（theme-init.js 套用）、明暗 dsjie_theme、
     背景模糊/面板实底 dsjie_bg_blur/dsjie_bg_panel（appearance.js 套用）、特效
     dsjie_fx（effects.js 套用）；字号/字重/行距主题包不管，不清。清完前台与预览
     iframe 刷新后就按站点（主题包）默认值显示。只清站长这台，访客偏好不动。
     绑冒泡阶段：确认弹窗在捕获阶段拦下未确认的提交并 stopPropagation，
     点「取消」不会走到这里，确认后的第二次提交才清。 */
  document.addEventListener('submit',function(e){
    var f=e.target;
    if(!f||f.tagName!=='FORM'||!f.hasAttribute('data-clear-look')) return;
    try{
      ['dsjie_accent','dsjie_theme','dsjie_bg_blur','dsjie_bg_panel','dsjie_fx']
        .forEach(function(k){ localStorage.removeItem(k); });
    }catch(err){}
  });
  var frame=document.getElementById('studioFrame');
  var form=document.getElementById('studioForm');
  var box=document.getElementById('stgBox');
  if(!frame||!form||!box) return;

  function doc(){ try{ return frame.contentDocument||frame.contentWindow.document; }catch(e){ return null; } }
  function live(){
    var d=doc(); if(!d) return;
    var r=d.documentElement;
    var radius=(form.querySelector('input[name=ui_radius]:checked')||{}).value||'20';
    r.style.setProperty('--ui-radius', radius+'px');
    r.setAttribute('data-density',(form.querySelector('input[name=ui_density]:checked')||{}).value||'cozy');
    r.setAttribute('data-motion',(form.querySelector('input[name=ui_motion]:checked')||{}).value==='off'?'off':'on');
    /* 动画区即时预览：下拉值写到预览页 <html data-anim-*>，与保存后一致 */
    form.querySelectorAll('[data-anim]').forEach(function(sel){
      r.setAttribute('data-'+sel.getAttribute('data-anim').replace(/_/g,'-'), sel.value);
    });
    var fs=(document.getElementById('fFs')||{}).value||'100';
    r.style.setProperty('--fz', String(parseInt(fs,10)/100));
    var colorInput=document.getElementById('fColor');
    var defaultColor=document.getElementById('fColorDefault');
    var useDefault=!!(defaultColor&&defaultColor.checked);
    if(colorInput) colorInput.disabled=useDefault;
    ['themeColorCss','accentCss'].forEach(function(id){
      var style=d.getElementById(id);
      if(style) style.disabled=useDefault;
    });
    var color=useDefault?'':((colorInput||{}).value||'');
    var applyAccent=frame.contentWindow&&frame.contentWindow.__dsjieApplyAccent;
    if(typeof applyAccent==='function') applyAccent(color);
    var applyFestival=frame.contentWindow&&frame.contentWindow.__dsjieFestival;
    if(typeof applyFestival==='function'){
      var fOn=document.getElementById('fFestival');
      var fPrev=document.getElementById('fFestivalPreview');
      applyFestival(!!(fOn&&fOn.checked), fPrev?fPrev.value:'');
    }
    var bg=(document.getElementById('fBg')||{}).value||'';
    // 背景模糊/面板实底滑杆：没填背景图禁用，填了启用；数值气泡同步
    var blurIn=document.getElementById('fBgBlur'), opIn=document.getElementById('fBgOpacity');
    var hasBg=bg.trim()!=='';
    [blurIn,opIn].forEach(function(inp){ if(inp) inp.disabled=!hasBg; });
    ['rowBgBlur','rowBgOpacity'].forEach(function(id){
      var row=document.getElementById(id); if(row) row.classList.toggle('off',!hasBg);
    });
    var autoIn=document.getElementById('fBgAuto'), intIn=document.getElementById('fBgAutoInterval');
    if(autoIn) autoIn.disabled=!hasBg;
    var intOn=hasBg&&!!(autoIn&&autoIn.checked);
    if(intIn) intIn.disabled=!intOn;
    var rowAuto=document.getElementById('rowBgAuto'); if(rowAuto) rowAuto.classList.toggle('off',!hasBg);
    var rowInt=document.getElementById('rowBgAutoInterval'); if(rowInt) rowInt.classList.toggle('off',!intOn);
    var blurV=blurIn?parseInt(blurIn.value,10)||0:4;
    var opRaw=opIn?parseInt(opIn.value,10):NaN; var opV=isNaN(opRaw)?40:Math.max(0,Math.min(90,opRaw));
    var vb=document.getElementById('vBgBlur'); if(vb) vb.textContent=blurV+'px';
    var vo=document.getElementById('vBgOpacity'); if(vo) vo.textContent=opV+'%';
    // 预览 iframe 里设变量（已保存背景图时 setup.php 的规则直接吃变量）
    r.style.setProperty('--bg-blur', blurV+'px');
    r.style.setProperty('--bg-panel', opV+'%');
    var b=d.body;
    if(b){
      var ex=d.getElementById('stgLiveBg');
      if(!ex){ ex=d.createElement('style'); ex.id='stgLiveBg'; d.head.appendChild(ex); }
      if(!hasBg){ ex.textContent=''; }
      else if(d.getElementById('siteBgCss')){
        // 已有保存的背景规则，只换图（变量已在上面设置）
        ex.textContent='body::before{background-image:url("'+bg.replace(/"/g,'')+'")!important;}';
      } else {
        // 还没保存过背景图：整套规则临时注入，预览与保存后一致（手机规则在后）
        ex.textContent=':root{--bg-mask:calc(var(--bg-panel)*0.67);--bg-mask-m:calc(var(--bg-panel)*0.71);--bg-panel-strong:calc(var(--bg-panel) + 10%);}'
          +'body::before{content:"";position:fixed;inset:0;background:url("'+bg.replace(/"/g,'')+'") center/cover no-repeat;z-index:-2;}'
          +'body::after{content:"";position:fixed;inset:0;z-index:-1;pointer-events:none;background:color-mix(in srgb,var(--bg) var(--bg-mask),transparent);}'
          +'.window{background:color-mix(in srgb,var(--card) var(--bg-panel),transparent);backdrop-filter:blur(var(--bg-blur));-webkit-backdrop-filter:blur(var(--bg-blur));}'
          +'.msgbox{background:color-mix(in srgb,var(--tint) var(--bg-panel-strong),transparent);backdrop-filter:blur(var(--bg-blur));-webkit-backdrop-filter:blur(var(--bg-blur));}'
          +'@media(max-width:767px){body::after{background:color-mix(in srgb,var(--bg) var(--bg-mask-m),transparent);}'
          +'.window{background:transparent;backdrop-filter:none;-webkit-backdrop-filter:none;box-shadow:none;}'
          +'.stage,.winbody{background:transparent;}'
          +'.side,.panel{background:transparent;backdrop-filter:none;-webkit-backdrop-filter:none;}'
          +'.winbar{background:color-mix(in srgb,var(--bg) var(--bg-panel-strong),transparent);backdrop-filter:blur(var(--bg-blur));-webkit-backdrop-filter:blur(var(--bg-blur));}}';
      }
    }
    // 板块显隐
    var hide=[];
    form.querySelectorAll('[data-hide]').forEach(function(cb){ if(cb.checked) hide.push(cb.getAttribute('data-hide')); });
    var navs=d.querySelectorAll('.navbtn,.mitem');
    var sects=(frame.contentWindow&&frame.contentWindow.__SECTIONS)||[];
    navs.forEach(function(n){
      var i=parseInt(n.getAttribute('data-i'),10);
      if(isNaN(i)) return;
      var id=sects[i]&&sects[i].id;
      n.style.display=(id && hide.indexOf(id)>=0)?'none':'';
    });
  }

  function syncSeg(){
    form.querySelectorAll('.stg-seg label').forEach(function(lb){
      var inp=lb.querySelector('input');
      lb.classList.toggle('on', !!(inp&&inp.checked));
    });
  }
  function ensureSrc(){
    var sect=frame.closest('.asect');
    if(!sect || !sect.classList.contains('on')) return;
    if(!frame.getAttribute('src')) frame.setAttribute('src', frame.getAttribute('data-src')||'../index.php?preview=1');
  }
  ensureSrc();
  var sectEl=frame.closest('.asect');
  if(sectEl && window.MutationObserver){
    new MutationObserver(ensureSrc).observe(sectEl,{attributes:true,attributeFilter:['class']});
  }
  frame.addEventListener('load',function(){ setTimeout(live,350); setTimeout(live,1200); });
  form.addEventListener('input',function(){ live(); syncSeg(); });
  form.addEventListener('change',function(){ live(); syncSeg(); });
  /* 显示必须按已保存配置：浏览器刷新时可能恢复旧表单状态，盖掉服务器渲染的
     checked/selected（表现为圆角没选中、字号回到 90%）。加载与 pageshow
     时按服务器渲染的属性强制同步一次。 */
  function syncFromServer(){
    form.querySelectorAll('input[type="radio"][checked]').forEach(function(el){ el.checked=true; });
    form.querySelectorAll('select').forEach(function(sel){
      var o=sel.querySelector('option[selected]');
      if(o) sel.value=o.value;
    });
    syncSeg(); live();
  }
  syncFromServer();
  window.addEventListener('pageshow',syncFromServer);

  /* 主题包一键换装：默认收起，点击标题展开/收起 */
  var packToggle=document.getElementById('packToggle');
  if(packToggle) packToggle.addEventListener('click',function(){
    var body=document.getElementById('packBody');
    var arrow=document.getElementById('packArrow');
    var open=body.hidden;
    body.hidden=!open;
    packToggle.setAttribute('aria-expanded',open?'true':'false');
    if(arrow) arrow.textContent=open?'收起 ▴':'展开 ▾';
  });

  /* 各调节区「恢复默认」：先二次确认并列明将改动什么，确认后逐项设回默认值，
     派发 change 走即时保存自动存下；取消则什么都不改。 */
  function resetFire(el){
    if(!el) return;
    el.dispatchEvent(new Event('input',{bubbles:true}));
    el.dispatchEvent(new Event('change',{bubbles:true}));
  }
  function resetSet(id,val){ var el=document.getElementById(id); if(el){ el.value=val; resetFire(el); } }
  function resetCheck(id,on){ var el=document.getElementById(id); if(el){ el.checked=!!on; resetFire(el); } }
  function resetRadio(name,val){
    form.querySelectorAll('input[name="'+name+'"]').forEach(function(el){
      if(el.value===val){ el.checked=true; resetFire(el); }
    });
  }
  function resetSelect(name,val){
    var el=form.querySelector('select[name="'+name+'"]');
    if(el){ el.value=val; resetFire(el); }
  }
  function resetClearLocal(keys){
    try{ keys.forEach(function(k){ localStorage.removeItem(k); }); }catch(err){}
  }
  var RESETS={
    color:{
      title:'恢复「配色与背景」默认？',
      msg:'将改动以下内容并自动保存：\n· 整站主色 → 默认配色\n· 背景图链接 → 清空（前台不再显示背景图）\n· 背景模糊 → 0px\n· 面板实底 → 40%\n· 自动更换背景 → 关闭\n· 更换间隔 → 30 秒\n本机浏览器保存的主色/模糊/实底偏好也会清除。其他设置不受影响。',
      apply:function(){
        resetSet('fBgAutoInterval','30');
        resetCheck('fBgAuto',false);
        resetSet('fBgBlur','0');
        resetSet('fBgOpacity','40');
        resetCheck('fColorDefault',true);
        resetSet('fBg','');
        resetClearLocal(['dsjie_accent','dsjie_bg_blur','dsjie_bg_panel']);
      }
    },
    festival:{
      title:'恢复「节日主题」默认？',
      msg:'将改动以下内容并自动保存：\n· 节日自动装饰 → 开启\n· 预览节日 → 按今天日期（仅预览区）\n其他设置不受影响。',
      apply:function(){
        resetCheck('fFestival',true);
        resetSet('fFestivalPreview','');
      }
    },
    map:{
      title:'恢复「地图」默认？',
      msg:'将改动以下内容并自动保存：\n· 显示距离入口 → 关闭\n· 位置名称 → 清空\n· 纬度、经度 → 清空\n· 高德地图 Key、安全密钥 → 清空\n清空后前台不再显示距离入口；之后想再用，需要重新填写位置并保存。其他设置不受影响。',
      apply:function(){
        resetCheck('fMapEnabled',false);
        resetSet('fMapName','');
        resetSet('fMapLat','');
        resetSet('fMapLng','');
        resetSet('fMapKey','');
        resetSet('fMapSecurity','');
      }
    },
    layout:{
      title:'恢复「排版」默认？',
      msg:'将改动以下内容并自动保存：\n· 卡片圆角 → 标准（20px）\n· 内容密度 → 宽松\n· 正文字号 → 标准 100%\n· 默认主题 → 跟随系统\n其他设置不受影响。',
      apply:function(){
        resetRadio('ui_radius','20');
        resetRadio('ui_density','cozy');
        resetSelect('ui_font_scale','100');
        resetSelect('ui_default_theme','system');
      }
    },
    anim:{
      title:'恢复「动画」默认？',
      msg:'将改动以下内容并自动保存：\n· 页面动效 → 开启\n· 入场效果 → 淡入上浮\n· 退场效果 → 下沉\n· 动画速度 → 慢\n· 板块切换 → 淡入上浮\n· 弹窗动画 → 淡入上浮\n· 明暗切换 → 淡入\n· 背景切换 → 淡入\n· 加载动画 → 呼吸头像\n· 滚动显现 → 开启\n· 按钮反馈 → 缩放\n· 图片淡入 → 开启\n其他设置不受影响。',
      apply:function(){
        resetRadio('ui_motion','on');
        resetSelect('anim_enter','rise');
        resetSelect('anim_exit','drop');
        resetSelect('anim_speed','slow');
        resetSelect('anim_section','rise');
        resetSelect('anim_modal','rise');
        resetSelect('anim_theme','fade');
        resetSelect('anim_bg','fade');
        resetSelect('anim_loader','breathe');
        resetSelect('anim_reveal','on');
        resetSelect('anim_press','scale');
        resetSelect('anim_imgfade','on');
      }
    },
    sections:{
      title:'恢复「板块显隐」默认？',
      msg:'将改动以下内容并自动保存：\n· 所有板块 → 全部在前台显示（取消隐藏）\n· 空板块自动隐藏 → 开启\n板块里的内容不会被删除。其他设置不受影响。',
      apply:function(){
        form.querySelectorAll('input[data-hide]').forEach(function(el){
          if(el.checked){ el.checked=false; resetFire(el); }
        });
        var auto=form.querySelector('input[name="auto_hide_empty"]');
        if(auto && !auto.checked){ auto.checked=true; resetFire(auto); }
      }
    },
    sidebar:{
      title:'恢复「侧栏显示项」默认？',
      msg:'将改动以下内容并自动保存：\n· 在线统计 → 显示\n· 社交图标 → 显示\n· 备案信息 → 显示\n其他设置不受影响。',
      apply:function(){
        ['online','socials','icp'].forEach(function(k){
          var el=form.querySelector('input[name="side_'+k+'"]');
          if(el && !el.checked){ el.checked=true; resetFire(el); }
        });
      }
    },
    titles:{
      title:'恢复「板块标题」默认？',
      msg:'将改动以下内容并自动保存：\n· 所有板块的中文标题 → 清空，恢复默认名称\n· 所有板块的英文标题 → 清空，恢复自动英文\n板块里的内容不会被删除。其他设置不受影响。',
      apply:function(){
        form.querySelectorAll('.stg-titles input[type="text"]').forEach(function(el){
          if(el.value!==''){ el.value=''; resetFire(el); }
        });
      }
    }
  };
  document.querySelectorAll('[data-show-secret]').forEach(function(b){
    b.addEventListener('click',function(){
      var show=b.textContent==='显示';
      b.getAttribute('data-show-secret').split(',').forEach(function(id){
        var el=document.getElementById(id); if(el) el.type=show?'text':'password';
      });
      b.textContent=show?'隐藏':'显示';
    });
  });
  document.querySelectorAll('[data-reset]').forEach(function(btn){
    btn.addEventListener('click',function(){
      var def=RESETS[btn.getAttribute('data-reset')];
      if(!def) return;
      var ask=window.adminConfirm
        ? window.adminConfirm(def.msg,{title:def.title,okText:'确定恢复'})
        : Promise.resolve(window.confirm(def.title+'\n'+def.msg));
      ask.then(function(ok){
        if(!ok) return;
        def.apply();
        live(); syncSeg();
      });
    });
  });

  document.querySelectorAll('.stg-dev').forEach(function(b){
    b.addEventListener('click',function(){
      document.querySelectorAll('.stg-dev').forEach(function(x){x.classList.remove('on');});
      b.classList.add('on');
      box.classList.toggle('mobile', b.getAttribute('data-dev')==='mobile');
      fit();
    });
  });

  /* 2.8.5：修「进装修中心预览只有一小撮」
     根因：模块被 display:none 隐藏时 box.clientWidth = 0，减 20 之后是负数，
     scale 算成 -0.029 —— 预览被缩成 30px 还上下颠倒。切一次手机再切回来，
     此时模块可见，重算才正常。现在：不可见时不计算、等可见再算，另有 ResizeObserver 兜底。 */
  var zoomActual = false, tries = 0;
  function fit(){
    var isMobile = box.classList.contains('mobile');
    var w = isMobile ? 390 : 1040, h = isMobile ? 780 : 700;
    frame.style.width = w + 'px';
    frame.style.height = h + 'px';

    if (!box.offsetParent && box.getClientRects().length === 0) return retry();
    var bw = box.clientWidth - 16;   // 减去左右 padding 8+8
    if (bw < 40) return retry();     // 还没布局好，别算出负数

    if (zoomActual) {
      box.classList.add('actual');
      frame.style.transform = 'none';
      box.style.height = '';         // 100% 模式用 CSS 的固定高度，内部滚动
      return;
    }
    box.classList.remove('actual');
    /* 按宽度缩放（预览尽量大），只给手机预览封一个高度上限免得太长；
       盒子高度跟着缩放后的画面走，不再固定高度留大片灰空白 */
    var scale = Math.min(1, bw / w, (isMobile ? 660 : 760) / h);
    if (!isFinite(scale) || scale < 0.15) return retry();
    frame.style.transform = 'scale(' + scale.toFixed(3) + ')';
    var bh = Math.ceil(h * scale) + 16;   // 上下 padding 8+8
    if (Math.abs(box.clientHeight - bh) > 1) box.style.height = bh + 'px';
  }
  function retry(){
    if (tries++ > 8) return;            // 别无限 rAF 空转
    setTimeout(fit, 120);
  }

  // 模块从隐藏变可见、窗口缩放、侧栏变化，都能触发重算
  if (window.ResizeObserver) {
    try { new ResizeObserver(function(){ tries = 0; fit(); }).observe(box); } catch (e) {}
  }
  var studioSect = frame.closest('.asect');
  if (studioSect && window.MutationObserver) {
    new MutationObserver(function(){
      if (studioSect.classList.contains('on')) { tries = 0; setTimeout(fit, 60); setTimeout(fit, 320); }
    }).observe(studioSect, { attributes: true, attributeFilter: ['class'] });
  }

  document.querySelectorAll('[data-zoom]').forEach(function(b){
    b.addEventListener('click',function(){
      document.querySelectorAll('[data-zoom]').forEach(function(x){x.classList.remove('on');});
      b.classList.add('on');
      zoomActual = b.getAttribute('data-zoom') === 'actual';
      fit();
    });
  });


  /* 主题包预览：与「应用」同一套字段（主色/圆角/明暗/密度/背景模糊/面板实底），
     不动表单、不保存。预览按新访客的样子：先清掉本地外观偏好在预览页留下的
     内联变量（字号/字重/行高/本地主色），简约白这类无主色包还要停用站点
     原主色样式，否则预览仍偏原主色、与应用后对不上。特效默认无法在预览里
     即时切换，应用后刷新前台可见。 */
  document.querySelectorAll('.stg-pack-preview').forEach(function(btn){
    btn.addEventListener('click',function(){
      ensureSrc();
      var d=doc();
      var note=document.getElementById('packPreviewNote');
      if(!d){
        if(note) note.textContent='预览还没加载好，稍等一下再点「预览效果」。';
        return;
      }
      var r=d.documentElement;
      ['--fw','--fws','--fz','--lhs'].forEach(function(v){ r.style.removeProperty(v); });
      r.style.setProperty('--ui-radius',(btn.getAttribute('data-radius')||'20')+'px');
      r.setAttribute('data-density',btn.getAttribute('data-density')||'cozy');
      r.style.setProperty('--bg-blur',(btn.getAttribute('data-bg-blur')||'0')+'px');
      r.style.setProperty('--bg-panel',Math.max(0,Math.min(90,parseInt(btn.getAttribute('data-bg-opacity'),10)||40))+'%');
      var theme=btn.getAttribute('data-theme')||'system';
      if(theme==='system'){
        theme=(window.matchMedia&&window.matchMedia('(prefers-color-scheme: dark)').matches)?'dark':'light';
      }
      r.setAttribute('data-theme',theme);
      var color=btn.getAttribute('data-color')||'';
      var applyAccent=frame.contentWindow&&frame.contentWindow.__dsjieApplyAccent;
      /* 无主色包（简约白）应用后是中性深灰蓝 #111827 派生色板，预览同样按它派生，
         不能只清内联变量——那会露出站点原主色，预览偏色 */
      if(typeof applyAccent==='function') applyAccent(color||'#111827');
      if(note) note.textContent='正在预览「'+(btn.getAttribute('data-pack-name')||'')+'」，尚未保存。确认后点击「应用」。';
      box.scrollIntoView({behavior:'smooth',block:'center'});
    });
  });

  fit(); window.addEventListener('resize',fit);
  setTimeout(fit,300);
  setTimeout(fit,900);
})();
</script>
HTML;

    echo '</div>';
}
