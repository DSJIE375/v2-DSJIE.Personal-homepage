<?php
/**
 * 独立内容页（作品 / 笔记 / 图库 / 动态 / 下载）
 * ------------------------------------------------------------------
 * 为什么要它：主站是单页应用，内容没有独立网址，搜索引擎抓不到、也没法分享单篇。
 * 这个页面给每条内容一个真正的 URL：
 *   /item.php?type=essays&id=xxx
 * 带完整的 title / description / keywords / Open Graph / JSON-LD，能被单独收录和分享。
 */
require_once __DIR__ . '/boot.php';
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/inc/security.php';
require_once __DIR__ . '/inc/schedule.php';
require_once __DIR__ . '/inc/likes.php';
require_once __DIR__ . '/inc/markdown.php';
require_once __DIR__ . '/inc/features.php';
require_once __DIR__ . '/inc/seo.php';
require_once __DIR__ . '/inc/i18n.php';
require_once __DIR__ . '/theme.php';

sec_headers(true);

$data = sched_filter_data(load_data());
$site = (array)($data['site'] ?? []);

$type = preg_replace('/[^a-z]/', '', (string)($_GET['type'] ?? ''));
$id = preg_replace('/[^A-Za-z0-9._-]/', '', (string)($_GET['id'] ?? ''));
$allow = ['works', 'essays', 'gallery', 'updates', 'downloads'];
if (!in_array($type, $allow, true) || $id === '') {
    http_response_code(404);
    require_once __DIR__ . '/error.php';
    error_page(404, '没找到这个页面', '链接可能不完整，或者这条内容已经被删除。', [
        ['href' => 'index.php', 'label' => '回首页', 'primary' => true],
    ]);
    exit;
}

$item = null;
foreach ((array)($data[$type] ?? []) as $row) {
    if ((string)($row['id'] ?? '') === $id) { $item = $row; break; }
}
if ($item === null) {
    http_response_code(404);
    require_once __DIR__ . '/error.php';
    error_page(404, '内容不存在', '这条内容可能已经删除，或者还在定时发布的队列里。', [
        ['href' => 'index.php', 'label' => '回首页', 'primary' => true],
    ]);
    exit;
}

$typeLabels = ['works' => '作品', 'essays' => '笔记', 'gallery' => '图库', 'updates' => '动态', 'downloads' => '下载'];
$title = trim((string)($item['title'] ?? $item['caption'] ?? $item['name'] ?? ''));
if ($title === '') $title = '未命名' . ($typeLabels[$type] ?? '内容');
$meta = seo_item_meta($item, $data, $type);
$base = seo_base_url();
$canonical = $base !== '' ? seo_item_url($item, $type, $base) : '';

// 正文
$bodyHtml = '';
if ($type === 'essays') {
    $bodyHtml = feat_essay_body_html($data, $item);
} elseif ($type === 'works') {
    $desc = trim((string)($item['desc'] ?? ''));
    $bodyHtml = $desc !== '' ? '<p class="md-p">' . nl2br(e($desc)) . '</p>' : '';
    $link = trim((string)($item['link'] ?? ''));
    if ($link !== '' && preg_match('#^https?://#i', $link)) {
        $bodyHtml .= '<p class="md-p"><a href="' . e($link) . '" target="_blank" rel="noopener nofollow">访问项目 ↗</a></p>';
    }
} elseif ($type === 'downloads') {
    $note = trim((string)($item['note'] ?? ''));
    $file = trim((string)($item['file'] ?? ''));
    $bodyHtml = $note !== '' ? '<p class="md-p">' . nl2br(e($note)) . '</p>' : '';
    if ($file !== '' && (valid_resource_url($file) || preg_match('#^(uploads|files)/[A-Za-z0-9_./\-]+$#', $file))) {
        $bodyHtml .= '<p class="md-p"><a class="solo-dl" href="' . e($file) . '" download>下载文件</a></p>';
    }
} elseif ($type === 'gallery') {
    $img = trim((string)($item['img'] ?? ''));
    if ($img !== '' && (valid_resource_url($img) || preg_match('#^(uploads|files|assets)/[A-Za-z0-9_./\-]+$#', $img))) {
        $bodyHtml .= '<img class="solo-cover" src="' . e($img) . '" alt="' . e($title) . '">';
    }
} else {
    $txt = trim((string)($item['text'] ?? ''));
    $bodyHtml = $txt !== '' ? '<p class="md-p">' . nl2br(e($txt)) . '</p>' : '';
}
if ($bodyHtml === '') $bodyHtml = '<p class="md-p">这条内容还没有正文。</p>';

$tags = array_filter(array_map('trim', preg_split('/[,，]/u', (string)($item['tags'] ?? '')) ?: []));
$cat = trim((string)($item['cat'] ?? ''));
$date = trim((string)($item['date'] ?? ''));
$counts = like_counts($type);
$likeCount = (int)($counts[$id] ?? 0);

$themeCss = site_theme_css($site);
$siteName = (string)($site['name'] ?? '');
$nickname = site_nickname($site);

// 结构化数据：让搜索引擎看懂这是篇文章/一个作品
$jsonLd = [
    '@context' => 'https://schema.org',
    '@type' => $type === 'essays' ? 'BlogPosting' : 'CreativeWork',
    'headline' => $title,
    'description' => $meta['desc'],
    'datePublished' => $date !== '' ? $date : date('Y-m-d'),
    'author' => ['@type' => 'Person', 'name' => $nickname],
    'publisher' => ['@type' => 'Organization', 'name' => $siteName],
];
if ($canonical !== '') $jsonLd['url'] = $canonical;
?>
<!DOCTYPE html>
<html lang="zh-CN" data-theme="light">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($meta['title']) ?></title>
<?php if ($meta['desc'] !== ''): ?><meta name="description" content="<?= e($meta['desc']) ?>"><?php endif; ?>
<?php if ($meta['keywords'] !== ''): ?><meta name="keywords" content="<?= e($meta['keywords']) ?>"><?php endif; ?>
<?php if ($canonical !== ''): ?><link rel="canonical" href="<?= e($canonical) ?>">
<meta property="og:url" content="<?= e($canonical) ?>"><?php endif; ?>
<meta property="og:type" content="<?= $type === 'essays' ? 'article' : 'website' ?>">
<meta property="og:site_name" content="<?= e($siteName) ?>">
<meta name="author" content="<?= e($nickname) ?>">
<meta property="og:title" content="<?= e($meta['title']) ?>">
<meta property="og:description" content="<?= e($meta['desc']) ?>">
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
body{margin:0;background:var(--bg,#fafafa);color:var(--t1,#111);font-family:"MiSans","PingFang SC","Microsoft YaHei",system-ui,sans-serif;line-height:1.7}
.solo-wrap{max-width:820px;margin:0 auto;padding:28px 20px 90px}
.solo-nav{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:10px 0 22px;flex-wrap:wrap}
.solo-nav a{color:var(--t2,#555);text-decoration:none;font-size:14px}
.solo-nav a:hover{color:var(--t1,#111)}
.solo-brand{font-weight:800;letter-spacing:.4px}
.solo-body{margin-top:8px}
.solo-dl{display:inline-block;padding:9px 18px;border-radius:10px;background:var(--btnbg,#111);color:var(--btntx,#fff);text-decoration:none;font-size:14px}
.solo-card{padding:26px 0}
.solo-tags{display:flex;gap:6px;flex-wrap:wrap;margin:10px 0 0}
@media(max-width:640px){.solo-title{font-size:22px}.solo-wrap{padding:18px 16px 70px}}
html[data-theme="dark"] body{background:var(--bg,#0b0b0b);color:var(--t1,#eee)}
html[data-theme="dark"] .solo-nav a{color:var(--t2,#bbb)}
</style>
<script type="application/ld+json"><?= json_encode($jsonLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
</head>
<body>
<div class="solo-wrap">
  <nav class="solo-nav">
    <a class="solo-brand" href="index.php">← <?= e($siteName !== '' ? $siteName : '返回首页') ?></a>
    <span><a href="index.php">首页</a> · <a href="friend-apply.php">申请友链</a> · <a href="feed.php">RSS</a></span>
  </nav>

  <article class="solo-card">
    <div class="solo-meta">
      <span class="solo-tag"><?= e($typeLabels[$type] ?? '内容') ?></span>
      <?php if ($date !== ''): ?><time><?= e($date) ?></time><?php endif; ?>
      <?php if ($cat !== ''): ?><span>· <?= e($cat) ?></span><?php endif; ?>
      <?= like_button_html($type, $id, $likeCount) ?>
    </div>
    <h1 class="solo-title"><?= e($title) ?></h1>
    <div class="solo-body md-body"><?= $bodyHtml ?></div>
    <?php if ($type === 'essays' || $type === 'updates'): ?><?= feat_subscribe_box_html() ?><?php endif; ?>
    <?php if ($tags): ?>
    <div class="solo-tags"><?php foreach ($tags as $tg): ?><span class="solo-tag"><?= e($tg) ?></span><?php endforeach; ?></div>
    <?php endif; ?>
  </article>

  <footer class="solo-foot">
    <span>© <?= e($nickname) ?> · <?= date('Y') ?></span>
    <span><span data-lang-mount></span><a href="index.php" style="color:inherit">回主站</a> · <a href="privacy.php" style="color:inherit">隐私说明</a></span>
  </footer>
</div>
<script>window.__I18N=<?= json_encode(i18n_config(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;</script>
<script src="<?= asset_url('assets/js/i18n.js') ?>"></script>
</body>
</html>
