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
$introBackgroundCss = '';
if ($backgroundImage !== '' && valid_resource_url($backgroundImage) && !preg_match('/[\x00-\x20\'"<>\\\\]/', $backgroundImage)) {
    if ($backgroundImage[0] === '/' && strpos($backgroundImage, '//') !== 0) {
        $backgroundImage = '../' . substr($backgroundImage, 1);
    }
    $introBackgroundCss = '<style>body.intro-page{background-image:linear-gradient(var(--intro-overlay),var(--intro-overlay)),url("'
        . $backgroundImage . '");background-size:cover;background-position:center;background-attachment:fixed;}</style>';
}
?>
<!doctype html>
<html lang="zh-CN" class="intro-root">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="description" content="DSJIE.个人主页项目介绍：展示个人介绍、作品、笔记、图库、动态等内容，并提供音乐播放器、主题装修和管理后台。">
<meta name="theme-color" content="#ffffff">
<title>DSJIE. 个人主页 · 项目介绍</title>
<script>
(function(){
  var saved = null;
  try { saved = localStorage.getItem('dsjie_theme'); } catch (e) {}
  var dark = saved === 'dark' || (saved !== 'light' && window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
  document.documentElement.setAttribute('data-intro-theme', dark ? 'dark' : 'light');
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
  --intro-tint:#f3f4f6;
  --intro-card:#fff;
  --intro-ink:#111827;
  --intro-muted:#6b7280;
  --intro-faint:#9ca3af;
  --intro-line:#e5e7eb;
  --intro-accent:#111827;
  --intro-accent-ink:#fff;
  --intro-shadow:0 20px 50px rgba(0,0,0,.10);
  --intro-overlay:rgba(255,255,255,.62);
  background:var(--intro-bg);
}
html.intro-root[data-intro-theme="dark"]{
  color-scheme:dark;
  --intro-bg:#0a0a0a;
  --intro-tint:#171717;
  --intro-card:#171717;
  --intro-ink:#f5f5f5;
  --intro-muted:#a3a3a3;
  --intro-faint:#737373;
  --intro-line:#2a2a2a;
  --intro-accent:#f5f5f5;
  --intro-accent-ink:#111827;
  --intro-shadow:0 20px 50px rgba(0,0,0,.48);
  --intro-overlay:rgba(0,0,0,.60);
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
.intro-page .intro-shell{width:min(1080px,calc(100% - 48px));margin:0 auto}
.intro-page .intro-header{height:74px;display:flex;align-items:center;justify-content:space-between;gap:24px;border-bottom:1px solid var(--intro-line)}
.intro-page .intro-brand{display:inline-flex;align-items:center;gap:10px;font-size:14px;font-weight:750;letter-spacing:.02em;white-space:nowrap}
.intro-page .intro-brand-logo{width:38px;height:38px;flex:0 0 38px;object-fit:contain;border-radius:9px}
.intro-page .intro-brand-copy{display:grid;gap:1px}
.intro-page .intro-brand-copy>b{font-size:13px;line-height:1.25}
.intro-page .intro-brand small{display:block;color:var(--intro-faint);font-size:8px;font-weight:600;letter-spacing:.12em}
.intro-page .intro-nav{display:flex;align-items:center;gap:22px;color:var(--intro-muted);font-size:11px}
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
.intro-page .intro-proof{margin-top:27px;display:flex;flex-wrap:wrap;gap:10px 17px;color:var(--intro-faint);font-size:10px}
.intro-page .intro-proof b{margin-right:4px;color:var(--intro-ink)}
.intro-page .intro-art{position:relative;min-width:0;padding:20px 11px 26px}
.intro-page .intro-browser{overflow:hidden;border:1px solid var(--intro-line);border-radius:18px;background:var(--intro-card);box-shadow:var(--intro-shadow)}
.intro-page .intro-browser-bar{height:39px;padding:0 13px;display:flex;align-items:center;justify-content:space-between;border-bottom:1px solid var(--intro-line);background:var(--intro-tint);color:var(--intro-faint);font-size:9px}
.intro-page .intro-dots{display:flex;gap:5px}
.intro-page .intro-dots i{width:7px;height:7px;border:1px solid var(--intro-line);border-radius:50%}
.intro-page .intro-preview{min-height:308px;padding:19px;display:grid;grid-template-columns:104px 48px minmax(0,1fr);gap:10px}
.intro-page .intro-demo-tip{padding:7px 12px;border-top:1px solid var(--intro-line);color:var(--intro-faint);font-size:8px;text-align:right}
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
.intro-page .intro-usecase-note{margin:12px 0 0;color:var(--intro-faint);font-size:9px;text-align:right}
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
.intro-page .intro-admin-mark{width:21px;height:21px;display:grid;place-items:center;border-radius:6px;background:var(--admin-demo-accent,var(--intro-accent));color:#fff}
.intro-page .intro-admin-save{margin-left:auto;padding:4px 8px;border:0;border-radius:5px;background:var(--admin-demo-accent,var(--intro-accent));color:#fff;font-size:7px}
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
.intro-page .intro-footer{min-height:72px;display:flex;align-items:center;justify-content:space-between;gap:16px;border-top:1px solid var(--intro-line);color:var(--intro-faint);font-size:9px}
.intro-page .intro-footer-links{display:flex;gap:15px}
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
  .intro-page .intro-header{height:64px}
  .intro-page .intro-nav{gap:11px}
  .intro-page .intro-nav>a{display:none}
  .intro-page .intro-theme{height:31px}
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
      <a href="#manage">管理与定制</a>
      <a href="#start">开始使用</a>
      <a href="#deployment">安装指南</a>
      <button class="intro-theme" id="introTheme" type="button" aria-label="切换明暗主题">◐ 主题</button>
    </nav>
  </header>

  <main id="top">
    <section class="intro-hero">
      <div class="intro-hero-copy">
        <p class="intro-kicker"><i></i> DSJIE. 个人主页 · V2.8.1-Thoroughly Refined Version</p>
        <h1>把个人介绍与作品，<br><span>放进一个主页。</span></h1>
        <p class="intro-lead">不只是放联系方式的个人名片：把作品、笔记、照片、动态和音乐放进自己的站点。访客浏览顺畅，站长也能在后台持续更新。</p>
        <div class="intro-actions">
          <a class="intro-button intro-button-primary" href="/">返回上一页</a>
          <a class="intro-button" href="https://github.com/DSJIE375/v2-DSJIE.Personal-homepage" target="_blank" rel="noopener noreferrer">查看项目源码</a>
        </div>
        <div class="intro-proof">
          <span><b>01</b> 无需 MySQL</span>
          <span><b>02</b> 10 个首页板块</span>
          <span><b>03</b> 桌面与手机适配</span>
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
              <button type="button" aria-pressed="false" data-preview-overline="COPYRIGHT" data-preview-heading="版权信息" data-preview-summary="站点说明 · 隐私政策 · 联系方式" data-preview-feature="版权与隐私说明">版权</button>
            </nav>
            <div class="intro-content" aria-live="polite">
              <div class="intro-content-heading"><small data-preview-field="overline">INTRODUCTION</small><b data-preview-field="heading">关于我</b><span data-preview-field="summary">个人介绍 · 技能 · 访问热力图</span></div>
              <div class="intro-skill"><small>PREVIEW</small><b data-preview-field="feature">技能标签与雷达图</b></div>
              <div class="intro-lines"><i></i><i></i><i></i></div>
            </div>
          </div>
          <div class="intro-demo-tip">试试点击左侧栏目，查看不同板块的展示内容</div>
        </div>
        <div class="intro-float intro-float-theme">装修中心配置主题</div>
        <div class="intro-float intro-float-music"><b>♫</b>音乐与同步歌词</div>
      </div>
    </section>

    <section class="intro-section" id="features">
      <div class="intro-section-head">
        <p class="intro-overline">DSJIE. PERSONAL HOMEPAGE</p>
        <h2>主页里实际包含什么</h2>
        <p>首页板块、访客工具和后台管理围绕个人主页的日常展示与维护展开。</p>
      </div>
      <div class="intro-features">
        <article class="intro-feature"><span class="intro-feature-icon">▤</span><h3>10 个首页板块</h3><p>关于、作品、笔记、图库、动态、友链、下载、留言、App 与版权，按板块组织个人内容。</p></article>
        <article class="intro-feature"><span class="intro-feature-icon">◎</span><h3>个人介绍与技能</h3><p>展示简介、技能标签和雷达图，也可配置近期状态、生日信息、社交方式与访问热力图。</p></article>
        <article class="intro-feature"><span class="intro-feature-icon">⌕</span><h3>搜索与导航</h3><p>桌面侧栏、手机导航和 Ctrl + K 全站搜索，帮助访客找到公开内容；另有 RSS 与 PWA 支持。</p></article>
        <article class="intro-feature"><span class="intro-feature-icon">♫</span><h3>音乐播放器与 LRC</h3><p>管理播放列表、曲目与 LRC 歌词；前台支持播放控制、循环模式和歌词同步。</p></article>
        <article class="intro-feature"><span class="intro-feature-icon">◒</span><h3>外观设置与移动浏览</h3><p>支持明暗主题和 MiSans 字体；站长设置整站主色，访客个人配色仅保存在自己的浏览器。</p></article>
        <article class="intro-feature"><span class="intro-feature-icon">⌂</span><h3>留言、隐私与维护</h3><p>包括访客留言、匿名统计、隐私说明与可选退出统计入口；后台还提供备份恢复和版本更新中心。</p></article>
      </div>
    </section>

    <section class="intro-section" id="use-cases">
      <div class="intro-section-head">
        <p class="intro-overline">MAKE IT YOUR OWN</p>
        <h2>先想好你要展示什么</h2>
        <p>每个人的主页用途都不一样。点选一个方向，看看 DSJIE. 个人主页能如何组织你的内容。</p>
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
            <h3 data-usecase-field="title">让作品、技能与联系方式一目了然</h3>
            <p data-usecase-field="description">把项目介绍、封面和技能放在同一个主页。访客能快速了解你做过什么，也能找到你的社交与联系入口。</p>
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
        <p class="intro-usecase-note">交互体验仅用于预览，不会更改站点设置</p>
      </div>
    </section>

    <section class="intro-section intro-modules" id="modules">
      <div class="intro-section-head">
        <p class="intro-overline">YOUR CONTENT, ORGANIZED</p>
        <h2>十个板块，覆盖主页日常展示</h2>
        <p>从认识你、浏览作品，到获取资源和联系交流，内容按清晰的主题分区呈现。</p>
      </div>
      <div class="intro-module-grid">
        <article class="intro-module"><span class="intro-module-num">01</span><div><h3>关于</h3><p>介绍个人信息、兴趣与技能，可展示技能标签、雷达图、近期状态、生日信息和访问热力图。</p></div></article>
        <article class="intro-module"><span class="intro-module-num">02</span><div><h3>作品</h3><p>整理项目介绍、封面、说明与标签，访客可以查看作品详情并前往相关链接。</p></div></article>
        <article class="intro-module"><span class="intro-module-num">03</span><div><h3>笔记</h3><p>发布文章与经验记录，支持站内阅读，并可通过 RSS 订阅公开笔记。</p></div></article>
        <article class="intro-module"><span class="intro-module-num">04</span><div><h3>图库</h3><p>集中展示图片内容，适合记录摄影、设计和日常创作。</p></div></article>
        <article class="intro-module"><span class="intro-module-num">05</span><div><h3>动态</h3><p>发布简短近况和更新，让主页除了长期内容也能呈现近期活动。</p></div></article>
        <article class="intro-module"><span class="intro-module-num">06</span><div><h3>友链</h3><p>展示朋友或常访问的网站，补充名称、简介与站点地址。</p></div></article>
        <article class="intro-module"><span class="intro-module-num">07</span><div><h3>下载</h3><p>整理可供访客获取的文件与资源，并通过后台维护对应信息。</p></div></article>
        <article class="intro-module"><span class="intro-module-num">08</span><div><h3>留言</h3><p>为访客提供留言交流入口，站长可以在后台查看和管理留言。</p></div></article>
        <article class="intro-module"><span class="intro-module-num">09</span><div><h3>App</h3><p>展示应用介绍与下载入口，让个人开发的应用也有专属展示位置。</p></div></article>
        <article class="intro-module"><span class="intro-module-num">10</span><div><h3>版权</h3><p>展示版权与站点相关信息，并可提供隐私说明入口及说明文字。</p></div></article>
      </div>
    </section>

    <section class="intro-section">
      <div class="intro-section-head">
        <p class="intro-overline">BUILT FOR DAILY USE</p>
        <h2>展示之外，也考虑维护与访客体验</h2>
        <p>常用内容、外观和站点维护能力都能在后台找到对应入口。</p>
      </div>
      <div class="intro-operations">
        <article class="intro-operation"><b>内容持续更新</b><p>通过后台管理站点资料、各板块内容和访客留言，不必每次改内容都直接编辑页面代码。</p></article>
        <article class="intro-operation"><b>外观按需调整</b><p>在装修中心设置整站主色、背景、圆角、内容密度、板块显示状态与标题。</p></article>
        <article class="intro-operation"><b>音乐与歌词</b><p>管理播放器曲目和 LRC 歌词；访客可在浏览主页时播放音乐并查看同步歌词。</p></article>
        <article class="intro-operation"><b>查找与订阅</b><p>访客可以用 Ctrl + K（Mac 上为 ⌘ + K）搜索公开内容，也可通过 RSS 订阅笔记。</p></article>
        <article class="intro-operation"><b>隐私与统计</b><p>提供隐私说明和匿名统计设置，可配置数据保留时间及访客退出统计入口。</p></article>
        <article class="intro-operation"><b>站点维护工具</b><p>后台提供备份恢复、站点体检、账号管理和版本更新检查。</p></article>
      </div>
    </section>

    <section class="intro-section" id="manage">
      <div class="intro-manage">
        <div class="intro-manage-copy">
          <p class="intro-overline">ADMIN & APPEARANCE</p>
          <h2>后台管理内容，<br><span>装修中心管理外观</span></h2>
          <p>从站点资料、作品和留言，到音乐曲目与站点备份，都可以在后台维护。装修中心还可设置整站主色、圆角、内容密度、板块显隐和板块标题。</p>
          <ul class="intro-checks">
            <li><b>✓</b><span>主色为空时使用默认黑白灰配色</span></li>
            <li><b>✓</b><span>自定义主色会用于主题背景、文字和组件色</span></li>
            <li><b>✓</b><span>访客自选配色仅保存在访客自己的浏览器</span></li>
            <li><b>✓</b><span>备份恢复和版本检查集中管理</span></li>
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

    <section class="intro-start" id="start">
      <div class="intro-section-head">
        <p class="intro-overline">GET STARTED</p>
        <h2>部署后，逐步填充你的主页</h2>
        <p>项目使用 PHP 和本地数据文件，不依赖 MySQL；按照安装向导配置后即可进入后台维护内容。</p>
      </div>
      <div class="intro-steps">
        <article class="intro-step"><span class="intro-step-number">01</span><h3>准备 PHP 环境</h3><p>PHP 8.0+ 推荐；准备网站目录和对应的文件读写权限。</p></article>
        <article class="intro-step"><span class="intro-step-number">02</span><h3>安装并完善内容</h3><p>上传源码、完成安装，然后在后台设置个人介绍、技能和各类内容。</p></article>
        <article class="intro-step"><span class="intro-step-number">03</span><h3>调整并发布</h3><p>设置配色和板块显示，在手机与桌面端检查页面后分享主页。</p></article>
      </div>
      <div class="intro-cta">
        <div><p class="intro-overline">MAKE IT YOURS</p><h2>准备好搭建自己的主页了吗？</h2><p>先了解真实功能，再按指南开始部署。</p></div>
        <div class="intro-actions">
          <a class="intro-button intro-button-primary" href="/">返回上一页</a>
          <a class="intro-button" href="#deployment">阅读安装指南</a>
        </div>
      </div>
    </section>

    <section class="intro-section intro-install" id="deployment">
      <div class="intro-install-hero">
        <p class="intro-overline">INSTALLATION & DEPLOYMENT</p>
        <h2>一步一步，把主页部署起来</h2>
        <p>新站按首次安装步骤操作；已有站点请看升级部分。项目不需要 MySQL 或 Composer，部署完成后即可通过后台管理主页内容。</p>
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
        <a class="intro-install-path" href="#first-install"><small>新站点 · 首次部署</small><b>从安装包开始搭建</b><span>查看环境准备与首次安装步骤 →</span></a>
        <a class="intro-install-path" href="#upgrade"><small>已有站点 · 版本升级</small><b>先备份，再安全覆盖</b><span>查看升级前检查与操作流程 →</span></a>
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
            <p>先准备可运行 PHP 的网站空间或服务器，并确认可以上传文件、修改目录权限和访问站点管理面板。</p>
            <div class="intro-requirements">
              <div class="intro-requirement"><b>PHP</b><span>建议 PHP 8.0 或更高版本</span></div>
              <div class="intro-requirement"><b>数据库</b><span>不需要 MySQL，也不需要 Composer</span></div>
              <div class="intro-requirement"><b>建议扩展</b><span>fileinfo、openssl、mbstring、curl、gd</span></div>
              <div class="intro-requirement"><b>安装包</b><span>从 GitHub Releases 下载通用 ZIP 包</span></div>
            </div>
            <p>缺少部分建议扩展时，相关功能可能回退或不可用；例如 GD 用于图片处理，cURL 缺失时更新检查会尝试 HTTPS Stream。</p>
          </section>

          <section class="intro-guide-part" id="first-install">
            <p class="intro-overline">02 · FIRST INSTALL</p>
            <h3>首次部署</h3>
            <ol class="intro-guide-steps">
              <li><b>下载并解压</b><span>从 <a href="https://github.com/DSJIE375/v2-DSJIE.Personal-homepage/releases" target="_blank" rel="noopener noreferrer">GitHub Releases</a> 下载最新版 <code>dsjie-universal-&lt;版本&gt;.zip</code>，在本地解压。</span></li>
              <li><b>上传到网站根目录</b><span>把解压后的程序文件上传到网站根目录，也就是 <code>index.php</code> 所在的目录。</span></li>
              <li><b>打开你的域名</b><span>首次访问会进入 <code>install.php</code> 安装向导，按页面提示填写站点名称、管理员账号和密码。</span></li>
              <li><b>登录后台检查</b><span>安装完成后进入 <code>/admin/</code>，确认站点可以正常访问。项目没有通用默认管理员密码。</span></li>
            </ol>
            <div class="intro-callout"><b>密码建议</b><span>设置至少 6 位密码，建议使用更长且未在其他网站使用过的唯一密码。</span></div>
          </section>

          <section class="intro-guide-part" id="permissions">
            <p class="intro-overline">03 · FILE PERMISSIONS</p>
            <h3>确认运行目录可写</h3>
            <p>PHP 网站运行用户需要对以下目录有适当写入权限。首次访问时部分目录会自动创建，但服务器仍需允许 PHP 写入。</p>
            <div class="intro-code-pills"><code>data/</code><code>uploads/</code><code>files/</code></div>
            <p>宝塔等面板环境中，常见 PHP-FPM 用户为 <code>www</code>。请按服务器实际运行用户设置属主和权限。不要把目录设为 <code>777</code>；项目提供 <code>fixperm.sh</code> 作为权限辅助脚本。</p>
          </section>

          <section class="intro-guide-part" id="server-rules">
            <p class="intro-overline">04 · SERVER PROTECTION</p>
            <h3>补充 Web 服务器安全规则</h3>
            <p>Apache 环境使用项目提供的 <code>data/.htaccess</code> 保护数据目录。Nginx 不读取 <code>.htaccess</code>，可在站点配置中添加以下规则：</p>
            <pre><code>location ^~ /data/ { deny all; }
location ~* ^/(uploads|files)/.*\.php(?:$|/) { deny all; }</code></pre>
            <p>还要确认 <code>uploads/</code> 与 <code>files/</code> 中的 PHP 文件不会被服务器执行。</p>
          </section>

          <section class="intro-guide-part" id="after-install">
            <p class="intro-overline">05 · AFTER INSTALL</p>
            <h3>安装完成后建议做这些</h3>
            <ul class="intro-after-list">
              <li>删除安装向导 <code>install.php</code>，或按服务器策略限制访问。</li>
              <li>登录后台，把示例资料替换成自己的简介、作品、笔记和联系方式。</li>
              <li>前往装修中心设置主色、背景和要显示的板块。</li>
              <li>查看隐私说明及匿名统计设置。</li>
              <li>创建站点备份，并保存到网站目录之外。</li>
            </ul>
          </section>

          <section class="intro-guide-part" id="upgrade">
            <p class="intro-overline">06 · EXISTING SITE</p>
            <h3>已有站点如何升级</h3>
            <p>升级前先备份，再用同一份通用 ZIP 覆盖程序文件。升级包不包含站点真实的 <code>data/</code>、<code>uploads/</code>、<code>files/</code> 和 <code>config.php</code>，正常覆盖不会替换这些数据。</p>
            <ol class="intro-guide-steps">
              <li><b>先创建备份</b><span>从后台「备份恢复」创建备份，并下载保存到站点目录之外。</span></li>
              <li><b>上传并覆盖</b><span>下载 Releases 中的新版本 ZIP，解压后覆盖到原网站根目录；不要先删除整个网站目录。</span></li>
              <li><b>检查新版本</b><span>访问前台和后台，确认页面正常，再查看版本号。</span></li>
            </ol>
            <div class="intro-callout"><b>重要</b><span>若某个版本的更新说明明确要求数据迁移，请以该版本说明为准。</span></div>
          </section>

          <section class="intro-guide-part" id="troubleshooting">
            <p class="intro-overline">07 · TROUBLESHOOTING</p>
            <h3>常见问题</h3>
            <div class="intro-faq">
              <details><summary>首页提示配置未生成或安装失败</summary><p>检查网站根目录是否可写、PHP 运行用户是否有权限，并确认源码包完整上传。</p></details>
              <details><summary>后台登录后又回到登录页</summary><p>通常与 PHP Session 目录不可写有关。检查主机 Session 配置和运行用户权限；必要时联系主机商。</p></details>
              <details><summary>图片或音频上传失败</summary><p>检查 <code>uploads/</code> 写入权限，以及 PHP 的 <code>upload_max_filesize</code> 和 <code>post_max_size</code> 限制。</p></details>
              <details><summary>升级后样式看起来没有变化</summary><p>浏览器可能还在使用旧静态资源缓存，尝试强制刷新后再检查。</p></details>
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
    <span>由 DSJIE 个人主页项目制作</span>
    <div class="intro-footer-links">
      <a href="/">返回上一页</a>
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
      title:'让作品、技能与联系方式一目了然',
      description:'把项目介绍、封面和技能放在同一个主页。访客能快速了解你做过什么，也能找到你的社交与联系入口。',
      tags:['作品','技能','联系方式'],
      previewTitle:'作品与个人介绍',
      previewSummary:'项目展示 · 技能标签 · 联系方式'
    },
    writer: {
      kicker:'WRITER / NOTES',
      title:'把零散经验，沉淀成可持续阅读的笔记',
      description:'用笔记板块整理文章和经验记录，访客可以站内阅读，也能通过 RSS 订阅公开内容；全站搜索让旧文章更容易被找到。',
      tags:['笔记','RSS 订阅','站内搜索'],
      previewTitle:'笔记与知识整理',
      previewSummary:'文章分类 · 站内阅读 · RSS 订阅'
    },
    life: {
      kicker:'LIFE / INTERESTS',
      title:'让照片、动态和兴趣，慢慢拼成个人空间',
      description:'用图库记录影像，用动态分享近况，再加上友链、下载或 App 板块，把兴趣项目和常用资源一起展示。',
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
    var selectedSwatch = adminPreview.querySelector('[data-admin-swatch][aria-pressed="true"]');
    if (selectedSwatch) {
      adminPreview.style.setProperty('--admin-demo-accent', selectedSwatch.getAttribute('data-admin-swatch'));
    }
    swatches.forEach(function(swatch){
      var color = swatch.getAttribute('data-admin-swatch');
      swatch.style.setProperty('--swatch-color', color);
      swatch.addEventListener('click', function(){
        adminPreview.style.setProperty('--admin-demo-accent', color);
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
</body>
</html>
