<?php
/**
 * PWA manifest（动态生成）：名称跟站点设置走，装到桌面显示站长自己的名字，
 * 不再是写死的「我的个人主页」。静态 manifest.json 保留作兜底。
 */
require_once __DIR__ . '/boot.php';
require_once __DIR__ . '/lib.php';

$data = load_data();
$s = (array)($data['site'] ?? []);
$name = trim((string)($s['name'] ?? '')) ?: '我的个人主页';
$nick = site_nickname($s);
$short = $nick !== '' ? $nick : $name;
if (mb_strlen($short, 'UTF-8') > 12) $short = mb_substr($short, 0, 12, 'UTF-8');
$desc = trim((string)($s['seo_desc'] ?? ''));
if ($desc === '') $desc = $name . '：作品、笔记、图库与留言板';

// 主题色：站长设了主色就用主色，否则中性深灰（与前台默认配色一致）
$tc = trim((string)($s['theme_color'] ?? ''));
$theme = '#111827';
if (preg_match('/^#([0-9a-fA-F]{6})$/', $tc)) {
    $theme = strtolower($tc);
} elseif (preg_match('/^#([0-9a-fA-F]{3})$/', $tc, $m)) {
    $theme = '#' . strtolower($m[1][0] . $m[1][0] . $m[1][1] . $m[1][1] . $m[1][2] . $m[1][2]);
}

$manifest = [
    'id' => './',
    'name' => $name,
    'short_name' => $short,
    'description' => $desc,
    'lang' => 'zh-CN',
    'start_url' => './',
    'scope' => './',
    'display' => 'standalone',
    'display_override' => ['standalone', 'minimal-ui'],
    'background_color' => '#ffffff',
    'theme_color' => $theme,
    'categories' => ['personalization', 'social'],
    'icons' => [
        ['src' => 'assets/brand/dsjie-icon-192.png', 'sizes' => '192x192',
         'type' => 'image/png', 'purpose' => 'any'],
        ['src' => 'assets/brand/dsjie-icon-512.png', 'sizes' => '512x512',
         'type' => 'image/png', 'purpose' => 'any'],
        ['src' => 'assets/brand/dsjie-icon-512.png', 'sizes' => '512x512',
         'type' => 'image/png', 'purpose' => 'maskable'],
        ['src' => 'assets/brand/dsjie-logo.svg', 'sizes' => 'any',
         'type' => 'image/svg+xml', 'purpose' => 'any'],
    ],
    'shortcuts' => [
        ['name' => '笔记', 'url' => './#essays',
         'icons' => [['src' => 'assets/brand/dsjie-icon-192.png', 'sizes' => '192x192']]],
        ['name' => '图库', 'url' => './#gallery',
         'icons' => [['src' => 'assets/brand/dsjie-icon-192.png', 'sizes' => '192x192']]],
        ['name' => '留言', 'url' => './#guestbook',
         'icons' => [['src' => 'assets/brand/dsjie-icon-192.png', 'sizes' => '192x192']]],
    ],
];

header('Content-Type: application/manifest+json; charset=utf-8');
header('Cache-Control: public, max-age=3600');
header('X-Content-Type-Options: nosniff');
echo json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
