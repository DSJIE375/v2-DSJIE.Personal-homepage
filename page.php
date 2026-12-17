<?php
/**
 * 自定义页面（站长在后台「自定义页面」里建的独立页，如赞助页）
 * 地址：page.php?slug=别名
 */
require_once __DIR__ . '/boot.php';
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/inc/security.php';
require_once __DIR__ . '/inc/markdown.php';
require_once __DIR__ . '/inc/features.php';
require_once __DIR__ . '/theme.php';

sec_headers(true);

$data = load_data();
$site = (array)($data['site'] ?? []);
$slug = preg_replace('/[^a-z0-9\-_]/', '', strtolower((string)($_GET['slug'] ?? '')));
$page = $slug !== '' ? feat_page_by_slug($slug) : null;
if ($page === null || (string)($page['visible'] ?? '1') !== '1') {
    http_response_code(404);
    require_once __DIR__ . '/error.php';
    error_page(404, '没找到这个页面', '链接可能不完整，或者这个页面已经被站长隐藏/删除。', [
        ['href' => 'index.php', 'label' => '回首页', 'primary' => true],
    ]);
    exit;
}

$siteName = (string)($site['name'] ?? '');
$title = trim((string)($page['title'] ?? '页面'));
$desc = trim((string)($page['seo_desc'] ?? ''));
if ($desc === '') $desc = md_plain((string)($page['content'] ?? ''), 150);
$canonical = feat_abs_url('page.php?slug=' . rawurlencode($slug));
$themeCss = site_theme_css($site);
$isSponsor = (string)($page['template'] ?? 'normal') === 'sponsor';
$cover = trim((string)($page['cover'] ?? ''));
$wechatQr = trim((string)($page['wechat_qr'] ?? ''));
$alipayQr = trim((string)($page['alipay_qr'] ?? ''));
$buttons = feat_page_buttons($page);
$thanks = trim((string)($page['thanks'] ?? ''));
$imgOk = static function (string $u): bool {
    return $u !== '' && (valid_resource_url($u) || preg_match('#^(uploads|files|assets)/[A-Za-z0-9_./\-]+$#', $u));
};
?>
<!DOCTYPE html>
<html lang="zh-CN" data-theme="light">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · <?= e($siteName) ?></title>
<?php if ($desc !== ''): ?><meta name="description" content="<?= e($desc) ?>"><?php endif; ?>
<link rel="canonical" href="<?= e($canonical) ?>">
<meta property="og:type" content="website">
<meta property="og:site_name" content="<?= e($siteName) ?>">
<meta property="og:title" content="<?= e($title) ?>">
<?php if ($desc !== ''): ?><meta property="og:description" content="<?= e($desc) ?>"><?php endif; ?>
<?php if ($imgOk($cover)): ?><meta property="og:image" content="<?= e($cover) ?>"><?php endif; ?>
<meta name="referrer" content="never">
<link rel="stylesheet" href="<?= asset_url('assets/misans/MiSans.min.css') ?>">
<link rel="stylesheet" href="<?= asset_url('assets/css/tokens.css') ?>"><link rel="stylesheet" href="<?= asset_url('assets/css/base.css') ?>"><link rel="stylesheet" href="<?= asset_url('assets/css/components.css') ?>"><link rel="stylesheet" href="<?= asset_url('custom/custom.css') ?>">
<?= $themeCss ?>
<script>
(function(){
  var m=null; try{m=localStorage.getItem('dsjie_theme')}catch(e){}
  var d=m==='dark'||((!m||m==='system')&&window.matchMedia&&window.matchMedia('(prefers-color-scheme: dark)').matches);
  document.documentElement.setAttribute('data-theme', d?'dark':'light');
})();
</script>
<style>
*{box-sizing:border-box}
body{margin:0;background:var(--bg,#fafafa);color:var(--t1,#111);font-family:"MiSans","PingFang SC","Microsoft YaHei",system-ui,sans-serif;line-height:1.75}
.pg-wrap{max-width:820px;margin:0 auto;padding:28px 20px 90px}
.pg-nav{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:10px 0 22px;flex-wrap:wrap}
.pg-nav a{color:var(--t2,#555);text-decoration:none;font-size:14px}
.pg-nav a:hover{color:var(--t1,#111)}
.pg-brand{font-weight:800;letter-spacing:.4px}
.pg-title{font-size:30px;line-height:1.3;margin:10px 0 18px}
.pg-cover{width:100%;border-radius:18px;display:block;margin:0 0 22px}
.pg-btns{display:flex;gap:12px;flex-wrap:wrap;margin:28px 0 0}
.pg-btn{display:inline-block;padding:11px 22px;border-radius:999px;background:var(--btnbg,#111);color:var(--btntx,#fff);text-decoration:none;font-size:15px;font-weight:600}
.pg-btn:hover{opacity:.88}
.qr-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin:28px 0 0}
.qr-card{background:var(--card,#fff);border:1px solid var(--border,#e5e5e5);border-radius:20px;padding:22px;text-align:center}
.qr-card img{width:min(240px,100%);aspect-ratio:1;object-fit:contain;border-radius:12px;background:#fff}
.qr-name{font-weight:700;font-size:16px;margin-top:14px}
.qr-tip{color:var(--t3,#888);font-size:13px;margin-top:4px}
.qr-wechat{border-top:4px solid #07c160}
.qr-alipay{border-top:4px solid #1677ff}
.pg-thanks{text-align:center;color:var(--t2,#555);font-size:15px;margin:26px 0 0}
.pg-foot{margin-top:56px;padding-top:18px;border-top:1px solid var(--border,#e5e5e5);display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;color:var(--t3,#888);font-size:13px}
.pg-foot a{color:inherit}
@media(max-width:640px){.pg-title{font-size:24px}.pg-wrap{padding:18px 16px 70px}.qr-grid{grid-template-columns:1fr}}
html[data-theme="dark"] body{background:var(--bg,#0b0b0b);color:var(--t1,#eee)}
html[data-theme="dark"] .pg-nav a{color:var(--t2,#bbb)}
html[data-theme="dark"] .qr-card{background:var(--card,#161616);border-color:var(--border,#2a2a2a)}
</style>
</head>
<body>
<div class="pg-wrap">
  <nav class="pg-nav">
    <a class="pg-brand" href="index.php">← <?= e($siteName !== '' ? $siteName : '返回首页') ?></a>
    <span><a href="index.php">首页</a><?php foreach (feat_page_nav_pages() as $cp): ?> · <a href="page.php?slug=<?= e((string)$cp['slug']) ?>"><?= e((string)($cp['nav_label'] ?: $cp['title'])) ?></a><?php endforeach; ?></span>
  </nav>

  <article>
    <h1 class="pg-title"><?= e($title) ?></h1>
    <?php if ($imgOk($cover)): ?><img class="pg-cover" src="<?= e($cover) ?>" alt="<?= e($title) ?>"><?php endif; ?>
    <div class="md-body"><?= md_render((string)($page['content'] ?? '')) ?></div>

    <?php if ($isSponsor && ($imgOk($wechatQr) || $imgOk($alipayQr))): ?>
    <div class="qr-grid">
      <?php if ($imgOk($wechatQr)): ?>
      <div class="qr-card qr-wechat">
        <img src="<?= e($wechatQr) ?>" alt="微信收款码">
        <div class="qr-name">微信</div>
        <div class="qr-tip">打开微信扫一扫，金额随意</div>
      </div>
      <?php endif; ?>
      <?php if ($imgOk($alipayQr)): ?>
      <div class="qr-card qr-alipay">
        <img src="<?= e($alipayQr) ?>" alt="支付宝收款码">
        <div class="qr-name">支付宝</div>
        <div class="qr-tip">打开支付宝扫一扫，金额随意</div>
      </div>
      <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if ($thanks !== ''): ?><p class="pg-thanks"><?= e($thanks) ?></p><?php endif; ?>

    <?php if ($buttons): ?>
    <div class="pg-btns">
      <?php foreach ($buttons as $b): ?>
      <a class="pg-btn" href="<?= e($b['url']) ?>"<?= preg_match('#^https?://#i', $b['url']) ? ' target="_blank" rel="noopener"' : '' ?>><?= e($b['label']) ?></a>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </article>

  <footer class="pg-foot">
    <span>© <?= e($siteName) ?> · <?= date('Y') ?></span>
    <span><a href="index.php">回主站</a> · <a href="privacy.php">隐私说明</a></span>
  </footer>
</div>
</body>
</html>
