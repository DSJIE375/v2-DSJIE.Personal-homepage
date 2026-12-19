<?php
$siteRoot = dirname(__DIR__);
require_once $siteRoot . '/boot.php';
require_once $siteRoot . '/lib.php';
require_once $siteRoot . '/inc/security.php';
require_once $siteRoot . '/theme.php';

sec_headers();
$introData = load_data();
$introSite = (array)($introData['site'] ?? []);

$themeColor = trim((string)($introSite['theme_color'] ?? ''));
$themeRaw = ltrim($themeColor, '#');
$introThemeCss = '';
if (preg_match('/^[0-9a-fA-F]{6}$/', $themeRaw)) {
    $themeHex = '#' . $themeRaw;
    $introThemeCss = '<style>html.intro-root{--intro-accent:' . $themeHex
        . ';--intro-accent-ink:' . _contrast_text($themeHex) . ';}'
        . 'html.intro-root[data-intro-theme="dark"]{--intro-accent:' . _mix($themeHex, '#ffffff', 0.70)
        . ';--intro-accent-ink:' . _contrast_text(_mix($themeHex, '#ffffff', 0.70)) . ';}</style>';
} elseif (preg_match('/^[0-9a-fA-F]{3}$/', $themeRaw)) {
    $themeHex = '#' . $themeRaw[0] . $themeRaw[0] . $themeRaw[1] . $themeRaw[1] . $themeRaw[2] . $themeRaw[2];
    $darkThemeHex = _mix($themeHex, '#ffffff', 0.70);
    $introThemeCss = '<style>html.intro-root{--intro-accent:' . $themeHex
        . ';--intro-accent-ink:' . _contrast_text($themeHex) . ';}'
        . 'html.intro-root[data-intro-theme="dark"]{--intro-accent:' . $darkThemeHex
        . ';--intro-accent-ink:' . _contrast_text($darkThemeHex) . ';}</style>';
}

$backgroundImage = trim((string)($introSite['bg_image'] ?? ''));
/* 与主站一致：面板实底程度/模糊取装修中心设置（bg_opacity 默认 40、bg_blur 默认 0），
   介绍页卡片透明度与背景遮罩随之联动；未设背景图时用默认渐变背景。 */
$introBgBlur = isset($introSite['bg_blur']) && is_numeric($introSite['bg_blur']) ? max(0, min(20, (int)$introSite['bg_blur'])) : 0;
$introBgPanel = isset($introSite['bg_opacity']) && is_numeric($introSite['bg_opacity']) ? max(35, min(90, (int)$introSite['bg_opacity'])) : 40;
$introBackgroundCss = '<style>html.intro-root{--intro-panel:' . $introBgPanel . '%;--intro-bg-blur:' . $introBgBlur . 'px;}</style>';
if ($backgroundImage !== '' && valid_resource_url($backgroundImage) && !preg_match('/[\x00-\x20\'"<>\\\\]/', $backgroundImage)) {
    if ($backgroundImage[0] === '/' && strpos($backgroundImage, '//') !== 0) {
        $backgroundImage = '../' . substr($backgroundImage, 1);
    } elseif (!preg_match('#^(?:[a-z][a-z0-9+.-]*:|//|\.\./)#i', $backgroundImage)) {
        $backgroundImage = '../' . $backgroundImage;
    }
    $introBackgroundCss .= '<style>body.intro-page::before{background-image:url("'
        . $backgroundImage . '");background-size:cover;background-position:center;}</style>';
}
?>
<!doctype html>
<html lang="zh-CN" class="intro-root">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="description" content="DSJIE 个人主页：无需数据库和构建工具，上传即可运行。作品、笔记、图库、动态、音乐与留言集中在一个主页，外观在后台装修中心调整。">
<meta name="theme-color" id="introThemeColor" content="#ffffff">
<title>DSJIE. 个人主页 · 项目介绍</title>
<script>
(function(){
  var saved = null;
  try { saved = localStorage.getItem('dsjie_theme'); } catch (e) {}
  var dark = saved === 'dark' || (saved !== 'light' && window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
  document.documentElement.setAttribute('data-intro-theme', dark ? 'dark' : 'light');
  if (!window.matchMedia || !window.matchMedia('(prefers-reduced-motion: reduce)').matches) document.documentElement.classList.add('intro-anim');
  var tc = document.getElementById('introThemeColor');
  if (tc) tc.setAttribute('content', dark ? '#0a0a0a' : '#ffffff');
})();
</script>
<link rel="icon" href="../assets/brand/dsjie-icon-192.png">
<link rel="stylesheet" href="<?= asset_url('assets/misans/MiSans.min.css', '../') ?>">
<style>
html.intro-root{
  color-scheme:light;
  scroll-behavior:smooth;
  scroll-padding-top:82px;
  --intro-bg:#fff;
  --intro-solid:#fff;
  --intro-panel:40%;
  --intro-bg-blur:0px;
  /* 毛玻璃（与主站 --glass 同口径）：卡片半透明透出背景，强档给顶栏/浮层保可读 */
  --intro-card:color-mix(in srgb,var(--intro-solid) calc(var(--intro-panel) + 22%),transparent);
  --intro-strong:color-mix(in srgb,var(--intro-solid) calc(var(--intro-panel) + 42%),transparent);
  --intro-tint:color-mix(in srgb,#f3f4f6 calc(var(--intro-panel) + 14%),transparent);
  --intro-glass-blur:blur(calc(8px + var(--intro-bg-blur))) saturate(1.05);
  --intro-radius:24px;
  --intro-anim-dur:.45s;
  --intro-anim-ease:cubic-bezier(.28,.11,.32,1);
  --intro-ink:#111827;
  --intro-muted:#4b5563;
  --intro-faint:#5f6b7a;
  --intro-line:rgba(17,24,39,.09);
  --intro-accent:#111827;
  --intro-accent-ink:#fff;
  --intro-shadow:0 20px 50px rgba(0,0,0,.10);
  --intro-overlay:color-mix(in srgb,var(--intro-bg) calc(var(--intro-panel) * .67),transparent);
  background:var(--intro-bg);
}
html.intro-root[data-intro-theme="dark"]{
  color-scheme:dark;
  --intro-bg:#0a0a0a;
  --intro-solid:#171717;
  --intro-tint:color-mix(in srgb,#171717 calc(var(--intro-panel) + 14%),transparent);
  --intro-ink:#f5f5f5;
  --intro-muted:#a3a3a3;
  --intro-faint:#a3a3a3;
  --intro-line:rgba(255,255,255,.10);
  --intro-accent:#f5f5f5;
  --intro-accent-ink:#111827;
  --intro-shadow:0 20px 50px rgba(0,0,0,.48);
  --intro-overlay:color-mix(in srgb,var(--intro-bg) calc(var(--intro-panel) * .67),transparent);
}
.intro-page,.intro-page *,.intro-page *::before,.intro-page *::after{box-sizing:border-box}
.intro-page{
  min-width:320px;
  margin:0;
  background-color:var(--intro-bg);
  color:var(--intro-ink);
  font-family:"MiSans Global","MiSans","PingFang SC","Microsoft YaHei",system-ui,-apple-system,sans-serif;
  -webkit-font-smoothing:antialiased;
  line-height:1.6;
  transition:background-color .2s ease,color .2s ease;
}
.intro-page a{color:inherit;text-decoration:none}
.intro-page button{font:inherit}
/* 滚动条与主站导航列同款：桌面平时透明隐藏，悬停滚动区或正在滚动时
   淡淡出现，移开/停下淡出；手机保持原样。整页滚动条只在滚动或鼠标
   贴近右缘时出现（scrollbar.js 加 .dsj-scrolling/.dsj-edge）。 */
@media (hover:hover) and (pointer:fine){
  html.intro-root,.intro-page *{scrollbar-width:thin;scrollbar-color:transparent transparent;transition:scrollbar-color .35s ease}
  .intro-page *:hover,.intro-page *.dsj-scrolling{scrollbar-color:color-mix(in srgb,var(--intro-faint) 38%,transparent) transparent}
  html.intro-root::-webkit-scrollbar,.intro-page *::-webkit-scrollbar{width:6px;height:6px}
  html.intro-root::-webkit-scrollbar-track,.intro-page *::-webkit-scrollbar-track{background:transparent}
  html.intro-root::-webkit-scrollbar-corner,.intro-page *::-webkit-scrollbar-corner{background:transparent}
  html.intro-root::-webkit-scrollbar-thumb,.intro-page *::-webkit-scrollbar-thumb{background:transparent;border-radius:999px;border:1px solid transparent;background-clip:padding-box;transition:background-color .35s ease}
  .intro-page *:hover::-webkit-scrollbar-thumb,.intro-page *.dsj-scrolling::-webkit-scrollbar-thumb{background:color-mix(in srgb,var(--intro-faint) 38%,transparent);background-clip:padding-box}
  .intro-page *::-webkit-scrollbar-thumb:hover{background:color-mix(in srgb,var(--intro-faint) 65%,transparent);background-clip:padding-box}
  html.intro-root.dsj-scrolling,html.intro-root.dsj-edge{scrollbar-color:color-mix(in srgb,var(--intro-faint) 38%,transparent) transparent}
  html.intro-root.dsj-scrolling::-webkit-scrollbar-thumb,html.intro-root.dsj-edge::-webkit-scrollbar-thumb{background:color-mix(in srgb,var(--intro-faint) 38%,transparent);background-clip:padding-box}
  html.intro-root::-webkit-scrollbar-thumb:hover{background:color-mix(in srgb,var(--intro-faint) 65%,transparent);background-clip:padding-box}
}
.intro-page .intro-shell{width:min(1080px,calc(100% - 48px));margin:0 auto}
.intro-page .intro-header{height:74px;display:flex;align-items:center;justify-content:space-between;gap:24px;border-bottom:1px solid var(--intro-line)}
.intro-page .intro-brand{display:inline-flex;align-items:center;gap:10px;font-size:14px;font-weight:750;letter-spacing:.02em;white-space:nowrap}
.intro-page .intro-brand-logo{width:38px;height:38px;flex:0 0 38px;object-fit:contain;border-radius:9px}
.intro-page .intro-brand-copy{display:grid;gap:1px}
.intro-page .intro-brand-copy>b{font-size:13px;line-height:1.25}
.intro-page .intro-brand small{display:block;color:var(--intro-faint);font-size:8px;font-weight:600;letter-spacing:.12em}
.intro-page .intro-nav{display:flex;align-items:center;gap:18px;color:var(--intro-muted);font-size:12px;margin-left:auto}
.intro-page .intro-nav a,.intro-page .intro-footer a{transition:color .18s ease}
.intro-page .intro-nav a:hover,.intro-page .intro-footer a:hover{color:var(--intro-ink)}
.intro-page .intro-theme{height:34px;padding:0 12px;border:1px solid var(--intro-line);border-radius:999px;background:var(--intro-card);color:var(--intro-ink);cursor:pointer;font-size:11px}
.intro-page .intro-hero{min-height:520px;padding:65px 0 74px;display:grid;grid-template-columns:.94fr 1.06fr;gap:52px;align-items:center}
.intro-page .intro-kicker,.intro-page .intro-overline{margin:0 0 12px;color:var(--intro-faint);font-size:10px;font-weight:750;letter-spacing:.15em;text-transform:uppercase}
.intro-page .intro-kicker{display:flex;align-items:center;gap:8px;letter-spacing:.03em;text-transform:none;color:var(--intro-muted)}
.intro-page .intro-kicker i{width:7px;height:7px;border-radius:50%;background:var(--intro-accent)}
.intro-page .intro-hero h1{max-width:580px;margin:0;font-size:clamp(39px,5vw,63px);font-weight:760;letter-spacing:-.055em;line-height:1.15}
.intro-page .intro-hero h1 span,.intro-page .intro-manage h2 span{color:var(--intro-accent)}
.intro-page .intro-lead{max-width:500px;margin:19px 0 0;color:var(--intro-muted);font-size:14px;line-height:1.9}
.intro-page .intro-actions{display:flex;flex-wrap:wrap;gap:10px;margin-top:24px}
.intro-page .intro-button{min-height:43px;padding:0 16px;display:inline-flex;align-items:center;justify-content:center;gap:8px;border:1px solid var(--intro-line);border-radius:999px;background:var(--intro-card);font-size:11px;font-weight:700;transition:transform .18s ease,box-shadow .18s ease}
.intro-page .intro-button:hover{transform:translateY(-2px);box-shadow:var(--intro-shadow)}
.intro-page .intro-button-primary{border-color:var(--intro-accent);background:var(--intro-accent);color:var(--intro-accent-ink)}
.intro-page .intro-proof{margin-top:27px;display:flex;flex-wrap:wrap;gap:10px 17px;color:var(--intro-faint);font-size:11px}
.intro-page .intro-proof b{margin-right:4px;color:var(--intro-ink)}
.intro-page .intro-art{position:relative;min-width:0;padding:20px 11px 26px}
.intro-page .intro-browser{overflow:hidden;border:1px solid var(--intro-line);border-radius:18px;background:var(--intro-card);box-shadow:var(--intro-shadow)}
.intro-page .intro-browser-bar{height:39px;padding:0 13px;display:flex;align-items:center;justify-content:space-between;border-bottom:1px solid var(--intro-line);background:var(--intro-tint);color:var(--intro-faint);font-size:9px}
.intro-page .intro-dots{display:flex;gap:5px}
.intro-page .intro-dots i{width:7px;height:7px;border:1px solid var(--intro-line);border-radius:50%}
.intro-page .intro-preview{min-height:308px;padding:19px;display:grid;grid-template-columns:104px 48px minmax(0,1fr);gap:10px}
.intro-page .intro-demo-tip{padding:7px 12px;border-top:1px solid var(--intro-line);color:var(--intro-faint);font-size:10px;text-align:right}
.intro-page .intro-profile{padding-top:5px;display:flex;align-items:center;flex-direction:column;text-align:center}
.intro-page .intro-avatar{width:48px;height:48px;display:grid;place-items:center;border:1px solid var(--intro-line);border-radius:50%;background:var(--intro-tint);font-size:19px;font-weight:800}
.intro-page .intro-profile strong{margin-top:9px;font-size:11px;letter-spacing:.12em}
.intro-page .intro-profile small{color:var(--intro-faint);font-size:8px}
.intro-page .intro-status{width:100%;margin-top:13px;padding:8px;border-radius:8px;background:var(--intro-tint);color:var(--intro-muted);font-size:7px;text-align:left}
.intro-page .intro-social{margin-top:auto;color:var(--intro-faint);font-size:7px}
.intro-page .intro-sections{padding-right:7px;display:flex;align-items:center;flex-direction:column;gap:3px;border-right:1px solid var(--intro-line)}
.intro-page .intro-sections button{width:38px;min-height:24px;padding:0;display:grid;place-items:center;border:0;border-radius:7px;background:transparent;color:var(--intro-faint);cursor:pointer;font-size:7px}
.intro-page .intro-sections button:hover,.intro-page .intro-sections button:focus-visible{color:var(--intro-ink)}
.intro-page .intro-sections button.active{background:var(--intro-accent);color:var(--intro-accent-ink)}
.intro-page .intro-content{min-width:0;padding:5px 0}
.intro-page .intro-content-heading{padding-bottom:14px;border-bottom:1px solid var(--intro-line)}
.intro-page .intro-content-heading small{display:block;color:var(--intro-faint);font-size:7px;letter-spacing:.17em}
.intro-page .intro-content-heading b{display:block;margin:4px 0;font-size:14px}
.intro-page .intro-content-heading span{color:var(--intro-faint);font-size:8px}
.intro-page .intro-skill{margin-top:12px;padding:11px;border:1px solid var(--intro-line);border-radius:9px;background:var(--intro-tint)}
.intro-page .intro-skill small{color:var(--intro-faint);font-size:7px}
.intro-page .intro-skill b{display:block;margin-top:3px;font-size:9px}
.intro-page .intro-lines{margin-top:12px;display:grid;gap:6px}
.intro-page .intro-lines i{height:5px;border-radius:5px;background:var(--intro-tint)}
.intro-page .intro-lines i:nth-child(2){width:82%}
.intro-page .intro-lines i:nth-child(3){width:65%}
.intro-page .intro-float{position:absolute;padding:9px 11px;border:1px solid var(--intro-line);border-radius:11px;background:var(--intro-card);box-shadow:var(--intro-shadow);font-size:9px;font-weight:650}
.intro-page .intro-float-theme{top:3px;right:0}
.intro-page .intro-float-music{bottom:1px;left:0}
.intro-page .intro-float-music b{margin-right:5px}
.intro-page .intro-shots{display:grid;grid-template-columns:1.5fr .8fr 1.1fr;gap:14px;align-items:end}
.intro-page .intro-shot{margin:0}
.intro-page .intro-shot-frame{overflow:hidden;border:1px solid var(--intro-line);border-radius:16px;background:var(--intro-card);box-shadow:var(--intro-shadow)}
.intro-page .intro-shot-bar{height:32px;padding:0 12px;display:flex;align-items:center;gap:5px;border-bottom:1px solid var(--intro-line);background:var(--intro-tint)}
.intro-page .intro-shot-bar i{width:7px;height:7px;border:1px solid var(--intro-line);border-radius:50%}
.intro-page .intro-shot-bar span{margin-left:8px;color:var(--intro-faint);font-size:9px}
.intro-page .intro-shot-body{padding:18px;display:grid;gap:10px;min-height:190px;align-content:start}
.intro-page .intro-shot-phone .intro-shot-body{min-height:250px}
.intro-page .intro-shot-logo{width:44px;height:44px;object-fit:contain;border-radius:11px}
.intro-page .intro-shot-body b{font-size:15px;letter-spacing:-.02em}
.intro-page .intro-shot-body small{color:var(--intro-muted);font-size:10px;line-height:1.7}
.intro-page .intro-shot-lines{display:grid;gap:7px;margin-top:4px}
.intro-page .intro-shot-lines i{height:7px;border-radius:7px;background:var(--intro-tint)}
.intro-page .intro-shot-lines i:nth-child(2){width:78%}
.intro-page .intro-shot-lines i:nth-child(3){width:56%}
.intro-page .intro-shot-chips{display:flex;flex-wrap:wrap;gap:6px}
.intro-page .intro-shot-chips span{padding:4px 9px;border:1px solid var(--intro-line);border-radius:999px;color:var(--intro-muted);font-size:9px}
.intro-page .intro-shot-chips span.on{border-color:var(--intro-accent);background:var(--intro-accent);color:var(--intro-accent-ink)}
.intro-page .intro-shot figcaption{margin-top:10px;color:var(--intro-faint);font-size:10px;text-align:center}
@media(max-width:640px){.intro-page .intro-shots{grid-template-columns:1fr}.intro-page .intro-shot-phone{width:min(240px,80%);margin:0 auto}}
.intro-page .intro-section{padding:72px 0;border-top:1px solid var(--intro-line)}
.intro-page .intro-section-head{max-width:650px;margin:0 auto 30px;text-align:center}
.intro-page .intro-section-head .intro-overline{margin-bottom:8px}
.intro-page .intro-section-head h2,.intro-page .intro-manage h2,.intro-page .intro-cta h2{margin:0;font-size:clamp(27px,3.8vw,40px);font-weight:740;letter-spacing:-.04em;line-height:1.25}
.intro-page .intro-section-head>p:last-child{margin:10px 0 0;color:var(--intro-muted);font-size:12px;line-height:1.8}
.intro-page .intro-features{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:11px}
.intro-page .intro-feature{min-height:178px;padding:19px;border:1px solid var(--intro-line);border-radius:15px;background:var(--intro-card);transition:transform .18s ease,border-color .18s ease}
.intro-page .intro-feature:hover{transform:translateY(-3px);border-color:var(--intro-accent)}
.intro-page .intro-feature-icon{width:34px;height:34px;display:grid;place-items:center;border-radius:10px;background:var(--intro-tint);color:var(--intro-accent);font-size:16px}
.intro-page .intro-feature h3{margin:14px 0 5px;font-size:13px}
.intro-page .intro-feature p{margin:0;color:var(--intro-muted);font-size:11px;line-height:1.8}
.intro-page .intro-usecase{padding:24px;border:1px solid var(--intro-line);border-radius:17px;background:var(--intro-tint)}
.intro-page .intro-usecase-tabs{margin-bottom:16px;display:flex;flex-wrap:wrap;gap:8px}
.intro-page .intro-usecase-tabs button{min-height:36px;padding:0 14px;border:1px solid var(--intro-line);border-radius:999px;background:var(--intro-card);color:var(--intro-muted);cursor:pointer;font-size:10px;font-weight:650;transition:background .18s ease,color .18s ease,border-color .18s ease}
.intro-page .intro-usecase-tabs button[aria-pressed="true"]{border-color:var(--intro-accent);background:var(--intro-accent);color:var(--intro-accent-ink)}
.intro-page .intro-usecase-panel{min-height:230px;padding:26px;display:grid;grid-template-columns:1.05fr .95fr;gap:30px;align-items:center;border:1px solid var(--intro-line);border-radius:13px;background:var(--intro-card)}
.intro-page .intro-usecase-copy small{color:var(--intro-faint);font-size:9px;font-weight:750;letter-spacing:.14em}
.intro-page .intro-usecase-copy h3{margin:8px 0;font-size:clamp(20px,3vw,27px);letter-spacing:-.035em;line-height:1.35}
.intro-page .intro-usecase-copy p{max-width:470px;margin:0;color:var(--intro-muted);font-size:11px;line-height:1.85}
.intro-page .intro-usecase-tags{margin-top:16px;display:flex;flex-wrap:wrap;gap:7px}
.intro-page .intro-usecase-tags span{padding:5px 9px;border:1px solid var(--intro-line);border-radius:999px;background:var(--intro-tint);color:var(--intro-muted);font-size:9px}
.intro-page .intro-usecase-preview{min-height:166px;padding:18px;display:flex;flex-direction:column;justify-content:space-between;border:1px solid var(--intro-line);border-radius:13px;background:linear-gradient(145deg,var(--intro-tint),var(--intro-card))}
.intro-page .intro-usecase-preview-top{display:flex;align-items:center;justify-content:space-between;color:var(--intro-faint);font-size:8px}
.intro-page .intro-usecase-preview-top i{width:7px;height:7px;border-radius:50%;background:var(--intro-accent)}
.intro-page .intro-usecase-preview b{font-size:16px;letter-spacing:-.025em}
.intro-page .intro-usecase-preview p{margin:4px 0 0;color:var(--intro-muted);font-size:9px}
.intro-page .intro-usecase-preview-lines{margin-top:13px;display:grid;gap:6px}
.intro-page .intro-usecase-preview-lines i{height:5px;border-radius:9px;background:var(--intro-line)}
.intro-page .intro-usecase-preview-lines i:nth-child(2){width:76%}
.intro-page .intro-usecase-preview-lines i:nth-child(3){width:52%}
.intro-page .intro-usecase-note{margin:12px 0 0;color:var(--intro-faint);font-size:10.5px;text-align:right}
.intro-page .intro-modules{padding-top:28px}
.intro-page .intro-module-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:9px}
.intro-page .intro-module{min-width:0;padding:14px 16px;display:grid;grid-template-columns:29px minmax(0,1fr);gap:10px;border:1px solid var(--intro-line);border-radius:12px;background:var(--intro-card)}
.intro-page .intro-module-num{padding-top:1px;color:var(--intro-faint);font-size:10px;font-weight:750}
.intro-page .intro-module h3{margin:0 0 4px;font-size:12px}
.intro-page .intro-module p{margin:0;color:var(--intro-muted);font-size:10.5px;line-height:1.75}
.intro-page .intro-operations{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px}
.intro-page .intro-operation{min-height:135px;padding:17px;border:1px solid var(--intro-line);border-radius:13px;background:var(--intro-card)}
.intro-page .intro-operation b{display:block;margin-bottom:6px;font-size:12px}
.intro-page .intro-operation p{margin:0;color:var(--intro-muted);font-size:10.5px;line-height:1.8}
.intro-page .intro-manage{padding:44px;display:grid;grid-template-columns:.93fr 1.07fr;gap:40px;align-items:center;border:1px solid var(--intro-line);border-radius:19px;background:var(--intro-tint)}
.intro-page .intro-manage-copy>p:not(.intro-overline){margin:12px 0 0;color:var(--intro-muted);font-size:12px;line-height:1.9}
.intro-page .intro-checks{margin:17px 0 0;padding:0;display:grid;gap:8px;list-style:none;color:var(--intro-muted);font-size:10.5px}
.intro-page .intro-checks li{display:flex;gap:8px}
.intro-page .intro-checks b{color:var(--intro-accent)}
.intro-page .intro-admin{overflow:hidden;border:1px solid var(--intro-line);border-radius:14px;background:var(--intro-card);box-shadow:var(--intro-shadow)}
.intro-page .intro-admin-top{height:40px;padding:0 12px;display:flex;align-items:center;gap:8px;border-bottom:1px solid var(--intro-line);font-size:9px;font-weight:700}
.intro-page .intro-admin-mark{width:21px;height:21px;display:grid;place-items:center;border-radius:6px;background:var(--admin-demo-accent,var(--intro-accent));color:var(--admin-demo-ink,var(--intro-accent-ink))}
.intro-page .intro-admin-save{margin-left:auto;padding:4px 8px;border:0;border-radius:5px;background:var(--admin-demo-accent,var(--intro-accent));color:var(--admin-demo-ink,var(--intro-accent-ink));font-size:9px}
.intro-page .intro-admin-body{min-height:185px;display:grid;grid-template-columns:105px minmax(0,1fr)}
.intro-page .intro-admin-nav{padding:14px 9px;display:grid;align-content:start;gap:10px;border-right:1px solid var(--intro-line);color:var(--intro-faint);font-size:8px}
.intro-page .intro-admin-nav b{color:var(--intro-ink)}
.intro-page .intro-admin-main{padding:16px}
.intro-page .intro-admin-main small{color:var(--intro-muted);font-size:8px}
.intro-page .intro-swatches{margin:8px 0 14px;display:flex;gap:6px}
.intro-page .intro-swatches button{width:20px;height:20px;padding:0;border:1px solid var(--intro-line);border-radius:6px;background:var(--swatch-color);cursor:pointer}
.intro-page .intro-swatches button[aria-pressed="true"]{outline:2px solid var(--swatch-color);outline-offset:2px}
.intro-page .intro-admin-tip{display:block;margin-top:9px;font-size:8px}
.intro-page .intro-option{width:100%;min-height:30px;padding:0;display:flex;align-items:center;justify-content:space-between;border:0;border-top:1px solid var(--intro-line);background:transparent;color:var(--intro-muted);cursor:pointer;font-size:8px;text-align:left}
.intro-page .intro-option:hover{color:var(--intro-ink)}
.intro-page .intro-option b{color:var(--intro-ink);font-weight:600}
.intro-page .intro-admin[data-density="compact"] .intro-option{min-height:23px}
.intro-page .intro-admin[data-density="relaxed"] .intro-option{min-height:36px}
.intro-page .intro-admin[data-radius="small"]{border-radius:8px}
.intro-page .intro-admin[data-radius="large"]{border-radius:20px}
.intro-page .intro-admin[data-modules="custom"] .intro-admin-nav span:last-child{display:none}
.intro-page .intro-admin[data-modules="minimal"] .intro-admin-nav span:nth-of-type(n+2){display:none}
.intro-page .intro-start{padding:70px 0 60px}
.intro-page .intro-steps{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:24px}
.intro-page .intro-step{position:relative;padding-right:15px}
.intro-page .intro-step:not(:last-child)::after{position:absolute;top:15px;left:44px;right:0;height:1px;background:var(--intro-line);content:""}
.intro-page .intro-step-number{position:relative;z-index:1;width:32px;height:32px;display:grid;place-items:center;border:1px solid var(--intro-line);border-radius:50%;background:var(--intro-bg);color:var(--intro-accent);font-size:9px;font-weight:750}
.intro-page .intro-step h3{margin:14px 0 5px;font-size:12px}
.intro-page .intro-step p{max-width:285px;margin:0;color:var(--intro-muted);font-size:10.5px;line-height:1.8}
.intro-page .intro-cta{margin-top:50px;padding:26px 29px;display:flex;align-items:center;justify-content:space-between;gap:20px;border:1px solid var(--intro-line);border-radius:17px;background:var(--intro-card)}
.intro-page .intro-cta h2{font-size:21px}
.intro-page .intro-cta p{margin:6px 0 0;color:var(--intro-muted);font-size:11px}
.intro-page .intro-cta .intro-actions{flex-shrink:0;margin:0}
.intro-page .intro-install{padding-top:66px}
.intro-page .intro-install-hero{max-width:none;margin:0 0 18px;padding:34px;border:1px solid var(--intro-line);border-radius:19px;background:linear-gradient(135deg,var(--intro-tint),var(--intro-card));text-align:left}
.intro-page .intro-install-hero h2{margin:0;font-size:clamp(29px,4vw,42px);font-weight:740;letter-spacing:-.045em;line-height:1.22}
.intro-page .intro-install-hero>p:last-of-type{max-width:680px;margin:11px 0 0;color:var(--intro-muted);font-size:12px;line-height:1.85}
.intro-page .intro-install-facts{margin-top:17px;display:flex;flex-wrap:wrap;gap:7px}
.intro-page .intro-install-facts span{padding:6px 10px;border:1px solid var(--intro-line);border-radius:999px;background:var(--intro-card);color:var(--intro-muted);font-size:9px}
.intro-page .intro-install-facts b{margin-right:5px;color:var(--intro-ink)}
.intro-page .intro-install-actions{justify-content:flex-start}
.intro-page .intro-install-paths{margin-bottom:18px;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}
.intro-page .intro-install-path{min-width:0;padding:14px 16px;display:grid;gap:4px;border:1px solid var(--intro-line);border-radius:12px;background:var(--intro-card);transition:border-color .18s ease,transform .18s ease}
.intro-page .intro-install-path:hover{transform:translateY(-2px);border-color:var(--intro-accent)}
.intro-page .intro-install-path small{color:var(--intro-faint);font-size:9px}
.intro-page .intro-install-path b{font-size:12px}
.intro-page .intro-install-path span{color:var(--intro-muted);font-size:9px}
.intro-page .intro-install-layout{display:grid;grid-template-columns:205px minmax(0,1fr);gap:18px;align-items:start}
.intro-page .intro-toc{position:sticky;top:91px;max-height:calc(100vh - 112px);overflow:auto;padding:12px;display:grid;gap:5px;border:1px solid var(--intro-line);border-radius:14px;background:var(--intro-card);box-shadow:var(--intro-shadow);counter-reset:guide-nav}
.intro-page .intro-toc b{padding:2px 7px 7px;font-size:11px}
.intro-page .intro-toc a{min-height:32px;padding:5px 7px;display:flex;align-items:center;gap:8px;border-radius:8px;color:var(--intro-muted);font-size:9.5px;transition:background .18s ease,color .18s ease}
.intro-page .intro-toc a::before{width:20px;flex:0 0 20px;counter-increment:guide-nav;content:counter(guide-nav,decimal-leading-zero);color:var(--intro-faint);font-size:8px;font-weight:750}
.intro-page .intro-toc a:hover{background:var(--intro-tint);color:var(--intro-ink)}
.intro-page .intro-guide{min-width:0}
.intro-page .intro-guide-part{padding:22px;margin:0 0 12px;border:1px solid var(--intro-line);border-radius:14px;background:var(--intro-card);scroll-margin-top:94px}
.intro-page .intro-guide-part:last-child{margin-bottom:0}
.intro-page .intro-guide-part>.intro-overline{margin-bottom:7px}
.intro-page .intro-guide-part h3{margin:0 0 11px;font-size:18px;letter-spacing:-.025em}
.intro-page .intro-guide-part>p:not(.intro-overline){margin:0 0 12px;color:var(--intro-muted);font-size:11.5px;line-height:1.85}
.intro-page .intro-requirements{margin:15px 0;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:9px}
.intro-page .intro-requirement{padding:13px;border:1px solid var(--intro-line);border-radius:10px;background:var(--intro-tint)}
.intro-page .intro-requirement b,.intro-page .intro-requirement span{display:block}
.intro-page .intro-requirement b{margin-bottom:3px;font-size:10px}
.intro-page .intro-requirement span{color:var(--intro-muted);font-size:9.5px;line-height:1.65}
.intro-page .intro-guide-steps{margin:15px 0 0;padding:0;display:grid;gap:8px;list-style:none;counter-reset:intro-step}
.intro-page .intro-guide-steps li{position:relative;min-width:0;padding:12px 13px 12px 50px;display:grid;gap:3px;border:1px solid var(--intro-line);border-radius:10px;background:var(--intro-tint);counter-increment:intro-step}
.intro-page .intro-guide-steps li::before{position:absolute;top:11px;left:12px;width:26px;height:26px;display:grid;place-items:center;border:1px solid var(--intro-line);border-radius:8px;background:var(--intro-card);color:var(--intro-accent);content:counter(intro-step,decimal-leading-zero);font-size:8px;font-weight:750}
.intro-page .intro-guide-steps b{font-size:11px}
.intro-page .intro-guide-steps span{color:var(--intro-muted);font-size:10.5px;line-height:1.8}
.intro-page .intro-guide a{color:var(--intro-accent);text-decoration:underline;text-underline-offset:3px}
.intro-page .intro-code-pills{margin:12px 0;display:flex;flex-wrap:wrap;gap:7px}
.intro-page code{padding:2px 5px;border:1px solid var(--intro-line);border-radius:5px;background:var(--intro-tint);font:9.5px/1.6 ui-monospace,SFMono-Regular,Consolas,monospace;overflow-wrap:anywhere}
.intro-page .intro-code-pills code{padding:6px 9px}
.intro-page pre{max-width:100%;margin:12px 0;padding:13px;overflow:auto;border:1px solid var(--intro-line);border-radius:9px;background:var(--intro-tint);color:var(--intro-ink);font:10px/1.8 ui-monospace,SFMono-Regular,Consolas,monospace;white-space:pre}
.intro-page pre code{padding:0;border:0;background:transparent;font:inherit;white-space:pre}
.intro-page .intro-callout{padding:12px 14px;display:grid;gap:3px;border:1px solid var(--intro-line);border-left:3px solid var(--intro-accent);border-radius:10px;background:var(--intro-tint);font-size:10.5px}
.intro-page .intro-callout span{color:var(--intro-muted);line-height:1.75}
.intro-page .intro-after-list{margin:10px 0 0;padding-left:18px;color:var(--intro-muted);font-size:10.5px;line-height:1.9}
.intro-page .intro-faq{display:grid;gap:7px}
.intro-page .intro-faq details{padding:12px 14px;border:1px solid var(--intro-line);border-radius:10px;background:var(--intro-card)}
.intro-page .intro-faq summary{cursor:pointer;font-size:10.5px;font-weight:700}
.intro-page .intro-faq details p{margin:8px 0 0;color:var(--intro-muted);font-size:10.5px;line-height:1.8}
.intro-page .intro-faq details details{margin-top:9px;padding:9px 11px;background:var(--intro-tint)}
.intro-page .intro-faq details details summary{color:var(--intro-muted);font-size:10px}
.intro-page .intro-footer{min-height:72px;display:flex;align-items:center;justify-content:space-between;gap:16px;border-top:1px solid var(--intro-line);color:var(--intro-faint);font-size:11px}
.intro-page .intro-footer-links{display:flex;gap:15px}

.intro-page .intro-stats{margin-top:26px;display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:8px;max-width:560px}
.intro-page .intro-stat{padding:12px 10px;border:1px solid var(--intro-line);border-radius:12px;background:var(--intro-card);text-align:center}
.intro-page .intro-stat b{display:block;font-size:17px;letter-spacing:-.02em}
.intro-page .intro-stat span{color:var(--intro-faint);font-size:10.5px}
.intro-page .intro-detail-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:11px}
.intro-page .intro-detail{padding:21px;border:1px solid var(--intro-line);border-radius:15px;background:var(--intro-card)}
.intro-page .intro-detail h3{margin:0 0 8px;font-size:14px}
.intro-page .intro-detail p{margin:0;color:var(--intro-muted);font-size:11px;line-height:1.85}
.intro-page .intro-detail ul{margin:11px 0 0;padding:0;display:grid;gap:6px;list-style:none;color:var(--intro-muted);font-size:10.5px}
.intro-page .intro-detail li{display:flex;gap:8px}.intro-page .intro-detail li b{color:var(--intro-accent)}
.intro-page .intro-table-wrap{overflow-x:auto;border:1px solid var(--intro-line);border-radius:15px;background:var(--intro-card)}
.intro-page .intro-table{width:100%;min-width:640px;border-collapse:collapse;font-size:11px}
.intro-page .intro-table th,.intro-page .intro-table td{padding:13px 15px;text-align:left;border-bottom:1px solid var(--intro-line);vertical-align:top;line-height:1.7}
.intro-page .intro-table th{background:var(--intro-tint);font-size:11px}
.intro-page .intro-table td{color:var(--intro-muted)}
.intro-page .intro-table td:first-child{color:var(--intro-ink);font-weight:700;white-space:nowrap}
.intro-page .intro-table tr:last-child td{border-bottom:0}
.intro-page .intro-table .yes{color:var(--intro-ink);font-weight:700}
.intro-page .intro-table-hint{display:none;margin:9px 2px 0;color:var(--intro-faint);font-size:10.5px}
@media(max-width:640px){.intro-page .intro-table{min-width:560px}.intro-page .intro-table-hint{display:block}}
.intro-page .intro-log{display:grid;gap:10px}
.intro-page .intro-log-item{padding:17px 19px;display:grid;grid-template-columns:92px minmax(0,1fr);gap:16px;border:1px solid var(--intro-line);border-radius:13px;background:var(--intro-card)}
.intro-page .intro-log-item b{font-size:13px}
.intro-page .intro-log-item small{display:block;color:var(--intro-faint);font-size:9px;margin-top:2px}
.intro-page .intro-log-item p{margin:0;color:var(--intro-muted);font-size:11px;line-height:1.85}
.intro-page .intro-faq-wide{max-width:820px;margin:0 auto}
@media(max-width:640px){.intro-page .intro-stats{grid-template-columns:repeat(6,minmax(0,1fr))}.intro-page .intro-stat{grid-column:span 2}.intro-page .intro-stat:nth-child(n+4){grid-column:span 3}.intro-page .intro-detail-grid{grid-template-columns:1fr}.intro-page .intro-log-item{grid-template-columns:1fr;gap:5px}}
@media(max-width:980px){
  .intro-page .intro-nav{gap:11px;font-size:11px}
  .intro-page .intro-header{gap:14px}
}
@media(max-width:900px){
  .intro-page .intro-hero{grid-template-columns:1fr;gap:19px;padding:56px 0 62px}
  .intro-page .intro-hero-copy{max-width:700px}
  .intro-page .intro-art{width:min(690px,100%);margin:0 auto}
  .intro-page .intro-usecase-panel{grid-template-columns:1fr .8fr;gap:20px}
  .intro-page .intro-manage{grid-template-columns:1fr;gap:27px;padding:34px}
  .intro-page .intro-admin{width:min(600px,100%);margin:0 auto}
  .intro-page .intro-install-layout{grid-template-columns:160px minmax(0,1fr);gap:22px}
}
@media(max-width:640px){
  html.intro-root{scroll-padding-top:72px}
  .intro-page .intro-shell{width:calc(100% - 32px)}
  .intro-page .intro-header{height:auto;min-height:64px;flex-wrap:wrap;padding:10px 0 0;row-gap:0}
  .intro-page .intro-nav{order:3;flex-basis:100%;gap:4px;overflow-x:auto;scrollbar-width:none;
    padding:8px 0 10px;border-top:1px solid var(--intro-line);margin-top:10px;
    -webkit-overflow-scrolling:touch}
  .intro-page .intro-nav::-webkit-scrollbar{display:none}
  .intro-page .intro-nav>a{flex:none;padding:5px 9px;border-radius:999px;background:var(--intro-tint);white-space:nowrap}
  .intro-page .intro-theme{height:31px;flex:none;margin-left:auto}
  .intro-page .intro-nav{margin-left:0}
  .intro-page .intro-hero{padding:44px 0 49px}
  .intro-page .intro-hero h1{font-size:clamp(36px,9vw,48px)}
  .intro-page .intro-lead{font-size:12.5px}
  .intro-page .intro-proof{gap:8px 13px}
  .intro-page .intro-art{padding:17px 4px 24px}
  .intro-page .intro-preview{min-height:270px;padding:14px 10px;grid-template-columns:72px 38px minmax(0,1fr);gap:6px}
  .intro-page .intro-avatar{width:42px;height:42px}
  .intro-page .intro-sections{padding-right:4px}
  .intro-page .intro-sections button{width:31px;min-height:22px}
  .intro-page .intro-content-heading b{font-size:12px}
  .intro-page .intro-float{padding:8px 9px;font-size:8px}
  .intro-page .intro-usecase{padding:15px}
  .intro-page .intro-usecase-tabs{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:6px}
  .intro-page .intro-usecase-tabs button{padding:0 6px;font-size:9px}
  .intro-page .intro-usecase-panel{grid-template-columns:1fr;gap:18px;padding:17px}
  .intro-page .intro-usecase-preview{min-height:145px}
  .intro-page .intro-section{padding:56px 0}
  .intro-page .intro-section-head{margin-bottom:23px}
  .intro-page .intro-section-head h2,.intro-page .intro-manage h2{font-size:29px}
  .intro-page .intro-features{grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}
  .intro-page .intro-feature{min-height:0;padding:15px 13px}
  .intro-page .intro-feature h3{margin-top:11px;font-size:12px}
  .intro-page .intro-feature p{font-size:10px}
  .intro-page .intro-module-grid{grid-template-columns:1fr}
  .intro-page .intro-operations{grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}
  .intro-page .intro-operation{min-height:0;padding:14px}
  .intro-page .intro-operation p{font-size:10px}
  .intro-page .intro-manage{padding:24px 16px}
  .intro-page .intro-admin-body{grid-template-columns:84px minmax(0,1fr)}
  .intro-page .intro-admin-main{padding:14px 9px}
  .intro-page .intro-start{padding:55px 0 44px}
  .intro-page .intro-steps{grid-template-columns:1fr;gap:18px}
  .intro-page .intro-step{min-height:34px;padding:0 0 0 44px}
  .intro-page .intro-step:not(:last-child)::after{top:31px;bottom:-15px;left:15px;right:auto;width:1px;height:auto}
  .intro-page .intro-step-number{position:absolute;top:0;left:0}
  .intro-page .intro-step h3{margin:0 0 3px}
  .intro-page .intro-cta{margin-top:38px;padding:21px 16px;align-items:flex-start;flex-direction:column}
  .intro-page .intro-cta h2{font-size:19px}
  .intro-page .intro-cta .intro-actions{width:100%}
  .intro-page .intro-cta .intro-button{flex:1}
  .intro-page .intro-install{padding-top:48px}
  .intro-page .intro-install-layout{grid-template-columns:1fr;gap:17px}
  .intro-page .intro-toc{position:static;grid-template-columns:repeat(2,minmax(0,1fr));gap:9px;padding:12px}
  .intro-page .intro-toc b{grid-column:1/-1}
  .intro-page .intro-install-hero{padding:24px 18px}
  .intro-page .intro-install-paths{grid-template-columns:1fr}
  .intro-page .intro-guide-part{padding:18px 14px;margin-bottom:10px}
  .intro-page .intro-requirements{gap:7px}
  .intro-page .intro-requirement{padding:9px}
  .intro-page .intro-footer{padding:16px 0;align-items:flex-start;flex-wrap:wrap}
  .intro-page .intro-footer>span{width:100%;order:2}
  .intro-page .intro-footer-links{margin-left:auto}
}
@media(max-width:390px){
  .intro-page .intro-operations{grid-template-columns:1fr}
  .intro-page .intro-requirements{grid-template-columns:1fr}
}
@media(prefers-reduced-motion:reduce){
  .intro-page *, .intro-page *::before, .intro-page *::after{scroll-behavior:auto!important;transition:none!important}
}

/* ===== 与主站一致的毛玻璃效果：背景透出 + 半透明卡片 + 细边框 =====
   背景层固定铺满（站点背景图或默认渐变），遮罩随面板实底程度联动；
   只给顶层卡片加模糊，内层小件不叠模糊，避免卡顿（与主站收敛口径一致）。 */
.intro-page{background:transparent;overflow-x:clip}
.intro-page::before{content:"";position:fixed;inset:0;z-index:-2;pointer-events:none;
  background:
    radial-gradient(720px 460px at 12% -6%,color-mix(in srgb,var(--intro-accent) 13%,transparent),transparent 68%),
    radial-gradient(820px 520px at 96% 8%,color-mix(in srgb,var(--intro-accent) 9%,transparent),transparent 70%),
    linear-gradient(160deg,var(--intro-bg),var(--intro-tint) 58%,var(--intro-bg));}
.intro-page::after{content:"";position:fixed;inset:0;z-index:-1;pointer-events:none;background:var(--intro-overlay)}
.intro-page .intro-header{position:sticky;top:10px;z-index:60;height:64px;padding:0 18px;
  border:1px solid var(--intro-line);border-radius:20px;background:var(--intro-strong);
  backdrop-filter:blur(12px) saturate(1.05);-webkit-backdrop-filter:blur(12px) saturate(1.05);
  box-shadow:0 6px 18px rgba(0,0,0,.08)}
.intro-page .intro-browser,.intro-page .intro-shot-frame,.intro-page .intro-feature,
.intro-page .intro-usecase,.intro-page .intro-module,.intro-page .intro-operation,
.intro-page .intro-manage,.intro-page .intro-admin,.intro-page .intro-cta,
.intro-page .intro-install-hero,.intro-page .intro-install-path,.intro-page .intro-toc,
.intro-page .intro-guide-part,.intro-page .intro-detail,.intro-page .intro-table-wrap,
.intro-page .intro-log-item,.intro-page .intro-stat,.intro-page .intro-faq details{
  backdrop-filter:var(--intro-glass-blur);-webkit-backdrop-filter:var(--intro-glass-blur)}
.intro-page .intro-browser,.intro-page .intro-manage,.intro-page .intro-install-hero{border-radius:var(--intro-radius)}
.intro-page .intro-shot-frame,.intro-page .intro-usecase,.intro-page .intro-cta{border-radius:20px}
.intro-page .intro-feature,.intro-page .intro-detail,.intro-page .intro-table-wrap{border-radius:18px}
.intro-page .intro-float{background:var(--intro-strong);backdrop-filter:blur(12px) saturate(1.05);-webkit-backdrop-filter:blur(12px) saturate(1.05)}
.intro-page .intro-button:not(.intro-button-primary),.intro-page .intro-theme,
.intro-page .intro-usecase-tabs button:not([aria-pressed="true"]),
.intro-page .intro-install-facts span{background:var(--intro-strong)}
.intro-page .intro-step-number{background:var(--intro-strong)}
.intro-page .intro-section{border-top-color:transparent}
@supports not ((backdrop-filter:blur(1px)) or (-webkit-backdrop-filter:blur(1px))){
  .intro-page .intro-header,.intro-page .intro-float{background:var(--intro-solid)}
  html.intro-root{--intro-card:var(--intro-solid);--intro-tint:#f3f4f6}
  html.intro-root[data-intro-theme="dark"]{--intro-tint:#171717}
}
/* 入场动画与主站默认一致：淡入上浮、慢速；滚动到才显现，无 JS 不隐藏 */
@keyframes intro-rise{from{opacity:0;transform:translateY(16px)}to{opacity:1;transform:none}}
html.intro-anim .intro-header,html.intro-anim .intro-hero-copy,html.intro-anim .intro-art{
  animation:intro-rise var(--intro-anim-dur) var(--intro-anim-ease) both}
html.intro-anim .intro-art{animation-delay:.08s}
html.intro-anim .intro-reveal{opacity:0}
html.intro-anim .intro-reveal.intro-in{animation:intro-rise var(--intro-anim-dur) var(--intro-anim-ease) both}
@media(max-width:640px){
  .intro-page .intro-header{top:8px;height:auto;min-height:58px;padding:8px 14px 0;border-radius:18px}
  .intro-page .intro-nav{border-top-color:var(--intro-line)}
  .intro-page .intro-nav>a{background:var(--intro-tint)}
}
@media(prefers-reduced-motion:reduce){
  html.intro-anim .intro-reveal{opacity:1}
  .intro-page *, .intro-page *::before, .intro-page *::after{animation:none!important}
}
</style>
<?= $introThemeCss ?>
<?= $introBackgroundCss ?>
</head>
<body class="intro-page">
<div class="intro-shell">
  <header class="intro-header">
    <a class="intro-brand" href="#top" aria-label="DSJIE. 个人主页项目介绍首页">
      <img class="intro-brand-logo" src="../assets/brand/dsjie-logo.svg" alt="">
      <span class="intro-brand-copy"><b>DSJIE. 个人主页</b><small>PERSONAL HOMEPAGE</small></span>
    </a>
    <nav class="intro-nav" aria-label="页面导航">
      <a href="#features">项目特色</a>
      <a href="#use-cases">适用场景</a>
      <a href="#modules">板块详览</a>
      <a href="#details">功能细说</a>
      <a href="#manage">后台管理</a>
      <a href="#admin">后台功能</a>
      <a href="#compare">对比</a>
      <a href="#changelog">更新日志</a>
      <a href="#faq">常见问题</a>
      <a href="#start">开始使用</a>
      <a href="#deployment">安装指南</a>
      <a href="https://github.com/DSJIE375/v2-DSJIE.Personal-homepage/releases" target="_blank" rel="noopener noreferrer">下载</a>
    </nav>
    <button class="intro-theme" id="introTheme" type="button" aria-label="切换明暗主题">◐ 主题</button>
  </header>

  <main id="top">
    <section class="intro-hero">
      <div class="intro-hero-copy">
        <p class="intro-kicker"><i></i> DSJIE. 个人主页 · 上传就能跑</p>
        <h1>把个人介绍与作品，<br><span>放进一个主页。</span></h1>
        <p class="intro-lead">无需数据库和构建工具，上传即可运行。作品、笔记、照片、动态和音乐集中在一个主页，后台可随时更新。</p>
        <div class="intro-actions">
          <a class="intro-button intro-button-primary" href="https://github.com/DSJIE375/v2-DSJIE.Personal-homepage/releases" target="_blank" rel="noopener noreferrer">下载源码包</a>
          <a class="intro-button" href="../">返回首页</a>
          <a class="intro-button" href="https://github.com/DSJIE375/v2-DSJIE.Personal-homepage" target="_blank" rel="noopener noreferrer">查看项目源码</a>
        </div>
        <div class="intro-stats" aria-label="核心卖点">
          <div class="intro-stat"><b>0</b><span>不用数据库</span></div>
          <div class="intro-stat"><b>11</b><span>首页板块</span></div>
          <div class="intro-stat"><b>10</b><span>视觉特效</span></div>
          <div class="intro-stat"><b>4</b><span>语言界面</span></div>
          <div class="intro-stat"><b>PWA</b><span>装到桌面</span></div>
        </div>
        <div class="intro-proof">
          <span><b>PHP + JSON</b> 虚拟主机能跑</span>
          <span><b>一套结构</b> 电脑手机自适应</span>
          <span><b>后台装修</b> 不用写代码</span>
        </div>
      </div>

      <div class="intro-art">
        <div class="intro-browser">
          <div class="intro-browser-bar"><span class="intro-dots"><i></i><i></i><i></i></span><span>DSJIE. 个人主页</span><b>•••</b></div>
          <div class="intro-preview">
            <aside class="intro-profile">
              <div class="intro-avatar">D</div><strong>DSJIE.</strong><small>个人主页</small>
              <div class="intro-status">最近在做<br><b>后台可更新的状态</b></div>
              <div class="intro-social">GitHub · 邮箱 · QQ</div>
            </aside>
            <nav class="intro-sections" aria-label="主页板块示意">
              <button class="active" type="button" aria-pressed="true" data-preview-overline="INTRODUCTION" data-preview-heading="关于我" data-preview-summary="个人介绍 · 技能 · 访问热力图" data-preview-feature="技能标签与雷达图">关于</button>
              <button type="button" aria-pressed="false" data-preview-overline="PORTFOLIO" data-preview-heading="我的作品" data-preview-summary="项目展示 · 封面 · 分类标签" data-preview-feature="作品分类与项目卡片">作品</button>
              <button type="button" aria-pressed="false" data-preview-overline="NOTES" data-preview-heading="技术笔记" data-preview-summary="文章阅读 · 分类 · RSS 订阅" data-preview-feature="笔记分类与文章内容">笔记</button>
              <button type="button" aria-pressed="false" data-preview-overline="GALLERY" data-preview-heading="我的图库" data-preview-summary="摄影记录 · 图片展示 · 创作归档" data-preview-feature="图片与摄影作品">图库</button>
              <button type="button" aria-pressed="false" data-preview-overline="UPDATES" data-preview-heading="最近动态" data-preview-summary="日常近况 · 项目进展 · 更新记录" data-preview-feature="按时间展示最新动态">动态</button>
              <button type="button" aria-pressed="false" data-preview-overline="FRIENDS" data-preview-heading="友情链接" data-preview-summary="常访问的网站 · 朋友主页" data-preview-feature="站点信息与简介">友链</button>
              <button type="button" aria-pressed="false" data-preview-overline="DOWNLOADS" data-preview-heading="资源下载" data-preview-summary="文件资源 · 版本说明 · 下载入口" data-preview-feature="文件与资源列表">下载</button>
              <button type="button" aria-pressed="false" data-preview-overline="GUESTBOOK" data-preview-heading="留言交流" data-preview-summary="访客留言 · 站长回复" data-preview-feature="留言列表与互动">留言</button>
              <button type="button" aria-pressed="false" data-preview-overline="APPLICATIONS" data-preview-heading="我的应用" data-preview-summary="应用介绍 · 下载地址 · 使用说明" data-preview-feature="应用展示与下载">App</button>
              <button type="button" aria-pressed="false" data-preview-overline="YEAR IN REVIEW" data-preview-heading="年度回顾" data-preview-summary="这一年发了多少 · 热门内容 · 访问热力图" data-preview-feature="自动统计，可生成分享长图">回顾</button>
              <button type="button" aria-pressed="false" data-preview-overline="COPYRIGHT" data-preview-heading="版权信息" data-preview-summary="站点说明 · 隐私政策 · 联系方式" data-preview-feature="版权与隐私说明">版权</button>
            </nav>
            <div class="intro-content" aria-live="polite">
              <div class="intro-content-heading"><small data-preview-field="overline">INTRODUCTION</small><b data-preview-field="heading">关于我</b><span data-preview-field="summary">个人介绍 · 技能 · 访问热力图</span></div>
              <div class="intro-skill"><small>PREVIEW</small><b data-preview-field="feature">技能标签与雷达图</b></div>
              <div class="intro-lines"><i></i><i></i><i></i></div>
            </div>
          </div>
          <div class="intro-demo-tip">点击左侧栏目，预览各板块</div>
        </div>
        <div class="intro-float intro-float-theme">装修中心配置主题</div>
        <div class="intro-float intro-float-music"><b>♫</b>音乐与同步歌词</div>
      </div>
    </section>

    <section class="intro-section" id="features">
      <div class="intro-section-head">
        <p class="intro-overline">DSJIE. PERSONAL HOMEPAGE</p>
        <h2>主要功能</h2>
        <p>首页板块、访客工具与后台管理。</p>
      </div>
      <div class="intro-features">
        <article class="intro-feature"><span class="intro-feature-icon">▤</span><h3>11 个首页板块</h3><p>关于、作品、笔记、图库、动态、友链、下载、留言、App、年度回顾与版权。不用的板块可在装修中心隐藏，新装默认只开启核心板块。</p></article>
        <article class="intro-feature"><span class="intro-feature-icon">◎</span><h3>个人介绍与技能</h3><p>简介、技能标签与雷达图，另可设置近期状态、生日、社交方式与访问热力图。</p></article>
        <article class="intro-feature"><span class="intro-feature-icon">⌕</span><h3>搜索与导航</h3><p>桌面侧栏、手机导航与 Ctrl + K 全站搜索；支持 RSS 与 PWA。</p></article>
        <article class="intro-feature"><span class="intro-feature-icon">♫</span><h3>音乐播放器与 LRC</h3><p>播放列表、曲目与 LRC 歌词管理；前台支持播放控制、循环模式与歌词同步。</p></article>
        <article class="intro-feature"><span class="intro-feature-icon">◒</span><h3>主题包与视觉特效</h3><p>四个主题包一键切换；10 个视觉特效（樱花、枫叶、星光、萤火虫、雨滴等）可按季节自动开关，访客也可自行开关。</p></article>
        <article class="intro-feature"><span class="intro-feature-icon">⌂</span><h3>留言身份与订阅</h3><p>留言带站长/开发者身份徽标；访客可订阅更新，回复有邮件提醒。后台含媒体库、留言审核、备份恢复与一键升级。</p></article>
      </div>
    </section>

    <section class="intro-section" id="showcase">
      <div class="intro-section-head">
        <p class="intro-overline">PREVIEW</p>
        <h2>界面预览</h2>
        <p>以下为界面示意。实际效果见<a href="../" style="text-decoration:underline;text-underline-offset:3px">本站首页</a>，本站即由 DSJIE 搭建。</p>
      </div>
      <div class="intro-shots">
        <figure class="intro-shot">
          <div class="intro-shot-frame">
            <div class="intro-shot-bar"><i></i><i></i><i></i><span>你的主页 · 桌面端</span></div>
            <div class="intro-shot-body">
              <img class="intro-shot-logo" src="../assets/brand/dsjie-logo.svg" alt="">
              <b>你的名字</b>
              <small>一句话介绍自己 · 技能 · 社交账号</small>
              <div class="intro-shot-chips"><span class="on">关于</span><span>作品</span><span>笔记</span><span>图库</span><span>动态</span><span>留言</span></div>
              <div class="intro-shot-lines"><i></i><i></i><i></i></div>
            </div>
          </div>
          <figcaption>截图位 · 桌面主页</figcaption>
        </figure>
        <figure class="intro-shot intro-shot-phone">
          <div class="intro-shot-frame">
            <div class="intro-shot-bar"><span>手机端</span></div>
            <div class="intro-shot-body">
              <img class="intro-shot-logo" src="../assets/brand/dsjie-icon-192.png" alt="">
              <b>你的名字</b>
              <small>手机端自动适配，底部导航切换板块。</small>
              <div class="intro-shot-lines"><i></i><i></i><i></i></div>
              <div class="intro-shot-chips"><span class="on">关于</span><span>作品</span><span>笔记</span><span>更多</span></div>
            </div>
          </div>
          <figcaption>截图位 · 手机主页</figcaption>
        </figure>
        <figure class="intro-shot">
          <div class="intro-shot-frame">
            <div class="intro-shot-bar"><i></i><i></i><i></i><span>后台 · 装修中心</span></div>
            <div class="intro-shot-body">
              <b>装修中心</b>
              <small>主色、背景、圆角与板块显隐在此调整，保存后前台立即生效。</small>
              <div class="intro-shot-chips"><span class="on">配色</span><span>背景</span><span>排版</span><span>板块</span></div>
              <div class="intro-shot-lines"><i></i><i></i><i></i></div>
            </div>
          </div>
          <figcaption>截图位 · 后台装修</figcaption>
        </figure>
      </div>
    </section>

    <section class="intro-section" id="use-cases">
      <div class="intro-section-head">
        <p class="intro-overline">MAKE IT YOUR OWN</p>
        <h2>适用场景</h2>
        <p>选择一个方向，查看对应的内容组织方式。</p>
      </div>
      <div class="intro-usecase">
        <div class="intro-usecase-tabs" role="group" aria-label="选择主页用途">
          <button type="button" aria-pressed="true" data-usecase="creator">展示作品</button>
          <button type="button" aria-pressed="false" data-usecase="writer">记录分享</button>
          <button type="button" aria-pressed="false" data-usecase="life">兴趣生活</button>
        </div>
        <div class="intro-usecase-panel" aria-live="polite">
          <div class="intro-usecase-copy">
            <small data-usecase-field="kicker">CREATOR / PORTFOLIO</small>
            <h3 data-usecase-field="title">作品、技能与联系方式集中展示</h3>
            <p data-usecase-field="description">项目介绍、封面与技能放在同一主页，访客可快速了解作品并找到联系入口。</p>
            <div class="intro-usecase-tags" data-usecase-tags>
              <span>作品</span><span>技能</span><span>联系方式</span>
            </div>
          </div>
          <div class="intro-usecase-preview" aria-label="用途内容预览">
            <div class="intro-usecase-preview-top"><span>PERSONAL SPACE</span><i></i></div>
            <div>
              <b data-usecase-field="preview-title">作品与个人介绍</b>
              <p data-usecase-field="preview-summary">项目展示 · 技能标签 · 联系方式</p>
              <div class="intro-usecase-preview-lines"><i></i><i></i><i></i></div>
            </div>
          </div>
        </div>
        <p class="intro-usecase-note">仅为预览，不会更改站点设置</p>
      </div>
    </section>

    <section class="intro-section intro-modules" id="modules">
      <div class="intro-section-head">
        <p class="intro-overline">YOUR CONTENT, ORGANIZED</p>
        <h2>十一个板块</h2>
        <p>内容按主题分区，各板块可单独开关。</p>
      </div>
      <div class="intro-module-grid">
        <article class="intro-module"><span class="intro-module-num">01</span><div><h3>关于</h3><p>个人信息、兴趣与技能，含技能标签、雷达图、近期状态、生日与访问热力图。</p></div></article>
        <article class="intro-module"><span class="intro-module-num">02</span><div><h3>作品</h3><p>项目介绍、封面、说明与标签，访客可查看详情并打开相关链接。</p></div></article>
        <article class="intro-module"><span class="intro-module-num">03</span><div><h3>笔记</h3><p>文章与经验记录，支持站内阅读与 RSS 订阅。</p></div></article>
        <article class="intro-module"><span class="intro-module-num">04</span><div><h3>图库</h3><p>集中展示摄影、设计等图片作品。</p></div></article>
        <article class="intro-module"><span class="intro-module-num">05</span><div><h3>动态</h3><p>发布简短近况与更新，一句话即可发布。</p></div></article>
        <article class="intro-module"><span class="intro-module-num">06</span><div><h3>友链</h3><p>展示朋友或常访问的网站，含名称、简介与地址。</p></div></article>
        <article class="intro-module"><span class="intro-module-num">07</span><div><h3>下载</h3><p>提供文件与资源下载，后台维护说明信息。</p></div></article>
        <article class="intro-module"><span class="intro-module-num">08</span><div><h3>留言</h3><p>访客留言入口，站长在后台查看与管理。</p></div></article>
        <article class="intro-module"><span class="intro-module-num">09</span><div><h3>App</h3><p>应用介绍与下载入口。</p></div></article>
        <article class="intro-module"><span class="intro-module-num">10</span><div><h3>年度回顾</h3><p>自动统计全年笔记、作品与动态，含热门内容、访问热力图，可生成分享长图。</p></div></article>
        <article class="intro-module"><span class="intro-module-num">11</span><div><h3>版权</h3><p>版权与站点信息，含隐私说明入口。</p></div></article>
      </div>
    </section>

    <section class="intro-section">
      <div class="intro-section-head">
        <p class="intro-overline">BUILT FOR DAILY USE</p>
        <h2>维护与访客功能</h2>
        <p>内容、外观与站点维护均在后台操作。</p>
      </div>
      <div class="intro-operations">
        <article class="intro-operation"><b>内容持续更新</b><p>在后台管理站点资料、各板块内容与留言，无需改代码。</p></article>
        <article class="intro-operation"><b>外观按需调整</b><p>装修中心设置主色、背景、圆角、内容密度、板块显隐与标题。</p></article>
        <article class="intro-operation"><b>音乐与歌词</b><p>管理曲目与 LRC 歌词；访客可播放音乐并查看同步歌词。</p></article>
        <article class="intro-operation"><b>查找与订阅</b><p>Ctrl + K（Mac 为 ⌘ + K）搜索公开内容，RSS 订阅笔记。</p></article>
        <article class="intro-operation"><b>隐私与统计</b><p>隐私说明与匿名统计设置，可配置保留时长与退出统计入口。</p></article>
        <article class="intro-operation"><b>站点维护工具</b><p>备份恢复、站点体检、账号管理与版本更新检查。</p></article>
      </div>
    </section>

    <section class="intro-section" id="manage">
      <div class="intro-manage">
        <div class="intro-manage-copy">
          <p class="intro-overline">ADMIN & APPEARANCE</p>
          <h2>后台管理内容，<br><span>装修中心管理外观</span></h2>
          <p>站点资料、作品、留言、音乐与备份均在后台维护；装修中心设置主色、圆角、内容密度、板块显隐与标题。</p>
          <ul class="intro-checks">
            <li><b>✓</b><span>主色为空时使用默认黑白灰配色</span></li>
            <li><b>✓</b><span>自定义主色应用于背景、文字与组件</span></li>
            <li><b>✓</b><span>访客自选配色仅保存在其浏览器中</span></li>
            <li><b>✓</b><span>媒体库、留言审核、备份恢复与版本升级集中管理</span></li>
          </ul>
        </div>
        <div class="intro-admin" aria-label="可交互的装修中心界面示意" data-radius="medium" data-density="relaxed" data-modules="custom">
          <div class="intro-admin-top"><span class="intro-admin-mark">D</span><span>装修中心</span><span class="intro-admin-save">保存设置</span></div>
          <div class="intro-admin-body">
            <aside class="intro-admin-nav"><b>站点外观</b><span>配色与背景</span><span>排版</span><span>板块显隐</span><span>板块标题</span></aside>
            <div class="intro-admin-main">
              <small>整站主色</small>
              <div class="intro-swatches" aria-label="选择示意主色">
                <button type="button" aria-label="选择墨黑主色" aria-pressed="true" data-admin-swatch="#111827"></button>
                <button type="button" aria-label="选择玫红主色" aria-pressed="false" data-admin-swatch="#e11d48"></button>
                <button type="button" aria-label="选择蓝色主色" aria-pressed="false" data-admin-swatch="#2563eb"></button>
                <button type="button" aria-label="选择绿色主色" aria-pressed="false" data-admin-swatch="#059669"></button>
                <button type="button" aria-label="选择紫色主色" aria-pressed="false" data-admin-swatch="#8b5cf6"></button>
              </div>
              <button class="intro-option" type="button" data-admin-option="radius" data-option-value="medium"><span>卡片圆角</span><b>中等</b></button>
              <button class="intro-option" type="button" data-admin-option="density" data-option-value="relaxed"><span>内容密度</span><b>宽松</b></button>
              <button class="intro-option" type="button" data-admin-option="modules" data-option-value="custom"><span>板块显示</span><b>自定义</b></button>
            </div>
          </div>
        </div>
      </div>
    </section>


    <section class="intro-section" id="admin">
      <div class="intro-section-head">
        <p class="intro-overline">ADMIN</p>
        <h2>后台功能</h2>
        <p>内容、外观与系统维护均在后台完成，手机与电脑均可操作。</p>
      </div>
      <div class="intro-detail-grid">
        <article class="intro-detail"><h3>概览</h3><p>开站清单、快速发动态、本周小结与待处理留言集中显示。示例内容可一键清空。</p></article>
        <article class="intro-detail"><h3>内容管理</h3><p>作品、笔记、图库、动态、下载、友链、App 与关于我在此维护，支持草稿、定时发布与回收站恢复。</p></article>
        <article class="intro-detail"><h3>装修中心</h3><p>主题包、主色、背景、圆角、板块显隐与标题在此设置，保存后前台立即生效。地图距离也在此设置站长位置与高德 Key（留空用免费地图），支持一键获取经纬度与地图选点搜索。</p></article>
        <article class="intro-detail"><h3>媒体库</h3><p>图片、音乐、歌词、视频与下载文件统一管理，按类型与来源筛选；点击可预览并查看文件信息与引用位置。</p></article>
        <article class="intro-detail"><h3>音乐</h3><p>添加曲目时可同时上传歌词与封面，无歌词可留空；编辑时可补传或替换。</p></article>
        <article class="intro-detail"><h3>留言与友链</h3><p>留言审核、回复与垃圾拦截记录；友链申请审核与失效检测。</p></article>
        <article class="intro-detail"><h3>数据洞察</h3><p>访问趋势、热门内容与年度回顾统计，浏览数与热力图口径一致。</p></article>
        <article class="intro-detail"><h3>系统</h3><p>备份恢复（恢复前预览）、SEO 设置、性能体检、版本升级与账号安全。</p></article>
      </div>
    </section>

    <section class="intro-section" id="details">
      <div class="intro-section-head">
        <p class="intro-overline">FEATURE DETAILS</p>
        <h2>功能详情</h2>
        <p>以下为当前版本已提供的功能。</p>
      </div>
      <div class="intro-detail-grid">
        <article class="intro-detail"><h3>✍️ 内容创作</h3><p>填写标题与正文即可发布，草稿自动保存。</p><ul>
          <li><b>✓</b><span>作品 / 笔记 / 图库 / 动态 / 下载 / 友链，分类、精选、定时发布</span></li>
          <li><b>✓</b><span>Markdown 导入、媒体库复用图片、老素材自动扫描补录</span></li>
          <li><b>✓</b><span>笔记目录、阅读时间、相关推荐、版本历史可回滚</span></li>
          <li><b>✓</b><span>图库大图显示拍摄信息（相机、光圈、快门），不显示位置信息</span></li>
          <li><b>✓</b><span>音乐播放器 + LRC 同步歌词，点封面看歌词</span></li><li><b>✓</b><span>访问热力图整年一屏，点格子看当天访问次数</span></li><li><b>✓</b><span>链接带板块锚点，刷新或分享后直达对应板块</span></li></ul></article>
        <article class="intro-detail"><h3>🎨 装修中心</h3><p>外观在后台调整，无需写代码。</p><ul>
          <li><b>✓</b><span>四个主题包一键切换，可撤销；主色、圆角、密度可调</span></li>
          <li><b>✓</b><span>全站背景图与模糊/面板透明度滑杆，手机与电脑均生效</span></li>
          <li><b>✓</b><span>板块显隐、板块标题（中英文）、节日主题自动装饰</span></li>
          <li><b>✓</b><span>10 个视觉特效，支持季节自动开关，访客可自行开关</span></li>
          <li><b>✓</b><span>生日倒计时、生肖小动物蛋糕、生日纸屑</span></li><li><b>✓</b><span>卡片为细边框半透明毛玻璃，背景图可透出</span></li><li><b>✓</b><span>加载屏显示头像与站名；访客可清除本地记录</span></li></ul></article>
        <article class="intro-detail"><h3>💬 互动</h3><p>留言、订阅与友链互动。</p><ul>
          <li><b>✓</b><span>留言身份徽标：站长蓝标、开发者金标，无法冒充</span></li>
          <li><b>✓</b><span>邮箱订阅更新（带摘要封面）、留言回复邮件提醒、可退订</span></li>
          <li><b>✓</b><span>友链申请审核、友链失效检测、友链最新动态聚合</span></li>
          <li><b>✓</b><span>点赞、分享卡片、Ctrl + K 全站搜索、RSS</span></li><li><b>✓</b><span>带链接留言先审后发，垃圾留言自动拦截</span></li></ul></article>
        <article class="intro-detail"><h3>🗄️ 数据与备份</h3><p>数据为站点内文件，备份与迁移简单。</p><ul>
          <li><b>✓</b><span>无需数据库，内容存于 JSON 文件，复制文件即可备份</span></li>
          <li><b>✓</b><span>自动备份到邮箱（每天/每周）、恢复前先预览再确认</span></li>
          <li><b>✓</b><span>回收站 7 天可恢复、数据导入导出、部署体检</span></li>
          <li><b>✓</b><span>后台一键检查更新升级，数据和上传文件不被覆盖</span></li></ul></article>
        <article class="intro-detail"><h3>⚡ 性能与 SEO</h3><p>加载速度与搜索引擎收录。</p><ul>
          <li><b>✓</b><span>PWA：可安装到桌面，离线时显示提示页</span></li>
          <li><b>✓</b><span>图片懒加载 + Logo 占位、缩略图、首页短缓存</span></li>
          <li><b>✓</b><span>SEO 标题/描述/分享图、sitemap、结构化数据</span></li>
          <li><b>✓</b><span>中、英、日、韩四语言界面，访客可切换</span></li></ul></article>
        <article class="intro-detail"><h3>🔒 隐私与安全</h3><p>匿名统计与账号安全。</p><ul>
          <li><b>✓</b><span>匿名访问统计，可设保留天数，访客可退出统计</span></li>
          <li><b>✓</b><span>后台两种登录方式：密码或动态码，失败次数受限</span></li>
          <li><b>✓</b><span>数据目录禁止直读、上传图片剥除定位等元数据</span></li>
          <li><b>✓</b><span>隐私说明页列明记录内容与保存时长</span></li></ul></article>
      </div>
    </section>

    <section class="intro-section" id="compare">
      <div class="intro-section-head">
        <p class="intro-overline">COMPARISON</p>
        <h2>与同类方案对比</h2>
        <p>DSJIE 适合需要长期维护、又不想频繁改代码的个人主页。</p>
      </div>
      <div class="intro-table-wrap"><table class="intro-table">
        <thead><tr><th></th><th>DSJIE 个人主页</th><th>静态主页模板</th><th>博客系统</th></tr></thead>
        <tbody>
          <tr><td>改内容</td><td class="yes">后台改，板块化展示</td><td>改代码重新上传</td><td>后台写文章</td></tr>
          <tr><td>数据库</td><td class="yes">不需要，JSON 文件</td><td>不需要</td><td>通常要 MySQL</td></tr>
          <tr><td>外观</td><td class="yes">装修中心 + 主题包一键换</td><td>好看但难改</td><td>换主题、装插件</td></tr>
          <tr><td>定位</td><td class="yes">作品、笔记、图库、动态集中在一个主页</td><td>一张名片页</td><td>以文章为中心</td></tr>
          <tr><td>维护</td><td class="yes">后台一键升级，自动备份到邮箱</td><td>手动更新文件</td><td>升级+插件兼容</td></tr>
          <tr><td>适合谁</td><td class="yes">长期维护个人主页的用户</td><td>只放链接的人</td><td>专心写博客的人</td></tr>
        </tbody>
      </table></div>
      <p class="intro-table-hint">手机端可左右滑动查看完整表格。</p>
    </section>

    <section class="intro-section" id="changelog">
      <div class="intro-section-head">
        <p class="intro-overline">WHAT'S NEW</p>
        <h2>更新日志</h2>
        <p>完整记录在 <a href="https://github.com/DSJIE375/v2-DSJIE.Personal-homepage/releases" target="_blank" rel="noopener noreferrer" style="text-decoration:underline;text-underline-offset:3px">GitHub Releases</a>。</p>
      </div>
      <div class="intro-log">
        <article class="intro-log-item"><div><b>V2.8.17</b><small>最新版</small></div><p>新增地图距离：装修中心设置站长位置（高德 Key 站长自申请，留空用免费地图），一键获取经纬度、地图选点搜地名；前台左侧「看看我们相距多远」入口，访客定位后显示双方位置、连线与距离，近距离显示「就在身边」；访客经纬度记入访问记录，后台站内地图查看；修复手机图库点开大图，卡片图片撑满框框。</p></article>
        <article class="intro-log-item"><div><b>V2.8.16</b></div><p>动画流畅度优化，装修中心新增动画配置、访客外观可自选或关闭动画；背景图可定时自动更换；后台开关切换即生效；播放器居中对齐并补收起动画；全站滚动条悬停显示；介绍页毛玻璃；新装默认带开发者留言。</p></article>
        <article class="intro-log-item"><div><b>V2.8.15</b></div><p>前后台统一毛玻璃、加载屏更新、媒体库点击预览与分类筛选、添加音乐一步到位、浏览数对齐、清除本地记录自动刷新，全站文案改简洁官方语气，介绍页新增后台功能区。</p></article>
        <article class="intro-log-item"><div><b>V2.8.14</b></div><p>两轮全站体检修复：后台保存不覆盖新留言、数据损坏不清空、带链接留言先审后发、后台去掉左侧资料栏内容更宽、导航滚动条平时隐形、回顾热力图整年一屏大格子、分享长图与锚点定位修复、浏览数口径统一。</p></article>
        <article class="intro-log-item"><div><b>V2.8.13</b></div><p>开站清单、四个一键主题包、订阅邮件摘要封面、年度回顾分享长图、清除本地记录，介绍页与安装完成页焕新，并集中修复缓存、图片占位、留言计数、删除确认、SEO、空板块、备份预览与隐私说明等细节。</p></article>
        <article class="intro-log-item"><div><b>V2.8.12</b></div><p>PWA 优化（装到桌面、离线提示）、相册拍摄信息、年度回顾板块、媒体库老素材自动补录、背景模糊/透明度调节，后台设置去重。</p></article>
        <article class="intro-log-item"><div><b>V2.8.11</b></div><p>昵称与站点名分开、生日生肖小动物、10 个 JS 视觉特效 + 季节自动、订阅退订入口、小米橙配色。</p></article>
        <article class="intro-log-item"><div><b>V2.8.10</b></div><p>后台切换更顺滑、导航水滴滑块、全站细节打磨、多语言补齐英日韩。</p></article>
        <article class="intro-log-item"><div><b>V2.8.6</b><small>大整理</small></div><p>后台重做为 7 组导航、概览页、全局搜索、分享卡片、自动备份到邮箱、访客订阅、两步验证。老站数据零迁移。</p></article>
      </div>
    </section>

    <section class="intro-section" id="faq">
      <div class="intro-section-head">
        <p class="intro-overline">FAQ</p>
        <h2>常见问题</h2>
        <p>安装前的常见问题。</p>
      </div>
      <div class="intro-faq intro-faq-wide">
        <details><summary>需要数据库吗？虚拟主机能跑吗？</summary><p>不需要。PHP 8.0+ 空间即可（虚拟主机、宝塔服务器均可），上传文件后按安装向导填写即可。</p></details>
        <details><summary>手机上能管理吗？</summary><p>可以。后台手机端支持底部导航与滑动切换，发动态、传图、回留言、装修均可完成；前台可安装为 PWA。</p></details>
        <details><summary>我的数据存在哪？搬家麻烦吗？</summary><p>内容存于站点目录的 JSON 文件，图片在 uploads 文件夹。迁移时复制整个目录即可；后台支持自动备份到邮箱，恢复前可预览。</p></details>
        <details><summary>怎么升级？会不会把内容冲掉？</summary><p>后台「系统 → 版本升级」一键升级，或手动上传升级包。升级包不含数据与上传文件，内容、账号与设置均保留。升级前请先备份。</p></details>
        <details><summary>主题怎么换？不会代码能装修吗？</summary><p>装修中心提供四个主题包一键切换，也可调整主色、背景图、模糊与透明度、圆角和板块显隐，实时预览，无需写代码。</p></details>
        <details><summary>能商用吗？</summary><p>个人与商业场景均可使用，具体以仓库 LICENSE 为准，并保留版权信息。</p></details>
        <details><summary>板块太多用不上怎么办？</summary><p>新装默认只开启核心板块，其余在装修中心开关；空板块自动隐藏，有内容后自动显示。</p></details>
      </div>
    </section>
    <section class="intro-start" id="start">
      <div class="intro-section-head">
        <p class="intro-overline">GET STARTED</p>
        <h2>开始使用</h2>
        <p>PHP + 本地数据文件，不依赖 MySQL。完成安装向导后即可在后台维护内容。</p>
      </div>
      <div class="intro-steps">
        <article class="intro-step"><span class="intro-step-number">01</span><h3>准备 PHP 环境</h3><p>PHP 8.0+；准备网站目录及文件读写权限。</p></article>
        <article class="intro-step"><span class="intro-step-number">02</span><h3>安装并完善内容</h3><p>上传源码并完成安装，在后台填写介绍、技能与内容。</p></article>
        <article class="intro-step"><span class="intro-step-number">03</span><h3>调整并发布</h3><p>设置配色与板块显示，检查手机与桌面端效果后发布。</p></article>
      </div>
      <div class="intro-cta">
        <div><p class="intro-overline">MAKE IT YOURS</p><h2>开始搭建你的主页</h2><p>查看功能说明后，按安装指南部署。</p></div>
        <div class="intro-actions">
          <a class="intro-button intro-button-primary" href="https://github.com/DSJIE375/v2-DSJIE.Personal-homepage/releases" target="_blank" rel="noopener noreferrer">下载源码包</a>
          <a class="intro-button" href="../">返回首页</a>
          <a class="intro-button" href="#deployment">阅读安装指南</a>
        </div>
      </div>
    </section>

    <section class="intro-section intro-install" id="deployment">
      <div class="intro-install-hero">
        <p class="intro-overline">INSTALLATION & DEPLOYMENT</p>
        <h2>安装指南</h2>
        <p>新站按首次安装步骤操作，已有站点见升级部分。无需 MySQL 或 Composer。</p>
        <div class="intro-install-facts" aria-label="部署环境要求">
          <span><b>PHP</b> 8.0+</span>
          <span><b>数据库</b> 不需要 MySQL</span>
          <span><b>依赖</b> 不需要 Composer</span>
        </div>
        <div class="intro-actions intro-install-actions">
          <a class="intro-button intro-button-primary" href="https://github.com/DSJIE375/v2-DSJIE.Personal-homepage/releases" target="_blank" rel="noopener noreferrer">前往下载源码包 <span aria-hidden="true">↗</span></a>
        </div>
      </div>
      <div class="intro-install-paths" aria-label="选择部署类型">
        <a class="intro-install-path" href="#first-install"><small>新站点 · 首次部署</small><b>首次安装</b><span>查看环境准备与首次安装步骤 →</span></a>
        <a class="intro-install-path" href="#upgrade"><small>已有站点 · 版本升级</small><b>备份后覆盖升级</b><span>查看升级前检查与操作流程 →</span></a>
      </div>
      <div class="intro-install-layout">
        <nav class="intro-toc" aria-label="安装指南目录">
          <b>本页内容</b>
          <a href="#requirements">环境与准备</a>
          <a href="#first-install">首次部署</a>
          <a href="#permissions">目录权限</a>
          <a href="#server-rules">服务器安全规则</a>
          <a href="#after-install">安装完成后</a>
          <a href="#upgrade">已有站点升级</a>
          <a href="#troubleshooting">常见问题</a>
        </nav>
        <div class="intro-guide">
          <section class="intro-guide-part" id="requirements">
            <p class="intro-overline">01 · BEFORE YOU START</p>
            <h3>环境与准备</h3>
            <p>准备可运行 PHP 的空间或服务器，并确认可上传文件、修改目录权限。</p>
            <div class="intro-requirements">
              <div class="intro-requirement"><b>PHP</b><span>建议 PHP 8.0 或更高版本</span></div>
              <div class="intro-requirement"><b>数据库</b><span>不需要 MySQL，也不需要 Composer</span></div>
              <div class="intro-requirement"><b>建议扩展</b><span>fileinfo、openssl、mbstring、curl、gd</span></div>
              <div class="intro-requirement"><b>安装包</b><span>从 GitHub Releases 下载通用 ZIP 包</span></div>
            </div>
            <p>缺少建议扩展时，相关功能可能不可用：GD 用于图片处理；cURL 缺失时，更新检查改用 HTTPS Stream。</p>
          </section>

          <section class="intro-guide-part" id="first-install">
            <p class="intro-overline">02 · FIRST INSTALL</p>
            <h3>首次部署</h3>
            <ol class="intro-guide-steps">
              <li><b>下载并解压</b><span>从 <a href="https://github.com/DSJIE375/v2-DSJIE.Personal-homepage/releases" target="_blank" rel="noopener noreferrer">GitHub Releases</a> 下载最新版 <code>dsjie-universal-&lt;版本&gt;.zip</code>，在本地解压。</span></li>
              <li><b>上传到网站根目录</b><span>将解压后的程序文件上传到网站根目录（<code>index.php</code> 所在目录）。</span></li>
              <li><b>打开你的域名</b><span>首次访问进入 <code>install.php</code> 安装向导，按提示填写站点名称、管理员账号和密码。</span></li>
              <li><b>登录后台检查</b><span>安装后进入 <code>/admin/</code> 确认可正常登录。本项目没有默认管理员密码。</span></li>
            </ol>
            <div class="intro-callout"><b>密码建议</b><span>密码至少 6 位，建议使用更长、且未在其他网站使用过的密码。</span></div>
          </section>

          <section class="intro-guide-part" id="permissions">
            <p class="intro-overline">03 · FILE PERMISSIONS</p>
            <h3>确认运行目录可写</h3>
            <p>PHP 运行用户需对以下目录有写入权限。部分目录会在首次访问时自动创建。</p>
            <div class="intro-code-pills"><code>data/</code><code>uploads/</code><code>files/</code></div>
            <p>宝塔环境中 PHP-FPM 用户通常为 <code>www</code>，请按实际运行用户设置属主与权限，不要设为 <code>777</code>。可用项目提供的 <code>fixperm.sh</code> 辅助设置。</p>
          </section>

          <section class="intro-guide-part" id="server-rules">
            <p class="intro-overline">04 · SERVER PROTECTION</p>
            <h3>补充 Web 服务器安全规则</h3>
            <p>Apache 使用项目提供的 <code>data/.htaccess</code> 保护数据目录。Nginx 不读取该文件，请在站点配置中添加：</p>
            <pre><code>location ^~ /data/ { deny all; }
location ~* ^/(uploads|files)/.*\.php(?:$|/) { deny all; }</code></pre>
            <p>另请确认 <code>uploads/</code> 与 <code>files/</code> 中的 PHP 文件不会被执行。</p>
          </section>

          <section class="intro-guide-part" id="after-install">
            <p class="intro-overline">05 · AFTER INSTALL</p>
            <h3>安装完成后</h3>
            <ul class="intro-after-list">
              <li>删除 <code>install.php</code>，或限制其访问。</li>
              <li>登录后台，将示例资料替换为自己的简介、作品、笔记与联系方式。</li>
              <li>在装修中心设置主色、背景与显示板块。</li>
              <li>查看隐私说明及匿名统计设置。</li>
              <li>创建备份并保存到网站目录之外。</li>
            </ul>
          </section>

          <section class="intro-guide-part" id="upgrade">
            <p class="intro-overline">06 · EXISTING SITE</p>
            <h3>已有站点如何升级</h3>
            <p>升级前先备份，再用通用 ZIP 覆盖程序文件。升级包不含 <code>data/</code>、<code>uploads/</code>、<code>files/</code> 与 <code>config.php</code>，覆盖不会替换这些数据。</p>
            <ol class="intro-guide-steps">
              <li><b>先创建备份</b><span>在后台「备份恢复」创建备份，下载保存到站点目录之外。</span></li>
              <li><b>上传并覆盖</b><span>下载新版本 ZIP，解压后覆盖原网站根目录；不要先删除整个目录。</span></li>
              <li><b>检查新版本</b><span>访问前台与后台，确认页面正常并核对版本号。</span></li>
            </ol>
            <div class="intro-callout"><b>重要</b><span>如某版本说明要求数据迁移，以该版本说明为准。</span></div>
          </section>

          <section class="intro-guide-part" id="troubleshooting">
            <p class="intro-overline">07 · TROUBLESHOOTING</p>
            <h3>常见问题</h3>
            <div class="intro-faq">
              <details><summary>打开首页，提示还没安装好 / 安装失败</summary><p>通常是文件未传全，或网站目录不可写。确认文件完整上传并放开目录权限后，刷新重试。</p><details><summary>技术详情</summary><p>检查网站根目录与 <code>data/</code>、<code>uploads/</code>、<code>files/</code> 是否对 PHP 运行用户（如宝塔的 <code>www</code>）可写；确认源码包完整上传，也可执行一次 <code>sh fixperm.sh</code> 修权限。</p></details></details>
              <details><summary>后台登录成功，又被踢回登录页</summary><p>通常是服务器无法保存登录状态。先换浏览器并确认未禁用 Cookie；仍不行请联系主机商检查服务器设置。</p><details><summary>技术详情</summary><p>多与 PHP Session 目录不可写有关：检查 <code>session.save_path</code> 是否存在且对 PHP 运行用户可写，必要时联系主机商。</p></details></details>
              <details><summary>图片或音频传不上去</summary><p>先确认文件大小，再检查上传目录写权限。压缩文件后重试。</p><details><summary>技术详情</summary><p>检查 <code>uploads/</code> 写入权限，以及 PHP 的 <code>upload_max_filesize</code> 和 <code>post_max_size</code> 上限，改完重启 PHP。</p></details></details>
              <details><summary>升级完了，页面看起来还是旧样子</summary><p>通常是浏览器缓存了旧文件。强制刷新（电脑 Ctrl+F5，手机清理浏览器缓存）后重试。</p><details><summary>技术详情</summary><p>静态资源带版本号参数，一般会自动更新；若服务器开了 OPcache 且长时间不刷新，可在面板里重启 PHP 或清理 OPcache。</p></details></details>
              <details><summary>订阅/留言的提醒邮件收不到</summary><p>先检查垃圾邮件箱；仍未收到，通常是后台发信邮箱未配置完整。补全设置后发送测试邮件确认。</p><details><summary>技术详情</summary><p>检查后台 SMTP 服务器、端口、加密方式与授权码是否正确；确认订阅者已点确认链接（未确认不发提醒），且同一条内容只通知一次。</p></details></details>
            </div>
          </section>
        </div>
      </div>
    </section>
  </main>

  <footer class="intro-footer">
    <a class="intro-brand" href="#top" aria-label="返回介绍页顶部">
      <img class="intro-brand-logo" src="../assets/brand/dsjie-logo.svg" alt="">
      <span class="intro-brand-copy"><b>DSJIE. 个人主页</b><small>PERSONAL HOMEPAGE</small></span>
    </a>
    <span>本站用 DSJIE 搭建 · DSJIE 个人主页</span>
    <div class="intro-footer-links">
      <a href="../">返回首页</a>
      <a href="https://github.com/DSJIE375/v2-DSJIE.Personal-homepage/releases" target="_blank" rel="noopener noreferrer">下载</a>
      <a href="https://github.com/DSJIE375/v2-DSJIE.Personal-homepage" target="_blank" rel="noopener noreferrer">GitHub</a>
    </div>
  </footer>
</div>
<script>
(function(){
  var button = document.getElementById('introTheme');
  if (button) {
    button.addEventListener('click', function(){
      var dark = document.documentElement.getAttribute('data-intro-theme') !== 'dark';
      document.documentElement.setAttribute('data-intro-theme', dark ? 'dark' : 'light');
  if (!window.matchMedia || !window.matchMedia('(prefers-reduced-motion: reduce)').matches) document.documentElement.classList.add('intro-anim');
      var tc = document.getElementById('introThemeColor');
      if (tc) tc.setAttribute('content', dark ? '#0a0a0a' : '#ffffff');
      try { localStorage.setItem('dsjie_theme', dark ? 'dark' : 'light'); } catch (e) {}
    });
  }

  var sectionButtons = document.querySelectorAll('.intro-sections button');
  var previewFields = document.querySelectorAll('[data-preview-field]');
  sectionButtons.forEach(function(sectionButton){
    sectionButton.addEventListener('click', function(){
      sectionButtons.forEach(function(item){
        var active = item === sectionButton;
        item.classList.toggle('active', active);
        item.setAttribute('aria-pressed', active ? 'true' : 'false');
      });
      previewFields.forEach(function(field){
        var key = field.getAttribute('data-preview-field');
        var source = 'data-preview-' + key;
        field.textContent = sectionButton.getAttribute(source) || '';
      });
    });
  });

  var useCaseButtons = document.querySelectorAll('[data-usecase]');
  var useCaseData = {
    creator: {
      kicker:'CREATOR / PORTFOLIO',
      title:'作品、技能与联系方式集中展示',
      description:'项目介绍、封面与技能放在同一主页，访客可快速了解作品并找到联系入口。',
      tags:['作品','技能','联系方式'],
      previewTitle:'作品与个人介绍',
      previewSummary:'项目展示 · 技能标签 · 联系方式'
    },
    writer: {
      kicker:'WRITER / NOTES',
      title:'把经验整理成笔记',
      description:'文章与经验记录集中在笔记板块，支持站内阅读、RSS 订阅与全站搜索。',
      tags:['笔记','RSS 订阅','站内搜索'],
      previewTitle:'笔记与知识整理',
      previewSummary:'文章分类 · 站内阅读 · RSS 订阅'
    },
    life: {
      kicker:'LIFE / INTERESTS',
      title:'照片、动态与兴趣集中展示',
      description:'图库放照片，动态发近况，友链、下载与 App 板块展示常用资源。',
      tags:['图库','动态','友链与资源'],
      previewTitle:'生活记录与兴趣',
      previewSummary:'照片归档 · 日常动态 · 兴趣项目'
    }
  };
  var useCaseFields = document.querySelectorAll('[data-usecase-field]');
  var useCaseTags = document.querySelector('[data-usecase-tags]');
  useCaseButtons.forEach(function(useCaseButton){
    useCaseButton.addEventListener('click', function(){
      var selected = useCaseData[useCaseButton.getAttribute('data-usecase')];
      if (!selected) return;
      useCaseButtons.forEach(function(item){
        item.setAttribute('aria-pressed', item === useCaseButton ? 'true' : 'false');
      });
      useCaseFields.forEach(function(field){
        var key = field.getAttribute('data-usecase-field');
        var valueKey = key.replace(/-([a-z])/g, function(match, letter){ return letter.toUpperCase(); });
        field.textContent = selected[valueKey];
      });
      if (useCaseTags) {
        while (useCaseTags.firstChild) useCaseTags.removeChild(useCaseTags.firstChild);
        selected.tags.forEach(function(tag){
          var chip = document.createElement('span');
          chip.textContent = tag;
          useCaseTags.appendChild(chip);
        });
      }
    });
  });

  var adminPreview = document.querySelector('.intro-admin');
  if (adminPreview) {
    var swatches = adminPreview.querySelectorAll('[data-admin-swatch]');
    function demoInk(hex) {
      var n = parseInt(String(hex).replace('#', ''), 16);
      var r = (n >> 16) & 255, g = (n >> 8) & 255, b = n & 255;
      return (0.299 * r + 0.587 * g + 0.114 * b) > 150 ? '#111827' : '#ffffff';
    }
    function applySwatch(color) {
      adminPreview.style.setProperty('--admin-demo-accent', color);
      adminPreview.style.setProperty('--admin-demo-ink', demoInk(color));
    }
    var selectedSwatch = adminPreview.querySelector('[data-admin-swatch][aria-pressed="true"]');
    if (selectedSwatch) applySwatch(selectedSwatch.getAttribute('data-admin-swatch'));
    swatches.forEach(function(swatch){
      var color = swatch.getAttribute('data-admin-swatch');
      swatch.style.setProperty('--swatch-color', color);
      swatch.addEventListener('click', function(){
        applySwatch(color);
        swatches.forEach(function(item){
          item.setAttribute('aria-pressed', item === swatch ? 'true' : 'false');
        });
      });
    });

    var optionCycles = {
      radius: [
        {label:'小', value:'small'},
        {label:'中等', value:'medium'},
        {label:'大', value:'large'}
      ],
      density: [
        {label:'紧凑', value:'compact'},
        {label:'适中', value:'normal'},
        {label:'宽松', value:'relaxed'}
      ],
      modules: [
        {label:'全部显示', value:'all'},
        {label:'自定义', value:'custom'},
        {label:'隐藏部分', value:'minimal'}
      ]
    };
    adminPreview.querySelectorAll('[data-admin-option]').forEach(function(option){
      option.addEventListener('click', function(){
        var name = option.getAttribute('data-admin-option');
        var cycle = optionCycles[name];
        if (!cycle) return;
        var current = option.getAttribute('data-option-value');
        var index = cycle.findIndex(function(item){ return item.value === current; });
        var next = cycle[(index + 1) % cycle.length];
        option.setAttribute('data-option-value', next.value);
        option.querySelector('b').textContent = next.label;
        adminPreview.setAttribute('data-' + name, next.value);
      });
    });
  }
})();
</script>
<script>
(function(){
  if (!document.documentElement.classList.contains('intro-anim')) return;
  var targets = document.querySelectorAll('.intro-section-head,.intro-feature,.intro-usecase,.intro-module,.intro-operation,.intro-manage,.intro-step,.intro-cta,.intro-install-hero,.intro-install-path,.intro-guide-part,.intro-detail,.intro-table-wrap,.intro-log-item,.intro-shot,.intro-stat');
  if (!('IntersectionObserver' in window)) return;
  var io = new IntersectionObserver(function(entries){
    entries.forEach(function(entry){
      if (!entry.isIntersecting) return;
      var el = entry.target;
      var siblings = el.parentElement ? Array.prototype.indexOf.call(el.parentElement.children, el) : 0;
      el.style.animationDelay = Math.min(siblings, 7) * 45 + 'ms';
      el.classList.add('intro-in');
      io.unobserve(el);
    });
  }, {threshold: .08, rootMargin: '0px 0px -4% 0px'});
  targets.forEach(function(el){ el.classList.add('intro-reveal'); io.observe(el); });
})();
</script>
<script defer src="<?= asset_url('assets/js/scrollbar.js', '../') ?>"></script>
</body>
</html>
