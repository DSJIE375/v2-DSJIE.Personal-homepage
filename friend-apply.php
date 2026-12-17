<?php
/**
 * 友链自助申请（访客侧）
 * ------------------------------------------------------------------
 * 访客填站点名 / 网址 / 简介 → 提交后进 data/friend_apps.json（待审核）
 * 站长在后台「友链申请」里点通过，就自动出现在前台友链板块。
 * 防护：CSRF 令牌 + 蜜罐字段 + 提交耗时 + 每 IP 每小时 5 次 + 垃圾词检查。
 */
require_once __DIR__ . '/boot.php';
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/inc/security.php';
require_once __DIR__ . '/inc/friendapps.php';
require_once __DIR__ . '/inc/i18n.php';
require_once __DIR__ . '/inc/seo.php';
require_once __DIR__ . '/theme.php';

sec_headers(true);
sec_session_start();

$data = load_data();
$site = (array)($data['site'] ?? []);
$siteName = (string)($site['name'] ?? '');
$meta = seo_meta('apply', $data);
$base = seo_base_url();

$msg = '';
$msgType = 'ok';
$done = false;
$form = ['name' => '', 'url' => '', 'desc' => '', 'avatar' => '', 'email' => ''];
$ts = time();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $form['name'] = clean_text((string)($_POST['name'] ?? ''), 40);
    $form['url'] = trim((string)($_POST['url'] ?? ''));
    $form['desc'] = clean_text((string)($_POST['desc'] ?? ''), 120);
    $form['avatar'] = trim((string)($_POST['avatar'] ?? ''));
    $form['email'] = trim((string)($_POST['email'] ?? ''));
    $ts = (int)($_POST['ts'] ?? 0);

    $ip = sec_client_ip();
    if (!sec_csrf_valid()) {
        $msg = '页面已过期，请刷新后重新提交。';
        $msgType = 'err';
    } elseif (($hpErr = spam_honeypot_reject(['hp' => $_POST['site_hp'] ?? '', 'ts' => $ts])) !== '') {
        // 蜜罐 + 提交耗时（缺失/未来时间戳同样拒绝）
        $msg = $hpErr === '提交太快了，请稍后再试' ? '提交太快了，确认一下内容再点提交。' : '提交失败，请刷新页面后重试。';
        $msgType = 'err';
    } else {
        $limit = sec_rate_hit('fa_apply', $ip, 5, 3600);
        if (!$limit['ok']) {
            $msg = '这个小时提交得有点多，过一会儿再试。';
            $msgType = 'err';
        } else {
            $spam = spam_check($form['name'] . ' ' . $form['desc'] . ' ' . $form['url'], $data, ['ip' => $ip, 'max_per_10min' => 5]);
            if (!$spam['ok']) {
                $msg = '内容没通过校验：' . (string)($spam['reason'] ?? '请检查后重试');
                $msgType = 'err';
            } else {
                [$ok, $text, $newId] = fa_add([
                    'name' => $form['name'],
                    'url' => $form['url'],
                    'desc' => $form['desc'],
                    'avatar' => $form['avatar'],
                    'email' => $form['email'],
                ]);
                if (!$ok) {
                    $msg = $text;
                    $msgType = 'err';
                } else {
                    $msg = $text;
                    $msgType = 'ok';
                    $done = true;
                    // 通知站长（后台可关）
                    $notifyTo = trim((string)(identity_config()['mail_notify_to'] ?? ''));
                    $on = (string)($site['mail_on_friend'] ?? '1') === '1';
                    if ($on && $notifyTo !== '') {
                        $html = notification_email_html('新的友链申请', '有人提交了友链申请，去后台审核一下吧。', [
                            '站点名称' => $form['name'],
                            '网址' => $form['url'],
                            '简介' => $form['desc'],
                            '联系邮箱' => $form['email'] !== '' ? $form['email'] : '未填写',
                            '时间' => now_str(),
                        ]);
                        $body = "新的友链申请\n\n站点：{$form['name']}\n网址：{$form['url']}\n简介：{$form['desc']}\n邮箱：{$form['email']}\n时间：" . now_str() . "\n\n去后台「友链申请」审核。";
                        @send_notification_email($notifyTo, '新的友链申请', $body, $html);
                    }
                    $form = ['name' => '', 'url' => '', 'desc' => '', 'avatar' => '', 'email' => ''];
                }
            }
        }
    }
}

$themeCss = site_theme_css($site);
$friends = array_slice((array)($data['friends'] ?? []), 0, 30);
?>
<!DOCTYPE html>
<html lang="zh-CN" data-theme="light">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($meta['title']) ?></title>
<?php if ($meta['desc'] !== ''): ?><meta name="description" content="<?= e($meta['desc']) ?>"><?php endif; ?>
<?php if ($meta['keywords'] !== ''): ?><meta name="keywords" content="<?= e($meta['keywords']) ?>"><?php endif; ?>
<?php if ($base !== ''): ?><link rel="canonical" href="<?= e($base) ?>/friend-apply.php"><?php endif; ?>
<meta name="referrer" content="never">
<link rel="stylesheet" href="<?= asset_url('assets/misans/MiSans.min.css') ?>">
<link rel="stylesheet" href="<?= asset_url('assets/css/tokens.css') ?>"><link rel="stylesheet" href="<?= asset_url('assets/css/base.css') ?>"><link rel="stylesheet" href="<?= asset_url('assets/css/components.css') ?>"><link rel="stylesheet" href="<?= asset_url('custom/custom.css') ?>">
<?= $themeCss ?>
<script>window.__I18N=<?= json_encode(i18n_config(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;</script>
<script>
(function(){
  var m=null; try{m=localStorage.getItem('dsjie_theme')}catch(e){}
  var d=m==='dark'||((!m||m==='system')&&window.matchMedia&&window.matchMedia('(prefers-color-scheme: dark)').matches);
  document.documentElement.setAttribute('data-theme', d?'dark':'light');
})();
</script>
<style>
body{margin:0;background:var(--bg,#fafafa);color:var(--t1,#111);font-family:"MiSans","PingFang SC","Microsoft YaHei",system-ui,sans-serif}
.top{max-width:640px;margin:0 auto;padding:22px 20px 0;display:flex;justify-content:space-between;gap:10px;font-size:14px;flex-wrap:wrap}
.top a{overflow-wrap:anywhere;min-width:0}
.top a{color:var(--t2,#555);text-decoration:none}
.top a:hover{color:var(--t1,#111)}
</style>
</head>
<body>
<div class="top"><a href="index.php">← <?= e($siteName !== '' ? $siteName : '返回首页') ?></a><a href="privacy.php">隐私说明</a></div>

<div class="apply-wrap">
  <div class="apply-card">
    <h1>申请友链</h1>
    <p class="lead">把你的站点信息填在这里，站长审核通过后会自动显示在「友链」板块。一般手工审核，别急。</p>

    <?php if ($msg !== ''): ?><div class="apply-msg <?= $msgType === 'ok' ? 'ok' : 'err' ?>"><?= e($msg) ?></div><?php endif; ?>

    <?php if (!$done): ?>
    <form method="post" autocomplete="off">
      <?= sec_csrf_field() ?>
      <input type="hidden" name="ts" value="<?= time() ?>">
      <input class="apply-hp" type="text" name="site_hp" tabindex="-1" autocomplete="off" aria-hidden="true" placeholder="不要填这一项">
      <label class="apply-field"><span>站点名称 *</span>
        <input name="name" required maxlength="40" value="<?= e($form['name']) ?>" placeholder="例如：某某的博客"></label>
      <label class="apply-field"><span>站点网址 *</span>
        <input name="url" required maxlength="200" value="<?= e($form['url']) ?>" placeholder="https://example.com"></label>
      <label class="apply-field"><span>一句话简介</span>
        <input name="desc" maxlength="120" value="<?= e($form['desc']) ?>" placeholder="例如：写前端和摄影"></label>
      <label class="apply-field"><span>头像地址（可选）</span>
        <input name="avatar" maxlength="300" value="<?= e($form['avatar']) ?>" placeholder="https://example.com/avatar.png"></label>
      <label class="apply-field"><span>邮箱（可选，用于接收审核结果）</span>
        <input name="email" type="email" maxlength="120" value="<?= e($form['email']) ?>" placeholder="you@example.com"></label>
      <button class="apply-submit" type="submit">提交申请</button>
    </form>
    <?php else: ?>
      <p style="margin-top:18px"><a class="apply-submit" style="display:inline-block;text-align:center;text-decoration:none;width:auto;padding:11px 22px" href="index.php">回首页看看</a></p>
    <?php endif; ?>
  </div>

  <?php if ($friends): ?>
  <div class="apply-list">
    <h2>已经在这里的朋友</h2>
    <?php foreach ($friends as $fr):
        $av = trim((string)($fr['avatar'] ?? ''));
        $nm = (string)($fr['name'] ?? '');
        $u = trim((string)($fr['url'] ?? '#'));
    ?>
    <div class="row">
      <?php if ($av !== '' && preg_match('#^(https?:)?//|^/#i', $av)): ?>
        <img src="<?= e($av) ?>" alt="" loading="lazy">
      <?php else: ?>
        <span class="av"><?= e($av !== '' && mb_strlen($av, 'UTF-8') <= 2 ? $av : mb_substr($nm, 0, 1, 'UTF-8')) ?></span>
      <?php endif; ?>
      <a href="<?= e($u) ?>" target="_blank" rel="noopener nofollow"><?= e($nm) ?></a>
      <span class="desc"><?= e((string)($fr['desc'] ?? '')) ?></span>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>
<script src="<?= asset_url('assets/js/i18n.js') ?>"></script>
</body>
</html>
