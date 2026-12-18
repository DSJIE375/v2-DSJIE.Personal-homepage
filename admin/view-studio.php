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

/** 装修项默认值 */
function studio_defaults(): array {
    return [
        'ui_radius' => '20',
        'ui_density' => 'cozy',
        'ui_motion' => 'on',
        'ui_default_theme' => 'system',
        'ui_font_scale' => '100',
        'ui_hide' => '',
        'ui_sidebar' => 'online,socials',
        'theme_color' => '',
        'bg_image' => '',
        'bg_blur' => '0',
        'bg_opacity' => '40',
        'festival_theme' => '1',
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

/** POST：保存装修设置 */
function admin_post_studio(string $do, array &$data, string $m): ?string {
    if ($do !== 'save_studio') return null;
    $s = &$data['site'];
    $radius = (string)($_POST['ui_radius'] ?? '20');
    $s['ui_radius'] = in_array($radius, ['0', '8', '14', '20', '26'], true) ? $radius : '20';
    $density = (string)($_POST['ui_density'] ?? 'cozy');
    $s['ui_density'] = in_array($density, ['cozy', 'compact'], true) ? $density : 'cozy';
    $s['ui_motion'] = ((string)($_POST['ui_motion'] ?? 'on') === 'off') ? 'off' : 'on';
    $theme = (string)($_POST['ui_default_theme'] ?? 'system');
    $s['ui_default_theme'] = in_array($theme, ['system', 'light', 'dark'], true) ? $theme : 'system';
    $fs = (string)($_POST['ui_font_scale'] ?? '100');
    $s['ui_font_scale'] = in_array($fs, ['90', '100', '110', '120'], true) ? $fs : '100';

    $hide = [];
    foreach (studio_sections() as $key => $_) {
        if (!empty($_POST['hide_' . $key])) $hide[] = $key;
    }
    $s['ui_hide'] = implode(',', $hide);
    // 年度回顾显隐统一归这里的板块显隐；旧开关 year_review_enabled 迁移后置 1，避免两处打架
    $s['year_review_enabled'] = '1';

    $side = [];
    foreach (['online' => '在线统计', 'socials' => '社交图标', 'icp' => '备案信息'] as $k => $_) {
        if (!empty($_POST['side_' . $k])) $side[] = $k;
    }
    $s['ui_sidebar'] = implode(',', $side);

    // 板块标题（中英分开存，英文空则自动使用默认大小写）
    $titles = [];
    $entitles = [];
    foreach (studio_sections() as $key => $label) {
        $zh = trim(strip_tags((string)($_POST['t_' . $key] ?? '')));
        if ($zh !== '' && $zh !== $label) $titles[$key] = mb_substr($zh, 0, 12, 'UTF-8');
        $en = trim(strip_tags((string)($_POST['e_' . $key] ?? '')));
        if ($en !== '') $entitles[$key] = mb_substr($en, 0, 16, 'UTF-8');
    }
    $s['section_titles'] = $titles;
    $s['section_entitles'] = $entitles;

    // 主色与背景图（沿用原有字段，前台已有对应逻辑）
    $tc = !empty($_POST['theme_color_default']) ? '' : trim((string)($_POST['theme_color'] ?? ''));
    if ($tc === '' || preg_match('/^#?[0-9a-fA-F]{3}([0-9a-fA-F]{3})?$/', $tc)) {
        $s['theme_color'] = $tc;
    }
    $bg = trim((string)($_POST['bg_image'] ?? ''));
    if ($bg === '' || valid_resource_url($bg)) {
        $s['bg_image'] = $bg;
    }
    // 背景模糊/面板实底（setup.php 生成 --bg-blur/--bg-panel，访客可在外观面板本地覆盖）
    $s['bg_blur'] = (string)max(0, min(20, (int)($_POST['bg_blur'] ?? 0)));
    $s['bg_opacity'] = (string)max(0, min(90, (int)($_POST['bg_opacity'] ?? 40)));
    // 节日主题：春节/中秋/国庆/圣诞/元旦按日期自动装饰，访客可自行关掉
    $s['festival_theme'] = !empty($_POST['festival_theme']) ? '1' : '0';
    return '装修设置已保存';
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
.stg-frame-box iframe{border:0;background:#fff;border-radius:10px;box-shadow:0 8px 24px rgba(0,0,0,.12);width:1040px;height:700px;transform-origin:center center;flex:none;transition:width .25s,height .25s,transform .25s;}
.stg-frame-box.mobile iframe{width:390px;height:780px;}
.stg-side{display:flex;flex-direction:column;gap:14px;}
.stg-sec{border:1px solid var(--border);border-radius:14px;padding:13px 14px;background:var(--card);}
.stg-sec h3{font-size:12.5px;color:var(--t3);font-weight:600;letter-spacing:.5px;margin:0 0 10px;}
.stg-row{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:9px;font-size:12.5px;color:var(--t1);}
.stg-row:last-child{margin-bottom:0;}
.stg-row span{color:var(--t2);}
.stg-row input[type=color]{width:44px;height:28px;border:1px solid var(--border);border-radius:8px;background:transparent;padding:2px;cursor:pointer;}
.stg-color-control{display:flex;align-items:center;gap:8px;}
.stg-color-control input[type=color]:disabled{opacity:.55;cursor:not-allowed;}
.stg-default-color{display:inline-flex;align-items:center;gap:4px;color:var(--t3);font-size:11px;white-space:nowrap;cursor:pointer;}
.stg-default-color input{margin:0;accent-color:var(--t1);}
.stg-row input[type=text],.stg-row select{width:130px;height:30px;border:1px solid var(--border);border-radius:8px;background:var(--card);color:var(--t1);font-size:12px;padding:0 8px;outline:none;}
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
.stg-chip{display:inline-flex;align-items:center;gap:5px;font-size:11.5px;border:1px solid var(--border);border-radius:999px;padding:4px 9px;cursor:pointer;color:var(--t2);}
.stg-chip input{accent-color:var(--t1);}
/* 板块标题：每板块一行（中文+英文并排），不再中英各占一行拉长条 */
.stg-titles{display:grid;grid-template-columns:minmax(0,1fr);gap:8px 12px;}
.stg-title-item{min-width:0;}
.stg-title-item>label{display:block;font-size:11.5px;color:var(--t3);margin-bottom:3px;}
.stg-title-inputs{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:6px;}
.stg-title-inputs input{height:28px;border:1px solid var(--border);border-radius:7px;background:var(--card);color:var(--t1);font-size:12px;padding:0 8px;outline:none;width:100%;min-width:0;box-sizing:border-box;}
.stg-fbtns{display:flex;gap:8px;margin-top:4px;}
.stg-fbtns .btn{flex:1;}
.stg-tip{font-size:11px;color:var(--t3);line-height:1.7;margin:8px 0 0;}
/* ≤1240px：后台窗口上限 1040（≥1200 才放宽），左右分栏时预览列只剩
   三四百像素、缩得看不清，改为上下布局——预览占满整行（缩放接近翻倍），
   设置面板在下方多列排布；>1240 预览列能到 540px 以上才恢复左右分栏 */
@media (max-width:1240px){
  .stg-wrap{grid-template-columns:minmax(0,1fr);}
  .stg-preview{position:static;}
  .stg-side{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));align-items:start;}
  /* 长列表区（板块标题/显隐）跨两列，内部再两列排布，不再一长条滚半天 */
  .stg-titles{grid-template-columns:repeat(2,minmax(0,1fr));}
  .stg-frame-box{height:clamp(340px,50vh,520px);}
  .stg-frame-box.actual{height:clamp(400px,62vh,640px);}
}
@media (min-width:900px) and (max-width:1240px){
  .stg-sec-wide{grid-column:span 2;}
}
@media (max-width:767px){
  .stg-side{grid-template-columns:minmax(0,1fr);}
  .stg-sec-wide{grid-column:span 1;}
  .stg-titles{grid-template-columns:minmax(0,1fr);}
  .stg-bar{gap:6px;padding:8px;}
  .stg-zoom{margin-left:0;}
}
</style>';

    echo '<div class="panel"><div class="ptop"><h2>可视化装修中心 <span class="num">改一个值，左边立刻变</span></h2></div>';
    echo '<div class="stg-warn">预览是真实站点页面。这里只改外观与板块开关，不动内容；保存后访客下次刷新即可看到。建议先在预览里调顺眼再保存。</div>';

    echo '<form method="post" id="studioForm"><input type="hidden" name="do" value="save_studio"><input type="hidden" name="p" value="studio">';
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
        . '<div class="stg-row"><span>整站主色</span><div class="stg-color-control"><input type="color" name="theme_color" id="fColor" value="' . e(($s['theme_color'] ?: '#111827')) . '"' . ($useDefaultColor ? ' disabled' : '') . '><label class="stg-default-color"><input type="checkbox" name="theme_color_default" value="1" id="fColorDefault"' . ($useDefaultColor ? ' checked' : '') . '> 默认配色</label></div></div>'
        . '<div class="stg-row"><span>背景图链接</span><input type="text" name="bg_image" id="fBg" placeholder="留空不显示" value="' . e((string)$s['bg_image']) . '"></div>'
        . '<div class="stg-row' . ($hasBg ? '' : ' off') . '" id="rowBgBlur"><span>背景模糊</span><span class="stg-range"><input type="range" name="bg_blur" id="fBgBlur" min="0" max="20" step="1" value="' . $bgBlur . '"' . ($hasBg ? '' : ' disabled') . ' aria-label="背景模糊"><b id="vBgBlur">' . $bgBlur . 'px</b></span></div>'
        . '<div class="stg-row' . ($hasBg ? '' : ' off') . '" id="rowBgOpacity"><span>面板实底</span><span class="stg-range"><input type="range" name="bg_opacity" id="fBgOpacity" min="0" max="90" step="1" value="' . $bgOpacity . '"' . ($hasBg ? '' : ' disabled') . ' aria-label="面板实底程度"><b id="vBgOpacity">' . $bgOpacity . '%</b></span></div>'
        . '<p class="stg-tip" id="bgTip">' . ($hasBg ? '背景模糊是面板的毛玻璃程度；面板实底越小，壁纸透出越多、越大文字越清楚。访客也能在前台外观设置里自己调（只影响他自己）。' : '先填背景图链接，上面的模糊和实底滑杆才能调。') . '勾选“默认配色”即留空并使用默认黑白灰。背景图建议用 1920×1080 以上的浅色图。</p>'
        . '</div>';

    $festivalOn = (string)($s['festival_theme'] ?? '1') !== '0';
    echo '<div class="stg-sec"><h3>节日主题</h3>'
        . '<div class="stg-row"><span>节日自动装饰</span><label class="stg-chip"><input type="checkbox" name="festival_theme" value="1" id="fFestival"' . ($festivalOn ? ' checked' : '') . '>开启</label></div>'
        . '<div class="stg-row"><span>预览节日</span><select id="fFestivalPreview">'
        . '<option value="">按今天日期</option><option value="spring">春节</option><option value="midautumn">中秋</option>'
        . '<option value="national">国庆</option><option value="christmas">圣诞</option><option value="newyear">元旦</option>'
        . '</select></div>'
        . '<p class="stg-tip">简单说：到了春节、中秋、国庆、圣诞、元旦这几天，网站会自动变得有节日气氛（换配色、顶部挂一条祝福语），过完节自己恢复。访客不想看，点祝福语右边的 × 就能关掉。上面的「预览节日」是让你提前看看每个节日长什么样，只在左边预览里显示，不会真的改网站。</p>'
        . '</div>';

    echo '<div class="stg-sec"><h3>排版</h3>'
        . '<div class="stg-row"><span>卡片圆角</span><span class="stg-seg">';
    foreach (['0' => '直角', '8' => '小', '14' => '中', '20' => '标准', '26' => '大'] as $v => $lab) {
        echo '<label><input type="radio" name="ui_radius" value="' . $v . '"' . ((string)$s['ui_radius'] === $v ? ' checked' : '') . '><span>' . $lab . '</span></label>';
    }
    echo '</span></div>'
        . '<div class="stg-row"><span>内容密度</span><span class="stg-seg">'
        . '<label><input type="radio" name="ui_density" value="cozy"' . ($s['ui_density'] === 'cozy' ? ' checked' : '') . '><span>宽松</span></label>'
        . '<label><input type="radio" name="ui_density" value="compact"' . ($s['ui_density'] === 'compact' ? ' checked' : '') . '><span>紧凑</span></label>'
        . '</span></div>'
        . '<div class="stg-row"><span>正文字号</span><select name="ui_font_scale" id="fFs">';
    foreach (['90' => '小 90%', '100' => '标准 100%', '110' => '大 110%', '120' => '特大 120%'] as $v => $lab) {
        echo '<option value="' . $v . '"' . ((string)$s['ui_font_scale'] === $v ? ' selected' : '') . '>' . $lab . '</option>';
    }
    echo '</select></div>'
        . '<div class="stg-row"><span>默认主题</span><select name="ui_default_theme" id="fTheme">';
    foreach (['system' => '跟随系统', 'light' => '始终浅色', 'dark' => '始终深色'] as $v => $lab) {
        echo '<option value="' . $v . '"' . ((string)$s['ui_default_theme'] === $v ? ' selected' : '') . '>' . $lab . '</option>';
    }
    echo '</select></div>'
        . '<div class="stg-row"><span>页面动效</span><span class="stg-seg">'
        . '<label><input type="radio" name="ui_motion" value="on"' . ($s['ui_motion'] === 'on' ? ' checked' : '') . '><span>开启</span></label>'
        . '<label><input type="radio" name="ui_motion" value="off"' . ($s['ui_motion'] === 'off' ? ' checked' : '') . '><span>减少</span></label>'
        . '</span></div>'
        . '</div>';

    echo '<div class="stg-sec stg-sec-wide"><h3>板块显隐 <span style="font-weight:400">（勾选 = 前台隐藏，不勾选 = 显示）</span></h3><div class="stg-chips">';
    foreach (studio_sections() as $key => $label) {
        $isHidden = $key !== 'about' && in_array($key, $hide, true);
        $fixed = $key === 'about';
        echo '<label class="stg-chip"><input type="checkbox" name="hide_' . $key . '" value="1"' . ($isHidden ? ' checked' : '') . ($fixed ? ' disabled' : '') . ' data-hide="' . $key . '">' . e($label) . ($fixed ? '（固定显示）' : '') . '</label>';
    }
    echo '</div><p class="stg-tip">想让某个板块不在前台出现，就勾选它；取消勾选就会重新显示。「关于我」是首页，固定显示，不能隐藏。</p></div>';

    echo '<div class="stg-sec"><h3>侧栏显示项</h3><div class="stg-chips">';
    foreach (['online' => '在线统计', 'socials' => '社交图标', 'icp' => '备案信息'] as $key => $label) {
        $on = in_array($key, $side, true);
        echo '<label class="stg-chip"><input type="checkbox" name="side_' . $key . '" value="1"' . ($on ? ' checked' : '') . '>' . e($label) . '</label>';
    }
    echo '</div></div>';

    echo '<div class="stg-sec stg-sec-wide"><h3>板块标题 <span style="font-weight:400">（左中文 · 右英文，英文留空自动）</span></h3><div class="stg-titles">';
    foreach (studio_sections() as $key => $label) {
        echo '<div class="stg-title-item"><label>' . e($label) . '</label><div class="stg-title-inputs">'
            . '<input type="text" name="t_' . $key . '" value="' . e((string)($titles[$key] ?? '')) . '" placeholder="' . e($label) . '" maxlength="12" aria-label="' . e($label) . '中文标题">'
            . '<input type="text" name="e_' . $key . '" value="' . e((string)($entitles[$key] ?? '')) . '" placeholder="英文默认自动" maxlength="16" aria-label="' . e($label) . '英文标题">'
            . '</div></div>';
    }
    echo '</div></div>';

    echo '<div class="stg-sec"><div class="stg-fbtns"><button class="btn" type="submit">保存装修</button></div>'
        . '<p class="stg-tip">保存后如需恢复默认：勾选“默认配色”、圆角选「标准」、密度「宽松」、动效「开启」。</p></div>';

    echo '</div></div></form>';

    // 预览联动脚本
    echo <<<'HTML'
<script>
(function(){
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
    var blurV=blurIn?parseInt(blurIn.value,10)||0:4;
    var opV=opIn?parseInt(opIn.value,10)||0:45;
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
  syncSeg();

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

  fit(); window.addEventListener('resize',fit);
  setTimeout(fit,300);
  setTimeout(fit,900);
})();
</script>
HTML;

    echo '</div>';
}
