<?php
require_once __DIR__ . '/boot.php';
/**
 * DSJIE 品牌图标输出：使用作者提供的新版手写 Logo 生成的 PNG。
 * sz 参数接受 180 / 192 / 512；返回最接近的预生成尺寸。
 * 图标是程序资源，放在 assets/brand/（不占用站长自己的 files/ 下载目录）。
 */
$sz = (int)($_GET['sz'] ?? 192);
$file = ($sz >= 384) ? __DIR__ . '/assets/brand/dsjie-icon-512.png' : __DIR__ . '/assets/brand/dsjie-icon-192.png';
if (!is_file($file)) {
    header('Content-Type: image/svg+xml; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: sandbox");
    $svg = is_file(__DIR__ . '/assets/brand/dsjie-logo.svg') ? __DIR__ . '/assets/brand/dsjie-logo.svg' : __DIR__ . '/files/dsjie-logo.svg';
    if (is_file($svg)) readfile($svg);
    exit;
}
header('Content-Type: image/png');
header('Cache-Control: public, max-age=604800');
header('X-Content-Type-Options: nosniff');
readfile($file);
