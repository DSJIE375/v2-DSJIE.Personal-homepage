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
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/inc/security.php';
require_once __DIR__ . '/inc/media.php';

$src = (string)($_GET['src'] ?? '');
$w   = (int)($_GET['w'] ?? 720);
// 宽度只允许预设档位（向上取整），防止任意宽度刷爆缓存与 CPU
$presets = [96, 160, 320, 480, 640, 720, 1080, 1440, 2000];
$w = $w > 0 ? $w : 720;
foreach ($presets as $preset) {
    if ($w <= $preset) { $w = $preset; break; }
    $w = 2000;
}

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
// 真实路径必须落在白名单目录内（符号链接指向 data/ 等目录一律拒绝）
$inAllowedDir = false;
foreach ($allowPrefixes as $prefix) {
    $dirReal = realpath($root . '/' . rtrim($prefix, '/'));
    if ($dirReal !== false && $abs !== false && strpos($abs, $dirReal . DIRECTORY_SEPARATOR) === 0) {
        $inAllowedDir = true;
        break;
    }
}
if (!$allowed || $abs === false || !$inAllowedDir || !is_file($abs)) {
    header('HTTP/1.1 404 Not Found');
    header('Content-Type: text/plain; charset=utf-8');
    exit('not found');
}

// 源图尺寸上限：超大像素图拒绝解码，防解压炸弹耗内存
$srcSize = @getimagesize($abs);
if (is_array($srcSize) && (int)$srcSize[0] * (int)$srcSize[1] > 40000000) {
    header('HTTP/1.1 413 Payload Too Large');
    header('Content-Type: text/plain; charset=utf-8');
    exit('image too large');
}

$info = media_gd_info();
if (!$info['gd']) {
    header('Location: ' . $rel, true, 302);
    exit;
}

// 只有真正生成新缩略图时限流（命中缓存不计），防刷图耗 CPU
$cacheExt = $info['webp'] ? 'webp' : 'jpg';
$expectedCache = media_cache_dir() . '/' . sha1($abs . '|' . $w . '|' . (@filemtime($abs) ?: 0)) . '.' . $cacheExt;
if (!is_file($expectedCache)) {
    $thumbLimit = sec_rate_hit('thumb_gen', sec_client_ip(), 60, 60);
    if (!$thumbLimit['ok']) {
        header('HTTP/1.1 429 Too Many Requests');
        header('Content-Type: text/plain; charset=utf-8');
        exit('too many requests');
    }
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
