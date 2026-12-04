<?php
/**
 * DSJIE 品牌图标输出：使用作者提供的新版手写 Logo 生成的 PNG。
 * sz 参数接受 180 / 192 / 512；返回最接近的预生成尺寸。
 */
$sz = (int)($_GET['sz'] ?? 192);
$file = ($sz >= 384) ? __DIR__ . '/files/dsjie-icon-512.png' : __DIR__ . '/files/dsjie-icon-192.png';
if (!is_file($file)) {
    header('Content-Type: image/svg+xml; charset=utf-8');
    readfile(__DIR__ . '/files/dsjie-logo.svg');
    exit;
}
header('Content-Type: image/png');
header('Cache-Control: public, max-age=604800');
header('X-Content-Type-Options: nosniff');
readfile($file);
