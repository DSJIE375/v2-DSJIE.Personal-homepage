<?php
require_once __DIR__ . '/boot.php';
/* DSJIE 部署自检：只报告必要状态，不输出站点数据或服务器绝对路径。 */
header('Content-Type: text/plain; charset=utf-8');
require_once __DIR__ . '/config.php';
$version = is_file(__DIR__ . '/version.txt') ? trim((string)file_get_contents(__DIR__ . '/version.txt')) : 'unknown';
$has_tpl = is_file(__DIR__ . '/install-data/content.example.json') || is_file(__DIR__ . '/data/content.example.json');
$checks = [
    '程序版本' => $version !== 'unknown' && preg_match('/^V\d/', $version) === 1,
    '前台入口' => is_file(__DIR__ . '/index.php'),
    '后台入口' => is_file(__DIR__ . '/admin/index.php'),
    '统一引导' => is_file(__DIR__ . '/boot.php'),
    '更新中心' => is_file(__DIR__ . '/inc/release.php') && is_file(__DIR__ . '/admin/_b3.php'),
    '前台导航脚本' => is_file(__DIR__ . '/assets/app.js') && is_file(__DIR__ . '/assets/ui-runtime.js'),
    '访客搜索' => is_file(__DIR__ . '/search.php') && is_file(__DIR__ . '/assets/search.js'),
    '音乐播放器' => is_file(__DIR__ . '/inc/music.php') && is_file(__DIR__ . '/assets/music.js'),
    '示例数据模板' => $has_tpl,
    '数据目录保护' => is_file(__DIR__ . '/data/.htaccess'),
    '已安装' => DSJIE_INSTALLED,
];
echo 'DSJIE Personal Homepage · ' . $version . " 自检\n\n";
foreach ($checks as $label => $ok) echo str_pad($label, 18) . ': ' . ($ok ? 'OK' : 'CHECK') . "\n";
echo "\nPHP: " . PHP_VERSION . "\n";
echo 'mbstring: ' . (extension_loaded('mbstring') ? 'enabled' : 'fallback') . "\n";
echo 'GD: ' . (extension_loaded('gd') ? 'enabled' : 'disabled') . "\n";
echo 'cURL: ' . (extension_loaded('curl') ? 'enabled' : 'disabled; HTTPS Stream fallback') . "\n";
echo 'data writable: ' . (is_dir(__DIR__ . '/data') && is_writable(__DIR__ . '/data') ? 'yes' : 'no') . "\n";
