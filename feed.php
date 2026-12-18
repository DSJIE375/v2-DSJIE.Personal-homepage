<?php
require_once __DIR__ . '/boot.php';
/**
 * 笔记 RSS 2.0 订阅源：读 data/content.json 的 essays，动态输出。
 * 订阅地址：/feed.php（页面 head 已加 alternate link，阅读器可自动发现）。
 */
require __DIR__ . '/lib.php';
require_once __DIR__ . '/inc/security.php';
require_once __DIR__ . '/inc/schedule.php';

sec_headers(false);

$data   = load_data();
$data   = sched_filter_data($data);   // 定时发布的内容到点前不进 RSS
$site   = $data['site'] ?? [];
$essays = $data['essays'] ?? [];

// 站点地址优先用配置，避免主机头污染 RSS 链接；无配置时校验 Host 格式
$configuredUrl = '';
if (defined('SITE_URL')) $configuredUrl = trim((string)SITE_URL);
if ($configuredUrl === '') $configuredUrl = trim((string)($site['site_url'] ?? ''));
if ($configuredUrl !== '' && preg_match('#^https?://[^\s/]+#i', $configuredUrl)) {
    $host = rtrim($configuredUrl, '/');
} else {
    $rawHost = strtolower(trim((string)($_SERVER['HTTP_HOST'] ?? 'localhost')));
    if (!preg_match('/^[a-z0-9.\-]+(:\d+)?$/', $rawHost)) $rawHost = 'localhost';
    $host = (sec_is_https() ? 'https' : 'http') . '://' . $rawHost;
}
$xe     = static function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };

header('Content-Type: application/rss+xml; charset=utf-8');

$title = trim((string)($site['seo_title'] ?? ''));
if ($title === '') $title = trim((string)($site['name'] ?? '')) ?: '我的主页';
$desc  = trim((string)($site['seo_desc'] ?? '')) ?: '笔记与作品更新';

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom" xmlns:dc="http://purl.org/dc/elements/1.1/">' . "\n<channel>\n";
echo '<title>' . $xe($title) . '</title>' . "\n";
echo '<link>' . $xe($host) . '/</link>' . "\n";
echo '<description>' . $xe($desc) . '</description>' . "\n";
echo '<atom:link href="' . $xe($host) . '/feed.php" rel="self" type="application/rss+xml"/>' . "\n";
echo '<language>zh-CN</language>' . "\n";
echo '<lastBuildDate>' . date('r') . '</lastBuildDate>' . "\n";

// essays 存储为新 → 旧；RSS 惯例旧 → 新
foreach (array_reverse($essays) as $es) {
    $t   = str_replace('.', '-', (string)($es['date'] ?? ''));
    $ts  = $t !== '' ? (int)@strtotime($t) : 0;
    if ($ts <= 0) $ts = time();
    $body = trim((string)($es['excerpt'] ?? ''));
    $full = trim((string)($es['content'] ?? ''));
    if ($full !== '' && $full !== $body) $body = ($body !== '' ? $body . "\n\n" : '') . $full;
    $gid = (string)($es['id'] ?? md5((string)($es['title'] ?? '') . $ts));
    echo "<item>\n";
    echo '<title>' . $xe((string)($es['title'] ?? '')) . '</title>' . "\n";
    echo '<link>' . $xe($host) . '/</link>' . "\n";
    echo '<guid isPermaLink="false">' . $xe($gid) . '</guid>' . "\n";
    echo '<pubDate>' . date('r', $ts) . '</pubDate>' . "\n";
    echo '<dc:creator>' . $xe(site_nickname($site)) . '</dc:creator>' . "\n";
    echo '<description>' . $xe($body) . '</description>' . "\n";
    echo "</item>\n";
}

echo "</channel>\n</rss>\n";
