<?php
require_once __DIR__ . '/boot.php';
/**
 * 访客隐私说明
 * ------------------------------------------------------------------
 * - 如实说明本站记录了什么、为什么记录、保存多久、怎么退出
 * - ?optout=1 退出匿名统计：清除本机匿名 ID、删除服务端对应该 ID 的事件，
 *   并写入退出 Cookie（analytics.php / app.js 会尊重它）
 * - 页面样式与全站一致，支持明暗主题与手机端
 */
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/inc/security.php';
require_once __DIR__ . '/inc/i18n.php';
require_once __DIR__ . '/theme.php';

sec_headers();

$data = load_data();
$site = (array)($data['site'] ?? []);
$siteName = trim((string)($site['name'] ?? '')) ?: 'DSJIE';
$siteLogo = trim((string)($site['logo'] ?? '')) ?: 'assets/brand/dsjie-logo.svg';
// 2.8.2：统一走 site_theme_css()，没设主色也给一整套色板（否则按钮白底白字）
$privacyThemeCss = site_theme_css($site);
$contactUrl = trim((string)($site['contact_url'] ?? ''));
$contactText = trim((string)($site['contact_text'] ?? '联系站长'));
$cfg = privacy_config();
$retainVisits = max(1, (int)($cfg['retention_days'] ?? 180));
$retainEvents = max(1, (int)($cfg['analytics_retention_days'] ?? 90));
// 站点设置里若单独配了统计保留天数，以它为准（与实际清理口径一致）
$siteRetain = (int)($site['stats_retention_days'] ?? 0);
if ($siteRetain > 0) $retainVisits = max(1, $siteRetain);
// 隐私页不对外展示精确版本号（减少针对已知版本的扫描）
$thirdParty = [];
if (trim((string)($site['stat_baidu'] ?? '')) !== '') $thirdParty[] = '百度统计';
if (trim((string)($site['stat_google'] ?? '')) !== '') $thirdParty[] = 'Google Analytics';
if (trim((string)($site['stat_cf_analytics'] ?? '')) !== '') $thirdParty[] = 'Cloudflare Web Analytics';
$geoRemote = defined('GEOIP_REMOTE_ENABLED') && GEOIP_REMOTE_ENABLED === true;

$optedOut = isset($_GET['optout']);
$optoutDone = false;
if ($optedOut) {
    $v = strtolower((string)($_GET['v'] ?? ''));
    $v = (string)preg_replace('/[^a-f0-9]/', '', $v);
    if ($v !== '') privacy_forget_visitor($v);
    @setcookie('dsjie_optout', '1', [
        'expires' => time() + 86400 * 365, 'path' => '/',
        'secure' => sec_is_https(), 'httponly' => false, 'samesite' => 'Lax',
    ]);
    $optoutDone = true;
}

/** 本地存储条目表 */
$storageRows = [
    ['dsjie_theme', '主题偏好（浅色 / 深色）', '本机'],
    ['dsjie_fw / dsjie_fs / dsjie_lh', '外观偏好：字重、字号、行距', '本机'],
    ['dsjie_accent', '外观偏好：你自己选的主色（留空=跟随站点）', '本机'],
    ['dsjie_bg_blur / dsjie_bg_panel', '外观偏好：背景模糊程度、面板透明度', '本机'],
    ['dsjie_fx', '视觉特效开关（你自己开/关的特效）', '本机'],
    ['dsjie_lang', '语言偏好', '本机'],
    ['dsjie_analytics_visitor', '匿名统计 ID（随机生成，无法反查到人）', '本机 + 统计事件'],
    ['dsjie_uid', '匿名访客 ID（随机生成，用于点赞去重等）', '本机'],
    ['dsjie_votes', '你点过赞的内容记录（避免重复点）', '本机'],
    ['dsjie_guestbook_v1', '留言列表的本机缓存（打开留言板更快）', '本机'],
    ['dsjie_tour_v6 / dsjie_guide', '是否看过新手引导', '本机'],
    ['dsjie_privacy_ack', '是否确认过隐私说明', '本机'],
    ['dsjie_optout', '是否已退出匿名统计', '本机'],
    ['dsjie_seen_release', '是否看过更新提示', '本机'],
    ['dsjie_pwa_dismissed', '是否关掉过「添加到桌面」提示', '本机'],
    ['dsjie_festival_off_*', '节日效果是否被你关掉（按年记）', '本机'],
    ['mz-vol / mz-mode / mz-last / mz-mute / mz-collapsed', '音乐播放器偏好：音量、播放模式、上次听到的曲目与进度、是否静音或收起', '本机'],
];
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<meta name="robots" content="index,follow">
<title>隐私说明 · <?= e($siteName) ?></title>
<meta name="theme-color" content="#ffffff" media="(prefers-color-scheme: light)">
<meta name="theme-color" content="#0a0a0a" media="(prefers-color-scheme: dark)">
<script>(function(){var m=null;try{m=localStorage.getItem("dsjie_theme")}catch(e){}var d=m==="dark"||(m!=="light"&&window.matchMedia&&window.matchMedia("(prefers-color-scheme: dark)").matches);document.documentElement.setAttribute("data-theme",d?"dark":"light");})();</script>
<link rel="stylesheet" href="<?= asset_url('assets/css/tokens.css') ?>"><link rel="stylesheet" href="<?= asset_url('assets/css/base.css') ?>"><link rel="stylesheet" href="<?= asset_url('assets/css/components.css') ?>"><link rel="stylesheet" href="<?= asset_url('custom/custom.css') ?>">
<link rel="stylesheet" href="<?= asset_url('assets/misans/MiSans.min.css') ?>">
<style>
:root{--bg:#ffffff;--tint:#f3f4f6;--card:#ffffff;--t1:#111827;--t2:#6b7280;--t3:#9ca3af;--border:#e5e7eb;--btnbg:#111827;--btntx:#ffffff;}
html[data-theme="dark"]{--bg:#0a0a0a;--tint:#171717;--card:#171717;--t1:#f5f5f5;--t2:#a3a3a3;--t3:#737373;--border:#2a2a2a;--btnbg:#f5f5f5;--btntx:#111827;}
*{box-sizing:border-box;}
body{margin:0;background:var(--bg);color:var(--t2);line-height:1.75;
  font-family:"MiSans Global","PingFang SC","Microsoft YaHei",system-ui,-apple-system,sans-serif;
  -webkit-font-smoothing:antialiased;transition:background .25s,color .25s;}
.wrap{width:min(760px,92vw);margin:0 auto;padding:34px 0 70px;}
.top{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:22px;flex-wrap:wrap;}
.brand{display:flex;align-items:center;gap:9px;min-width:0;flex-wrap:wrap;}
.brand i{position:relative;overflow:hidden;width:32px;height:32px;border-radius:9px;background:var(--btnbg);color:var(--btntx);
  display:flex;align-items:center;justify-content:center;font-style:normal;font-weight:800;font-size:15px;}
.brand i{flex:none;}.brand i img{position:absolute;inset:0;width:100%;height:100%;object-fit:contain;background:var(--btnbg);}.brand-initial[hidden]{display:none;}
.brand b{font-size:14px;color:var(--t1);letter-spacing:1px;overflow-wrap:anywhere;min-width:0;}.topacts{flex-wrap:wrap;justify-content:flex-end;}
.back{font-size:13px;color:var(--t2);text-decoration:none;border:1px solid var(--border);
  border-radius:999px;padding:7px 16px;transition:.18s;}
.back:hover{color:var(--t1);border-color:var(--t1);}
.card{background:var(--card);border:1px solid var(--border);border-radius:22px;padding:30px 28px 26px;}
h1{font-size:25px;color:var(--t1);margin:0 0 6px;letter-spacing:.5px;}
.lead{color:var(--t2);font-size:14px;margin:0 0 22px;}
h2{font-size:15px;color:var(--t1);margin:26px 0 8px;letter-spacing:.5px;}
h2:first-of-type{margin-top:8px;}
p{margin:0 0 10px;font-size:13.8px;}
ul{margin:6px 0 12px;padding-left:20px;font-size:13.8px;}
li{margin:3px 0;}
table{width:100%;table-layout:fixed;border-collapse:collapse;margin:8px 0 14px;font-size:13px;}
th,td{text-align:left;padding:9px 10px;border-bottom:1px solid var(--border);vertical-align:top;}
th{color:var(--t3);font-weight:600;font-size:12px;letter-spacing:.5px;}
td{color:var(--t2);}
td:first-child{color:var(--t1);white-space:nowrap;}
.privacy-table td:first-child{white-space:normal;overflow-wrap:anywhere;word-break:break-word;}
.privacy-table code{white-space:normal;}
code{font:600 12px/1.5 ui-monospace,SFMono-Regular,Consolas,monospace;background:var(--tint);
  border-radius:5px;padding:1px 5px;color:var(--t1);overflow-wrap:anywhere;word-break:break-word;}
.note{background:var(--tint);border-radius:12px;padding:12px 14px;font-size:13px;color:var(--t2);margin:10px 0 4px;}
.acts{display:flex;flex-wrap:wrap;gap:10px;margin-top:26px;}
.btn{display:inline-flex;align-items:center;justify-content:center;min-height:42px;padding:0 22px;
  border-radius:999px;border:1px solid var(--border);color:var(--t1);text-decoration:none;
  font-size:13.5px;font-weight:600;transition:.18s;background:transparent;cursor:pointer;}
.btn:hover{background:var(--tint);border-color:var(--t1);}
.btn.primary{background:var(--btnbg);border-color:transparent;color:var(--btntx);}
.btn.primary:hover{opacity:.86;}
.done{display:flex;gap:10px;align-items:flex-start;background:var(--tint);border:1px solid var(--border);
  border-radius:14px;padding:14px 16px;margin-bottom:20px;font-size:13.5px;color:var(--t1);}
.done b{display:block;margin-bottom:2px;}
.foot{margin-top:22px;font-size:12px;color:var(--t3);text-align:center;}
@media (max-width:560px){
  .card{padding:24px 18px 20px;border-radius:18px;}
  h1{font-size:21px;}
  .privacy-table,.privacy-table tbody,.privacy-table tr{display:block;width:100%;}
  .privacy-table{font-size:12.5px;}
  .privacy-table thead{display:none;}
  .privacy-table tr{padding:8px 11px;margin:9px 0;border:1px solid var(--border);border-radius:11px;}
  .privacy-table td{display:grid;grid-template-columns:66px minmax(0,1fr);gap:8px;padding:6px 0;border:0;overflow-wrap:anywhere;word-break:break-word;}
  .privacy-table td:first-child{display:block;padding:0 0 7px;white-space:normal;font-weight:600;}
  .privacy-table td:not(:first-child)::before{content:attr(data-label);font-size:12px;color:var(--t3);}
  .privacy-table code{white-space:normal;}
}
</style>
<?= $privacyThemeCss ?>
</head>
<body>
<div class="wrap">
  <div class="top">
    <div class="brand"><i><span class="brand-initial" hidden><?= e(mb_substr($siteName, 0, 1, 'UTF-8')) ?></span><img src="<?= e($siteLogo) ?>" alt="" onerror="var s=this.previousElementSibling;this.remove();if(s)s.hidden=false;"></i><b><?= e($siteName) ?></b></div>
    <span class="topacts"><span data-lang-mount></span><a class="back" href="./">回首页</a></span>
  </div>

  <main class="card">
    <h1>隐私说明</h1>
    <p class="lead">这份说明讲清楚：本站会记录什么、为什么记录、保存多久，以及你怎么退出。</p>

    <?php if ($optoutDone): ?>
    <div class="done" role="status">
      <span aria-hidden="true">✓</span>
      <div><b>已退出匿名统计</b>本机匿名 ID 与对应的点击记录已清除，之后不再记录你的点击行为。服务端仍会保留基础访问日志（如访问时间与页面）用于站点安全和故障排查。</div>
    </div>
    <?php endif; ?>

    <h2>一、会记录什么</h2>
    <table class="privacy-table">
      <thead><tr><th>记录内容</th><th>用在哪里</th><th>保存时长</th></tr></thead>
      <tbody>
        <tr><td>访问日志</td><td data-label="用途">访问时间、页面地址、来路（从哪个网站跳过来的）、设备/浏览器/系统类型、浏览器标识（UA）、IP 地址；IP 还可能被解析成大致地区（城市级）做统计</td><td data-label="保留"><?= $retainVisits ?> 天，超期自动清理</td></tr>
        <tr><td>点击统计</td><td data-label="用途">匿名随机 ID、浏览了哪个板块、点了什么按钮/链接、下载了什么、留言/回复动作</td><td data-label="保留"><?= $retainEvents ?> 天，超期自动清理</td></tr>
        <tr><td>在线人数</td><td data-label="用途">匿名随机 ID + 最后活跃时间，只用来显示「现在有几个人在看」</td><td data-label="保留">约 1 分钟不活跃就自动清除</td></tr>
        <tr><td>点赞记录</td><td data-label="用途">每条内容的点赞总数；防重复点赞只存 IP 与浏览器标识算出的哈希值，不存原始 IP</td><td data-label="保留">直到站长清零或删除内容</td></tr>
        <tr><td>留言内容</td><td data-label="用途">你主动填写的昵称 / QQ、邮箱、留言正文与时间；邮箱用于有人回复时提醒你，页面上只打码显示</td><td data-label="保留">直到你或站长删除</td></tr>
        <tr><td>订阅邮箱</td><td data-label="用途">你主动订阅时填写的邮箱和订阅状态，只用来发新内容提醒；每封邮件都能退订，退订后不再发送</td><td data-label="保留">退订后保留退订状态记录，可联系站长彻底删除</td></tr>
        <tr><td>友链申请</td><td data-label="用途">申请时填写的站名、网址、简介、头像和联系邮箱（选填），供站长审核</td><td data-label="保留">直到站长审核处理后删除</td></tr>
        <tr><td>本地偏好</td><td data-label="用途">主题、字号、语言、特效开关、是否看过引导与更新提示等（详见第三节）</td><td data-label="保留">存在你本机，随时可清</td></tr>
      </tbody>
    </table>
    <div class="note">累计浏览次数只做加一计数，不与你个人关联。IP 地址仅用于统计独立访客与拦截垃圾请求，不用于画像或定向推荐。</div>

    <h2>二、为什么记录</h2>
    <ul>
      <li>知道哪些内容有人看，决定下一步写什么、做什么；</li>
      <li>判断站点是否正常、哪一步加载慢、哪类设备出问题；</li>
      <li>拦截垃圾留言和恶意请求，保证留言板可用。</li>
    </ul>
    <p>不用于广告投放，不出售、不交换、不共享给第三方，也不做跨站追踪。</p>

    <h2>三、Cookie 与本地存储</h2>
    <p>本站不写广告 Cookie。Cookie 只有两个用途：一是会话 Cookie（记住留言等操作的登录/防重复状态，关掉浏览器就失效）；二是你点「退出匿名统计」后写入的 <code>dsjie_optout</code>（记一年，告诉本站别再统计你）。其余偏好都存在本机（localStorage），不上传服务器：</p>
    <table class="privacy-table">
      <thead><tr><th>名称</th><th>作用</th><th>位置</th></tr></thead>
      <tbody>
        <?php foreach ($storageRows as $row): ?>
        <tr><td><code><?= e($row[0]) ?></code></td><td data-label="作用"><?= e($row[1]) ?></td><td data-label="位置"><?= e($row[2]) ?></td></tr>
        <?php endforeach; ?>
      </tbody>
    </table>

    <h2>四、第三方请求</h2>
    <p>留言区如果填了 QQ 号，浏览器会向腾讯的公开头像接口（<code>q1.qlogo.cn</code>）请求一张头像图片。这个请求由你的浏览器直接发起，本站不参与其中。</p>
    <?php if ($thirdParty): ?>
    <p>站长还启用了以下第三方统计服务，访问时你的浏览器会向其发送页面访问信息：<?= e(implode('、', $thirdParty)) ?>。</p>
    <?php else: ?>
    <p>除此之外页面不加载任何第三方统计、广告或字体服务。</p>
    <?php endif; ?>
    <?php if ($geoRemote): ?>
    <p>站长开启了在线地区解析：为统计访客地区，本站会把访问 IP 以加密连接（HTTPS）发送给第三方地区查询接口，结果只以地区名形式保存。</p>
    <?php endif; ?>

    <h2>五、你的选择</h2>
    <ul>
      <li><b>退出统计</b>：点下方「退出匿名统计」，会清除本机匿名 ID 和对应点击记录；</li>
      <li><b>清除本机偏好</b>：在浏览器设置里清掉本站数据即可，不影响浏览；</li>
      <li><b>删除留言</b>：留言是公开内容，需要删除请<?php if ($contactUrl !== ''): ?>通过<a href="<?= e($contactUrl) ?>" style="color:var(--t1)"><?= e($contactText) ?></a><?php else: ?>联系站长<?php endif; ?>，说明大致时间与内容即可；</li>
      <li><b>退订提醒邮件</b>：点任意一封提醒邮件里的退订链接，或到<a href="subscribe.php#unsubscribe" style="color:var(--t1)">订阅页</a>填邮箱退订，之后不再收到新内容提醒；</li>
      <li><b>拒绝全部记录</b>：开启浏览器的「禁止网站保存数据」或使用无痕窗口。</li>
    </ul>

    <h2>六、未成年人</h2>
    <p>本站不面向未成年人收集任何信息。请未成年人在监护人指导下浏览。</p>

    <h2>七、说明更新</h2>
    <p>记录范围或保存时长调整时，会同步更新本页。</p>
    <details style="margin-top:14px">
      <summary style="cursor:pointer;font-size:13px;color:var(--t2)">技术详情（数据存在哪、怎么清理）</summary>
      <p style="margin-top:8px">访问日志与点击事件存在站点服务器的 <code>data/</code> 目录（带防直接访问保护），按上面写的保留天数（访问 <?= $retainVisits ?> 天 / 点击 <?= $retainEvents ?> 天）自动清理超期记录；留言、订阅名单与友链申请同样存在 <code>data/</code>，不进任何第三方数据库。退出统计会删除本机匿名 ID 对应的点击事件，并写入 <code>dsjie_optout</code> Cookie 阻止后续统计；服务端基础访问日志仍按保留期保存，用于安全与故障排查。</p>
    </details>

    <div class="acts">
      <a class="btn primary" href="./">回首页</a>
      <?php if (!empty($cfg['allow_optout']) && (string)$cfg['allow_optout'] === '1'): ?>
      <a class="btn" href="privacy.php?optout=1" id="optoutBtn">退出匿名统计</a>
      <?php endif; ?>
      <?php if ($contactUrl !== ''): ?>
      <a class="btn" href="<?= e($contactUrl) ?>"><?= e($contactText) ?></a>
      <?php endif; ?>
    </div>
  </main>

  <p class="foot"><?= e($siteName) ?> · 隐私说明</p>
  <p class="foot">作者：<a href="https://github.com/DSJIE375/v2-DSJIE.Personal-homepage" target="_blank" rel="noopener noreferrer">DSJIE</a> · <a href="https://github.com/DSJIE375/v2-DSJIE.Personal-homepage" target="_blank" rel="noopener noreferrer">官方 GitHub</a></p>
</div>
<script>
(function(){
  var b=document.getElementById('optoutBtn');
  if(!b) return;
  b.addEventListener('click',function(){
    var v='';
    try{ v=localStorage.getItem('dsjie_analytics_visitor')||''; localStorage.removeItem('dsjie_analytics_visitor'); }catch(e){}
    b.href='privacy.php?optout=1'+(v?'&v='+encodeURIComponent(v):'');
  });
})();
</script>
<script>window.__I18N=<?= json_encode(i18n_config(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;</script>
<script src="<?= asset_url('assets/js/i18n.js') ?>"></script>
</body>
</html>
