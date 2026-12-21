<?php
/**
 * 首页布局模板（layout）：一套响应式 DOM 的组装入口（index.php 调用）。
 * 头像/名字/口号/社交/导航/内容只输出一份；桌面侧栏窗口、768–900 紧凑桌面、
 * 手机顶部栏纵向流的差异全部在 assets/css/layout.css。
 * 结构覆盖：复制到 custom/overrides/layout.php 后修改（升级不覆盖）。
 *
 * 动态生成元素来源（模板里找不到的节点都在这里标注）：
 * - .prog 底部标签按钮、.navslid 导航滑块、「查看更多」按钮：assets/js/home.js
 * - 搜索按钮 .srch-btn 与搜索浮层 .srch-root：assets/js/search.js
 * - 音乐开关 #mzToggle 与播放器：assets/js/music.js
 * - 语言按钮/菜单、点赞状态：assets/js/i18n.js
 * - 外观面板 .look-pop：assets/js/appearance.js；新手引导：assets/js/tour.js
 * - 留言列表 .gmsgs 内容、雷达图 .radar、阅读器 .ereader：assets/js/home.js
 * - 滚动进度条 .gbar：assets/js/scrollbar.js；生日彩蛋：assets/js/birthday.js
 * - 分享卡片弹窗 .share-root：assets/js/share.js；节日主题横幅 .festival-bar：assets/js/festival.js
 */
require_once __DIR__ . '/../../lib_visits.php';
require_once __DIR__ . '/../../inc/security.php';
sec_headers(true);
/* 先记录本次访问、再装配板块：setup.php 里 build_sections 会渲染热力图/回顾，
   侧栏累计浏览在后面渲染；若计数排在装配之后，热力图是本次访问前的快照、
   侧栏含本次，两数永远差 1。计数提前后同页三处都含本次访问。 */
if (empty($_GET['preview'])) visit_log(); // 访问统计（后台装修预览不计数）
require __DIR__ . '/../../setup.php';
require_once __DIR__ . '/../../inc/music.php';
require_once __DIR__ . '/../../lib_analytics.php'; // 侧栏在线数服务端首渲，与后台同口径
// 站点 Logo：微信分享卡 og:image + 浏览器标签页图标共用；未填 → 回退字母图标
$lgraw = trim((string)($s['logo'] ?? ''));
$lgicon = is_img_url($lgraw) ? $lgraw : '';
$font_mode = site_font_mode($s);
// 音乐：开关开着但没有启用曲目时 enabled=false，前台不输出播放器脚本、也不渲染入口
$music_public = music_public();
?>
<!DOCTYPE html>
<html lang="zh-CN" data-section="about" data-font="<?= e($font_mode) ?>" data-density="<?= e($ui['density']) ?>" data-motion="<?= e($ui['motion'] === 'off' ? 'off' : 'on') ?>" data-anim-enter="<?= e($ui['anim_enter']) ?>" data-anim-exit="<?= e($ui['anim_exit']) ?>" data-anim-speed="<?= e($ui['anim_speed']) ?>" data-anim-section="<?= e($ui['anim_section']) ?>" data-anim-modal="<?= e($ui['anim_modal']) ?>" data-anim-theme="<?= e($ui['anim_theme']) ?>" data-anim-bg="<?= e($ui['anim_bg']) ?>" data-anim-loader="<?= e($ui['anim_loader']) ?>" data-anim-reveal="<?= e($ui['anim_reveal']) ?>" data-anim-press="<?= e($ui['anim_press']) ?>" data-anim-imgfade="<?= e($ui['anim_imgfade']) ?>">
<head>
<meta charset="UTF-8">
<?php if (trim((string)($s['baidu_verify'] ?? '')) !== ''): ?><meta name="baidu-site-verification" content="<?= e((string)$s['baidu_verify']) ?>">
<?php endif; ?>
<!--解除QQ空间限制图片外链-->
<meta name="referrer" content="never">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<title><?= e($s['seo_title']) ?></title>
<meta name='description' content='<?= e($s['seo_desc']) ?>'>
<meta name='keywords' content='<?= e($s['seo_keywords']) ?>'>
<meta property='og:type' content='website'>
<meta property='og:locale' content='zh_CN'>
<meta property='og:site_name' content='<?= e($s['name']) ?>'>
<meta property='og:title' content='<?= e($s['seo_title']) ?>'>
<meta property='og:description' content='<?= e($s['seo_desc']) ?>'>
<?php if ($lgicon !== ''): ?><meta property='og:image' content='<?= e($lgicon) ?>'>
<?php endif; ?><?php
/* B8 首页 canonical + Person/WebSite 结构化数据 */
$__scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$__host = preg_replace('/[^A-Za-z0-9.\-:]/','',(string)($_SERVER['HTTP_HOST'] ?? ''));
$__base = $__host !== '' ? $__scheme.'://'.$__host.'/' : '/';
$__ld = ['@context'=>'https://schema.org','@graph'=>[
  ['@type'=>'WebSite','name'=>(string)$s['name'],'url'=>$__base,'description'=>(string)($s['seo_desc'] ?? '')],
  ['@type'=>'Person','name'=>site_nickname($s),'url'=>$__base] + ($lgicon!==''?['image'=>$lgicon]:[]),
]];
?><link rel="canonical" href="<?= e($__base) ?>">
<script type="application/ld+json"><?= json_encode($__ld, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG) ?></script>
<meta name='theme-color' content='#ffffff' media='(prefers-color-scheme: light)'>
<meta name='theme-color' content='#0a0a0a' media='(prefers-color-scheme: dark)'>
<link rel="manifest" href="manifest.php">
<link rel="apple-touch-icon" sizes="180x180" href="assets/brand/dsjie-icon-192.png">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="<?= e($s['name']) ?>">
<link rel="alternate" type="application/rss+xml" title="<?= e($s['seo_title'] ?: $s['name']) ?> 笔记 RSS" href="feed.php">
<link rel='icon' href='<?= $lgicon !== '' ? e($lgicon) : "data:image/svg+xml,<svg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 64 64%22><rect width=%2264%22 height=%2264%22 rx=%2214%22 fill=%22%23111827%22/><text x=%2232%22 y=%2244%22 font-size=%2236%22 font-family=%22Arial%22 font-weight=%22bold%22 fill=%22white%22 text-anchor=%22middle%22>D</text></svg>" ?>'>
<?php /* 样式一条覆盖链：变量 → 基础 → 布局 → 组件 → (MiSans) → 装修中心变量 → custom/custom.css（最后，最高优先级） */ ?>
<link rel='stylesheet' href='<?= asset_url('assets/css/tokens.css') ?>'>
<link rel='stylesheet' href='<?= asset_url('assets/css/base.css') ?>'>
<link rel='stylesheet' href='<?= asset_url('assets/css/layout.css') ?>'>
<link rel='stylesheet' href='<?= asset_url('assets/css/components.css') ?>'>
<?php if ($font_mode !== 'system'): ?><link rel='stylesheet' href='<?= asset_url('assets/misans/MiSans.min.css') ?>'>
<?php endif; ?><?= $theme_css ?>
<?= $ui_css ?>
<link rel='stylesheet' href='<?= asset_url('custom/custom.css') ?>'>
<?= $ui_js ?>
<?= $i18n_js ?>
<?= $stat_js ?>
<script src="<?= asset_url('assets/js/theme-init.js') ?>"></script>
</head>
<body>
<a class="skip-link" href="#dsjieMain">跳到主要内容</a>
<div class="loader" aria-hidden="true"><div class="loader-card"><div class="loader-avatar"><?= avatar_markup($s) ?></div><div class="loader-name"><?= e(site_nickname($s)) ?></div><div class="loader-bar"><i></i></div><div class="loader-skel" aria-hidden="true"><i></i><i></i><i></i></div><div class="loader-spin ring" aria-hidden="true"></div><div class="loader-credit"><span>项目开发者：</span><b>DSJIE.</b><br><span>项目名字：</span><b>v2-DSJIE.Personal-homepage</b><br><span>项目仓库：</span><b>https://github.com/DSJIE375/v2-DSJIE.Personal-homepage</b></div></div></div>
<div class="stage">
  <div class="window">
    <div class="winbar">
      <div class="dots" aria-hidden="true"><i></i><i></i><i></i></div>
      <span class="mlogo" aria-hidden="true"><?= logo_markup($s) ?></span>
      <div class="wintitle"><?= e($s['seo_title']) ?></div>
      <button type="button" class="theme-btn font-btn" id="fontBtn" aria-label="外观设置" aria-haspopup="true">Aa</button><button type="button" class="theme-btn" id="themeBtn" aria-label="切换深色/浅色主题" aria-pressed="false"><?= $themetog ?></button>
    </div>
    <div class="winbody">
      <?php require home_template_path('sidebar'); ?>
      <?php require home_template_path('navigation'); ?>
      <main class="content">
        <?php /* .prog 标签按钮由 assets/js/home.js 按板块动态生成 */ ?>
        <nav class='prog' aria-label='板块切换'><span class='pnum'>1/5</span></nav>
        <div class="scroll" id="dsjieMain" tabindex="-1" role="region" aria-label="主要内容"><?= $about_html ?></div>
      </main>
    </div>
  </div>
</div>
<div class='lb' id='lb' role='dialog' aria-label='图片查看'><span class='lbno'>1 / 1</span><button type='button' class='lbclose' aria-label='关闭'>×</button><button type='button' class='lbprev' aria-label='上一张'>‹</button><div class='lbimg'></div><div class='lbcap'></div><button type='button' class='lbnext' aria-label='下一张'>›</button></div>
<div class='guide' aria-hidden="true"></div>
<div class="toast" id="toast" role="status" aria-live="polite"></div>
<script>
window.RADAR=<?= json_encode($radar, $enc) ?>;
window.GBOOK=<?= json_encode(array_slice($gbook, 0, 20), $enc) ?>;
window.GBOOK_TOTAL=<?= count($gbook) ?>;
window.__CONTENT_VERSION=<?= json_encode($content_version, $enc) ?>;
window.__SITE_VERSION=<?= json_encode($site_version, $enc) ?>;
window.SLOGANS=<?= $slogans_js ?>;
window.__SITE_NAME=<?= json_encode((string)($s['name'] ?? ''), $enc) ?>;
window.__NICKNAME=<?= json_encode(site_nickname($s), $enc) ?>;
window.__CUSTOM_PAGES=[];
window.__SITE_LOGO=<?= json_encode($lgicon, $enc) ?>;
window.FESTIVAL_CONFIG=<?= json_encode([
  'enabled' => (string)($s['festival_theme'] ?? '1') !== '0',
], $enc) ?>;
window.__PRIVACY=<?= json_encode(privacy_config(), $enc) ?>;
window.MUSIC=<?= json_encode($music_public, $enc) ?>;
window.MAP_CONFIG=<?= json_encode(site_map_config($s), $enc) ?>;
<?php
/* 第 N 位访客提示 + 地图弹窗访客足迹数据（inc/visitor_extras.php） */
require_once __DIR__ . '/../../inc/visitor_extras.php';
$__visitorNo = visitor_number($s);
$__footprints = footprints_public_data($s);
if ($__visitorNo > 0 && !headers_sent()) {
  // 序号只属于这一位访客，禁止公共缓存把别人的序号发过来
  header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
}
?>window.__VISITOR_NO=<?= json_encode($__visitorNo, $enc) ?>;
window.FOOTPRINTS=<?= json_encode($__footprints, $enc) ?>;
window.BIRTHDAY_CONFIG=<?= json_encode([
  'enabled' => (string)($s['birthday_enabled'] ?? '0') === '1',
  'calendar' => (string)($s['birthday_calendar'] ?? 'solar'),
  'date' => (string)($s['birthday_date'] ?? ''),
  'year' => (int)($s['birthday_year'] ?? 0),
  'message' => (string)($s['birthday_message'] ?? ''),
], $enc) ?>;
</script>
<?php /* 以下脚本全部 defer：并行下载、不阻塞首屏骨架绘制，执行顺序与文档顺序一致；
         内联数据脚本（上）解析期已执行，theme-init（head）保持阻塞防主题闪烁 */ ?>
<script defer src="page_data.php?type=sections&v=<?= e(substr($content_version,0,16)) ?><?= !empty($_GET['preview']) ? '&preview=1' : '' ?>"></script>
<script defer src="<?= asset_url('assets/js/intro.js') ?>"></script>
<script defer src="<?= asset_url('assets/js/scrollbar.js') ?>"></script>
<script defer src="<?= asset_url('assets/js/home.js') ?>"></script>
<script defer src="<?= asset_url('assets/js/runtime.js') ?>"></script>
<script defer src="<?= asset_url('assets/js/navigation.js') ?>"></script>
<script type="text/plain" data-lazy-src="<?= asset_url('assets/js/heatmap.js') ?>"></script>
<?php /* 回顾分享长图：必须在这里加载。板块 HTML 经 innerHTML 注入，写在板块里的 <script> 不执行 */ ?>
<script type="text/plain" data-lazy-src="<?= asset_url('assets/js/year-share.js') ?>"></script>
<script type="text/plain" data-lazy-src="<?= asset_url('assets/js/tour.js') ?>"></script>
<script>window.__SW_VERSION=<?= json_encode((is_file(__DIR__ . '/../../sw.js') ? (string)filemtime(__DIR__ . '/../../sw.js') : '') . '-' . (is_file(__DIR__ . '/../../manifest.php') ? (string)filemtime(__DIR__ . '/../../manifest.php') : '')) ?>;</script>
<script defer src="<?= asset_url('assets/js/enhancements.js') ?>"></script>
<script defer src="<?= asset_url('assets/js/effects.js') ?>"></script>
<script defer src="<?= asset_url('assets/js/appearance.js') ?>"></script>
<script defer src="<?= asset_url('assets/js/bg-rotate.js') ?>"></script>
<?php if (site_map_config($s) !== null): ?><script type="text/plain" data-lazy-src="<?= asset_url('assets/js/map.js') ?>"></script>
<?php endif; ?>
<script type="text/plain" data-lazy-src="<?= asset_url('assets/js/birthday.js') ?>"></script>
<?php if (!empty($__visitorNo)): ?><script defer src="<?= asset_url('assets/js/visitor-no.js') ?>"></script>
<?php endif; ?>
<script type="text/plain" data-lazy-src="<?= asset_url('assets/js/share.js') ?>"></script>
<script type="text/plain" data-lazy-src="<?= asset_url('assets/js/festival.js') ?>"></script>
<script type="text/plain" data-lazy-src="<?= asset_url('assets/js/live.js') ?>"></script>
<script type="text/plain" data-lazy-src="<?= asset_url('assets/js/search.js') ?>"></script>
<script type="text/plain" data-lazy-src="<?= asset_url('assets/js/notify.js') ?>"></script>
<?php if (!empty($music_public['enabled']) || (!empty($music_public['empty']) && !empty($_GET['preview']))): ?><script defer src="<?= asset_url('assets/js/music.js') ?>"></script>
<?php endif; ?>
<script defer src="<?= asset_url('assets/js/i18n.js') ?>"></script>
<script defer src="<?= asset_url('assets/js/typewriter.js') ?>"></script>
<script>
/* 非首屏脚本空闲时按序加载（地图/生日/节日/搜索等），首屏只跑核心脚本 */
window.addEventListener('load',function(){
  var list=[].slice.call(document.querySelectorAll('script[data-lazy-src]'));
  function next(){ var el=list.shift(); if(!el) return;
    var s=document.createElement('script'); s.src=el.getAttribute('data-lazy-src');
    s.onload=next; s.onerror=next; document.body.appendChild(s); }
  if(window.requestIdleCallback) requestIdleCallback(next,{timeout:2500}); else setTimeout(next,600);
});
</script>
</body>
</html>
