<?php
/** DSJIE 个人主页 - 前台入口（头部 + 桌面侧栏；公共装配见 setup.php） */
require __DIR__ . '/setup.php';
require_once __DIR__ . '/lib_visits.php';
require_once __DIR__ . '/inc/music.php';
if (empty($_GET['preview'])) visit_log(); // 访问统计（后台装修预览不计数）
// 站点 Logo：微信分享卡 og:image + 浏览器标签页图标共用；未填 → 回退字母图标
$lgraw = trim((string)($s['logo'] ?? ''));
$lgicon = is_img_url($lgraw) ? $lgraw : '';
?>
<!DOCTYPE html>
<html lang="zh-CN" data-density="<?= e($ui['density']) ?>" data-motion="<?= e($ui['motion'] === 'off' ? 'off' : 'on') ?>">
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
<?php endif; ?><meta name='theme-color' content='#ffffff' media='(prefers-color-scheme: light)'>
<meta name='theme-color' content='#0a0a0a' media='(prefers-color-scheme: dark)'>
<link rel="manifest" href="manifest.json">
<link rel="apple-touch-icon" sizes="180x180" href="assets/brand/dsjie-icon-192.png">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="<?= e($s['name']) ?>">
<link rel="alternate" type="application/rss+xml" title="<?= e($s['seo_title'] ?: $s['name']) ?> 笔记 RSS" href="feed.php">
<link rel='icon' href='<?= $lgicon !== '' ? e($lgicon) : "data:image/svg+xml,<svg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 64 64%22><rect width=%2264%22 height=%2264%22 rx=%2214%22 fill=%22%23111827%22/><text x=%2232%22 y=%2244%22 font-size=%2236%22 font-family=%22Arial%22 font-weight=%22bold%22 fill=%22white%22 text-anchor=%22middle%22>D</text></svg>" ?>'>
<link rel='stylesheet' href='assets/style.css?v=6'>
<link rel='stylesheet' href='assets/gbar.css?v=1'>
<link rel='stylesheet' href='assets/extra.css?v=42'>
<link rel='stylesheet' href='assets/misans/MiSans.min.css'>
<link rel='stylesheet' href='assets/patch.css?v=18'>
<link rel='stylesheet' href='assets/birthday.css?v=8'>
<link rel='stylesheet' href='assets/ui.css?v=1'>
<link rel='stylesheet' href='assets/music.css?v=8'>
<link rel='stylesheet' href='assets/v3.css?v=285'>
<?= $theme_css ?>
<?= $ui_css ?>
<?= $ui_js ?>
<?= $i18n_js ?>
<?= $stat_js ?>
<script>
(function(){
  var KEY='dsjie_theme';
  var saved=null; try{saved=localStorage.getItem(KEY);}catch(e){}
  var mode=saved||((window.__UI&&window.__UI.default_theme)||'system');
  var dark=mode==='dark'||(mode==='system'&&window.matchMedia&&window.matchMedia('(prefers-color-scheme: dark)').matches);
  document.documentElement.setAttribute('data-theme', dark?'dark':'light');
  window.__themeMode=mode;
})();
</script>
<style>
/*DSJIE-STYLE*/
body{font-weight:var(--fw,700);-webkit-text-stroke:var(--fws,0px) currentColor;}
</style>
<script>/*DSJIE-LOOK*/(function(){
/* 访客外观偏好：与后台「装修中心」的站点默认值叠加，只存在访客自己的浏览器里 */
var d=document.documentElement;
function ls(k){try{return localStorage.getItem(k)||'';}catch(e){return '';}}
function mix(a,b,r){function h(x,i){return parseInt(x.substr(i,2),16);}
var ar=h(a,1),ag=h(a,3),ab=h(a,5),br=h(b,1),bg=h(b,3),bb=h(b,5);
function p(n){n=Math.max(0,Math.min(255,Math.round(n)));return (n<16?'0':'')+n.toString(16);}
return '#'+p(ar*r+br*(1-r))+p(ag*r+bg*(1-r))+p(ab*r+bb*(1-r));}
function rgba(hex,a){return 'rgba('+parseInt(hex.substr(1,2),16)+','+parseInt(hex.substr(3,2),16)+','+parseInt(hex.substr(5,2),16)+','+a+')';}
function luminance(hex){
  var c=[];
  for(var i=1;i<=5;i+=2){var v=parseInt(hex.substr(i,2),16)/255;c.push(v<=.04045?v/12.92:Math.pow((v+.055)/1.055,2.4));}
  return .2126*c[0]+.7152*c[1]+.0722*c[2];
}
function contrastRatio(a,b){
  var x=luminance(a),y=luminance(b);
  return (Math.max(x,y)+.05)/(Math.min(x,y)+.05);
}
function contrastText(hex){
  return contrastRatio(hex,'#111827')>=contrastRatio(hex,'#ffffff')?'#111827':'#ffffff';
}
function contrastTone(safe,other,bg,minimum){
  if(contrastRatio(other,bg)>=minimum)return other;
  var lo=0,hi=1;
  for(var i=0;i<24;i++){
    var mid=(lo+hi)/2;
    if(contrastRatio(mix(safe,other,mid),bg)>=minimum)hi=mid;else lo=mid;
  }
  return mix(safe,other,hi);
}
function applyAccent(hex){
  var vars=['--bg','--tint','--card','--t1','--t2','--t3','--overlay-t1','--overlay-t2','--border','--btnbg','--btntx','--navon','--navtx','--winbord','--accent','--accent-tx','--hme','--hml1','--hml2','--hml3','--hml4','--shadow','--sh8','--sh14','--sh18','--rdfill'];
  if(!/^#[0-9a-fA-F]{6}$/.test(hex||'')){ for(var i=0;i<vars.length;i++) d.style.removeProperty(vars[i]); window.__dsjieAccent=''; return; }
  var dark=d.getAttribute('data-theme')==='dark';
  var lightBg=mix(hex,'#ffffff',.08),lightTint=mix(hex,'#ffffff',.16),lightCard=mix(hex,'#ffffff',.06);
  var darkBg=mix(hex,'#0a0a0a',.16),darkTint=mix(hex,'#171717',.24),darkCard=mix(hex,'#171717',.13);
  var textBg=dark?darkBg:lightTint;
  if(dark&&luminance(darkTint)>luminance(textBg))textBg=darkTint;
  if(dark&&luminance(darkCard)>luminance(textBg))textBg=darkCard;
  var safeText=dark?'#ffffff':'#000000';
  var t1=contrastTone(safeText,hex,textBg,7),t2=contrastTone(t1,textBg,textBg,4.5),t3=contrastTone(t1,textBg,textBg,3);
  var overlayT1=contrastTone('#ffffff',hex,'#404040',7),overlayT2=contrastTone(overlayT1,'#404040','#404040',4.5);
  var tx=contrastText(hex);
  var accentHex=dark?mix(hex,'#ffffff',.70):hex;
  var accentTx=contrastText(accentHex);
  var m = dark ? {
    '--bg':darkBg,'--tint':darkTint,'--card':darkCard,
    '--t1':t1,'--t2':t2,'--t3':t3,
    '--overlay-t1':overlayT1,'--overlay-t2':overlayT2,
    '--border':mix(hex,'#2a2a2a',.55),'--btnbg':hex,'--btntx':tx,'--navon':hex,'--navtx':tx,
    '--winbord':mix(hex,'#333333',.5),'--accent':mix(hex,'#ffffff',.70),
    '--shadow':'0 20px 50px '+rgba(hex,.40),'--sh8':'0 6px 18px '+rgba(hex,.16),
    '--sh14':'0 18px 40px '+rgba(hex,.30),'--sh18':'0 1px 3px '+rgba(hex,.30),'--rdfill':rgba(hex,.30),
    '--hme':mix(hex,'#171717',.12),'--hml1':mix(hex,'#171717',.28),'--hml2':mix(hex,'#171717',.48),
    '--hml3':mix(hex,'#171717',.68),'--hml4':mix(hex,'#ffffff',.82)
  } : {
    '--bg':lightBg,'--tint':lightTint,'--card':lightCard,
    '--t1':t1,'--t2':t2,'--t3':t3,
    '--overlay-t1':overlayT1,'--overlay-t2':overlayT2,
    '--border':mix(hex,'#e5e7eb',.48),'--btnbg':hex,'--btntx':tx,'--navon':hex,'--navtx':tx,
    '--winbord':mix(hex,'#ececec',.5),'--accent':hex,
    '--shadow':'0 20px 50px '+rgba(hex,.12),'--sh8':'0 6px 18px '+rgba(hex,.10),
    '--sh14':'0 18px 40px '+rgba(hex,.16),'--sh18':'0 1px 3px '+rgba(hex,.20),'--rdfill':rgba(hex,.18),
    '--hme':mix(hex,'#ffffff',.05),'--hml1':mix(hex,'#ffffff',.18),'--hml2':mix(hex,'#ffffff',.36),
    '--hml3':mix(hex,'#ffffff',.60),'--hml4':hex
  };
  for(var k in m) d.style.setProperty(k,m[k]);
  d.style.setProperty('--accent-tx',accentTx);
  window.__dsjieAccent=hex;
}
window.__dsjieApplyAccent=applyAccent;
try{
  localStorage.removeItem('dsjie_font');
  var fwv=ls('dsjie_fw'); if(fwv&&fwv!=='700'){d.style.setProperty('--fw',fwv);var wvn=parseInt(fwv,10);d.style.setProperty('--fws',(wvn>700?((wvn-700)*0.85/300).toFixed(2):0)+'px');}
  var fsz=ls('dsjie_fs'); if(fsz&&fsz!=='100') d.style.setProperty('--fz',String(parseInt(fsz,10)/100));
  var lhv=ls('dsjie_lh'); if(lhv&&lhv!=='100') d.style.setProperty('--lhs',String(parseInt(lhv,10)/100));
  var ac=ls('dsjie_accent'); if(ac) applyAccent(ac);
}catch(e){}
})();</script>
</head>
<body>
<a class="skip-link" href="#dsjieMain">跳到主要内容</a>
<div class="loader"><div class="ring"></div></div>
<div class="stage">
  <div class="desk">
    <div class="window">
      <div class="winbar">
        <div class="dots"><i></i><i></i><i></i></div>
        <div class="wintitle"><?= e($s['seo_title']) ?></div>
        <button class="theme-btn font-btn" id="fontBtnDesk" aria-label="外观设置">Aa</button><button class="theme-btn" id="themeBtnDesk" aria-label="切换主题"><?= $themetog ?></button>
      </div>
      <div class="winbody">
        <aside class="side">
          <div class="avatar"><?= avatar_markup($s) ?></div>
          <div class="dname"><?= e($s['name']) ?></div>
          <p class="dslogan"><span class="typer" data-typed><?= e($sl1) ?></span><i class="caret"></i></p>
          <?= $hero_now_html ?>
          <?php if ($welcome !== ''): ?><p class="dwelcome"><?= e($welcome) ?></p><?php endif; ?>
          <div class="btnrow">
            <button class="contact" data-curl="<?= e($s['contact_url']) ?>"><?= e($s['contact_text']) ?></button>
            <?php if ($blog_text !== ''): ?><button class="contact blogbtn" data-curl="<?= e($blog_url) ?>"><?= e($blog_text) ?></button><?php endif; ?>
          </div>
          <div class="socials"><?= $socials_html ?></div>
          <div class="online-count">当前还有 <strong data-online-count>0</strong> 人在浏览 · 累计浏览 <strong data-visit-total><?= (int)visit_counter_total() ?></strong> 次</div>
          <?= $icp_html ?>
          <div class="privrow"><a class="privlink" href="privacy.php">隐私说明</a><span>·</span><a class="privlink" href="feed.php">RSS</a><span>·</span><a class="privlink" href="introduce">项目介绍</a></div>
        </aside>