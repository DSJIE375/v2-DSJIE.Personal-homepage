<?php
/**
 * 图片处理层
 * ------------------------------------------------------------------
 * 1. 前台图片懒加载属性
 * 2. 本站图片统一走 thumb.php 输出缩略图（按宽度缓存，浏览器拿到的是压缩后的小图）
 * 3. 上传时自动压缩：限制长边、按格式重编码，明显减小体积
 * 所有能力都做运行时探测：服务器没装 GD 就自动退回原图，不影响网站功能。
 */
require_once __DIR__ . '/../config.php';

/** GD 与格式支持探测（结果在单次请求内缓存） */
function media_gd_info(): array {
    static $info = null;
    if ($info !== null) return $info;
    $has = function_exists('imagecreatetruecolor');
    $info = [
        'gd'   => $has,
        'webp' => $has && function_exists('imagewebp'),
        'jpeg' => $has && function_exists('imagejpeg'),
        'png'  => $has && function_exists('imagepng'),
    ];
    return $info;
}

/** 缩略图缓存目录 */
function media_cache_dir(): string {
    return dirname(DATA_FILE) . '/thumbs';
}

/** 是否本站可处理的图片路径（相对站点根，不允许外链与上级目录） */
function media_is_local_image(string $src): bool {
    $src = trim($src);
    if ($src === '' || strpos($src, '..') !== false || strpos($src, '://') !== false) return false;
    if (preg_match('#^(data:|//)#i', $src)) return false;
    $src = ltrim($src, '/');
    return (bool)preg_match('#^[A-Za-z0-9_\-./]+\.(jpe?g|png|webp|gif)$#i', $src);
}

/** 归一化本站路径（去掉开头的 ./ 与 /） */
function media_norm_src(string $src): string {
    $src = trim($src);
    $src = (string)preg_replace('#^\./#', '', $src);
    return ltrim($src, '/');
}

/**
 * 生成前台显示用的图片地址。
 * 本站位图（jpg/png/webp/gif）→ 走缩略图服务；外链 / svg / data URI → 原样返回。
 */
function media_thumb(string $src, int $width = 0): string {
    $src = trim($src);
    if ($src === '') return '';
    if (!media_is_local_image($src)) return $src;
    $info = media_gd_info();
    if (!$info['gd']) return $src;
    $rel = media_norm_src($src);
    $w = $width > 0 ? max(80, min(2000, $width)) : 0;
    // 带上修改时间：换图后地址自动变化，访客不会继续看到旧缓存
    $abs = media_root() . '/' . $rel;
    $v = is_file($abs) ? (int)@filemtime($abs) : 0;
    return 'thumb.php?src=' . rawurlencode($rel) . ($w > 0 ? '&w=' . $w : '') . ($v > 0 ? '&v=' . $v : '');
}

/** 站点根目录（绝对路径） */
function media_root(): string {
    return dirname(__DIR__);
}

/** 前台 <img> 通用属性：懒加载 + 异步解码 + 不拖累首屏 */
function media_img_attrs(): string {
    return ' loading="lazy" decoding="async"';
}

/** 首屏关键图片（头像 / Logo）用 eager，避免首屏空白 */
function media_img_attrs_eager(): string {
    return ' decoding="async" fetchpriority="high"';
}

/** 生成缩略图文件（返回缓存文件绝对路径，失败返回 null） */
function media_make_thumb(string $absFile, int $width): ?string {
    $info = media_gd_info();
    if (!$info['gd'] || !is_file($absFile)) return null;
    $width = max(80, min(2000, $width));
    $dir = media_cache_dir();
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) return null;
    $ext = $info['webp'] ? 'webp' : 'jpg';
    $cache = $dir . '/' . sha1($absFile . '|' . $width . '|' . (@filemtime($absFile) ?: 0)) . '.' . $ext;
    if (is_file($cache) && @filesize($cache) > 0) return $cache;

    $size = @getimagesize($absFile);
    if (!is_array($size) || empty($size[0]) || empty($size[1])) return null;
    [$srcW, $srcH] = [(int)$size[0], (int)$size[1]];
    $mime = (string)($size['mime'] ?? '');
    if ($srcW < 1 || $srcH < 1) return null;

    switch ($mime) {
        case 'image/jpeg': $im = @imagecreatefromjpeg($absFile); break;
        case 'image/png':  $im = @imagecreatefrompng($absFile); break;
        case 'image/webp': $im = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($absFile) : null; break;
        case 'image/gif':  $im = @imagecreatefromgif($absFile); break;
        default: return null;
    }
    if (!$im) return null;

    $dstW = min($width, $srcW);
    $dstH = (int)max(1, round($srcH * ($dstW / $srcW)));
    $out = @imagecreatetruecolor($dstW, $dstH);
    if (!$out) { @imagedestroy($im); return null; }
    // PNG / WebP 保留透明通道
    if ($mime === 'image/png' || $mime === 'image/webp' || $mime === 'image/gif') {
        @imagealphablending($out, false);
        @imagesavealpha($out, true);
        $trans = @imagecolorallocatealpha($out, 0, 0, 0, 127);
        @imagefill($out, 0, 0, $trans);
    }
    @imagecopyresampled($out, $im, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);
    $ok = false;
    if ($info['webp']) $ok = @imagewebp($out, $cache, 82);
    elseif ($info['jpeg']) $ok = @imagejpeg($out, $cache, 82);
    @imagedestroy($out);
    @imagedestroy($im);
    if (!$ok || !is_file($cache)) {
        @unlink($cache);
        return null;
    }
    @chmod($cache, 0644);
    return $cache;
}

/**
 * 上传后的图片压缩：限制长边、按原格式重编码，体积明显下降。
 * 小图（长边已达标且体积不大）直接跳过，不做无谓重编码。
 */
function media_compress_upload(string $absFile, int $maxEdge = 2000, int $quality = 82): bool {
    $info = media_gd_info();
    if (!$info['gd'] || !is_file($absFile)) return false;
    $size = @getimagesize($absFile);
    if (!is_array($size) || empty($size[0])) return false;
    [$w, $h] = [(int)$size[0], (int)$size[1]];
    $mime = (string)($size['mime'] ?? '');
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) return false;
    $bytes = (int)@filesize($absFile);
    $needResize = max($w, $h) > $maxEdge;
    if (!$needResize && $bytes < 600 * 1024) return false;   // 本来就小，不动它

    switch ($mime) {
        case 'image/jpeg': $im = @imagecreatefromjpeg($absFile); break;
        case 'image/png':  $im = @imagecreatefrompng($absFile); break;
        default:           $im = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($absFile) : null;
    }
    if (!$im) return false;

    $scale = $needResize ? ($maxEdge / max($w, $h)) : 1;
    $nw = (int)max(1, round($w * $scale));
    $nh = (int)max(1, round($h * $scale));
    $out = @imagecreatetruecolor($nw, $nh);
    if (!$out) { @imagedestroy($im); return false; }
    if ($mime === 'image/png') {
        @imagealphablending($out, false);
        @imagesavealpha($out, true);
        @imagefill($out, 0, 0, @imagecolorallocatealpha($out, 0, 0, 0, 127));
    }
    @imagecopyresampled($out, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);

    $tmp = $absFile . '.opt';
    $ok = false;
    if ($mime === 'image/jpeg') {
        $ok = @imagejpeg($out, $tmp, $quality);
    } elseif ($mime === 'image/png') {
        // PNG 用无损上限压三档，取体积最小的结果
        $ok = @imagepng($out, $tmp, 9);
    } elseif ($info['webp']) {
        $ok = @imagewebp($out, $tmp, $quality);
    }
    @imagedestroy($out);
    @imagedestroy($im);

    if (!$ok || !is_file($tmp)) { @unlink($tmp); return false; }
    $newBytes = (int)@filesize($tmp);
    if ($newBytes <= 0 || $newBytes >= $bytes) { @unlink($tmp); return false; }  // 压完更大就保留原图
    if (!@rename($tmp, $absFile)) { @unlink($tmp); return false; }
    @chmod($absFile, 0644);
    return true;
}

/** 上传后为图片预热一张常用缩略图（首次访问不卡） */
function media_warm_thumb(string $absFile, int $width = 720): void {
    if (!is_file($absFile)) return;
    @media_make_thumb($absFile, $width);
}

/** 清理过期缩略图（保留最近使用的 N 天） */
function media_prune_thumbs(int $days = 30): int {
    $dir = media_cache_dir();
    if (!is_dir($dir)) return 0;
    $cut = time() - max(1, $days) * 86400;
    $removed = 0;
    foreach ((array)glob($dir . '/*') as $f) {
        if (!is_file($f)) continue;
        if ((int)@filemtime($f) < $cut) {
            if (@unlink($f)) $removed++;
        }
    }
    return $removed;
}

/** 缩略图缓存占用（字节） */
function media_cache_size(): array {
    $dir = media_cache_dir();
    $count = 0;
    $bytes = 0;
    if (is_dir($dir)) {
        foreach ((array)glob($dir . '/*') as $f) {
            if (!is_file($f)) continue;
            $count++;
            $bytes += (int)@filesize($f);
        }
    }
    return ['count' => $count, 'bytes' => $bytes];
}
