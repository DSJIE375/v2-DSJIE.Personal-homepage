<?php
/**
 * 访客邮箱订阅页：提交订阅 / 确认订阅 / 退订
 * 订阅要先点确认邮件里的链接才生效，防拿别人邮箱乱订。
 */
require_once __DIR__ . '/boot.php';
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/inc/security.php';
require_once __DIR__ . '/inc/features.php';
require_once __DIR__ . '/theme.php';

sec_headers(true);

$data = load_data();
$site = (array)($data['site'] ?? []);
$siteName = (string)($site['name'] ?? '我的主页');
$themeCss = site_theme_css($site);
$msg = '';
$ok = false;

$action = (string)($_GET['action'] ?? '');
if ($action === 'confirm' || $action === 'unsubscribe') {
    try {
        if ($action === 'confirm') {
            $ok = feat_subscribe_confirm((string)($_GET['email'] ?? ''), (string)($_GET['token'] ?? ''));
            $msg = $ok ? '订阅成功！之后站长发新笔记、新动态时会邮件提醒你。'
                       : '这个确认链接无效或已经用过了。回到下面重新提交一次邮箱吧。';
        } else {
            $ok = feat_subscribe_unsubscribe((string)($_GET['email'] ?? ''), (string)($_GET['token'] ?? ''));
            $msg = $ok ? '已退订，不会再收到更新提醒邮件了。想回来随时可以重新订阅。'
                       : '这个退订链接无效，可能已经退订过了。';
        }
    } catch (Throwable $e) {
        // 订阅数据文件损坏等：如实报错，不假装链接无效
        error_log('[dsjie] subscribe action failed: ' . $e->getMessage());
        $ok = false;
        $msg = '暂时没成功：站点数据出了点问题，请稍后再点一次链接，或联系站长。';
    }
} elseif (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (trim((string)($_POST['hp'] ?? '')) !== '') {
        $msg = '提交失败，请刷新页面重试。';
    } else {
        $ip = function_exists('sec_client_ip') ? sec_client_ip() : (string)($_SERVER['REMOTE_ADDR'] ?? '');
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $isUnsub = (string)($_POST['op'] ?? '') === 'unsubscribe';
        $ipKey = $isUnsub ? 'unsubscribe_ip' : 'subscribe_ip';
        $mailKey = $isUnsub ? 'unsubscribe_mail' : 'subscribe_mail';
        $limited = false;
        if (function_exists('sec_rate_peek')) {
            $limited = sec_rate_peek($ipKey, $ip, 3600) >= 5
                || sec_rate_peek($mailKey, $email, 3600) >= 3;
        }
        if ($limited) {
            $msg = '提交太频繁了，过一会儿再试。邮件可能已经发了，先看看收件箱和垃圾箱。';
        } else {
            if (function_exists('sec_rate_hit')) {
                sec_rate_hit($ipKey, $ip, 1000, 3600);
                sec_rate_hit($mailKey, $email, 1000, 3600);
            }
            // 邮件真发出去才提示成功；确定没发出去（或站点数据出错）如实提示，
            // 且把这次占用的 IP/邮箱限流各退还一格，可立即重发——以前只退
            // 邮箱不限 IP，SMTP 坏时重试几次就被 IP 限流锁一小时，修好也发
            // 不了。邮箱格式不对不退（没真正尝试发送，防拿无效地址刷接口）；
            // 发送结果不确定时邮件可能已送达，不退额度也不催重发，避免新
            // 令牌把已送达邮件里的链接顶失效。
            $result = $isUnsub
                ? feat_subscribe_request_unsubscribe_result($email)
                : feat_subscribe_result($email);
            [$ok, $msg] = $result;
            $status = (string)($result[2] ?? '');
            if (!$ok && in_array($status, ['failed', 'storage'], true)
                && function_exists('sec_rate_refund')) {
                sec_rate_refund($ipKey, $ip);
                sec_rate_refund($mailKey, $email);
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN" data-theme="light">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>订阅更新 · <?= e($siteName) ?></title>
<meta name="robots" content="noindex">
<meta name="referrer" content="never">
<link rel="stylesheet" href="<?= asset_url('assets/misans/MiSans.min.css') ?>">
<link rel="stylesheet" href="<?= asset_url('assets/css/tokens.css') ?>"><link rel="stylesheet" href="<?= asset_url('assets/css/base.css') ?>"><link rel="stylesheet" href="<?= asset_url('assets/css/components.css') ?>"><link rel="stylesheet" href="<?= asset_url('custom/custom.css') ?>">
<?= $themeCss ?>
<?= theme_init_script($site) ?>
<style>
*{box-sizing:border-box}
body{margin:0;background:var(--bg,#fafafa);color:var(--t1,#111);font-family:"MiSans","PingFang SC","Microsoft YaHei",system-ui,sans-serif;line-height:1.75}
.sb-wrap{max-width:560px;margin:0 auto;padding:40px 20px 90px}
.sb-nav{padding:10px 0 26px}
.sb-nav a{color:var(--t2,#555);text-decoration:none;font-size:14px;font-weight:800}
.sb-card{background:var(--card,#fff);border:1px solid var(--border,#e5e5e5);border-radius:20px;padding:30px 28px}
.sb-card h1{font-size:24px;margin:0 0 10px}
.sb-card p{color:var(--t2,#555);font-size:14.5px;margin:0 0 18px}
.sb-msg{border-radius:12px;padding:13px 16px;font-size:14.5px;margin:0 0 18px;background:var(--tint,#f3f4f6);color:var(--t1,#111)}
.sb-msg.ok{border:1px solid #07c160}
.sb-form{display:flex;gap:10px;flex-wrap:wrap}
.sb-form input[type=email]{flex:1;min-width:220px;height:46px;border:1px solid var(--border,#ddd);border-radius:12px;background:var(--card,#fff);color:var(--t1,#111);font-size:15px;padding:0 14px;outline:none}
.sb-form input[type=email]:focus{border-color:var(--t1,#111)}
.sb-form button{height:46px;padding:0 24px;border:0;border-radius:12px;background:var(--btnbg,#111);color:var(--btntx,#fff);font-size:15px;font-weight:600;cursor:pointer}
.sb-note{color:var(--t3,#888);font-size:12.5px;margin-top:16px}
.sb-card + .sb-card{margin-top:18px}
.sb-card{scroll-margin-top:18px}
.sb-card:target{outline:2px solid var(--accent,var(--t1,#111));outline-offset:3px}
.sb-card h2{font-size:18px;margin:0 0 10px}
@media(max-width:640px){.sb-wrap{padding:22px 16px 70px}.sb-card{padding:24px 20px}}
html[data-theme="dark"] body{background:var(--bg,#0b0b0b);color:var(--t1,#eee)}
html[data-theme="dark"] .sb-card{background:var(--card,#161616);border-color:var(--border,#2a2a2a)}
</style>
</head>
<body>
<div class="sb-wrap">
  <nav class="sb-nav"><a href="index.php">← <?= e($siteName) ?></a></nav>
  <div class="sb-card">
    <h1>订阅更新</h1>
    <p>留个邮箱，站长发新笔记、新动态时邮件提醒你。</p>
    <?php if ($msg !== ''): ?><div class="sb-msg<?= $ok ? ' ok' : '' ?>"><?= e($msg) ?></div><?php endif; ?>
    <form class="sb-form" method="post" action="subscribe.php">
      <input type="email" name="email" required maxlength="120" placeholder="you@example.com" aria-label="订阅邮箱">
      <input type="text" name="hp" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px;opacity:0">
      <button type="submit">订阅</button>
    </form>
    <p class="sb-note">提交后会先发一封确认邮件，点了确认链接才算订阅成功——这样别人没法拿你的邮箱乱订。</p>
  </div>
  <div class="sb-card" id="unsubscribe">
    <h2>退订更新</h2>
    <p>不想再收到提醒了？填订阅时用的邮箱，我们发一封退订邮件给你，点邮件里的链接就退订成功。</p>
    <form class="sb-form" method="post" action="subscribe.php#unsubscribe">
      <input type="hidden" name="op" value="unsubscribe">
      <input type="email" name="email" required maxlength="120" placeholder="you@example.com" aria-label="退订邮箱">
      <input type="text" name="hp" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px;opacity:0">
      <button type="submit">发送退订邮件</button>
    </form>
    <p class="sb-note">每封提醒邮件里也都有退订链接，点那个一样能退。退订要先点邮件里的链接确认，别人没法拿你的邮箱乱退。</p>
  </div>
</div>
<script>
/* 带 #unsubscribe 打开时定位到退订卡（字体加载后位置会变，load 后再对一次） */
(function(){function go(){if(location.hash==='#unsubscribe'){var el=document.getElementById('unsubscribe');if(el)el.scrollIntoView({block:'start'});}}go();window.addEventListener('load',function(){setTimeout(go,60);});})();
/* 防双击：提交后立刻禁用按钮，避免重复发确认邮件 */
document.querySelectorAll('.sb-form').forEach(function(f){
  f.addEventListener('submit',function(){
    if(f.dataset.sending==='1')return;
    f.dataset.sending='1';
    var b=f.querySelector('button[type=submit]');
    if(b){b.disabled=true;b.textContent='正在发送…';}
  });
});
</script>
</body>
</html>
