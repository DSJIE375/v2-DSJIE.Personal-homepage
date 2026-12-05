<?php
require_once __DIR__ . '/boot.php';
/**
 * 缩略图服务
 * ------------------------------------------------------------------
 * GET thumb.php?src=uploads/xxx.jpg&w=720
 * - 只处理本站 uploads / files / img / assets 下的位图，拒绝目录穿越与远程地址
 * - 首次请求生成并落盘到 data/thumbs/，之后直接读缓存
 * - 服务器没有 GD 或图片异常时，302 回原图，绝不给访客坏图
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/inc/media.php';

$src = (string)($_GET['src'] ?? '');
$w   = (int)($_GET['w'] ?? 720);
$w   = $w > 0 ? max(80, min(2000, $w)) : 720;

$rel = media_norm_src($src);
if (!media_is_local_image($rel)) {
    header('HTTP/1.1 400 Bad Request');
    header('Content-Type: text/plain; charset=utf-8');
    exit('bad request');
}

// 目录白名单 + 真实路径校验，双重防止穿越
$allowPrefixes = ['uploads/', 'files/', 'img/', 'assets/'];
$allowed = false;
foreach ($allowPrefixes as $p) {
    if (strpos($rel, $p) === 0) { $allowed = true; break; }
}
$root = __DIR__;
$abs = realpath($root . '/' . $rel);
$rootReal = realpath($root);
if (!$allowed || $abs === false || $rootReal === false || strpos($abs, $rootReal . DIRECTORY_SEPARATOR) !== 0 || !is_file($abs)) {
    header('HTTP/1.1 404 Not Found');
    header('Content-Type: text/plain; charset=utf-8');
    exit('not found');
}

$info = media_gd_info();
if (!$info['gd']) {
    header('Location: ' . $rel, true, 302);
    exit;
}

$cache = media_make_thumb($abs, $w);
if ($cache === null) {
    header('Location: ' . $rel, true, 302);
    exit;
}

$mime = $info['webp'] ? 'image/webp' : 'image/jpeg';
$etag = '"' . substr(sha1($cache . '|' . @filemtime($cache)), 0, 20) . '"';
$ifNone = trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? ''));
if ($ifNone !== '' && $ifNone === $etag) {
    header('HTTP/1.1 304 Not Modified');
    header('ETag: ' . $etag);
    header('Cache-Control: public, max-age=2592000');
    exit;
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . (string)@filesize($cache));
header('ETag: ' . $etag);
header('Cache-Control: public, max-age=2592000');
header('X-Content-Type-Options: nosniff');
@readfile($cache);
